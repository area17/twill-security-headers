# Security Headers Twill Capsule

This Twill Capsule is intended to enable developers add Security Headers configuration to applications, giving users a friendly dashboard to configure these headers: 

## Screenshots

### CMS configuration
![screenshot 1](docs/screenshot01.png)

![screenshot 2](docs/screenshot02.png)

### [Mozilla Observatory](https://observatory.mozilla.org) security headers check

![screenshot 2](docs/screenshot03.png)

## Supported Headers

- [CSP (Content Security Policy)](https://developer.mozilla.org/en-US/docs/Web/HTTP/CSP)
- [HSTS (Strict-Transport-Security)](https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Strict-Transport-Security)
- [Permissions-Policy](https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Permissions-Policy)
- [Referrer-Policy](https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Referrer-Policy)
- [X-Content-Type-Options](https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-Content-Type-Options)
- [X-Frame-Options](https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-Frame-Options)
- [Cross-Origin-Opener-Policy](https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Cross-Origin-Opener-Policy) (on by default: `same-origin`)
- [Cross-Origin-Resource-Policy](https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Cross-Origin-Resource-Policy) (off by default)
- [Cross-Origin-Embedder-Policy](https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Cross-Origin-Embedder-Policy) (off by default: it can break images and scripts from other sites)
- [X-Permitted-Cross-Domain-Policies](https://owasp.org/www-project-secure-headers/#x-permitted-cross-domain-policies) (on by default: `none`)
- [Expect-CT](https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Expect-CT) (deprecated by most browsers)
- [X-XSS-Protection](https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-XSS-Protection) (non-standard, not for production)

## Unwanted headers
This capsule also has an option for removing any unwanted headers from the response. Update the `config/twill-security-headers.php` file to add any unwanted headers from the response: 

```php
'unwanted-headers' => ['X-Powered-By', 'server', 'Server'],
```

## Installing

## Supported Versions
Composer will manage this automatically for you, but these are the supported versions between Twill, PHP, and this package.

| Twill Security Headers | Twill | PHP   |
|------------------------|-------|-------|
| 3.x                    | 3.x   | 8.2+  |
| 2.x                    | 3.x   | 8.0+  |
| 1.x                    | 2.x   | 7.4+  |

### Require the Composer package:

``` bash
composer require area17/twill-security-headers
```

### Publish the configuration

``` bash
php artisan vendor:publish --provider="A17\TwillSecurityHeaders\ServiceProvider"
```

### Migrate the database to create package tables

``` bash
php artisan migrate
```

### Usage
It's pretty straightforward, once installed you will have access to the menu option `Twill Security Headers`, which is a single page having all the supported headers that you can enable, disable and edit the properties to sent with the response.

### Menu

If you are clearing the Twill menu in order to create a new one yourself, you will need to add it manually. The package ships two admin sections (headers + SRI assets) — register both:

```php
use A17\Twill\Facades\TwillNavigation;
use A17\Twill\View\Components\Navigation\NavigationLink;

TwillNavigation::clear();

// ...

TwillNavigation::addLink(
    NavigationLink::make()->forModule('TwillSecurityHeaders')->title('Security headers'),
);

TwillNavigation::addLink(
    NavigationLink::make()
        ->forRoute('twill.twillSecurityHeaders.sri.index')
        ->title('SRI Assets'),
);
```

### CSP config
Creating CSP policies usually takes time and it's hard to write them manually. You can make use if [Report URI](https://report-uri.com/home/generate), a great tool that allows you to paste your current policy, edit and generate a new string to be pasted on the package.  

## Disabling

This package is enabled and injects itself automatically. To disable it you just need to add to `.env`:

```dotenv
TWILL_SECURITY_HEADERS_ENABLED=false
```

## Subresource Integrity (SRI)

Mirror selected third-party JS/CSS to your own origin and render their `<script>` / `<link>` tags with `integrity` attributes generated from the mirrored bytes. Includes per-asset scanner profiles (`strict` / `permissive` / `notify_only`) so even content that legitimately churns — like Google Tag Manager — can be SRI-protected without breaking marketer workflows.

### Quick start

1. Run the migrations:
    ```bash
    php artisan migrate
    ```

2. Make sure the `public` disk is browser-reachable — this creates the `public/storage` → `storage/app/public` symlink so `/storage/sri/...` actually serves files:
    ```bash
    php artisan storage:link
    ```
    Idempotent — safe to re-run. Skip if the host has already done it.

3. Add the menu links in your `TwillServiceProvider` (these are the same calls you already make for the headers section, with the SRI link added next to it):
    ```php
    use A17\Twill\Facades\TwillNavigation;
    use A17\Twill\View\Components\Navigation\NavigationLink;

    TwillNavigation::addLink(
        NavigationLink::make()->forModule('TwillSecurityHeaders')->title('Security headers'),
    );

    TwillNavigation::addLink(
        NavigationLink::make()
            ->forRoute('twill.twillSecurityHeaders.sri.index')
            ->title('SRI Assets'),
    );
    ```
    The two links sit as siblings in the sidebar. The route name is `twill.twillSecurityHeaders.sri.index` — Twill's admin route group already prefixes `twill.`, so do **not** add another `admin.` in front.

4. In the Twill admin, create an asset: alias `htmx`, kind `Script`, URL `https://unpkg.com/htmx.org@1.9.10/dist/htmx.min.js`. The package downloads the file, computes a SHA-384 hash, and serves it from your origin.

5. Use it in Blade:
    ```blade
    @sriScript('htmx')
    @sriStyle('app-fonts')
    ```

    Renders:
    ```html
    <script src="/storage/sri/htmx/a1b2c3d4.js" integrity="sha384-..." crossorigin="anonymous"></script>
    ```

The resolver consults a JSON manifest file written next to the mirrors (`public/storage/sri/manifest.json`), so a typical page render hits zero database queries for SRI. If the manifest is ever out of sync, `php artisan twill-security-headers:sri-rebuild-manifest` rewrites it from the current DB state.

### Polling for upstream changes

Mirrored files drift — upstream libraries get patched, GTM containers get re-published, and your local mirror needs to catch up. The package fetches a row the moment it's saved, but for ongoing refreshes you must **wire the poll command into your application's scheduler**. The package intentionally does *not* register the schedule itself.

In `routes/console.php` (Laravel 11+, or `app/Console/Kernel.php` on Laravel 10):

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('twill-security-headers:sri-poll')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();
```

The command:

1. Acquires a 5-minute `Cache::lock` so overlapping ticks don't double-fetch.
2. Picks **due** rows — every published asset whose `last_fetched_at` is older than its `poll_interval_minutes` (per-row column; falls back to `sri.default_poll_interval_minutes`, default 15).
3. Dispatches one `A17\TwillSecurityHeaders\Jobs\FetchSriAsset` job per due asset. With the default `sync` queue driver each job runs inline; with a real queue (`database`, `redis`) the HTTP fetches move off the cron tick into queue workers.

Each `FetchSriAsset` retries up to 3 times with backoff (30s / 2m / 5m), then leaves the row in `error` status until the next scheduled poll picks it up again.

**On-demand refresh** — no schedule needed:

```bash
php artisan twill-security-headers:sri-refresh htmx    # one alias
php artisan twill-security-headers:sri-refresh         # every published row
php artisan twill-security-headers:sri-refresh --sync  # run inline, bypass the queue
```

Both `sri-poll` and `sri-refresh` accept `--sync` for the no-queue case (or for `php artisan tinker` debugging when you want immediate output instead of a queued job).

To temporarily disable SRI without uninstalling, untick the **Enabled** checkbox in the *Subresource Integrity (SRI)* section on the Security Headers edit page — rendered tags keep the local URL but drop the `integrity` and `crossorigin` attributes. Local mirroring and the polling scheduler keep running silently, so re-enabling is instant.

The toggle is also wired into **Laravel's Vite integration automatically**: when off, Vite-built `<link>` / `<script>` tags from `@vite(...)` skip the `integrity` and `crossorigin` attributes the same way the package's own directives do. One checkbox controls SRI for the whole site — your bundle plus every mirrored alias.

If you want to gate `integrity` attributes you write by hand (or anywhere else outside the `@vite` / `@sriScript` directives), use the global helper:

```php
twill_sri_enabled(); // bool, served from the manifest cache — no DB query
```

For example, in a Blade view:

```blade
<script
    src="https://example.com/lib.js"
    @if (twill_sri_enabled())
        integrity="sha384-..."
        crossorigin="anonymous"
    @endif
></script>
```

**Opting out of the Vite auto-wiring.** Set `TWILL_SRI_AUTO_CONFIGURE_VITE=false` in `.env` (or `'auto_configure_vite' => false` in the published config) if you'd rather manage `Vite::useIntegrityKey(...)` yourself in your `AppServiceProvider`. The package's call runs during provider boot, so your app's own `boot()` runs *after* it and any call you make wins.

### Safety check on every upstream change

When an upstream asset's content changes (new hash on a poll/refresh), the package hands the old + new file contents to a closure you register and only promotes the new file **if your closure says it's safe**. Unsafe verdicts park the new content as `pending_review`; the previous (known-safe) file continues to be served. The verdict is recorded on the row and shown in the admin index, so ops can see exactly why a change was blocked.

Register the closure once in your `AppServiceProvider::boot()`:

```php
use A17\TwillSecurityHeaders\Services\Sri\SafetyChecker;
use A17\TwillSecurityHeaders\Services\Sri\SafetyCheckResult;
use Illuminate\Support\Facades\Http;

public function boot(): void
{
    SafetyChecker::using(function (string $old, string $new, $asset) {
        // Build a small unified diff to send to an AI. The package ships a helper
        // so you don't need a diff dependency on your side.
        $diff = SafetyChecker::unifiedDiff($old, $new);

        $response = Http::withToken(config('services.openai.key'))
            ->acceptJson()
            ->timeout(30)
            ->post('https://api.openai.com/v1/responses', [
                'model' => 'gpt-5-mini',
                'input' => <<<PROMPT
                    You are auditing a third-party JS/CSS file for malicious changes.
                    The asset alias is "{$asset->alias}" served from {$asset->upstream_url}.

                    Reply with JSON: {"safe": bool, "message": "one-sentence explanation"}.

                    Diff:
                    {$diff}
                    PROMPT,
            ])->json();

        $payload = json_decode($response['output_text'] ?? '{}', true);
        $safe = (bool) ($payload['safe'] ?? false);
        $message = (string) ($payload['message'] ?? 'No message');

        return $safe ? SafetyCheckResult::safe($message) : SafetyCheckResult::unsafe($message);
    });
}
```

**Closure contract:**
- Signature: `function (string $oldContent, string $newContent, SriAsset $asset)`.
- Return one of: a `SafetyCheckResult`, a `bool` (with the package supplying a default message), or an `array{safe: bool, message: string}`. The package normalizes all three.
- If your closure **throws**, the package treats the change as **unsafe** (fail-closed) and logs the exception — a broken checker can never accidentally promote an unverified file.
- The closure runs synchronously inside the `FetchSriAsset` job (or inside the `--sync` branch of `sri-poll` / `sri-refresh`). For paid AI APIs, you may want to short-circuit cheaply for low-risk patterns *inside* your closure — e.g. return `safe` when `$asset->scanner_profile === 'permissive'` plus a size-delta guard.

**What you see in admin:**
- The `/twillSecurityHeaders/sri` index gains "Safety" (`Yes` / `No` / `—` when not checked yet), "Check message", and "Last check" columns.
- On a blocked change, the row's status flips to `pending_review` and a "Pending review" block appears on the edit page with the pending integrity hash + path so you can inspect the file before deciding what to do.
- To clear a pending state once you've verified the new file is fine: re-run `php artisan twill-security-headers:sri-refresh <alias> --sync` — the closure will run again, and a `safe` verdict promotes.

**With no closure registered**, the package keeps its previous behaviour of auto-promoting every change. The admin UI distinguishes "no checker ran" (`Safety: —`) from "checker said safe" (`Safety: Yes`) so you can tell which assets are actually being inspected.

See [docs/SRI.md](docs/SRI.md) for the full design — data model, the `SriAssetUpdated` event for CDN purge, manifest internals, and implementation phases.

## Contribute

Please contribute to this project by submitting pull requests.
