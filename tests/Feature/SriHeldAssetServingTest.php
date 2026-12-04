<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Models\SriAsset;
use A17\TwillSecurityHeaders\Services\Sri\AssetMirror;
use A17\TwillSecurityHeaders\Services\Sri\AssetResolver;
use A17\TwillSecurityHeaders\Services\Sri\DnsResolver;
use A17\TwillSecurityHeaders\Services\Sri\Manifest;
use A17\TwillSecurityHeaders\Services\Sri\SafetyChecker;
use A17\TwillSecurityHeaders\Services\Sri\TagRenderer;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Orchestra\Testbench\Attributes\DefineEnvironment;

/**
 * A parked (pending_review) asset must keep serving its current, known-safe file.
 * Contract: docs/SRI.md ("current_* is untouched, running pages keep serving the old file").
 */
class SriHeldAssetServingTest extends TestCase
{
    private const UPSTREAM = "https://cdn.example.test/held.js";

    protected function tearDown(): void
    {
        SafetyChecker::reset();

        parent::tearDown();
    }

    protected function sriEnabled(Application $app): void
    {
        $app->make("config")->set("twill-security-headers.sri.enabled", true);
        $app->make("config")->set("twill-security-headers.sri.allowed_hosts", [
            "cdn.example.test",
        ]);
    }

    private function makeAsset(string $status, bool $published = true): SriAsset
    {
        $dns = Mockery::mock(DnsResolver::class);
        $dns->shouldReceive("resolve")->andReturn(["93.184.216.34"]);
        app()->instance(DnsResolver::class, $dns);

        Storage::fake("public");
        Storage::disk("public")->put("sri/held/original.js", "console.log(0);");
        Http::fake([self::UPSTREAM => Http::response("console.log(1);")]);

        $asset = new SriAsset();
        $asset
            ->forceFill([
                "alias" => "held",
                "kind" => SriAsset::KIND_SCRIPT,
                "upstream_url" => self::UPSTREAM,
                "published" => $published,
                "current_hash" => "sha384-original",
                "current_path" => "sri/held/original.js",
                "current_bytes" => 15,
                "current_content_type" => "application/javascript",
                "status" => $status,
            ])
            ->save();

        return $asset->refresh();
    }

    /** Active asset; upstream changed; no checker, so AssetMirror parks it. */
    private function parkedAsset(): SriAsset
    {
        $asset = $this->makeAsset(SriAsset::STATUS_ACTIVE);

        app(AssetMirror::class)->initialFetch($asset);

        $asset->refresh();
        $this->assertSame(SriAsset::STATUS_PENDING_REVIEW, $asset->status);

        return $asset;
    }

    private function freshResolver(): void
    {
        app()->forgetInstance(AssetResolver::class);
    }

    #[DefineEnvironment("sriEnabled")]
    public function test_parked_asset_still_renders_script_with_old_file_and_hash(): void
    {
        $asset = $this->parkedAsset();
        $this->freshResolver();

        $html = TagRenderer::script("held");

        $this->assertStringContainsString(
            (string) $asset->currentPublicUrl(),
            $html,
        );
        $this->assertStringContainsString("original.js", $html);
        $this->assertStringContainsString('integrity="sha384-original"', $html);
        $this->assertStringStartsWith("<script ", $html);
    }

    #[DefineEnvironment("sriEnabled")]
    public function test_parked_asset_is_in_the_manifest_with_old_values(): void
    {
        $this->parkedAsset();

        $manifest = app(Manifest::class);

        $this->assertSame(1, $manifest->rebuild());

        $entry = $manifest->read()["assets"]["held"] ?? null;

        $this->assertIsArray($entry);
        $this->assertSame("sha384-original", $entry["integrity"] ?? null);
        $this->assertIsString($entry["url"] ?? null);
        $this->assertStringContainsString("original.js", $entry["url"]);

        $this->freshResolver();

        $resolved = app(AssetResolver::class)->resolve("held");

        $this->assertNotNull($resolved);
        $this->assertSame("sha384-original", $resolved->integrity);
        $this->assertStringContainsString("original.js", $resolved->url);
    }

    #[DefineEnvironment("sriEnabled")]
    public function test_parked_asset_resolves_through_database_fallback(): void
    {
        $asset = $this->parkedAsset();

        // Cold manifest: no entries, so the resolver must use the database path.
        $manifest = Mockery::mock(Manifest::class);
        $manifest->shouldReceive("read")->andReturn([
            "version" => Manifest::VERSION,
            "generated_at" => null,
            "settings" => ["sri_enabled" => true],
            "assets" => [],
        ]);
        $manifest->shouldReceive("rebuild")->andReturn(0);
        app()->instance(Manifest::class, $manifest);
        $this->freshResolver();

        $resolved = app(AssetResolver::class)->resolve("held");

        $this->assertNotNull($resolved);
        $this->assertSame("sha384-original", $resolved->integrity);
        $this->assertSame((string) $asset->currentPublicUrl(), $resolved->url);
    }

    #[DefineEnvironment("sriEnabled")]
    public function test_error_asset_is_not_served(): void
    {
        $this->makeAsset(SriAsset::STATUS_ERROR);
        $this->freshResolver();

        $this->assertNull(app(AssetResolver::class)->resolve("held"));
        $this->assertStringNotContainsString(
            "original.js",
            TagRenderer::script("held"),
        );
    }

    #[DefineEnvironment("sriEnabled")]
    public function test_unpublished_parked_asset_is_not_served(): void
    {
        $this->makeAsset(SriAsset::STATUS_PENDING_REVIEW, false);
        $this->freshResolver();

        $this->assertNull(app(AssetResolver::class)->resolve("held"));
        $this->assertStringNotContainsString(
            "original.js",
            TagRenderer::script("held"),
        );
    }
}
