<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * F9: migration 2026_10_24_000001 must not switch COOP on for rows that already exist (the column default is
 * false); a fresh `generate()` row turns it on. The migration is edited in place: no new migration file.
 */
class CoopMigrationTest extends TestCase
{
    private const TABLE = "twill_sec_head";

    private const COLUMN = "cross_origin_opener_policy_enabled";

    private const COOP_MIGRATION = "2026_10_24_000001_add_cross_origin_and_cross_domain_headers.php";

    private const LAST_MIGRATION = "2026_10_24_000002_drop_expect_ct_and_xss_protection.php";

    /** Rolls the last two package migrations back (000002 then 000001): the schema as it was before COOP existed. */
    private function rollBackToBeforeCoop(): void
    {
        Artisan::call("migrate:rollback", ["--step" => 2]);

        $this->assertFalse(Schema::hasColumn(self::TABLE, self::COLUMN));
    }

    private function migrateUp(): void
    {
        Artisan::call("migrate");

        $this->assertTrue(Schema::hasColumn(self::TABLE, self::COLUMN));
    }

    private function flag(\stdClass $row, string $column): int
    {
        $value = $row->{$column} ?? null;

        return is_numeric($value) ? (int) $value : -1;
    }

    private function flagOf(mixed $id): int
    {
        $value = DB::table(self::TABLE)
            ->where("id", $id)
            ->value(self::COLUMN);

        return is_numeric($value) ? (int) $value : -1;
    }

    private function migrationsPath(): string
    {
        return dirname(__DIR__, 2) . "/src/database/migrations";
    }

    public function test_existing_row_ends_with_coop_off_after_migrate(): void
    {
        $this->rollBackToBeforeCoop();

        DB::table(self::TABLE)->insert([
            "published" => true,
            "created_at" => now(),
            "updated_at" => now(),
        ]);

        $this->migrateUp();

        $row = DB::table(self::TABLE)->first();

        $this->assertNotNull($row);
        $this->assertSame(0, $this->flag($row, self::COLUMN));
    }

    public function test_migration_up_leaves_other_columns_of_an_existing_row_untouched(): void
    {
        $this->rollBackToBeforeCoop();

        DB::table(self::TABLE)->insert([
            "published" => true,
            "hsts" => "max-age=123",
            "csp_block" => "default-src 'self'",
            "referrer_policy" => "no-referrer",
            "created_at" => now(),
            "updated_at" => now(),
        ]);

        $this->migrateUp();

        $row = DB::table(self::TABLE)->first();

        $this->assertNotNull($row);
        $this->assertSame(1, DB::table(self::TABLE)->count());
        $this->assertSame(1, $this->flag($row, "published"));
        $this->assertSame("max-age=123", $row->hsts);
        $this->assertSame("default-src 'self'", $row->csp_block);
        $this->assertSame("no-referrer", $row->referrer_policy);

        // The other new columns keep their own defaults: only COOP changes.
        $this->assertSame("same-origin", $row->cross_origin_opener_policy);
        $this->assertSame(
            0,
            $this->flag($row, "cross_origin_resource_policy_enabled"),
        );
        $this->assertSame(
            0,
            $this->flag($row, "cross_origin_embedder_policy_enabled"),
        );
        $this->assertSame(
            1,
            $this->flag($row, "x_permitted_cross_domain_policies_enabled"),
        );
    }

    public function test_fresh_generated_row_has_coop_on(): void
    {
        $this->assertSame(0, DB::table(self::TABLE)->count());

        $row = app(TwillSecurityHeaderRepository::class)->theOnlyOne();

        $this->assertTrue($row->cross_origin_opener_policy_enabled);
        $this->assertSame(1, $this->flagOf($row->getKey()));
    }

    public function test_no_new_migration_file_was_added(): void
    {
        $names = array_map(
            fn(\SplFileInfo $file): string => $file->getFilename(),
            File::files($this->migrationsPath()),
        );
        sort($names);

        $this->assertContains(self::COOP_MIGRATION, $names);
        $this->assertSame(self::LAST_MIGRATION, end($names));

        $mentioning = array_filter(
            $names,
            fn(string $name): bool => str_contains(
                File::get($this->migrationsPath() . "/" . $name),
                self::COLUMN,
            ),
        );

        $this->assertSame([self::COOP_MIGRATION], array_values($mentioning));
    }
}
