<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

class HeaderValidationTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function valueFields(): array
    {
        $fields = [
            "hsts",
            "csp_block",
            "csp_report_only",
            "permissions_policy",
            "referrer_policy",
            "x_content_type_policy",
            "x_frame_policy",
            "cross_origin_opener_policy",
            "cross_origin_resource_policy",
            "cross_origin_embedder_policy",
            "x_permitted_cross_domain_policies",
        ];

        return array_combine(
            $fields,
            array_map(fn(string $field): array => [$field], $fields),
        );
    }

    /** @return array<string, array{string}> */
    public static function lineBreaks(): array
    {
        return [
            "lf" => ["\n"],
            "cr" => ["\r"],
            "crlf" => ["\r\n"],
        ];
    }

    /** @return array<string, array{string}> */
    public static function forbiddenUnwanted(): array
    {
        return [
            "set-cookie" => ["X-Powered-By,Set-Cookie"],
            "set-cookie lower case" => ["x-powered-by,set-cookie"],
            "content-security-policy" => ["Server,Content-Security-Policy"],
            "content-security-policy padded" => [
                "Server, content-security-policy ,X-Powered-By",
            ],
            "only set-cookie" => ["Set-Cookie"],
        ];
    }

    /** @param Router $router */
    protected function defineWebRoutes($router): void
    {
        Route::get(
            "/validation-cookie",
            fn() => response("ok")->cookie("session_probe", "abc"),
        );
    }

    /** @return array<string, array{string}> */
    public static function booleanFields(): array
    {
        $fields = [
            "published",
            "csp_enabled",
            "hsts_enabled",
            "permissions_policy_enabled",
            "referrer_policy_enabled",
            "x_content_type_policy_enabled",
            "x_frame_policy_enabled",
            "cross_origin_opener_policy_enabled",
            "cross_origin_resource_policy_enabled",
            "cross_origin_embedder_policy_enabled",
            "x_permitted_cross_domain_policies_enabled",
            "csp_generate_nonce",
            "sri_enabled",
        ];

        return array_combine(
            $fields,
            array_map(fn(string $field): array => [$field], $fields),
        );
    }

    /** @return array<string, array{mixed}> */
    public static function nonBooleans(): array
    {
        return [
            "yes" => ["yes"],
            "array" => [["a"]],
            "text 2" => ["2"],
        ];
    }

    /** @return array<string, array{string}> */
    public static function clearableFields(): array
    {
        return self::valueFields() + [
            "unwanted_headers" => ["unwanted_headers"],
        ];
    }

    private function update(string $field, mixed $value): TestResponse
    {
        $this->actingAsTwillUser(true);

        $id = app(TwillSecurityHeaderRepository::class)->theOnlyOne()->id;

        return $this->putJson(
            route("twill.twillSecurityHeaders.update", [
                "twillSecurityHeader" => $id,
            ]),
            [$field => $value],
        );
    }

    private function stored(string $field): mixed
    {
        return app(TwillSecurityHeaderRepository::class)
            ->theOnlyOne()
            ->getAttribute($field);
    }

    #[DataProvider("valueFields")]
    public function test_line_feed_in_any_value_is_rejected(
        string $field,
    ): void {
        $before = $this->stored($field);

        $this->update($field, "value\nX-Injected: 1")
            ->assertStatus(422)
            ->assertJsonStructure([$field]);

        $this->assertSame($before, $this->stored($field));
    }

    #[DataProvider("valueFields")]
    public function test_carriage_return_in_any_value_is_rejected(
        string $field,
    ): void {
        $before = $this->stored($field);

        $this->update($field, "value\rX-Injected: 1")
            ->assertStatus(422)
            ->assertJsonStructure([$field]);

        $this->assertSame($before, $this->stored($field));
    }

    #[DataProvider("lineBreaks")]
    public function test_line_break_at_the_end_of_a_value_is_trimmed_and_saved_clean(
        string $lineBreak,
    ): void {
        // Laravel's TrimStrings strips the trailing break before validation,
        // so no CR/LF is ever stored (F10: no CR/LF reaches a header).
        $this->update(
            "referrer_policy",
            "no-referrer" . $lineBreak,
        )->assertSuccessful();

        $stored = $this->stored("referrer_policy");

        $this->assertSame("no-referrer", $stored);
        $this->assertDoesNotMatchRegularExpression("/[\r\n]/", $stored);
    }

    #[DataProvider("valueFields")]
    public function test_value_over_4096_characters_is_rejected(
        string $field,
    ): void {
        $before = $this->stored($field);

        $this->update($field, str_repeat("a", 4097))
            ->assertStatus(422)
            ->assertJsonStructure([$field]);

        $this->assertSame($before, $this->stored($field));
    }

    public function test_value_of_exactly_4096_characters_is_saved(): void
    {
        $value = str_repeat("a", 4096);

        $this->update("permissions_policy", $value)->assertSuccessful();

        $this->assertSame($value, $this->stored("permissions_policy"));
    }

    /** @return array<string, array{string}> */
    public static function shortFields(): array
    {
        $fields = [
            "cross_origin_opener_policy",
            "cross_origin_resource_policy",
            "cross_origin_embedder_policy",
            "x_permitted_cross_domain_policies",
        ];

        return array_combine(
            $fields,
            array_map(fn(string $field): array => [$field], $fields),
        );
    }

    #[DataProvider("shortFields")]
    public function test_varchar_255_field_rejects_256_characters(
        string $field,
    ): void {
        $before = $this->stored($field);

        $this->update($field, str_repeat("a", 256))
            ->assertStatus(422)
            ->assertJsonStructure([$field]);

        $this->assertSame($before, $this->stored($field));
    }

    #[DataProvider("shortFields")]
    public function test_varchar_255_field_accepts_255_characters(
        string $field,
    ): void {
        $value = str_repeat("a", 255);

        $this->update($field, $value)->assertSuccessful();

        $this->assertSame($value, $this->stored($field));
    }

    #[DataProvider("forbiddenUnwanted")]
    public function test_unwanted_list_with_set_cookie_or_csp_is_rejected(
        string $list,
    ): void {
        $before = $this->stored("unwanted_headers");

        $this->update("unwanted_headers", $list)
            ->assertStatus(422)
            ->assertJsonStructure(["unwanted_headers"]);

        $this->assertSame($before, $this->stored("unwanted_headers"));
    }

    public function test_unwanted_list_over_4096_characters_is_rejected(): void
    {
        $this->update("unwanted_headers", str_repeat("a", 4097))
            ->assertStatus(422)
            ->assertJsonStructure(["unwanted_headers"]);
    }

    public function test_unwanted_list_with_a_line_break_is_rejected(): void
    {
        $this->update("unwanted_headers", "Server\r\nX-Powered-By")
            ->assertStatus(422)
            ->assertJsonStructure(["unwanted_headers"]);
    }

    public function test_valid_unwanted_list_is_saved(): void
    {
        $this->update(
            "unwanted_headers",
            "Server,X-Powered-By,X-AspNet-Version",
        )->assertSuccessful();

        $this->assertSame(
            "Server,X-Powered-By,X-AspNet-Version",
            $this->stored("unwanted_headers"),
        );
    }

    public function test_unwanted_header_that_only_contains_the_forbidden_name_is_saved(): void
    {
        // Exact (trimmed, case-insensitive) match only: "Set-Cookie-Debug" is a different header.
        $this->update(
            "unwanted_headers",
            "Set-Cookie-Debug,X-Content-Security-Policy-Extra",
        )->assertSuccessful();

        $this->assertSame(
            "Set-Cookie-Debug,X-Content-Security-Policy-Extra",
            $this->stored("unwanted_headers"),
        );
    }

    #[DataProvider("valueFields")]
    public function test_valid_value_is_saved(string $field): void {
        $this->update(
            $field,
            "max-age=31536000; includeSubDomains",
        )->assertSuccessful();

        $this->assertSame(
            "max-age=31536000; includeSubDomains",
            $this->stored($field),
        );
    }

    #[DataProvider("clearableFields")]
    public function test_clearing_a_field_with_null_is_saved(
        string $field,
    ): void {
        $this->update($field, "Server")->assertSuccessful();

        $this->update($field, null)->assertSuccessful();

        $this->assertNull($this->stored($field));
    }

    #[DataProvider("clearableFields")]
    public function test_clearing_a_field_with_an_empty_string_is_saved(
        string $field,
    ): void {
        $this->update($field, "Server")->assertSuccessful();

        $this->update($field, "")->assertSuccessful();

        $this->assertContains($this->stored($field), [null, ""]);
    }

    #[DataProvider("booleanFields")]
    public function test_true_and_false_are_saved_for_a_boolean_field(
        string $field,
    ): void {
        $this->update($field, true)->assertSuccessful();
        $this->assertTrue((bool) $this->stored($field));

        $this->update($field, false)->assertSuccessful();
        $this->assertFalse((bool) $this->stored($field));
    }

    #[DataProvider("booleanFields")]
    public function test_non_boolean_is_rejected_for_a_boolean_field(
        string $field,
    ): void {
        foreach (self::nonBooleans() as [$value]) {
            $this->update($field, $value)
                ->assertStatus(422)
                ->assertJsonStructure([$field]);
        }
    }

    #[DataProvider("valueFields")]
    public function test_non_string_value_is_rejected(string $field): void {
        $before = $this->stored($field);

        $this->update($field, ["a"])
            ->assertStatus(422)
            ->assertJsonStructure([$field]);

        $this->assertSame($before, $this->stored($field));
    }

    public function test_non_string_unwanted_list_is_rejected(): void
    {
        $this->update("unwanted_headers", ["Server"])
            ->assertStatus(422)
            ->assertJsonStructure(["unwanted_headers"]);
    }

    public function test_runtime_never_removes_set_cookie_or_csp_even_when_stored(): void
    {
        // Row saved directly, bypassing the FormRequest (rows saved before the fix).
        app(TwillSecurityHeaderRepository::class)
            ->theOnlyOne()
            ->forceFill([
                "published" => true,
                "csp_enabled" => true,
                "unwanted_headers" => "Set-Cookie,Content-Security-Policy",
            ])
            ->save();

        $response = $this->get("/validation-cookie");

        $names = array_map(
            fn($cookie) => $cookie->getName(),
            $response->headers->getCookies(),
        );

        $this->assertContains("session_probe", $names);
        $this->assertTrue($response->headers->has("Content-Security-Policy"));
    }

    public function test_runtime_strips_line_breaks_from_a_stored_non_csp_value(): void
    {
        app(TwillSecurityHeaderRepository::class)
            ->theOnlyOne()
            ->forceFill([
                "published" => true,
                "referrer_policy_enabled" => true,
                "referrer_policy" => "no-referrer\r\nX-Injected: 1",
            ])
            ->save();

        $response = $this->get("/validation-cookie");

        $value = (string) $response->headers->get("Referrer-Policy");

        $this->assertNotSame("", $value);
        $this->assertStringNotContainsString("\r", $value);
        $this->assertStringNotContainsString("\n", $value);
    }

    /** @return array<string, array{string}> */
    public static function controlCharacters(): array
    {
        return [
            "nul" => ["a\0b"],
            "vertical tab" => ["a\x0bb"],
            "form feed" => ["a\x0cb"],
            "escape" => ["a\x1bb"],
            "delete" => ["a\x7fb"],
        ];
    }

    #[DataProvider("controlCharacters")]
    public function test_control_character_in_csp_block_is_rejected(
        string $value,
    ): void {
        $before = $this->stored("csp_block");

        $this->update("csp_block", $value)
            ->assertStatus(422)
            ->assertJsonStructure(["csp_block"]);

        $this->assertSame($before, $this->stored("csp_block"));
    }

    #[DataProvider("controlCharacters")]
    public function test_control_character_in_referrer_policy_is_rejected(
        string $value,
    ): void {
        $before = $this->stored("referrer_policy");

        $this->update("referrer_policy", $value)
            ->assertStatus(422)
            ->assertJsonStructure(["referrer_policy"]);

        $this->assertSame($before, $this->stored("referrer_policy"));
    }

    public function test_nul_in_unwanted_list_is_rejected(): void
    {
        $before = $this->stored("unwanted_headers");

        $this->update("unwanted_headers", "Server\0,X-Powered-By")
            ->assertStatus(422)
            ->assertJsonStructure(["unwanted_headers"]);

        $this->assertSame($before, $this->stored("unwanted_headers"));
    }

    #[DataProvider("valueFields")]
    public function test_nul_in_any_value_is_rejected(string $field): void {
        $before = $this->stored($field);

        $this->update($field, "a\0b")
            ->assertStatus(422)
            ->assertJsonStructure([$field]);

        $this->assertSame($before, $this->stored($field));
    }

    public function test_tab_inside_a_value_is_still_accepted(): void
    {
        $this->update("csp_block", "default-src\t'self'")->assertSuccessful();

        $this->assertSame("default-src\t'self'", $this->stored("csp_block"));
    }

    public function test_runtime_strips_nul_from_a_stored_csp_block(): void
    {
        app(TwillSecurityHeaderRepository::class)
            ->theOnlyOne()
            ->forceFill([
                "published" => true,
                "csp_enabled" => true,
                "csp_block" => "default-src 'self'\0; img-src *",
            ])
            ->save();

        $response = $this->get("/validation-cookie");

        $value = (string) $response->headers->get("Content-Security-Policy");

        $this->assertStringContainsString("default-src 'self'", $value);
        $this->assertStringNotContainsString("\0", $value);
    }

    public function test_runtime_strips_nul_from_a_stored_non_csp_value(): void
    {
        app(TwillSecurityHeaderRepository::class)
            ->theOnlyOne()
            ->forceFill([
                "published" => true,
                "referrer_policy_enabled" => true,
                "referrer_policy" => "no-ref\0errer\x0b",
            ])
            ->save();

        $response = $this->get("/validation-cookie");

        $value = (string) $response->headers->get("Referrer-Policy");

        $this->assertNotSame("", $value);
        $this->assertDoesNotMatchRegularExpression(
            "/[\\x00-\\x08\\x0A-\\x1F\\x7F]/",
            $value,
        );
    }
}
