<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Models\SriAsset;
use A17\TwillSecurityHeaders\Services\Sri\AssetMirror;
use A17\TwillSecurityHeaders\Services\Sri\DnsResolver;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Orchestra\Testbench\Attributes\DefineEnvironment;

class SriAssetMassAssignmentTest extends TestCase
{
    private const UPSTREAM = "https://cdn.example.test/a.js";

    /** Boot-time config: routes and the gate exist before any test body runs. */
    protected function sriEnabled(Application $app): void
    {
        $app->make("config")->set("twill-security-headers.sri.enabled", true);
        $app->make("config")->set("twill-security-headers.sri.allowed_hosts", [
            "cdn.example.test",
        ]);
    }

    private function baselineAsset(): SriAsset
    {
        $asset = new SriAsset();
        $asset
            ->forceFill([
                "alias" => "mass-assign",
                "kind" => SriAsset::KIND_SCRIPT,
                "upstream_url" => self::UPSTREAM,
                "published" => true,
                "current_hash" => "sha384-original",
                "current_path" => "sri/mass-assign/original.js",
                "current_bytes" => 10,
                "current_content_type" => "application/javascript",
                "status" => SriAsset::STATUS_PENDING_REVIEW,
                "pending_hash" => "sha384-pending",
                "pending_path" => "sri/mass-assign/pending.js",
                "last_error" => "original error",
                "consecutive_failures" => 2,
                "scanner_profile" => SriAsset::PROFILE_STRICT,
            ])
            ->save();

        return $asset->refresh();
    }

    #[DefineEnvironment("sriEnabled")]
    public function test_put_cannot_overwrite_mirror_owned_columns(): void
    {
        $this->actingAsTwillUser(true);
        $asset = $this->baselineAsset();
        $before = $asset->getAttributes();

        $this->putJson(
            route("twill.SecurityHeaders.sri.update", ["sri" => $asset->id]),
            [
                "kind" => SriAsset::KIND_SCRIPT,
                "upstream_url" => self::UPSTREAM,
                "current_path" => "sri/evil/evil.js",
                "current_hash" => "sha384-evil",
                "current_bytes" => 999,
                "current_content_type" => "text/evil",
                "status" => SriAsset::STATUS_ACTIVE,
                "pending_hash" => null,
                "pending_path" => "sri/evil/pending.js",
                "last_error" => null,
                "consecutive_failures" => 0,
                "scanner_profile" => SriAsset::PROFILE_NOTIFY_ONLY,
            ],
        )->assertSuccessful();

        $after = $asset->refresh()->getAttributes();

        foreach (
            [
                "current_path",
                "current_hash",
                "current_bytes",
                "current_content_type",
                "status",
                "pending_hash",
                "pending_path",
                "last_error",
                "consecutive_failures",
                "scanner_profile",
            ]
            as $column
        ) {
            $this->assertSame(
                $before[$column],
                $after[$column],
                "{$column} was changed by the PUT",
            );
        }
    }

    #[DefineEnvironment("sriEnabled")]
    public function test_put_still_updates_form_fields(): void
    {
        $this->actingAsTwillUser(true);
        $asset = $this->baselineAsset();

        $this->putJson(
            route("twill.SecurityHeaders.sri.update", ["sri" => $asset->id]),
            [
                "kind" => SriAsset::KIND_STYLE,
                "upstream_url" => self::UPSTREAM,
                "poll_interval_minutes" => 30,
                "max_bytes" => 2048,
            ],
        )->assertSuccessful();

        $asset->refresh();
        $this->assertSame(SriAsset::KIND_STYLE, $asset->kind);
        $this->assertSame(30, $asset->poll_interval_minutes);
        $this->assertSame(2048, $asset->max_bytes);
    }

    #[DefineEnvironment("sriEnabled")]
    public function test_mirror_still_promotes_with_force_fill(): void
    {
        $dns = Mockery::mock(DnsResolver::class);
        $dns->shouldReceive("resolve")->andReturn(["93.184.216.34"]);
        app()->instance(DnsResolver::class, $dns);

        Storage::fake("public");
        Http::fake([self::UPSTREAM => Http::response("console.log(1);")]);

        $asset = $this->baselineAsset();
        $asset
            ->forceFill([
                "current_hash" => null,
                "current_path" => null,
                "status" => SriAsset::STATUS_NEW,
                "pending_hash" => null,
                "pending_path" => null,
            ])
            ->save();

        $outcome = app(AssetMirror::class)->initialFetch($asset->refresh());

        $this->assertTrue($outcome->promoted);
        $asset->refresh();
        $this->assertSame(SriAsset::STATUS_ACTIVE, $asset->status);
        $this->assertStringStartsWith("sha384-", (string) $asset->current_hash);
        $this->assertNotEmpty($asset->current_path);
        Storage::disk("public")->assertExists((string) $asset->current_path);
    }
}
