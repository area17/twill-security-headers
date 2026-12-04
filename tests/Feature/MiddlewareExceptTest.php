<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;

/**
 * F7b: `middleware.except` (default []) lists routes the package leaves alone. Each entry is tried with
 * `routeIs()` then `is()`. An excluded request gets no headers, loses none, and no nonce is prepared.
 */
class MiddlewareExceptTest extends TestCase
{
    private const XFO = "X-Frame-Options";

    private const CSP = "Content-Security-Policy";

    private const DB_POLICY = "default-src 'self'; script-src 'self'; style-src 'self'";

    /** @param Router $router */
    protected function defineWebRoutes($router): void
    {
        Route::get("/blast/one", fn() => response("ok"))->name("blast.one");
        Route::get("/plain/path", fn() => response("ok"))->name("plain.path");
        Route::get("/other/page", fn() => response("ok"))->name("other.page");
        Route::get(
            "/blast/upstream",
            fn() => response("ok")->header("X-Powered-By", "upstream"),
        )->name("blast.upstream");
        Route::get(
            "/other/upstream",
            fn() => response("ok")->header("X-Powered-By", "upstream"),
        )->name("other.upstream");
    }

    protected function setUp(): void
    {
        parent::setUp();

        $row = app(TwillSecurityHeaderRepository::class)->theOnlyOne();
        $row->forceFill([
            "published" => true,
            "csp_enabled" => true,
            "csp_block" => self::DB_POLICY,
            "csp_generate_nonce" => true,
            "unwanted_headers" => "X-Powered-By",
        ])->save();
    }

    /** Set in the test body with a dotted key: setting `middleware` whole would replace the array (shallow merge). */
    private function except(mixed $value): void
    {
        config(["twill-security-headers.middleware.except" => $value]);
    }

    private function assertHeadersApplied(string $url): void
    {
        $response = $this->get($url);

        $this->assertNotNull($response->headers->get(self::XFO));
        $this->assertNotNull($response->headers->get(self::CSP));
    }

    public function test_default_except_is_an_empty_list(): void
    {
        $this->assertSame(
            [],
            config("twill-security-headers.middleware.except"),
        );
    }

    public function test_a_route_name_pattern_excludes_the_request(): void
    {
        $this->except(["blast.*"]);

        $response = $this->get("http://twill.test/blast/one");

        $this->assertNull($response->headers->get(self::XFO));
        $this->assertNull($response->headers->get(self::CSP));
    }

    public function test_a_path_pattern_excludes_the_request(): void
    {
        $this->except(["blast/*"]);

        $response = $this->get("http://twill.test/blast/one");

        $this->assertNull($response->headers->get(self::XFO));
        $this->assertNull($response->headers->get(self::CSP));
    }

    public function test_an_exact_route_name_excludes_the_request(): void
    {
        $this->except(["plain.path"]);

        $this->assertNull(
            $this->get("http://twill.test/plain/path")->headers->get(self::XFO),
        );
    }

    public function test_an_exact_path_excludes_the_request(): void
    {
        $this->except(["plain/path"]);

        $this->assertNull(
            $this->get("http://twill.test/plain/path")->headers->get(self::XFO),
        );
    }

    public function test_a_mixed_list_excludes_by_either_kind(): void
    {
        $this->except(["nothing.*", "blast/*"]);

        $this->assertNull(
            $this->get("http://twill.test/blast/one")->headers->get(self::XFO),
        );
    }

    public function test_a_request_not_in_the_list_still_gets_the_headers(): void
    {
        $this->except(["blast.*", "blast/*"]);

        $this->assertHeadersApplied("http://twill.test/other/page");
    }

    public function test_an_empty_list_excludes_nothing(): void
    {
        $this->except([]);

        $this->assertHeadersApplied("http://twill.test/blast/one");
    }

    public function test_an_excluded_request_keeps_an_upstream_header_the_package_would_remove(): void
    {
        $this->except(["blast.*"]);

        $response = $this->get("http://twill.test/blast/upstream");

        $this->assertSame("upstream", $response->headers->get("X-Powered-By"));
    }

    public function test_a_non_excluded_request_still_loses_the_unwanted_header(): void
    {
        $this->except(["blast.*"]);

        $response = $this->get("http://twill.test/other/upstream");

        $this->assertNull($response->headers->get("X-Powered-By"));
    }

    public function test_an_excluded_request_prepares_no_nonce(): void
    {
        $this->except(["blast.*"]);
        $this->assertNull(Vite::cspNonce());

        $this->get("http://twill.test/blast/one");

        $this->assertNull(Vite::cspNonce());
    }

    public function test_a_non_excluded_request_prepares_a_nonce(): void
    {
        $this->except(["blast.*"]);
        $this->assertNull(Vite::cspNonce());

        $this->get("http://twill.test/other/page");

        $this->assertNotNull(Vite::cspNonce());
    }

    public function test_non_string_and_empty_entries_are_ignored_and_valid_ones_still_work(): void
    {
        $this->except([null, 5, true, ["blast.*"], "", "blast.*"]);

        $this->assertNull(
            $this->get("http://twill.test/blast/one")->headers->get(self::XFO),
        );
        $this->assertHeadersApplied("http://twill.test/other/page");
    }

    public function test_a_list_of_only_non_string_entries_excludes_nothing(): void
    {
        $this->except([null, 5, true, ["blast.*"], ""]);

        $this->assertHeadersApplied("http://twill.test/blast/one");
    }

    public function test_a_string_instead_of_a_list_fails_safe(): void
    {
        $this->except("blast.*");

        $this->assertHeadersApplied("http://twill.test/blast/one");
    }

    public function test_a_boolean_instead_of_a_list_fails_safe(): void
    {
        $this->except(true);

        $this->assertHeadersApplied("http://twill.test/blast/one");
    }

    public function test_a_null_list_fails_safe(): void
    {
        $this->except(null);

        $this->assertHeadersApplied("http://twill.test/blast/one");
    }
}
