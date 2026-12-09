<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Database\QueryException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * F11: the settings row is read once per request, never kept across requests, and a failed
 * read (table missing) is reported once and fails open: the page is served with no package headers.
 */
class SettingsLoadTest extends TestCase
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
        $row->forceFill(["published" => true])->save();
    }

    /** @param Router $router */
    protected function defineWebRoutes($router): void
    {
        Route::get("/settings-load", fn() => response("ok"));

        // Sends a header from the configured unwanted list, to observe whether removal runs.
        Route::get(
            "/settings-load-unwanted",
            fn() => response("ok")->header(self::unwantedHeader(), "leaked"),
        );
    }

    private static function unwantedHeader(): string
    {
        $list = array_values(
            array_filter(
                Config::array("twill-security-headers.unwanted-headers", []),
                "is_string",
            ),
        );

        return $list[0] ?? "X-Powered-By";
    }

    /** Guard: the route really exercises removal when the settings load. */
    public function test_guard_the_unwanted_header_is_removed_when_settings_load(): void
    {
        $this->assertNull(
            $this->get("/settings-load-unwanted")->headers->get(
                self::unwantedHeader(),
            ),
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

    /** Guard: the package is live on this route, so a count of 1 or a missing header below is not a dead middleware. */
    public function test_guard_the_package_sends_headers_on_this_route(): void
    {
        $this->assertNotNull(
            $this->get("/settings-load")->headers->get(self::HEADER),
        );
    }

    public function test_one_settings_query_per_request(): void
    {
        $this->listen();

        $response = $this->get("/settings-load");

        $response->assertOk();
        $this->assertNotNull($response->headers->get(self::HEADER));
        $this->assertCount(
            1,
            $this->settingsQueries,
            implode("\n", $this->settingsQueries),
        );
    }

    public function test_each_request_in_one_process_makes_its_own_single_query(): void
    {
        $this->listen();

        $this->get("/settings-load")->assertOk();
        $this->get("/settings-load")->assertOk();
        $this->get("/settings-load")->assertOk();

        $this->assertCount(
            3,
            $this->settingsQueries,
            implode("\n", $this->settingsQueries),
        );
    }

    /** Guard against a naive cache: would pass without the code, fails if the row outlives its request. */
    public function test_a_header_turned_off_between_requests_is_gone_on_the_next_request(): void
    {
        $this->assertNotNull(
            $this->get("/settings-load")->headers->get(self::HEADER),
        );

        DB::table(self::TABLE)->update(["x_frame_policy_enabled" => false]);

        $response = $this->get("/settings-load");
        $response->assertOk();
        $this->assertNull($response->headers->get(self::HEADER));
    }

    /** Guard against a naive cache: the other direction, a row loaded while off must not stay off. */
    public function test_a_header_turned_on_between_requests_is_sent_on_the_next_request(): void
    {
        DB::table(self::TABLE)->update(["x_frame_policy_enabled" => false]);
        $this->assertNull(
            $this->get("/settings-load")->headers->get(self::HEADER),
        );

        DB::table(self::TABLE)->update(["x_frame_policy_enabled" => true]);

        $this->assertNotNull(
            $this->get("/settings-load")->headers->get(self::HEADER),
        );
    }

    /** Guard against a naive cache: unpublishing between requests stops every header on the next one. */
    public function test_unpublishing_between_requests_stops_the_headers(): void
    {
        $this->assertNotNull(
            $this->get("/settings-load")->headers->get(self::HEADER),
        );

        DB::table(self::TABLE)->update(["published" => false]);

        $this->assertNull(
            $this->get("/settings-load")->headers->get(self::HEADER),
        );
    }

    public function test_a_missing_table_serves_the_page_with_no_package_headers(): void
    {
        Exceptions::fake();
        Schema::drop(self::TABLE);

        $response = $this->get("/settings-load");

        $response->assertOk();
        $this->assertSame("ok", $response->getContent());
        $this->assertNull($response->headers->get(self::HEADER));
        $this->assertNull($response->headers->get("X-Content-Type-Options"));
        $this->assertNull($response->headers->get("Referrer-Policy"));
        $this->assertNull($response->headers->get("Content-Security-Policy"));
    }

    public function test_a_missing_table_leaves_unwanted_headers_untouched(): void
    {
        Exceptions::fake();
        Schema::drop(self::TABLE);

        $response = $this->get("/settings-load-unwanted");

        $response->assertOk();
        $this->assertSame(
            "leaked",
            $response->headers->get(self::unwantedHeader()),
        );
    }

    public function test_a_missing_table_is_reported_once_per_request_not_once_per_header(): void
    {
        Exceptions::fake();
        Schema::drop(self::TABLE);

        $this->get("/settings-load")->assertOk();

        Exceptions::assertReported(QueryException::class);
        Exceptions::assertReportedCount(1);
    }

    public function test_a_missing_table_is_reported_once_for_each_request(): void
    {
        Exceptions::fake();
        Schema::drop(self::TABLE);

        $this->get("/settings-load")->assertOk();
        $this->get("/settings-load")->assertOk();

        Exceptions::assertReportedCount(2);
    }
}
