<?php

namespace A17\TwillSecurityHeaders;

use A17\Twill\Facades\TwillCapsules;
use A17\Twill\Facades\TwillRoutes;
use A17\Twill\Helpers\Capsule;
use A17\Twill\Models\User;
use A17\Twill\TwillPackageServiceProvider;
use A17\TwillSecurityHeaders\Console\Commands\SriPollCommand;
use A17\TwillSecurityHeaders\Console\Commands\SriRebuildManifestCommand;
use A17\TwillSecurityHeaders\Console\Commands\SriRefreshCommand;
use A17\TwillSecurityHeaders\Services\Helpers as SriHelpers;
use A17\TwillSecurityHeaders\Services\Sri\AssetResolver;
use A17\TwillSecurityHeaders\Services\Sri\DnsResolver;
use A17\TwillSecurityHeaders\Services\Sri\Manifest;
use A17\TwillSecurityHeaders\Services\Sri\SafetyChecker;
use A17\TwillSecurityHeaders\Services\Sri\TagRenderer;
use A17\TwillSecurityHeaders\Services\TwillSecurityHeaders;
use A17\TwillSecurityHeaders\Support\Permissions;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;

class ServiceProvider extends TwillPackageServiceProvider
{
    /** @var bool $autoRegisterCapsules */
    protected $autoRegisterCapsules = false;

    protected Capsule $capsule;

    public function register(): void
    {
        parent::register();

        $this->app->singleton(DnsResolver::class);

        // Bound here, not in registerThisCapsule(), so security_headers() works when the package is disabled.
        // Scoped: it holds per-request state (nonce, current row); Octane flushes it between requests.
        $this->app->scoped(TwillSecurityHeaders::class);
    }

    public function boot(): void
    {
        if ($this->registerConfig()) {
            // Must run before registerThisCapsule(): the existing TwillSecurityHeader
            // capsule registers a `/twillSecurityHeaders/{twillSecurityHeader}` wildcard,
            // and constraining that wildcard to digits is what stops `/twillSecurityHeaders/sri/...`
            // from falling through to the existing controller. Route::pattern() only flows
            // into routes registered *after* it's set.
            $this->constrainLegacyRouteParams();

            $this->registerThisCapsule();

            $this->defineGate();

            $this->configureMiddleware();

            $this->registerViews();

            $this->registerSri();

            parent::boot();
        }
    }

    protected function defineGate(): void
    {
        if (!Permissions::gated()) {
            return;
        }

        $ability = Permissions::ability();

        if (Gate::has($ability)) {
            return;
        }

        Gate::define(
            $ability,
            fn(Authenticatable $user): bool => $user instanceof User && $user->isPublished() && $user->isSuperAdmin(),
        );
    }

    protected function constrainLegacyRouteParams(): void
    {
        // Both bindings exist for the same reason: Twill's ModuleController types route-id
        // parameters as `TwillModelContract|int`. Under PHP 8.4 a non-numeric string in the
        // URL is no longer auto-coerced and triggers a TypeError before the controller body
        // runs. Constraining the param to digits at the router level means non-numeric URLs
        // 404 cleanly instead of crashing.
        Route::pattern('twillSecurityHeader', '[0-9]+');
        Route::pattern('sri', '[0-9]+');
    }

    protected function registerThisCapsule(): void
    {
        $namespace = $this->getCapsuleNamespace();

        $this->capsule = TwillCapsules::registerPackageCapsule(
            Str::afterLast($namespace, '\\'),
            $namespace,
            $this->getPackageDirectory() . '/src',
            // null, // singular   ------------ Not available on Twill yet
            // true, // enabled   ------------ Not available on Twill yet
            // false, // automatic navigation   ------------ Not available on Twill yet
        );
    }

    public function registerConfig(): bool
    {
        $package = 'twill-security-headers';

        $path = __DIR__ . "/config/{$package}.php";

        $this->mergeConfigFrom($path, $package);

        $this->publishes([
            $path => config_path("{$package}.php"),
        ]);

        return !!config('twill-security-headers.enabled');
    }

    public function configureMiddleware(): void
    {
        if (!config('twill-security-headers.middleware.inject')) {
            return;
        }

        /** @var \Illuminate\Foundation\Http\Kernel $kernel */
        $kernel = $this->app->make(Kernel::class);

        foreach (Config::array('twill-security-headers.middleware.groups', []) as $middleware) {
            if (!is_array($middleware)) {
                continue;
            }

            $group = $middleware['group'] ?? null;
            $type = $middleware['type'] ?? null;
            $classes = $middleware['classes'] ?? null;

            if (!is_string($group) || !is_string($type) || !is_array($classes)) {
                continue;
            }

            foreach ($classes as $class) {
                if (!is_string($class)) {
                    continue;
                }

                $type === 'prepend'
                    ? $kernel->prependMiddlewareToGroup($group, $class)
                    : $kernel->appendMiddlewareToGroup($group, $class);
            }
        }
    }

    public function registerViews(): void
    {
        $this->loadViewsFrom(__DIR__ . '/resources/views', Str::kebab($this->capsule->getPlural()));
    }

    protected function registerSri(): void
    {
        if (!config('twill-security-headers.sri.enabled')) {
            return;
        }

        $this->loadViewsFrom(__DIR__ . '/resources/views/admin/sri', 'twill-security-headers-sri');

        $this->loadMigrationsFrom(__DIR__ . '/database/migrations');

        $this->app->singleton(Manifest::class);
        $this->app->singleton(AssetResolver::class);
        $this->app->singleton(SafetyChecker::class);

        $this->configureViteIntegrity();

        $this->registerSriBladeDirectives();

        $this->registerSriRoutes();

        if ($this->app->runningInConsole()) {
            $this->commands([SriPollCommand::class, SriRebuildManifestCommand::class, SriRefreshCommand::class]);
        }
    }

    /**
     * Wire the global `sri_enabled` toggle into Laravel's Vite integrity rendering so a
     * single admin checkbox controls SRI everywhere — the package's mirrored aliases AND
     * the host's Vite-built bundles. Laravel's Vite helper defaults to emitting the
     * `integrity` attribute when the build manifest contains one; calling
     * `useIntegrityKey(false)` makes it skip that attribute (and `crossorigin`) on render.
     *
     * Opt out via `sri.auto_configure_vite => false` if the host wants explicit control.
     */
    protected function configureViteIntegrity(): void
    {
        if (!Config::boolean('twill-security-headers.sri.auto_configure_vite', true)) {
            return;
        }

        $key = Config::string('twill-security-headers.sri.vite_integrity_key', 'integrity');

        Vite::useIntegrityKey(SriHelpers::isSriEnabled() ? $key : false);
    }

    protected function registerSriBladeDirectives(): void
    {
        Blade::directive('sriScript', function (string $expression): string {
            return '<?php echo ' . TagRenderer::class . '::script(' . $expression . '); ?>';
        });

        Blade::directive('sriStyle', function (string $expression): string {
            return '<?php echo ' . TagRenderer::class . '::style(' . $expression . '); ?>';
        });
    }

    protected function registerSriRoutes(): void
    {
        /** @var \Illuminate\Routing\Router $router */
        $router = $this->app->make('router');

        TwillRoutes::registerRoutes(
            $router,
            TwillRoutes::getRouteGroupOptions(),
            TwillRoutes::getRouteMiddleware(),
            TwillRoutes::supportSubdomainRouting(),
            'A17\\TwillSecurityHeaders\\Http\\Controllers',
            __DIR__ . '/routes/admin-sri.php',
        );
    }
}
