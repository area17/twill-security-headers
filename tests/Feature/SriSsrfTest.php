<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Models\SriAsset;
use A17\TwillSecurityHeaders\Services\Sri\AssetFetcher;
use A17\TwillSecurityHeaders\Services\Sri\AssetFetchException;
use A17\TwillSecurityHeaders\Services\Sri\DnsResolver;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use Illuminate\Foundation\Application;

class SriSsrfTest extends TestCase
{
    private const HOST = "cdn.example.test";

    /** @var array<mixed> */
    private array $capturedOptions = [];

    /** @param list<string> $addresses */
    private function fakeDns(array $addresses): void
    {
        $dns = Mockery::mock(DnsResolver::class);
        $dns->shouldReceive("resolve")->andReturn($addresses);
        app()->instance(DnsResolver::class, $dns);
    }

    private function allow(string ...$hosts): void
    {
        Config::set("twill-security-headers.sri.allowed_hosts", $hosts);
    }

    private function fetch(string $url): void
    {
        $asset = new SriAsset();
        $asset->forceFill([
            "alias" => "ssrf",
            "kind" => SriAsset::KIND_SCRIPT,
            "upstream_url" => $url,
        ]);

        app(AssetFetcher::class)->fetch($asset);
    }

    private function assertRefused(string $url): void
    {
        try {
            $this->fetch($url);
            $this->fail("Expected AssetFetchException for {$url}");
        } catch (AssetFetchException) {
            $this->addToAssertionCount(1);
        }

        Http::assertNothingSent();
    }

    public function test_loopback_ip_literal_is_refused(): void
    {
        $this->allow(self::HOST, "127.0.0.1");
        $this->fakeDns(["127.0.0.1"]);
        Http::fake(fn() => Http::response("x"));

        $this->assertRefused("https://127.0.0.1/a.js");
    }

    public function test_metadata_ip_literal_is_refused(): void
    {
        $this->allow(self::HOST, "169.254.169.254");
        $this->fakeDns(["169.254.169.254"]);
        Http::fake(fn() => Http::response("x"));

        $this->assertRefused("https://169.254.169.254/latest/meta-data/");
    }

    public function test_unlisted_host_is_refused(): void
    {
        $this->allow("other.example.test");
        $this->fakeDns(["93.184.216.34"]);
        Http::fake(fn() => Http::response("x"));

        $this->assertRefused("https://" . self::HOST . "/a.js");
    }

    public function test_empty_allowed_hosts_refuses_every_fetch(): void
    {
        $this->allow();
        $this->fakeDns(["93.184.216.34"]);
        Http::fake(fn() => Http::response("x"));

        $this->assertRefused("https://" . self::HOST . "/a.js");
    }

    public function test_listed_host_resolving_to_private_ip_is_refused(): void
    {
        $this->allow(self::HOST);
        $this->fakeDns(["10.0.0.5"]);
        Http::fake(fn() => Http::response("x"));

        $this->assertRefused("https://" . self::HOST . "/a.js");
    }

    public function test_any_private_address_among_several_refuses(): void
    {
        $this->allow(self::HOST);
        $this->fakeDns(["93.184.216.34", "169.254.169.254"]);
        Http::fake(fn() => Http::response("x"));

        $this->assertRefused("https://" . self::HOST . "/a.js");
    }

    public function test_port_other_than_443_is_refused(): void
    {
        $this->allow(self::HOST);
        $this->fakeDns(["93.184.216.34"]);
        Http::fake(fn() => Http::response("x"));

        $this->assertRefused("https://" . self::HOST . ":8443/a.js");
    }

    public function test_url_with_user_info_is_refused(): void
    {
        $this->allow(self::HOST);
        $this->fakeDns(["93.184.216.34"]);
        Http::fake(fn() => Http::response("x"));

        $this->assertRefused("https://user@" . self::HOST . "/a.js");
    }

    public function test_redirect_to_internal_host_is_not_followed(): void
    {
        $this->allow(self::HOST);
        // One lookup per fetch: retries reuse the same pin.
        $dns = Mockery::mock(DnsResolver::class);
        $dns->shouldReceive("resolve")
            ->once()
            ->andReturn(["93.184.216.34"]);
        app()->instance(DnsResolver::class, $dns);

        $options = [];
        Http::fake([
            self::HOST . "/*" => function ($request, $opts) use (&$options) {
                $options = $opts;

                return Http::response("", 302, [
                    "Location" => "http://169.254.169.254/latest/meta-data/",
                ]);
            },
            "169.254.169.254/*" => Http::response("secret"),
        ]);

        try {
            $this->fetch("https://" . self::HOST . "/a.js");
            $this->fail("Expected AssetFetchException");
        } catch (AssetFetchException) {
            $this->addToAssertionCount(1);
        }

        // Without this option Guzzle would follow the 302 on its own.
        $this->assertFalse(data_get($options, "allow_redirects"));
        Http::assertNotSent(
            fn(Request $r) => str_contains($r->url(), "169.254.169.254"),
        );
    }

    public function test_listed_public_host_is_fetched_with_no_redirects_and_ip_pinned(): void
    {
        $this->allow(self::HOST);
        $this->fakeDns(["93.184.216.34"]);

        $options = [];
        Http::fake([
            self::HOST . "/*" => function ($request, $opts) use (&$options) {
                $options = $opts;

                return Http::response("console.log(1);");
            },
        ]);

        $this->fetch("https://" . self::HOST . "/a.js");

        Http::assertSentCount(1);
        $this->assertFalse(data_get($options, "allow_redirects"));
        $this->assertSame(
            [self::HOST . ":443:93.184.216.34"],
            data_get($options, "curl." . CURLOPT_RESOLVE),
        );
        $this->assertSame(
            CURLPROTO_HTTPS,
            data_get($options, "curl." . CURLOPT_PROTOCOLS),
        );
    }

    public function test_ipv6_address_is_pinned_in_brackets(): void
    {
        $this->allow(self::HOST);
        $this->fakeDns(["2606:2800:220:1:248:1893:25c8:1946"]);

        $options = [];
        Http::fake([
            self::HOST . "/*" => function ($request, $opts) use (&$options) {
                $options = $opts;

                return Http::response("console.log(1);");
            },
        ]);

        $this->fetch("https://" . self::HOST . "/a.js");

        $this->assertSame(
            [self::HOST . ":443:[2606:2800:220:1:248:1893:25c8:1946]"],
            data_get($options, "curl." . CURLOPT_RESOLVE),
        );
    }

    public function test_empty_dns_answer_is_refused(): void
    {
        $this->allow(self::HOST);
        $this->fakeDns([]);
        Http::fake(fn() => Http::response("x"));

        $this->assertRefused("https://" . self::HOST . "/a.js");
    }

    /** @return array<string, array{string}> */
    public static function nonGlobalAddresses(): array
    {
        return [
            "nat64 well-known" => ["64:ff9b::a9fe:a9fe"],
            "nat64 local-use" => ["64:ff9b:1::a9fe:a9fe"],
            "ipv4-compatible" => ["::a9fe:a9fe"],
            "ipv4-translated" => ["::ffff:0:a9fe:a9fe"],
            "site-local" => ["fec0::1"],
            "ipv6 multicast" => ["ff02::1"],
            "ipv4 multicast" => ["224.0.0.1"],
        ];
    }

    #[DataProvider("nonGlobalAddresses")]
    public function test_non_global_address_is_refused(string $address): void {
        $this->allow(self::HOST);
        $this->fakeDns([$address]);
        Http::fake(fn() => Http::response("x"));

        $this->assertRefused("https://" . self::HOST . "/a.js");
    }

    #[DataProvider("nonGlobalAddresses")]
    public function test_mixed_public_and_non_global_answer_is_refused(
        string $address,
    ): void {
        $this->allow(self::HOST);
        $this->fakeDns(["93.184.216.34", $address]);
        Http::fake(fn() => Http::response("x"));

        $this->assertRefused("https://" . self::HOST . "/a.js");
    }

    public function test_public_ipv4_and_ipv6_are_still_accepted(): void
    {
        $this->allow(self::HOST);
        Http::fake(fn() => Http::response("console.log(1);"));

        foreach (["93.184.216.34", "2606:4700:4700::1111"] as $address) {
            $this->fakeDns([$address]);
            $this->fetch("https://" . self::HOST . "/a.js");
        }

        Http::assertSentCount(2);
    }

    public function test_proxy_is_forced_off_so_the_ip_pin_cannot_be_bypassed(): void
    {
        $this->allow(self::HOST);
        $this->fakeDns(["93.184.216.34"]);

        Http::fake([
            self::HOST . "/*" => function ($request, array $opts) {
                $this->capturedOptions = $opts;

                return Http::response("console.log(1);");
            },
        ]);

        $this->fetch("https://" . self::HOST . "/a.js");

        $options = $this->capturedOptions;

        $this->assertArrayHasKey("proxy", $options);
        $this->assertSame("", $options["proxy"]);
        $this->assertFalse(data_get($options, "allow_redirects"));
    }

    public function test_http_scheme_is_refused_even_for_a_listed_host(): void
    {
        $this->allow(self::HOST);
        $this->fakeDns(["93.184.216.34"]);
        Http::fake(fn() => Http::response("x"));

        $this->assertRefused("http://" . self::HOST . "/a.js");
    }

    public function test_password_only_user_info_is_refused(): void
    {
        $this->allow(self::HOST);
        $this->fakeDns(["93.184.216.34"]);
        Http::fake(fn() => Http::response("x"));

        $this->assertRefused("https://:pw@" . self::HOST . "/a.js");
    }

    public function test_upper_case_host_matches_the_list_and_pins_lower_case(): void
    {
        $this->allow(self::HOST);
        $this->fakeDns(["93.184.216.34"]);

        $options = [];
        Http::fake([
            "*" => function ($request, $opts) use (&$options) {
                $options = $opts;

                return Http::response("console.log(1);");
            },
        ]);

        $this->fetch("https://CDN.EXAMPLE.TEST/a.js");

        $this->assertSame(
            [self::HOST . ":443:93.184.216.34"],
            data_get($options, "curl." . CURLOPT_RESOLVE),
        );
    }

    /** Boot-time config: routes and the gate exist before the test body runs. */
    protected function sriEnabled(Application $app): void
    {
        $app->make("config")->set("twill-security-headers.sri.enabled", true);
        $app->make("config")->set("twill-security-headers.sri.allowed_hosts", [
            self::HOST,
        ]);
    }

    #[DefineEnvironment("sriEnabled")]
    public function test_form_rejects_unlisted_upstream_host_without_dns(): void
    {
        $this->actingAsTwillUser(true);

        $dns = Mockery::mock(DnsResolver::class);
        $dns->shouldNotReceive("resolve");
        app()->instance(DnsResolver::class, $dns);

        $asset = new SriAsset();
        $asset
            ->forceFill([
                "alias" => "form-guard",
                "kind" => SriAsset::KIND_SCRIPT,
                "upstream_url" => "https://" . self::HOST . "/a.js",
            ])
            ->save();

        $this->putJson(
            route("twill.SecurityHeaders.sri.update", ["sri" => $asset->id]),
            [
                "kind" => SriAsset::KIND_SCRIPT,
                "upstream_url" => "https://evil.example.test/a.js",
            ],
        )
            ->assertStatus(422)
            ->assertJsonStructure(["upstream_url"]);

        $this->assertSame(
            "https://" . self::HOST . "/a.js",
            $asset->refresh()->upstream_url,
        );
    }

    #[DefineEnvironment("sriEnabled")]
    public function test_form_accepts_listed_upstream_host_without_dns(): void
    {
        $this->actingAsTwillUser(true);
        Bus::fake();

        $dns = Mockery::mock(DnsResolver::class);
        $dns->shouldNotReceive("resolve");
        app()->instance(DnsResolver::class, $dns);

        $asset = new SriAsset();
        $asset
            ->forceFill([
                "alias" => "form-listed",
                "kind" => SriAsset::KIND_SCRIPT,
                "upstream_url" => "https://" . self::HOST . "/a.js",
            ])
            ->save();

        $this->putJson(
            route("twill.SecurityHeaders.sri.update", ["sri" => $asset->id]),
            [
                "kind" => SriAsset::KIND_SCRIPT,
                "upstream_url" => "https://" . self::HOST . "/b.js",
            ],
        )->assertJsonMissingValidationErrors(["upstream_url"]);

        $this->assertSame(
            "https://" . self::HOST . "/b.js",
            $asset->refresh()->upstream_url,
        );
    }
}
