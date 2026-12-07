<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use A17\TwillSecurityHeaders\Services\TwillSecurityHeaders;
use A17\TwillSecurityHeaders\Support\Facades\TwillSecurityHeaders as TwillSecurityHeadersFacade;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * D16 (commit 12b): security_headers() is the one service instance the middleware resets each request,
 * so under a long-lived process (Octane) it never keeps the first request's settings row.
 */
class HelperSharedInstanceTest extends TestCase
{
    private const TABLE = "twill_sec_head";

    private const HEADER = "X-Frame-Options";

    /**
     * Statements that read the settings table, collected by DB::listen.
     * @var list<string>
     */
    private array $settingsQueries = [];

    protected function setUp(): void
    {
        parent::setUp();

        // The settings row is created unpublished: the package sends nothing until it is published.
        $row = app(TwillSecurityHeaderRepository::class)->theOnlyOne();
        $row->forceFill(["published" => true, "csp_enabled" => true])->save();
    }

    /** @param Router $router */
    protected function defineWebRoutes($router): void
    {
        // What the page sees through the helper, inside a request that went through the package middleware.
        Route::get(
            "/helper-row",
            fn() => response(
                security_headers()->current()?->csp_enabled ? "on" : "off",
            ),
        );

        // The helper's nonce next to the one the page tags get (csp_nonce() goes through the facade).
        Route::get(
            "/helper-nonce",
            fn() => response(security_headers()->nonce() . "|" . csp_nonce()),
        );
    }

    private function listen(): void
    {
        $this->settingsQueries = [];

        DB::listen(function (QueryExecuted $query): void {
            if (
                preg_match(
                    '/\bfrom\s+["`]?' . self::TABLE . '["`]?(\s|$)/i',
                    $query->sql,
                ) === 1
            ) {
                $this->settingsQueries[] = $query->sql;
            }
        });
    }

    /** Guard: the package middleware runs on these routes, so the request really goes through the reset. */
    public function test_guard_the_package_sends_headers_on_this_route(): void
    {
        $this->assertNotNull(
            $this->get("/helper-row")->headers->get(self::HEADER),
        );
    }

    /** Guard: the route reports the stored row, so "off" below is the new row and not a broken route. */
    public function test_guard_the_helper_route_reports_the_stored_row(): void
    {
        $this->assertSame("on", $this->get("/helper-row")->getContent());
    }

    public function test_helper_returns_the_container_instance(): void
    {
        $this->assertSame(app(TwillSecurityHeaders::class), security_headers());
    }

    public function test_helper_returns_the_facade_instance(): void
    {
        $this->assertSame(
            TwillSecurityHeadersFacade::getFacadeRoot(),
            security_headers(),
        );
    }

    public function test_helper_returns_the_same_instance_on_every_call(): void
    {
        $this->assertSame(security_headers(), security_headers());
    }

    public function test_helper_sees_a_row_changed_between_requests(): void
    {
        $this->assertSame("on", $this->get("/helper-row")->getContent());

        DB::table(self::TABLE)->update(["csp_enabled" => false]);

        $response = $this->get("/helper-row");
        $response->assertOk();
        $this->assertSame("off", $response->getContent());
    }

    public function test_helper_sees_a_row_turned_back_on_between_requests(): void
    {
        DB::table(self::TABLE)->update(["csp_enabled" => false]);
        $this->assertSame("off", $this->get("/helper-row")->getContent());

        DB::table(self::TABLE)->update(["csp_enabled" => true]);

        $this->assertSame("on", $this->get("/helper-row")->getContent());
    }

    public function test_helper_nonce_is_the_nonce_the_page_uses(): void
    {
        $content = $this->get("/helper-nonce")->getContent();
        $this->assertIsString($content);
        $parts = explode("|", $content);

        $this->assertCount(2, $parts, $content);
        $this->assertSame(32, strlen($parts[0]), $content);
        $this->assertSame($parts[1], $parts[0]);
    }

    public function test_one_settings_query_per_request_when_the_page_uses_the_helper(): void
    {
        $this->listen();

        $response = $this->get("/helper-row");

        $response->assertOk();
        $this->assertCount(
            1,
            $this->settingsQueries,
            implode("\n", $this->settingsQueries),
        );
    }

    public function test_each_request_using_the_helper_makes_its_own_single_query(): void
    {
        $this->listen();

        $this->get("/helper-row")->assertOk();
        $this->get("/helper-row")->assertOk();
        $this->get("/helper-row")->assertOk();

        $this->assertCount(
            3,
            $this->settingsQueries,
            implode("\n", $this->settingsQueries),
        );
    }
}
