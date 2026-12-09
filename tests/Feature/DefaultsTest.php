<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Support\Facades\DB;

/**
 * F8: a fresh `generate()` row gets the safer Referrer-Policy and CSP defaults. Rows that already exist are never
 * rewritten (no migration, no data change).
 */
class DefaultsTest extends TestCase
{
    private const TABLE = "twill_sec_head";

    private function columnOf(mixed $id, string $column): string
    {
        $value = DB::table(self::TABLE)
            ->where("id", $id)
            ->value($column);

        return is_string($value) ? $value : "";
    }

    private function freshRowId(): mixed
    {
        $this->assertSame(0, DB::table(self::TABLE)->count());

        return app(TwillSecurityHeaderRepository::class)
            ->theOnlyOne()
            ->getKey();
    }

    public function test_fresh_row_has_strict_origin_when_cross_origin_referrer_policy(): void
    {
        $id = $this->freshRowId();

        $this->assertSame(
            "strict-origin-when-cross-origin",
            $this->columnOf($id, "referrer_policy"),
        );
    }

    public function test_fresh_row_csp_blocks_plugins(): void
    {
        $csp = $this->columnOf($this->freshRowId(), "csp_block");

        $this->assertStringContainsString("object-src 'none'", $csp);
    }

    public function test_fresh_row_csp_restricts_base_uri(): void
    {
        $csp = $this->columnOf($this->freshRowId(), "csp_block");

        $this->assertStringContainsString("base-uri 'self'", $csp);
    }

    public function test_fresh_row_csp_restricts_frame_ancestors(): void
    {
        $csp = $this->columnOf($this->freshRowId(), "csp_block");

        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
    }

    public function test_existing_row_is_not_rewritten(): void
    {
        DB::table(self::TABLE)->insert([
            "published" => true,
            "referrer_policy" => "no-referrer-when-downgrade",
            "csp_block" => "default-src 'self'",
            "created_at" => now(),
            "updated_at" => now(),
        ]);

        $row = app(TwillSecurityHeaderRepository::class)->theOnlyOne();

        $this->assertSame(1, DB::table(self::TABLE)->count());
        $this->assertSame(
            "no-referrer-when-downgrade",
            $this->columnOf($row->getKey(), "referrer_policy"),
        );
        $this->assertSame(
            "default-src 'self'",
            $this->columnOf($row->getKey(), "csp_block"),
        );
    }
}
