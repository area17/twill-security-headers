<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;

class KeepExistingHeadersTest extends TestCase
{
    /** Boot-time config: the flag is read through the env, as the config default does. */
    protected function keepExistingOn(Application $app): void
    {
        putenv("TWILL_SECURITY_HEADERS_KEEP_EXISTING=true");
        $_ENV["TWILL_SECURITY_HEADERS_KEEP_EXISTING"] = "true";
    }

    /** Env values are strings: "1" must behave as on. */
    protected function keepExistingOnAsOne(Application $app): void
    {
        putenv("TWILL_SECURITY_HEADERS_KEEP_EXISTING=1");
        $_ENV["TWILL_SECURITY_HEADERS_KEEP_EXISTING"] = "1";
    }

    /** Env values are strings: "0" must behave as off. */
    protected function keepExistingOffAsZero(Application $app): void
    {
        putenv("TWILL_SECURITY_HEADERS_KEEP_EXISTING=0");
        $_ENV["TWILL_SECURITY_HEADERS_KEEP_EXISTING"] = "0";
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The settings row is created unpublished: the package sends nothing until it is published.
        $row = app(TwillSecurityHeaderRepository::class)->theOnlyOne();
        $row->forceFill(["published" => true])->save();
    }

    protected function tearDown(): void
    {
        putenv("TWILL_SECURITY_HEADERS_KEEP_EXISTING");
        unset($_ENV["TWILL_SECURITY_HEADERS_KEEP_EXISTING"]);

        parent::tearDown();
    }

    /** @param Router $router */
    protected function defineWebRoutes($router): void
    {
        Route::get("/keep-existing", function () {
            return response("ok")
                ->header("Content-Security-Policy", "route-csp-block")
                ->header("Content-Security-Policy-Report-Only", "route-csp-ro")
                ->header("X-Frame-Options", "route-xfo")
                ->header("Referrer-Policy", "route-referrer");
        });

        Route::get(
            "/keep-existing-empty",
            fn() => response("ok")
                ->header("Content-Security-Policy", "")
                ->header("Content-Security-Policy-Report-Only", "")
                ->header("X-Frame-Options", "")
                ->header("Referrer-Policy", ""),
        );

        Route::get("/keep-existing-none", fn() => response("ok"));

        Route::get(
            "/keep-existing-block-only",
            fn() => response("ok")->header(
                "Content-Security-Policy",
                "route-csp-block",
            ),
        );
    }

    /** @return array<string, array{string}> */
    public static function headerNames(): array
    {
        return [
            "csp block (CSP path)" => ["Content-Security-Policy"],
            "csp report-only (CSP path)" => [
                "Content-Security-Policy-Report-Only",
            ],
            "x-frame-options (Header path)" => ["X-Frame-Options"],
            "referrer-policy (Header path)" => ["Referrer-Policy"],
        ];
    }

    public function test_the_package_sets_all_four_headers_when_the_route_sets_none(): void
    {
        $response = $this->get("/keep-existing-none");

        foreach (self::headerNames() as [$name]) {
            $this->assertNotNull($response->headers->get($name), $name);
            $this->assertStringStartsNotWith(
                "route-",
                (string) $response->headers->get($name),
            );
        }
    }

    #[DataProvider("headerNames")]
    public function test_default_the_package_header_replaces_the_existing_one(
        string $name,
    ): void {
        $value = (string) $this->get("/keep-existing")->headers->get($name);

        $this->assertNotSame("", $value);
        $this->assertStringStartsNotWith("route-", $value);
    }

    #[DefineEnvironment("keepExistingOn")]
    #[DataProvider("headerNames")]
    public function test_flag_on_the_existing_header_is_kept(
        string $name,
    ): void {
        $value = $this->get("/keep-existing")->headers->get($name);

        $this->assertStringStartsWith("route-", (string) $value);
    }

    #[DefineEnvironment("keepExistingOn")]
    public function test_flag_on_still_sets_the_package_header_when_none_exists(): void
    {
        $response = $this->get("/keep-existing-none");

        foreach (self::headerNames() as [$name]) {
            $this->assertNotNull($response->headers->get($name), $name);
        }
    }

    #[DefineEnvironment("keepExistingOn")]
    public function test_flag_on_checks_csp_block_and_report_only_separately(): void
    {
        $response = $this->get("/keep-existing-block-only");

        $this->assertSame(
            "route-csp-block",
            $response->headers->get("Content-Security-Policy"),
        );
        $this->assertNotNull(
            $response->headers->get("Content-Security-Policy-Report-Only"),
        );
    }

    #[DefineEnvironment("keepExistingOnAsOne")]
    #[DataProvider("headerNames")]
    public function test_flag_env_string_1_returns_200_and_keeps_existing(
        string $name,
    ): void {
        $response = $this->get("/keep-existing");

        $response->assertOk();
        $this->assertStringStartsWith(
            "route-",
            (string) $response->headers->get($name),
        );
    }

    #[DefineEnvironment("keepExistingOffAsZero")]
    #[DataProvider("headerNames")]
    public function test_flag_env_string_0_behaves_as_off(string $name): void {
        $response = $this->get("/keep-existing");

        $response->assertOk();
        $this->assertStringStartsNotWith(
            "route-",
            (string) $response->headers->get($name),
        );
    }

    #[DefineEnvironment("keepExistingOn")]
    #[DataProvider("headerNames")]
    public function test_flag_on_an_empty_existing_header_does_not_count_as_set(
        string $name,
    ): void {
        $value = (string) $this->get("/keep-existing-empty")->headers->get(
            $name,
        );

        $this->assertNotSame("", $value);
    }
}
