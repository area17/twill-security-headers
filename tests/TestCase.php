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
        // The path is shared by every phpunit process using this skeleton, so it is never deleted
        // (a parallel run would lose it mid-test) and written atomically only when absent.
        if (!File::exists($this->manifestPath())) {
            File::ensureDirectoryExists(dirname($this->manifestPath()));
            $tmp = $this->manifestPath() . "." . getmypid() . ".tmp";
            File::put($tmp, "{}");
            rename($tmp, $this->manifestPath());
        }

        Http::preventStrayRequests();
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

    private static int $userCounter = 0;

    /**
     * With permissions-management on, `role` is a relation: a non-superadmin has
     * `is_superadmin` = false and no role row. Otherwise `role` is a plain string.
     */
    protected function makeUser(
        bool $superAdmin = true,
        ?string $email = null,
        ?string $role = null,
    ): User {
        $role ??= $superAdmin ? "SUPERADMIN" : "PUBLISHER";
        $attributes = [
            "name" => $superAdmin ? "Super Admin" : ucfirst(strtolower($role)),
            "email" =>
                $email ??
                strtolower($role) .
                    "-" .
                    ++self::$userCounter .
                    "@example.test",
            "password" => bcrypt("secret"),
            "published" => true,
        ];

        if (config("twill.enabled.permissions-management")) {
            $attributes["is_superadmin"] = $superAdmin;
        } else {
            $attributes["role"] = $role;
        }

        $user = new User();
        $user->forceFill($attributes)->save();

        return $user;
    }

    protected function actingAsTwillUser(
        bool $superAdmin = true,
        ?string $role = null,
    ): User {
        $user = $this->makeUser($superAdmin, null, $role);
        $this->actingAs($user, "twill_users");

        return $user;
    }
}
