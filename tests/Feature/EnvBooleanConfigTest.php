<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Models\SriAsset;
use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use A17\TwillSecurityHeaders\Services\Sri\AssetMirror;
use A17\TwillSecurityHeaders\Services\Sri\DnsResolver;
use A17\TwillSecurityHeaders\Services\Sri\SafetyChecker;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Env values are strings: env("X") with X=1 stays "1" and Config::boolean() throws on it.
 * Every env boolean read through a typed getter must be parsed with filter_var(..., FILTER_VALIDATE_BOOL).
 */
class EnvBooleanConfigTest extends TestCase
{
    private const UPSTREAM = "https://cdn.example.test/env.js";

    private const GATED = "TWILL_SECURITY_HEADERS_GATED";

    private const PROMOTE = "TWILL_SRI_PROMOTE_WITHOUT_CHECKER";

    private const VITE = "TWILL_SRI_AUTO_CONFIGURE_VITE";

    /** The dataset value for this run (the env string), read at boot time. */
    private function datasetValue(): string
    {
        $value = $this->providedData()[0] ?? null;
        $this->assertIsString($value);

        return $value;
    }

    private function putEnv(string $name, string $value): void
    {
        putenv("{$name}={$value}");
        $_ENV[$name] = $value;
    }

    protected function gatedFromData(Application $app): void
    {
        $this->putEnv(self::GATED, $this->datasetValue());
    }

    protected function promoteFromData(Application $app): void
    {
        $this->putEnv(self::PROMOTE, $this->datasetValue());
        $this->sriHosts($app);
    }

    protected function viteFromData(Application $app): void
    {
        $this->putEnv(self::VITE, $this->datasetValue());
        $this->sriHosts($app);
    }

    /**
     * Set after boot on purpose: setting a `sri.*` key before the package merges its config would replace the
     * whole `sri` array (the merge is shallow) and hide the env-driven keys under test.
     */
    protected function sriHosts(Application $app): void
    {
        $app->booted(
            fn() => $app
                ->make("config")
                ->set("twill-security-headers.sri.allowed_hosts", [
                    "cdn.example.test",
                ]),
        );
    }

    protected function tearDown(): void
    {
        foreach ([self::GATED, self::PROMOTE, self::VITE] as $name) {
            putenv($name);
            unset($_ENV[$name]);
        }

        SafetyChecker::reset();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function onValues(): array
    {
        return ["string 1" => ["1"], "string true" => ["true"]];
    }

    /** @return array<string, array{string}> */
    public static function offValues(): array
    {
        return [
            "string 0" => ["0"],
            "string false" => ["false"],
            "string off" => ["off"],
            "string no" => ["no"],
            "parenthesised false" => ["(false)"],
        ];
    }

    #[DefineEnvironment("gatedFromData")]
    #[DataProvider("badValues")]
    public function test_gated_env_bad_value_lets_the_superadmin_in(
        string $value,
    ): void {
        $this->actingAsTwillUser(true);

        $this->get($this->headersFormUrl())->assertOk();
    }

    /** Guard, not RED: the default is false, so this passes today too. It pins the default if the code changes. */
    #[DefineEnvironment("promoteFromData")]
    #[DataProvider("badValues")]
    public function test_promote_env_bad_value_holds_a_changed_hash_for_review(
        string $value,
    ): void {
        $asset = $this->activeAsset();

        $outcome = app(AssetMirror::class)->initialFetch($asset);

        $this->assertFalse($outcome->promoted);
        $this->assertSame(
            SriAsset::STATUS_PENDING_REVIEW,
            $asset->refresh()->status,
        );
    }

    /**
     * Fail closed: only explicit off values (false, (false), 0, off, no) turn a security default off.
     * Typos and Laravel env specials (null, empty, "") must keep it on.
     *
     * @return array<string, array{string}>
     */
    public static function badValues(): array
    {
        return [
            "typo ture" => ["ture"],
            "typo flase" => ["flase"],
            "typo no_" => ["no_"],
            "number 2" => ["2"],
            "special null" => ["null"],
            "special empty" => ["empty"],
            "empty string" => [""],
            "uppercase OFF" => ["OFF"],
        ];
    }

    #[DefineEnvironment("gatedFromData")]
    #[DataProvider("badValues")]
    public function test_gated_env_bad_value_keeps_the_gate_on_for_the_publisher(
        string $value,
    ): void {
        $this->actingAsTwillUser(false);

        $this->get($this->headersFormUrl())->assertForbidden();
    }

    #[DefineEnvironment("viteFromData")]
    #[DataProvider("badValues")]
    public function test_vite_env_bad_value_config_is_a_real_true(
        string $value,
    ): void {
        $this->assertTrue(
            config("twill-security-headers.sri.auto_configure_vite"),
        );
    }

    private function headersFormUrl(): string
    {
        $id = app(TwillSecurityHeaderRepository::class)->theOnlyOne()->id;

        return route("twill.twillSecurityHeaders.edit", [
            "twillSecurityHeader" => $id,
        ]);
    }

    #[DefineEnvironment("gatedFromData")]
    #[DataProvider("onValues")]
    public function test_gated_env_on_gates_the_publisher_without_a_500(
        string $value,
    ): void {
        $this->actingAsTwillUser(false);

        $this->get($this->headersFormUrl())->assertForbidden();
    }

    #[DefineEnvironment("gatedFromData")]
    #[DataProvider("onValues")]
    public function test_gated_env_on_lets_the_superadmin_in(
        string $value,
    ): void {
        $this->actingAsTwillUser(true);

        $this->get($this->headersFormUrl())->assertOk();
    }

    #[DefineEnvironment("gatedFromData")]
    #[DataProvider("offValues")]
    public function test_gated_env_off_lets_the_publisher_reach_the_form(
        string $value,
    ): void {
        $this->actingAsTwillUser(false);

        $this->get($this->headersFormUrl())->assertOk();
    }

    #[DefineEnvironment("gatedFromData")]
    #[DataProvider("offValues")]
    public function test_gated_env_off_keeps_twills_own_gate_for_viewonly(
        string $value,
    ): void {
        $this->actingAsTwillUser(false, "VIEWONLY");

        $this->get($this->headersFormUrl())->assertForbidden();
    }

    /** An active asset with a baseline hash that the upstream will no longer match. */
    private function activeAsset(): SriAsset
    {
        $dns = Mockery::mock(DnsResolver::class);
        $dns->shouldReceive("resolve")->andReturn(["93.184.216.34"]);
        app()->instance(DnsResolver::class, $dns);

        Storage::fake("public");
        Storage::disk("public")->put("sri/env/original.js", "console.log(0);");
        Http::fake([self::UPSTREAM => Http::response("console.log(1);")]);

        $asset = new SriAsset();
        $asset
            ->forceFill([
                "alias" => "env",
                "kind" => SriAsset::KIND_SCRIPT,
                "upstream_url" => self::UPSTREAM,
                "published" => true,
                "current_hash" => "sha384-original",
                "current_path" => "sri/env/original.js",
                "current_bytes" => 15,
                "current_content_type" => "application/javascript",
                "status" => SriAsset::STATUS_ACTIVE,
            ])
            ->save();

        return $asset->refresh();
    }

    #[DefineEnvironment("promoteFromData")]
    #[DataProvider("onValues")]
    public function test_promote_env_on_promotes_a_changed_hash_without_a_checker(
        string $value,
    ): void {
        $asset = $this->activeAsset();

        $outcome = app(AssetMirror::class)->initialFetch($asset);

        $this->assertTrue($outcome->promoted);
        $this->assertSame(SriAsset::STATUS_ACTIVE, $asset->refresh()->status);
        $this->assertNull($asset->pending_hash);
    }

    #[DefineEnvironment("promoteFromData")]
    #[DataProvider("offValues")]
    public function test_promote_env_off_holds_a_changed_hash_for_review(
        string $value,
    ): void {
        $asset = $this->activeAsset();

        $outcome = app(AssetMirror::class)->initialFetch($asset);

        $this->assertFalse($outcome->promoted);
        $this->assertSame(
            SriAsset::STATUS_PENDING_REVIEW,
            $asset->refresh()->status,
        );
        $this->assertSame("sha384-original", $asset->current_hash);
    }

    /** Boot-time read: with the raw string, the app cannot even boot. */
    #[DefineEnvironment("viteFromData")]
    #[DataProvider("onValues")]
    public function test_vite_env_on_boots_and_the_config_is_a_real_true(
        string $value,
    ): void {
        $this->assertTrue(
            config("twill-security-headers.sri.auto_configure_vite"),
        );
    }

    #[DefineEnvironment("viteFromData")]
    #[DataProvider("offValues")]
    public function test_vite_env_off_boots_and_the_config_is_a_real_false(
        string $value,
    ): void {
        $this->assertFalse(
            config("twill-security-headers.sri.auto_configure_vite"),
        );
    }
}
