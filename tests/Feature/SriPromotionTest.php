<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Models\SriAsset;
use A17\TwillSecurityHeaders\Services\Sri\AssetMirror;
use A17\TwillSecurityHeaders\Services\Sri\DnsResolver;
use A17\TwillSecurityHeaders\Services\Sri\SafetyCheckResult;
use A17\TwillSecurityHeaders\Services\Sri\SafetyChecker;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Orchestra\Testbench\Attributes\DefineEnvironment;

class SriPromotionTest extends TestCase
{
    private const UPSTREAM = "https://cdn.example.test/promo.js";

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

    protected function sriPromoteWithoutChecker(Application $app): void
    {
        $this->sriEnabled($app);
        $app->make("config")->set(
            "twill-security-headers.sri.promote_without_checker",
            true,
        );
    }

    /** An active asset with a baseline hash that the upstream will no longer match. */
    private function activeAsset(): SriAsset
    {
        $dns = Mockery::mock(DnsResolver::class);
        $dns->shouldReceive("resolve")->andReturn(["93.184.216.34"]);
        app()->instance(DnsResolver::class, $dns);

        Storage::fake("public");
        Storage::disk("public")->put(
            "sri/promo/original.js",
            "console.log(0);",
        );
        Http::fake([self::UPSTREAM => Http::response("console.log(1);")]);

        $asset = new SriAsset();
        $asset
            ->forceFill([
                "alias" => "promo",
                "kind" => SriAsset::KIND_SCRIPT,
                "upstream_url" => self::UPSTREAM,
                "published" => true,
                "current_hash" => "sha384-original",
                "current_path" => "sri/promo/original.js",
                "current_bytes" => 15,
                "current_content_type" => "application/javascript",
                "status" => SriAsset::STATUS_ACTIVE,
            ])
            ->save();

        return $asset->refresh();
    }

    #[DefineEnvironment("sriEnabled")]
    public function test_changed_hash_without_checker_is_held_for_review(): void
    {
        $asset = $this->activeAsset();

        $outcome = app(AssetMirror::class)->initialFetch($asset);

        $this->assertTrue($outcome->hashChanged);
        $this->assertFalse($outcome->promoted);

        $asset->refresh();
        $this->assertSame(SriAsset::STATUS_PENDING_REVIEW, $asset->status);
        $this->assertSame("sri/promo/original.js", $asset->current_path);
        $this->assertSame("sha384-original", $asset->current_hash);
        $this->assertNotEmpty($asset->pending_hash);
        $this->assertNotSame("sha384-original", $asset->pending_hash);
    }

    #[DefineEnvironment("sriPromoteWithoutChecker")]
    public function test_flag_on_promotes_changed_hash_without_checker(): void
    {
        $asset = $this->activeAsset();

        $outcome = app(AssetMirror::class)->initialFetch($asset);

        $this->assertTrue($outcome->promoted);

        $asset->refresh();
        $this->assertSame(SriAsset::STATUS_ACTIVE, $asset->status);
        $this->assertNotSame("sri/promo/original.js", $asset->current_path);
        $this->assertNotSame("sha384-original", $asset->current_hash);
        $this->assertNull($asset->pending_hash);
    }

    #[DefineEnvironment("sriEnabled")]
    public function test_checker_saying_safe_promotes_without_the_flag(): void
    {
        SafetyChecker::using(
            fn(
                string $old,
                string $new,
                SriAsset $asset,
            ): SafetyCheckResult => SafetyCheckResult::safe("fine"),
        );
        $asset = $this->activeAsset();

        $outcome = app(AssetMirror::class)->initialFetch($asset);

        $this->assertTrue($outcome->promoted);
        $this->assertSame(SriAsset::STATUS_ACTIVE, $asset->refresh()->status);
    }
}
