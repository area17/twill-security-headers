<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\Attributes\DefineEnvironment;

/**
 * F6: HSTS only when the request is secure and the app environment is in
 * `twill-security-headers.headers.hsts.environments` (default ["production"]).
 */
class HstsTest extends TestCase
{
    private const HEADER = "Strict-Transport-Security";

    /** Boot-time env, as KeepExistingHeadersTest: setting `middleware` in config would replace the whole array (shallow merge). */
    protected function keepExistingOn(Application $app): void
    {
        putenv("TWILL_SECURITY_HEADERS_KEEP_EXISTING=true");
        $_ENV["TWILL_SECURITY_HEADERS_KEEP_EXISTING"] = "true";
    }

    protected function tearDown(): void
    {
        putenv("TWILL_SECURITY_HEADERS_KEEP_EXISTING");
        unset($_ENV["TWILL_SECURITY_HEADERS_KEEP_EXISTING"]);

        parent::tearDown();
    }

    /** Set after boot: migrate refuses to run in production, so the environment cannot be set in defineEnvironment. */
    private function environment(string $name): void
    {
        $this->app?->detectEnvironment(fn(): string => $name);
    }

    /**
     * Set in the test body, not defineEnvironment: the provider merges config shallowly, so a partial
     * `headers` array set at boot would drop the whole HSTS definition and make the test vacuous.
     * @param list<string> $environments
     */
    private function hstsEnvironments(array $environments): void
    {
        config([
            "twill-security-headers.headers.hsts.environments" => $environments,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The settings row is created unpublished: the package sends nothing until it is published.
        $row = app(TwillSecurityHeaderRepository::class)->theOnlyOne();
        $row->forceFill(["published" => true])->save();
    }

    /** @param Router $router */
    protected function defineWebRoutes($router): void
    {
        Route::get("/hsts", fn() => response("ok"));

        Route::get(
            "/hsts-route-set",
            fn() => response("ok")->header(self::HEADER, "max-age=60"),
        );
    }

    public function test_default_config_lists_production_only(): void
    {
        $this->assertSame(
            ["production"],
            config("twill-security-headers.headers.hsts.environments"),
        );
    }

    /** Guard: the package is live (another header is sent), so a missing HSTS below is not a dead middleware. */
    public function test_guard_the_package_sends_headers_on_this_route(): void
    {
        $this->environment("production");
        $this->assertNotNull(
            $this->get("/hsts")->headers->get("X-Frame-Options"),
        );
    }

    public function test_http_production_sends_no_hsts(): void
    {
        $this->environment("production");
        $response = $this->get("http://twill.test/hsts");

        $response->assertOk();
        $this->assertNull($response->headers->get(self::HEADER));
    }

    public function test_http_local_sends_no_hsts(): void
    {
        $this->environment("local");
        $this->assertNull(
            $this->get("http://twill.test/hsts")->headers->get(self::HEADER),
        );
    }

    public function test_https_local_sends_no_hsts(): void
    {
        $this->environment("local");
        $response = $this->get("https://twill.test/hsts");

        $response->assertOk();
        $this->assertNull($response->headers->get(self::HEADER));
    }

    public function test_https_staging_sends_no_hsts_by_default(): void
    {
        $this->environment("staging");
        $this->assertNull(
            $this->get("https://twill.test/hsts")->headers->get(self::HEADER),
        );
    }

    public function test_https_production_sends_hsts(): void
    {
        $this->environment("production");
        $response = $this->get("https://twill.test/hsts");

        $response->assertOk();
        $this->assertSame(
            "max-age=31536000; includeSubDomains",
            $response->headers->get(self::HEADER),
        );
    }

    public function test_an_app_can_add_staging_to_the_environments(): void
    {
        $this->hstsEnvironments(["production", "staging"]);
        $this->environment("staging");
        $response = $this->get("https://twill.test/hsts");
        $this->assertNotNull($response->headers->get("X-Frame-Options"));
        $this->assertNotNull($response->headers->get(self::HEADER));
    }

    public function test_an_added_environment_still_needs_https(): void
    {
        $this->hstsEnvironments(["production", "staging"]);
        $this->environment("staging");
        $response = $this->get("http://twill.test/hsts");
        $this->assertNotNull($response->headers->get("X-Frame-Options"));
        $this->assertNull($response->headers->get(self::HEADER));
    }

    public function test_an_empty_environment_list_sends_no_hsts_even_on_https_production(): void
    {
        $this->hstsEnvironments([]);
        $this->environment("production");
        $response = $this->get("https://twill.test/hsts");
        $this->assertNotNull($response->headers->get("X-Frame-Options"));
        $this->assertNull($response->headers->get(self::HEADER));
    }

    /** An app that published the config before `environments` existed: the shallow merge leaves the entry without the key. */
    private function hstsWithoutEnvironments(): void
    {
        $hsts = config("twill-security-headers.headers.hsts");
        $this->assertIsArray($hsts);
        unset($hsts["environments"]);
        config(["twill-security-headers.headers.hsts" => $hsts]);
        $after = config("twill-security-headers.headers.hsts");
        $this->assertIsArray($after);
        $this->assertArrayNotHasKey("environments", $after);
    }

    public function test_a_missing_environments_key_falls_back_to_production_on_https(): void
    {
        $this->hstsWithoutEnvironments();
        $this->environment("production");
        $response = $this->get("https://twill.test/hsts");
        $this->assertNotNull($response->headers->get("X-Frame-Options"));
        $this->assertSame(
            "max-age=31536000; includeSubDomains",
            $response->headers->get(self::HEADER),
        );
    }

    public function test_a_missing_environments_key_sends_no_hsts_over_http(): void
    {
        $this->hstsWithoutEnvironments();
        $this->environment("production");
        $response = $this->get("http://twill.test/hsts");
        $this->assertNotNull($response->headers->get("X-Frame-Options"));
        $this->assertNull($response->headers->get(self::HEADER));
    }

    public function test_a_missing_environments_key_sends_no_hsts_on_https_local(): void
    {
        $this->hstsWithoutEnvironments();
        $this->environment("local");
        $response = $this->get("https://twill.test/hsts");
        $this->assertNotNull($response->headers->get("X-Frame-Options"));
        $this->assertNull($response->headers->get(self::HEADER));
    }

    public function test_a_non_array_environments_value_sends_no_hsts(): void
    {
        config([
            "twill-security-headers.headers.hsts.environments" => "production",
        ]);
        $this->environment("production");
        $response = $this->get("https://twill.test/hsts");
        $this->assertNotNull($response->headers->get("X-Frame-Options"));
        $this->assertNull($response->headers->get(self::HEADER));
    }

    /** Guard: a header the route set itself is not removed when the package is not allowed to send HSTS. */
    public function test_a_route_set_hsts_is_left_alone_when_the_package_skips_it(): void
    {
        $this->environment("local");
        $this->assertSame(
            "max-age=60",
            $this->get("https://twill.test/hsts-route-set")->headers->get(
                self::HEADER,
            ),
        );
    }

    public function test_https_production_replaces_a_route_set_hsts_by_default(): void
    {
        $this->environment("production");
        $this->assertSame(
            "max-age=31536000; includeSubDomains",
            $this->get("https://twill.test/hsts-route-set")->headers->get(
                self::HEADER,
            ),
        );
    }

    #[DefineEnvironment("keepExistingOn")]
    public function test_keep_existing_on_keeps_a_route_set_hsts_on_https_production(): void
    {
        $this->environment("production");
        $response = $this->get("https://twill.test/hsts-route-set");
        $this->assertNotNull($response->headers->get("X-Frame-Options"));
        $this->assertSame("max-age=60", $response->headers->get(self::HEADER));
    }
}
