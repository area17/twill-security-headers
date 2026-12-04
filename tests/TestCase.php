<?php

namespace A17\TwillSecurityHeaders\Tests;

use A17\Twill\Models\User;
use A17\Twill\RouteServiceProvider;
use A17\Twill\TwillServiceProvider;
use A17\Twill\ValidationServiceProvider;
use A17\TwillSecurityHeaders\ServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Kalnoy\Nestedset\NestedSetServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Without a manifest every Twill admin view throws; with `{}` twillAsset() falls back to plain paths.
        File::ensureDirectoryExists(dirname($this->manifestPath()));
        File::put($this->manifestPath(), "{}");

        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        File::delete($this->manifestPath());

        parent::tearDown();
    }

    protected function manifestPath(): string
    {
        return public_path("assets/twill/twill-manifest.json");
    }

    protected function getPackageProviders($app): array
    {
        return [
            RouteServiceProvider::class,
            TwillServiceProvider::class,
            ValidationServiceProvider::class,
            NestedSetServiceProvider::class,
            ServiceProvider::class,
        ];
    }

    /**
     * Boot-time config goes here, never in a test body: routes and the gate exist by then.
     */
    protected function defineEnvironment($app): void
    {
        $config = $app["config"];

        $config->set("app.url", "http://twill.test");
        $config->set("app.key", "base64:" . base64_encode(str_repeat("a", 32)));
        $config->set("cache.default", "array");
        $config->set("twill.admin_app_url", "");
        $config->set("twill.admin_app_path", "twill");
        $config->set("twill.admin_route_name_prefix", "twill.");
        $config->set("twill.auth_login_redirect_path", "/twill");
        $config->set("translatable.locales", ["en"]);
        $config->set("twill-security-headers.enabled", true);
    }

    protected function makeUser(bool $superAdmin = true): User
    {
        $user = new User();
        $user
            ->forceFill([
                "name" => $superAdmin ? "Super Admin" : "Publisher",
                "email" =>
                    ($superAdmin ? "super" : "publisher") . "@example.test",
                "password" => bcrypt("secret"),
                "published" => true,
                "role" => $superAdmin ? "SUPERADMIN" : "PUBLISHER",
            ])
            ->save();

        return $user;
    }

    protected function actingAsTwillUser(bool $superAdmin = true): User
    {
        $user = $this->makeUser($superAdmin);
        $this->actingAs($user, "twill_users");

        return $user;
    }
}
