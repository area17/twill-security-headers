<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;

/**
 * F7a: on admin routes, with `enabled_inside_twill` on and the row published,
 * `csp_inside_twill` off sends `middleware.admin_csp` (no nonce, independent of
 * the row's `csp_enabled`); on sends the database policy, as today.
 */
class AdminCspTest extends TestCase
{
    private const HEADER = "Content-Security-Policy";

    private const REPORT_ONLY = "Content-Security-Policy-Report-Only";

    private const DEFAULT_ADMIN_CSP = "frame-ancestors 'self'; object-src 'none'; base-uri 'self'";

    private const DB_POLICY = "default-src 'self'; script-src 'self'; style-src 'self'";

    /** @param Router $router */
    protected function defineWebRoutes($router): void
    {
        Route::get("/twill/admin-csp", fn() => response("ok"))->name(
            "twill.admin-csp",
        );
        Route::get(
            "/twill/admin-csp-own",
            fn() => response("ok")->header(
                "Content-Security-Policy",
                "default-src 'none'",
            ),
        )->name("twill.admin-csp-own");
        Route::get("/front-csp", fn() => response("ok"))->name("front.csp");
    }

    /** Settings row published, with a database policy that has a nonce-able script-src. */
    private function row(bool $published = true, bool $cspEnabled = true): void
    {
        $row = app(TwillSecurityHeaderRepository::class)->theOnlyOne();
        $row->forceFill([
            "published" => $published,
            "csp_enabled" => $cspEnabled,
            "csp_block" => self::DB_POLICY,
            "csp_report_only" => self::DB_POLICY,
            "csp_generate_nonce" => true,
        ])->save();
    }

    /** Set in the test body with dotted keys: setting `middleware` whole would replace the array (shallow merge). */
    private function inside(bool $headers, bool $csp): void
    {
        config([
            "twill-security-headers.middleware.enabled_inside_twill" => $headers,
            "twill-security-headers.middleware.csp_inside_twill" => $csp,
        ]);
    }

    public function test_default_admin_csp_is_the_frame_ancestors_policy(): void
    {
        $this->assertSame(
            self::DEFAULT_ADMIN_CSP,
            config("twill-security-headers.middleware.admin_csp"),
        );
    }

    public function test_admin_sends_the_admin_csp_when_csp_inside_twill_is_off(): void
    {
        $this->row();
        $this->inside(true, false);

        $response = $this->get("http://twill.test/twill/admin-csp");

        $this->assertSame(
            self::DEFAULT_ADMIN_CSP,
            $response->headers->get(self::HEADER),
        );
    }

    public function test_admin_csp_has_no_nonce(): void
    {
        $this->row();
        $this->inside(true, false);
        config([
            "twill-security-headers.middleware.admin_csp" =>
                "script-src 'self'; frame-ancestors 'self'",
        ]);

        $header = $this->get("http://twill.test/twill/admin-csp")->headers->get(
            self::HEADER,
        );

        $this->assertSame("script-src 'self'; frame-ancestors 'self'", $header);
        $this->assertStringNotContainsString("nonce-", (string) $header);
    }

    public function test_admin_csp_does_not_depend_on_the_rows_csp_enabled(): void
    {
        $this->row(true, false);
        $this->inside(true, false);

        $response = $this->get("http://twill.test/twill/admin-csp");

        $this->assertSame(
            self::DEFAULT_ADMIN_CSP,
            $response->headers->get(self::HEADER),
        );
    }

    public function test_admin_csp_replaces_the_database_policy_not_adds_to_it(): void
    {
        $this->row();
        $this->inside(true, false);

        $response = $this->get("http://twill.test/twill/admin-csp");

        $this->assertNull($response->headers->get(self::REPORT_ONLY));
        $this->assertStringNotContainsString(
            "default-src",
            (string) $response->headers->get(self::HEADER),
        );
    }

    public function test_a_custom_admin_csp_is_sent(): void
    {
        $this->row();
        $this->inside(true, false);
        config([
            "twill-security-headers.middleware.admin_csp" =>
                "object-src 'none'",
        ]);

        $this->assertSame(
            "object-src 'none'",
            $this->get("http://twill.test/twill/admin-csp")->headers->get(
                self::HEADER,
            ),
        );
    }

    public function test_csp_inside_twill_on_sends_the_database_policy(): void
    {
        $this->row();
        $this->inside(true, true);

        $response = $this->get("http://twill.test/twill/admin-csp");
        $header = (string) $response->headers->get(self::HEADER);

        $this->assertStringContainsString("default-src 'self'", $header);
        $this->assertStringContainsString("'nonce-", $header);
        $this->assertNotSame(self::DEFAULT_ADMIN_CSP, $header);
        $this->assertNotNull($response->headers->get(self::REPORT_ONLY));
    }

    public function test_csp_inside_twill_on_with_csp_disabled_on_the_row_sends_no_database_policy(): void
    {
        $this->row(true, false);
        $this->inside(true, true);

        $response = $this->get("http://twill.test/twill/admin-csp");

        $this->assertNull($response->headers->get(self::HEADER));
        $this->assertNull($response->headers->get(self::REPORT_ONLY));
    }

    public function test_admin_csp_keeps_a_policy_the_route_already_set_when_keep_existing_is_on(): void
    {
        $this->row();
        $this->inside(true, false);
        config(["twill-security-headers.middleware.keep_existing" => true]);

        $response = $this->get("http://twill.test/twill/admin-csp-own");

        $this->assertSame(
            "default-src 'none'",
            $response->headers->get(self::HEADER),
        );
    }

    public function test_admin_csp_replaces_a_policy_the_route_already_set_when_keep_existing_is_off(): void
    {
        $this->row();
        $this->inside(true, false);
        config(["twill-security-headers.middleware.keep_existing" => false]);

        $response = $this->get("http://twill.test/twill/admin-csp-own");

        $this->assertSame(
            self::DEFAULT_ADMIN_CSP,
            $response->headers->get(self::HEADER),
        );
    }

    public function test_front_routes_keep_the_front_csp(): void
    {
        $this->row();
        $this->inside(true, false);

        $header = (string) $this->get(
            "http://twill.test/front-csp",
        )->headers->get(self::HEADER);

        $this->assertStringContainsString("default-src 'self'", $header);
        $this->assertStringContainsString("'nonce-", $header);
        $this->assertStringNotContainsString("frame-ancestors", $header);
    }

    public function test_enabled_inside_twill_off_sends_no_package_headers_on_admin(): void
    {
        $this->row();
        $this->inside(false, false);

        $response = $this->get("http://twill.test/twill/admin-csp");

        $this->assertNull($response->headers->get(self::HEADER));
        $this->assertNull($response->headers->get(self::REPORT_ONLY));
        $this->assertNull($response->headers->get("X-Frame-Options"));
    }

    public function test_enabled_inside_twill_off_sends_no_admin_csp_even_with_csp_inside_twill_on(): void
    {
        $this->row();
        $this->inside(false, true);

        $response = $this->get("http://twill.test/twill/admin-csp");

        $this->assertNull($response->headers->get(self::HEADER));
    }

    public function test_an_empty_admin_csp_sends_no_csp_on_admin(): void
    {
        $this->row();
        $this->inside(true, false);
        config(["twill-security-headers.middleware.admin_csp" => ""]);

        $response = $this->get("http://twill.test/twill/admin-csp");

        $this->assertNull($response->headers->get(self::HEADER));
        $this->assertNotNull($response->headers->get("X-Frame-Options"));
    }

    public function test_a_null_admin_csp_sends_no_csp_on_admin(): void
    {
        $this->row();
        $this->inside(true, false);
        config(["twill-security-headers.middleware.admin_csp" => null]);

        $response = $this->get("http://twill.test/twill/admin-csp");

        $this->assertNull($response->headers->get(self::HEADER));
        $this->assertNotNull($response->headers->get("X-Frame-Options"));
    }

    public function test_an_unpublished_row_sends_nothing_on_admin(): void
    {
        $this->row(false);
        $this->inside(true, false);

        $response = $this->get("http://twill.test/twill/admin-csp");

        $this->assertNull($response->headers->get(self::HEADER));
        $this->assertNull($response->headers->get("X-Frame-Options"));
    }
}
