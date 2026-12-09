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
- [Cross-Origin-Opener-Policy](https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Cross-Origin-Opener-Policy) (off for existing installs after `migrate`; new rows start with `same-origin`)
- [Cross-Origin-Resource-Policy](https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Cross-Origin-Resource-Policy) (off by default)
- [Cross-Origin-Embedder-Policy](https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Cross-Origin-Embedder-Policy) (off by default: it can break images and scripts from other sites)
- [X-Permitted-Cross-Domain-Policies](https://owasp.org/www-project-secure-headers/#x-permitted-cross-domain-policies) (on by default: `none`)

## Unwanted headers
This capsule also has an option for removing any unwanted headers from the response. Update the `config/twill-security-headers.php` file to add any unwanted headers from the response: 

```php
'unwanted-headers' => ['X-Powered-By', 'server', 'Server'],
```

`Set-Cookie` and `Content-Security-Policy` cannot be listed: the form refuses them.

## Header value validation
Every header value saved in the admin is checked: no CR/LF, NUL or other control characters (tab is allowed), and a length cap: 255 characters for the four cross-origin headers (COOP, CORP, COEP, X-Permitted-Cross-Domain-Policies), 4096 for the others and the `unwanted-headers` list. A bad value is a 422 with Twill's normal validation errors. Stored values are also stripped of these characters when the header is sent, which covers rows saved before this check existed.

## Installing

## Supported Versions
Composer will manage this automatically for you, but these are the supported versions between Twill, PHP, and this package.

| Twill Security Headers | Twill | PHP   |
|------------------------|-------|-------|
| 3.x                    | 3.x   | ^8.2  |
| 2.x                    | 3.x   | 8.0+  |
| 1.x                    | 2.x   | 7.4+  |

Requirements: Twill `^3.3`, Laravel 11 or newer, PHP `^8.2`, `ext-curl` (Composer refuses the install without it).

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

### Permissions: define the ability first, gating off second

Both modules (headers and SRI) are gated behind one Gate ability, `manage-twill-security-headers` (`permissions.ability`). Default rule: a published Twill superadmin (`isSuperAdmin()`). Everyone else gets a 403, on every action, not only the form.

To let other users in, define the ability in your `AppServiceProvider::boot()`. Yours wins over the package's:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('manage-twill-security-headers', fn ($user) => $user->isPublished() && ($user->isSuperAdmin() || $user->role?->name === 'Security'));
```

Last resort: `TWILL_SECURITY_HEADERS_GATED=false` (`permissions.gated`). The package then defines no Gate and adds no check, and Twill's own access rules apply.

> **Warning.** With `gated` off, any Twill user who can open the module can edit the CSP and the SRI upstream URLs, which can load attacker code on your public pages. Twill 3.6 puts no gate on publish, duplicate, delete, bulk delete, restore or reorder, so even a view-only user can call them. Keep it on unless you have a reason.

Only `false`, `0`, `off` and `no` turn `gated` off. Anything else, a typo included, keeps it on. Document and use `true`/`false` only.

The menu link still shows for users who get a 403. Hide it with the same ability. In `twill-navigation.php`:

```php
'twillSecurityHeaders' => [
    'title' => 'Security headers',
    'module' => true,
    'can' => 'manage-twill-security-headers',
],
```

With `TwillNavigation::addLink()`, add `onlyWhen`:

```php
use Illuminate\Support\Facades\Gate;

NavigationLink::make()
    ->forModule('TwillSecurityHeaders')
    ->title('Security headers')
    ->onlyWhen(fn () => Gate::allows('manage-twill-security-headers'));
```

Console commands and the `FetchSriAsset` job are not gated.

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

## Config reference

`config/twill-security-headers.php`. Env booleans take `true` or `false` only.

| Key | Default | What it does |
|---|---|---|
| `permissions.gated` | `true` (`TWILL_SECURITY_HEADERS_GATED`) | Gate both modules. Off only for explicit `false`, `0`, `off`, `no` |
| `permissions.ability` | `manage-twill-security-headers` | Gate ability name |
| `middleware.keep_existing` | `false` (`TWILL_SECURITY_HEADERS_KEEP_EXISTING`) | `true`: keep a header the app or an earlier middleware already set |
| `middleware.admin_csp` | `frame-ancestors 'self'; object-src 'none'; base-uri 'self'` | CSP sent inside Twill. Empty or missing: none |
| `middleware.csp_inside_twill` | `false` | `true`: send the database CSP inside Twill instead. A bool in the file, not from `env()` |
| `middleware.except` | `[]` | Requests the package leaves alone |
| `headers.hsts.environments` | `['production']` | Environments that send HSTS |
| `sri.allowed_hosts` | `[]` | Upstream hosts SRI may fetch. Empty: every fetch refused |
| `sri.promote_without_checker` | `false` (`TWILL_SRI_PROMOTE_WITHOUT_CHECKER`) | `true`: promote a changed file when no checker is registered |
| `sri.auto_configure_vite` | `true` (`TWILL_SRI_AUTO_CONFIGURE_VITE`) | Off only for explicit `false`, `0`, `off`, `no` |

`promote_without_checker` and `keep_existing` fail closed: anything but a true value means off.

### Published config from before: add the new keys

Laravel merges package config one level deep. If you published the config earlier, nested keys added since are missing from your copy. Missing keys read as the safe default, which may not be what you expect:

- `middleware.admin_csp` missing: **no admin CSP**.
- `headers.hsts.environments` missing: `production` only.
- `middleware.except`, `middleware.keep_existing`, `middleware.csp_inside_twill`, `sri.allowed_hosts` missing: off, empty.
- `permissions` is a new top-level key, so Laravel supplies the package's whole array: still gated.

Copy the new keys from the package file, or re-publish and re-apply your edits:

```bash
php artisan vendor:publish --provider="A17\TwillSecurityHeaders\ServiceProvider" --force
```

### HSTS

Sent only on secure requests, and only when `app()->environment()` is in `headers.hsts.environments`. Behind a load balancer or CDN that ends TLS, Laravel's `isSecure()` is false unless your app trusts the proxy (`TrustProxies`, `trustProxies(at: ...)` in `bootstrap/app.php`). Without it, production never sends HSTS. Trust only your load balancer's addresses; use `*` only if the app is reachable solely through it, otherwise a client can forge `X-Forwarded-Proto` and `X-Forwarded-For` (this affects `isSecure()`, `request()->ip()` and rate limits).

### Keeping headers the app already set

`middleware.keep_existing` (default `false`): the package replaces a header already on the response. Set `TWILL_SECURITY_HEADERS_KEEP_EXISTING=true` to keep the existing one; CSP and CSP report-only are checked separately. Caveats: if your app sets its own CSP, the package's nonce is not in it, and `@vite` tags carrying the nonce are blocked if your policy relies on nonces or `strict-dynamic`. The admin screen does not show this: a weaker header set earlier (by your app or another package's middleware, HSTS and `X-Frame-Options` included) wins without warning. Check the real response with `curl -I` after turning it on. The middleware cannot see headers a CDN adds after the app.

### Admin CSP

With `middleware.enabled_inside_twill` on, the Twill admin gets the headers plus `middleware.admin_csp` (only while the settings row is published), not the database CSP, which Twill's inline scripts would break. Set `middleware.csp_inside_twill` to `true` (a plain bool in the config file, not `env()`) to send the database policy there instead.

### Excluding requests

`middleware.except` takes route names or paths. Each entry is tried with `routeIs()` then `is()`. No leading slash; `*` matches broadly (`blast/*` covers everything under it but does not match `blast` itself; list both). An excluded request gets no headers, none removed, and no fresh nonce. That means no CSP, `X-Frame-Options` or HSTS: an excluded HTML page can be framed. Exclude only non-HTML endpoints (webhooks, feeds, files).

```php
'except' => ['api.webhooks.*', 'blast/*'],
```

On a catch-all route, prefer route names: a path pattern can match more than you meant. Under Octane an excluded request can still print the previous request's nonce through `csp_nonce()` or `@vite` tags. Do not render `@vite` or the nonce helper on excluded routes.

### Settings row

The settings row is read once per request. If the table is missing or the read fails, the request goes out with no package headers, and the error is reported once per request (fail open: a database fault must not take the site down). Only the first row (lowest id) is used; any other row is ignored.

New rows start unpublished and with the CSP nonce off. Set both on the Security headers page. Until the row is published the package sends no headers. Existing rows keep their values.

## Disabling

This package is enabled and injects itself automatically. To disable it you just need to add to `.env`:

```dotenv
TWILL_SECURITY_HEADERS_ENABLED=false
```

## Subresource Integrity (SRI)

Mirror selected third-party JS/CSS to your own origin and render their `<script>` / `<link>` tags with `integrity` attributes generated from the mirrored bytes. Changes to an upstream file go through the safety checker you register (see below). With no checker, a changed file is held as `pending_review` and the old file keeps being served, or it is promoted unchecked if you set `promote_without_checker`. Assets that change often, like Google Tag Manager, need a checker or their updates will sit in `pending_review` until someone runs `sri-refresh`.

### Allowed hosts (required)

The package fetches only hosts you list in `sri.allowed_hosts`: exact names (case does not matter), no wildcards. Empty or missing: every fetch is refused.

```php
'allowed_hosts' => ['unpkg.com', 'www.googletagmanager.com'],
```

Fetch rules: `https` only, port 443, no credentials in the URL, no IP literal, no redirects. The host is resolved and every address must be public; one private, loopback, link-local, NAT64 or other non-public address refuses the fetch (fail closed). The fetch pins the resolved address and ignores proxies, so behind an egress proxy that is the only route out, SRI fetches fail. The admin form rejects a URL that breaks the static rules, and the fetch checks again.

The list stops requests to internal networks; it does not vet content. A shared CDN (`unpkg.com`, `cdn.jsdelivr.net`, `cdnjs.cloudflare.com`) lets a row point at any file anyone published there, and the integrity hash proves only that the mirror matches the fetched file, not that the file is safe. Prefer vendor hosts. The first fetch of a row is trusted as the baseline and is not checked: review the URL and the file before saving a new row.

A row whose host is not listed goes to `error` on its next poll. The file already served stays on disk but leaves the manifest, and the tag renders nothing, so the script or style is gone from your pages until the host is listed and refreshed. List the host, then run `sri-refresh <alias> --sync`.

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

In `routes/console.php`:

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

**Opting out of the Vite auto-wiring.** Set `TWILL_SRI_AUTO_CONFIGURE_VITE=false` (`false`, `0`, `off` or `no`; a typo keeps it on) in `.env` (or `'auto_configure_vite' => false` in the published config) if you'd rather manage `Vite::useIntegrityKey(...)` yourself in your `AppServiceProvider`. The package's call runs during provider boot, so your app's own `boot()` runs *after* it and any call you make wins.

### Safety check on every upstream change

The first fetch of a row is trusted as the baseline and is not checked. When an upstream asset's content changes after that (new hash on a poll/refresh), the package hands the old + new file contents to a closure you register and only promotes the new file **if your closure says it's safe**. Unsafe verdicts park the new content as `pending_review`; the previous (known-safe) file continues to be served. The verdict is recorded on the row and shown in the admin index, so ops can see exactly why a change was blocked.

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

**With no closure registered**, a changed file is held as `pending_review` and the old file keeps being served. To promote unchecked changes, set `sri.promote_without_checker` to `true` (`TWILL_SRI_PROMOTE_WITHOUT_CHECKER=true`). The admin UI distinguishes "no checker ran" (`Safety: —`) from "checker said safe" (`Safety: Yes`).

**Held assets keep being served.** A `pending_review` row serves its last known-safe file and stays in the manifest. An `error` or `blocked` row does not.

See [docs/SRI.md](docs/SRI.md) for the full design — data model, the `SriAssetUpdated` event for CDN purge, manifest internals, and implementation phases.

## Upgrade notes

Run `php artisan migrate` after every upgrade.

- **Permissions (gate).** Non-superadmins now get a 403 on both modules. Define your own ability (see Permissions) to let others in.
- **SRI hosts (SSRF guard).** List every upstream host in `sri.allowed_hosts` before you deploy. Rows with an unlisted host go to `error` on the next poll and leave the manifest, and their tags render nothing.
- **HSTS.** No longer sent outside production or on plain HTTP. Add other environments to `headers.hsts.environments` if you need them; behind a load balancer, trust the proxy.
- **No safety checker.** Changed SRI files are now held, not promoted. Set `sri.promote_without_checker` to restore the old behaviour.
- **COOP.** Off for existing rows after migrate. Turn it on in the admin if you want it.
- **Defaults.** The safer Referrer-Policy and CSP defaults apply to new rows only; edit existing rows in the admin.

## Contribute

Please contribute to this project by submitting pull requests.
