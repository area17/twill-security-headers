<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Models\SriAsset;
use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Gate;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;

class PermissionGateTest extends TestCase
{
    /** Boot-time config: routes and the gate exist before any test body runs. */
    protected function gatedOff(Application $app): void
    {
        $app->make("config")->set(
            "twill-security-headers.permissions.gated",
            false,
        );
    }

    protected function appAbility(Application $app): void
    {
        $app->make("config")->set(
            "twill-security-headers.permissions.ability",
            "app-ability",
        );
        $app->booted(fn() => Gate::define("app-ability", fn() => true));
    }

    protected function appAbilityDenies(Application $app): void
    {
        $app->make("config")->set(
            "twill-security-headers.permissions.ability",
            "app-ability",
        );
        $app->booted(fn() => Gate::define("app-ability", fn() => false));
    }

    /** The app defines (and denies) the DEFAULT ability name before the package boots (first Gate resolution). */
    protected function appDefinesDefaultAbilityEarly(Application $app): void
    {
        $app->resolving(
            GateContract::class,
            fn(GateContract $gate) => $gate->define(
                "manage-twill-security-headers",
                fn() => false,
            ),
        );
    }

    protected function permissionsManagement(Application $app): void
    {
        $app->make("config")->set("twill.enabled.permissions-management", true);
    }

    protected function sriEnabled(Application $app): void
    {
        $app->make("config")->set("twill-security-headers.sri.enabled", true);
        $app->make("config")->set("twill-security-headers.sri.allowed_hosts", [
            "cdn.example.test",
        ]);
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $this->sriEnabled($app);
    }

    /** @return array<string, array{string}> */
    public static function modules(): array
    {
        return ["headers" => ["headers"], "sri" => ["sri"]];
    }

    /** Edit URL and a string that only the real form contains (a login page is also a 200). */
    /** @return array{string, string, string} */
    private function form(string $module): array
    {
        if ($module === "headers") {
            $id = app(TwillSecurityHeaderRepository::class)->theOnlyOne()->id;

            return [
                route("twill.twillSecurityHeaders.edit", [
                    "twillSecurityHeader" => $id,
                ]),
                route("twill.twillSecurityHeaders.update", [
                    "twillSecurityHeader" => $id,
                ]),
                "twillSecurityHeaders/" . $id,
            ];
        }

        $asset = new SriAsset();
        $asset
            ->forceFill([
                "alias" => "gate-test",
                "kind" => SriAsset::KIND_SCRIPT,
                "upstream_url" => "https://cdn.example.test/a.js",
                "published" => true,
            ])
            ->save();

        return [
            route("twill.SecurityHeaders.sri.edit", [
                "sri" => $asset->id,
            ]),
            route("twill.SecurityHeaders.sri.update", [
                "sri" => $asset->id,
            ]),
            "twillSecurityHeaders/sri/" . $asset->id,
        ];
    }

    private function submit(
        string $module,
        string $url,
    ): \Illuminate\Testing\TestResponse {
        $payload =
            $module === "sri"
                ? [
                    "kind" => SriAsset::KIND_SCRIPT,
                    "upstream_url" => "https://cdn.example.test/a.js",
                ]
                : [];

        return $this->putJson($url, $payload);
    }

    #[DataProvider("modules")]
    public function test_gated_publisher_gets_403_on_get_and_put(
        string $module,
    ): void {
        $this->actingAsTwillUser(false);
        [$edit, $update] = $this->form($module);

        $this->get($edit)->assertForbidden();
        $this->submit($module, $update)->assertForbidden();
    }

    #[DataProvider("modules")]
    public function test_gated_superadmin_gets_the_real_form(
        string $module,
    ): void {
        $this->actingAsTwillUser(true);
        [$edit, $update, $needle] = $this->form($module);

        $this->get($edit)
            ->assertOk()
            ->assertSee($needle, false);
        $this->submit($module, $update)->assertSuccessful();
    }

    /** `can:` must cover every action: Twill 3.6 does not gate publish or destroy itself. */
    public function test_gated_publisher_gets_403_on_sri_index_publish_and_destroy(): void
    {
        $this->actingAsTwillUser(false);
        [$edit] = $this->form("sri");
        $id = (int) basename(dirname($edit));
        $this->assertGreaterThan(0, $id);

        $this->get(route("twill.SecurityHeaders.sri.index"))->assertForbidden();
        $this->putJson(route("twill.SecurityHeaders.sri.publish"), [
            "id" => $id,
            "active" => false,
        ])->assertForbidden();
        $this->deleteJson(
            route("twill.SecurityHeaders.sri.destroy", ["sri" => $id]),
        )->assertForbidden();
        $this->assertNotNull(SriAsset::query()->find($id));
    }

    /** Only the `Gate::has()` guard keeps an app rule defined earlier from being overwritten. */
    #[DefineEnvironment("appDefinesDefaultAbilityEarly")]
    #[DataProvider("modules")]
    public function test_package_does_not_overwrite_app_rule_for_default_ability(
        string $module,
    ): void {
        $this->actingAsTwillUser(true);
        [$edit] = $this->form($module);

        // The app rule denies everyone; the package default would allow a superadmin.
        $this->get($edit)->assertForbidden();
    }

    public function test_gate_ability_is_defined_by_default(): void
    {
        $this->assertTrue(Gate::has("manage-twill-security-headers"));
    }

    #[DefineEnvironment("appAbility")]
    #[DataProvider("modules")]
    public function test_app_defined_ability_wins(string $module): void {
        $this->actingAsTwillUser(false);
        [$edit, , $needle] = $this->form($module);

        $this->get($edit)
            ->assertOk()
            ->assertSee($needle, false);
    }

    #[DefineEnvironment("appAbilityDenies")]
    #[DataProvider("modules")]
    public function test_app_defined_ability_can_deny_even_a_superadmin(
        string $module,
    ): void {
        $this->actingAsTwillUser(true);
        [$edit, $update] = $this->form($module);

        $this->get($edit)->assertForbidden();
        $this->submit($module, $update)->assertForbidden();
    }

    #[DefineEnvironment("gatedOff")]
    #[DataProvider("modules")]
    public function test_ungated_publisher_reaches_both_modules(
        string $module,
    ): void {
        $this->actingAsTwillUser(false);
        [$edit, $update, $needle] = $this->form($module);

        $this->get($edit)
            ->assertOk()
            ->assertSee($needle, false);
        $this->submit($module, $update)->assertSuccessful();
    }

    #[DefineEnvironment("gatedOff")]
    public function test_ungated_defines_no_gate(): void
    {
        $this->assertFalse(Gate::has("manage-twill-security-headers"));
    }

    #[DefineEnvironment("gatedOff")]
    public function test_ungated_viewonly_still_gets_403_from_twill_on_the_form(): void
    {
        $this->actingAsTwillUser(false, "VIEWONLY");
        [$edit, $update] = $this->form("headers");

        $this->get($edit)->assertForbidden();
        $this->submit("headers", $update)->assertForbidden();
    }

    #[DefineEnvironment("permissionsManagement")]
    public function test_permissions_management_non_superadmin_is_not_superadmin_without_a_role_row(): void
    {
        $user = $this->actingAsTwillUser(false);

        $this->assertFalse((bool) $user->getAttribute("is_superadmin"));
        $this->assertNull($user->getAttribute("role"));
        $this->assertFalse($user->isSuperAdmin());
    }

    #[DefineEnvironment("permissionsManagement")]
    public function test_permissions_management_gated_non_superadmin_gets_403(): void
    {
        $this->actingAsTwillUser(false);
        [$edit] = $this->form("headers");

        $this->get($edit)->assertForbidden();
    }

    #[DefineEnvironment("permissionsManagement")]
    public function test_permissions_management_gated_superadmin_gets_200(): void
    {
        $this->actingAsTwillUser(true);
        [$edit, , $needle] = $this->form("headers");

        $this->get($edit)
            ->assertOk()
            ->assertSee($needle, false);
    }
}
