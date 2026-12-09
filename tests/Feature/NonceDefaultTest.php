<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * D19: a fresh `generate()` row starts with `csp_generate_nonce` off and `published` off. Rows that already exist
 * are never rewritten. Non-goal: a row inserted outside `generate()` (an app seeder, a raw insert) still gets the
 * column default (true); that is accepted and not tested here.
 */
class NonceDefaultTest extends TestCase
{
    private const TABLE = "twill_sec_head";

    private const CSP = "Content-Security-Policy";

    private const DB_POLICY = "default-src 'self'; script-src 'self'; style-src 'self'";

    /** Off as stored by any driver: SQLite and MySQL return 0 or "0", a cast model returns false. */
    private const OFF = [0, "0", false];

    /** On as stored by any driver. */
    private const ON = [1, "1", true];

    /** @param Router $router */
    protected function defineWebRoutes($router): void
    {
        Route::get("/page", fn() => response("ok"))->name("nonce.page");
    }

    private function rawColumn(mixed $id, string $column): mixed
    {
        return DB::table(self::TABLE)
            ->where("id", $id)
            ->value($column);
    }

    private function freshRowId(): mixed
    {
        $this->assertSame(0, DB::table(self::TABLE)->count());

        return app(TwillSecurityHeaderRepository::class)
            ->theOnlyOne()
            ->getKey();
    }

    /**
     * Generates the row, then publishes it with a nonce-able script-src. `csp_generate_nonce` is set only when
     * given, so a null leaves whatever `generate()` stored.
     */
    private function publishedFreshRow(?bool $nonce): void
    {
        $this->assertSame(0, DB::table(self::TABLE)->count());

        $attributes = [
            "published" => true,
            "csp_enabled" => true,
            "csp_block" => self::DB_POLICY,
        ];

        if ($nonce !== null) {
            $attributes["csp_generate_nonce"] = $nonce;
        }

        app(TwillSecurityHeaderRepository::class)
            ->theOnlyOne()
            ->forceFill($attributes)
            ->save();
    }

    private function cspHeader(): string
    {
        $header = $this->get("http://twill.test/page")->headers->get(self::CSP);

        $this->assertIsString(
            $header,
            "The published row must send a CSP header.",
        );

        return $header;
    }

    public function test_fresh_row_has_csp_generate_nonce_off(): void
    {
        $id = $this->freshRowId();

        $this->assertContains(
            $this->rawColumn($id, "csp_generate_nonce"),
            self::OFF,
        );
    }

    public function test_fresh_row_is_not_published(): void
    {
        $id = $this->freshRowId();

        $this->assertContains($this->rawColumn($id, "published"), self::OFF);
    }

    public function test_existing_row_is_never_overwritten(): void
    {
        DB::table(self::TABLE)->insert([
            "published" => true,
            "csp_generate_nonce" => true,
            "created_at" => now(),
            "updated_at" => now(),
        ]);

        $repository = app(TwillSecurityHeaderRepository::class);
        $first = $repository->theOnlyOne();
        $second = $repository->theOnlyOne();

        $this->assertSame(1, DB::table(self::TABLE)->count());
        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertContains(
            $this->rawColumn($first->getKey(), "csp_generate_nonce"),
            self::ON,
        );
        $this->assertContains(
            $this->rawColumn($first->getKey(), "published"),
            self::ON,
        );
    }

    public function test_fresh_published_row_sends_csp_without_nonce(): void
    {
        $this->publishedFreshRow(null);

        $header = $this->cspHeader();

        $this->assertStringNotContainsString("'nonce-", $header);
        $this->assertSame(self::DB_POLICY, $header);
    }

    public function test_nonce_still_added_when_admin_turns_it_on(): void
    {
        $this->publishedFreshRow(true);

        $this->assertStringContainsString("'nonce-", $this->cspHeader());
    }
}
