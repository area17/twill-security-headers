# Subresource Integrity (SRI) Monitoring — Design

> Original design notes. Where they differ, the README wins: `scanner_profile` is no longer used (the safety checker decides), a change with no checker is held unless `sri.promote_without_checker` is on, `pending_review` rows keep serving the old file, and fetches only reach hosts in `sri.allowed_hosts`.

## Why

Static `integrity="sha384-…"` attributes pin a CDN asset to one hash. That blocks supply-chain tampering — and breaks the page the moment the upstream legitimately updates. For third-party JS/CSS we depend on (jQuery, Stripe.js, htmx, **GTM**, etc.), the right trade-off is:

1. Mirror the upstream file to our own origin and serve it from there.
2. Render the `<script>` / `<link>` tag with the `integrity` attribute generated from the mirrored bytes.
3. Re-fetch the upstream on a schedule. On hash change, the asset's **`scanner_profile`** decides what happens:
   - `strict` (default, for stable libraries) — run heuristic diff scan; clean diffs auto-promote; suspicious diffs park the new file and require admin approval.
   - `permissive` — only block on the "structural" fences (size delta beyond threshold, content-type/MIME mismatch); ignore the noisy heuristics.
   - `notify_only` — never block, always auto-promote, email the diff. **The GTM profile.**

Why per-asset profile: a strict scanner against a GTM bundle would flag almost every save (custom-HTML tags routinely contain `eval`-flavored patterns, new external pixel hosts, base64 blobs) and admins would either approve-by-reflex or stop reading. For files that legitimately churn, the load-bearing defense is the local-host + per-render SRI + diff captured in revisions — the human gate becomes counterproductive. For files that *shouldn't* change between releases, the human gate is exactly the right safety net.

## Locked decisions

- **Template API:** Blade directives `@sriScript('alias')` / `@sriStyle('alias')` render the full tag. Fail-closed: a missing/blocked alias renders nothing (and logs a warning) rather than a tag without `integrity`.
- **Change policy:** Per-asset `scanner_profile` decides. `strict` = scanner gate (clean → auto-update, suspicious → `pending_review`). `permissive` = block only on structural fences. `notify_only` = always auto-update + mail diff. **GTM uses `notify_only`.**
- **CDN purge:** Package dispatches `A17\TwillSecurityHeaders\Events\SriAssetUpdated`. Host app subscribes and calls its own CDN. The package never knows about Bunny / Cloudflare / Fastly.
- **Global toggle:** a single boolean `sri_enabled` on the `twill_sec_head` singleton row controls the whole feature. When off, the package keeps mirroring upstream files and the scheduler keeps running, but `@sriScript` / `@sriStyle` render **only the local URL** — the `integrity` and `crossorigin` attributes are omitted. See "Global toggle" below for the rationale.

## Global toggle

The Security Headers edit page (`/twillSecurityHeaders/redirectToEdit`) has an **Enabled** checkbox in the *Subresource Integrity (SRI)* fieldset, mirroring the pattern used by `csp_enabled`, `hsts_enabled`, and the other per-header toggles. It's a `boolean` column `sri_enabled` on `twill_sec_head` (default `true`).

**What "off" means:** the rendered tag becomes `<script src="/storage/sri/htmx/...js"></script>` — same URL, no `integrity`, no `crossorigin`. Local hosting is preserved; the browser-side hash enforcement is dropped.

**Why this shape, not "fall back to upstream":**
- Re-enabling stays instant. The on-disk mirror and the in-process manifest don't change, so flipping back on doesn't require a re-fetch.
- Browser HTML caches don't churn URLs. Pages that had the local URL keep loading the same file.
- It's a quick emergency lever for the scenario where a stale CDN-cached HTML page references an old `integrity="sha384-X"` while the mirror on disk has rotated to a new hash — toggling SRI off lets those cached pages render until the HTML cache cycles out.

**What "off" doesn't do:**
- It doesn't repair browser-cached HTML pages that already shipped with the old `integrity` attribute — those will still fail SRI verification client-side. The toggle only affects newly-rendered pages.
- It doesn't pause the polling scheduler. Mirrors stay warm so re-enabling brings the security gate back online without a delay.

**Manifest carries the flag.** The toggle is written into `public/storage/sri/manifest.json` under `settings.sri_enabled` whenever the singleton row is saved. The render path reads it from the manifest, so the toggle stays on the zero-DB-queries path. If you somehow toggle the flag via raw SQL bypass-Eloquent, run `php artisan twill-security-headers:sri-rebuild-manifest` to sync the manifest.

### Extending the toggle to non-mirrored assets

The toggle's reach is intentionally not limited to the package's own `@sriScript` / `@sriStyle` output — your build pipeline (Vite, Mix, Webpack-encore, etc.) typically emits `integrity` attributes on its own bundles too, and you usually want **one switch for everything**.

**Vite is wired automatically.** During the package's service provider boot, after the SRI module is registered, it calls:

```php
Vite::useIntegrityKey(twill_sri_enabled() ? 'integrity' : false);
```

That means Laravel's `@vite(...)` directive picks up the same `sri_enabled` toggle as `@sriScript` — no host wiring needed. When off, the rendered `<script>` / `<link>` tags drop both `integrity="sha384-..."` and `crossorigin="anonymous"`; when on, they're emitted as usual from the build manifest. The build-time hashes in `public/build/.vite/manifest.json` are static and never touched — the toggle only controls whether Laravel's render-time decision to attach them to the HTML.

Two config keys govern the auto-wiring (both under `twill-security-headers.sri.*`):

| Key | Default | Notes |
|---|---|---|
| `auto_configure_vite` | `true` | Set to `false` (or `TWILL_SRI_AUTO_CONFIGURE_VITE=false`) to take over Vite integrity management in your own `AppServiceProvider`. The package's call runs during provider boot, so any call you make in your app's `boot()` runs *after* it and wins. |
| `vite_integrity_key` | `'integrity'` | Manifest key Laravel reads the hash from. Matches the default in `laravel-vite-plugin`. Only override if your build customizes it. |

Compatibility: `Vite::useIntegrityKey()` was added in Laravel 9.30. On older Laravel installs the auto-wiring silently no-ops; everything else still works.

**Helper for hand-written tags.** The package exposes:

```php
twill_sri_enabled(): bool
```

(also reachable as `\A17\TwillSecurityHeaders\Services\Helpers::isSriEnabled()`). Backed by the manifest cache, so a typical request can call it many times without touching the database. Use it in any place you're rolling your own `integrity` attributes:

```blade
<script
    src="https://example.com/lib.js"
    @if (twill_sri_enabled())
        integrity="sha384-..."
        crossorigin="anonymous"
    @endif
></script>
```

## Data model

**Table `sri_assets`** — `createDefaultTableFields($table)` + soft deletes + position; no translations. (Note: the existing security-headers table uses a legacy short name `twill_sec_head`; new tables follow standard Twill snake-case plurals without the `twill_` vendor prefix, matching host-app convention.)

| Column | Type | Notes |
|---|---|---|
| `alias` | `string(120)` unique, `[a-z0-9-]+` | The Blade contract: `@sriScript('stripe-js')`. Disabled in the form after creation. |
| `kind` | enum `script`, `style` | Drives directive resolution and tag rendering. |
| `upstream_url` | text, must be `https://` | Indexed by URL prefix. |
| `scanner_profile` | enum `strict`, `permissive`, `notify_only`, default `strict` | Drives the change-policy state machine. GTM rows use `notify_only`. |
| `poll_interval_minutes` | unsigned smallint, nullable | Per-asset override of `sri.default_poll_interval_minutes`. GTM rows typically set this lower (e.g. 5). |
| `max_bytes` | unsigned int, nullable | Per-asset override of `sri.max_bytes`. Raise for GTM containers that grow beyond the global default. |
| `current_hash` | string(103), nullable | Full SRI value e.g. `sha384-abc…`. Null until first successful fetch. |
| `current_path` | string(255), nullable | Disk-relative path of the currently-served mirror. |
| `current_bytes` | unsigned int, nullable | Sanity + display. |
| `current_content_type` | string(120), nullable | From upstream response. |
| `pending_hash` / `pending_path` / `pending_diff_summary` (json) | nullable | Populated when the scanner blocks an update (only relevant for `strict`/`permissive`). |
| `status` | enum `new`, `active`, `pending_review`, `blocked`, `error` | State machine. `blocked` = admin rejected; package keeps serving `current_*`. `notify_only` assets never enter `pending_review`. |
| `last_fetched_at` | timestamp | Touched every poll. |
| `last_changed_at` | timestamp | Touched only when `current_hash` rotates. |
| `last_error` | text, nullable | Truncated to 1000 chars. |
| `consecutive_failures` | unsigned smallint, default 0 | Drives backoff + admin warnings. |

Indexes: unique `alias`; index `status`; index `last_fetched_at` (scheduler picks oldest first).

**Table `sri_asset_revisions`** — `createDefaultRevisionsTableFields($table, 'sri_asset', 'sri_assets')`. Free admin audit log.

`alias`, not URL, identifies the asset. URLs change (version bumps); the alias is the stable contract with Blade templates.

## Module structure inside this package (no second capsule)

The SRI module is **not** a Twill capsule — it's a plain Twill module living as sibling classes inside the existing package. Capsules are heavy scaffolding (folder conventions, morph_map registration, capsule discovery), and Twill only requires them when you want that auto-wiring. Twill's `ModuleController` + `ModuleRepository` + `Route::module()` macro work fine without a capsule registration, and avoid the risk of breaking the package's existing single-capsule registration in `TwillCapsules`.

Files land alongside the security-header files. Nothing existing moves.

```
src/
  ServiceProvider.php                          // modified: load SRI routes/views/migrations, register Blade directives, register schedule + commands
  config/twill-security-headers.php            // modified: add 'sri' section
  Events/SriAssetUpdated.php                   // new
  Console/Commands/
    SriPollCommand.php                         // new — twill-security-headers-sri:poll
    SriRefreshCommand.php                      // new — twill-security-headers-sri:refresh {alias?}
  Services/Sri/
    AssetFetcher.php                           // new — HTTP::get + timeout + sink + size guard
    AssetMirror.php                            // new — write to disk, hash, promote, dispatch event
    DiffScanner.php                            // new — heuristic gate
    AssetResolver.php                          // new — alias -> URL + integrity, per-request memoized
    TagRenderer.php                            // new — builds <script>/<link>
  Models/
    TwillSecurityHeader.php                    // unchanged
    TwillSecurityHeaderRevision.php            // unchanged
    SriAsset.php                               // new
    SriAssetRevision.php                       // new
  Repositories/
    TwillSecurityHeaderRepository.php          // unchanged
    SriAssetRepository.php                     // new
  Http/
    Controllers/
      TwillSecurityHeaderController.php        // unchanged
      SriController.php                        // new — name dictated by Route::module() macro (slug 'sri' → SriController)
    Requests/
      TwillSecurityHeaderRequest.php           // unchanged
      SriRequest.php                           // new — matches the controller name; validates SriAsset rows
  resources/views/admin/
    form*.blade.php                            // unchanged (security-headers)
    sri/
      form.blade.php                           // new
      review.blade.php                         // new
  routes/
    admin.php                                  // unchanged (security-headers)
    admin-sri.php                              // new
  database/migrations/
    2022_09_05_150040_… .php                   // unchanged
    2023_01_20_151041_… .php                   // unchanged
    2024_05_03_233101_… .php                   // unchanged
    <date>_create_sri_assets_tables.php        // new
```

**ServiceProvider responsibilities added:**

- `loadMigrationsFrom(__DIR__ . '/database/migrations')` — already implicit via Twill's capsule loader for the existing migrations, but we explicitly add it now so SRI migrations are picked up too. Verify no double-registration of the existing migrations first; if Twill's capsule loader already covers `src/database/migrations`, just rely on it (the SRI migration sits in the same directory and gets discovered for free).
- Load SRI admin routes inside Twill's admin route group, nested under the existing `twillSecurityHeaders` URL space so the SRI feature reads as part of the package rather than a parallel module:
  ```php
  Route::group([
      'as' => config('twill.admin_route_name_prefix'),
      'middleware' => config('twill.admin_middleware_group', 'twill_auth'),
      'prefix' => config('twill.admin_app_path'),
  ], fn() => require __DIR__ . '/routes/admin-sri.php');
  ```
  The routes file then groups everything under `twillSecurityHeaders/sri/...`:
  ```php
  Route::name('twillSecurityHeaders.')
      ->prefix('twillSecurityHeaders')
      ->group(function () {
          Route::module('sri'); // standard Twill module routes at /twillSecurityHeaders/sri/...
          // custom routes (refresh / review / approve / reject) registered here too
      });
  ```
  Twill's `Route::module('sri')` macro derives the controller class from the slug (`'sri'` → `SriController`); the controller sets `protected $modelName = 'SriAsset'` so it operates on the right model. Route names become `twillSecurityHeaders.sri.index`, etc.
- `loadViewsFrom(__DIR__ . '/resources/views/admin/sri', 'twill-security-headers-sri')` — new namespace `twill-security-headers-sri::`. Independent of the existing `twill-security-headers::` namespace.
- Register Blade directives `@sriScript` / `@sriStyle`.
- Register Artisan commands (`runningInConsole`-guarded) and the schedule (`app->booted(...)`).
- Add a nested nav link so the sidebar matches the URL structure:
  ```php
  TwillNavigation::addLink(
      NavigationLink::make()
          ->forModule('twillSecurityHeaders')
          ->title('Security Headers')
          ->doNotAddSelfAsFirstChild()
          ->setChildren([
              NavigationLink::make()->forModule('twillSecurityHeaders')->title('Headers'),
              NavigationLink::make()->forRoute('twillSecurityHeaders.sri.index')->title('SRI Assets'),
          ]),
  );
  ```
  If the host app has already added a top-level "Security Headers" link, ship a config flag so the package skips its own nav registration and the host can wire the nested children itself.

No morph_map registration is needed — there are no polymorphic relationships against `SriAsset`. `HasRevisions` uses a plain foreign key (`sri_asset_id` on `sri_asset_revisions`).

## Admin UI

**Index** — standard `ModuleController`:
- Columns: alias, kind badge, upstream URL (truncated + copy), status badge (color-coded), first 16 chars of `current_hash`, relative `last_changed_at`.
- Filters: `status`, `kind`.
- Status badge for `pending_review` links to the review screen.

**Form** — no title field (Twill renders it; we ignore it):
- `alias` — disabled after creation.
- `kind` — select.
- `upstream_url` — URL validation.
- `scanner_profile` — select; help text spells out the trade-off and names GTM as the canonical `notify_only` case.
- `poll_interval_minutes` — optional override of the global default; help text recommends 5–10 for marketer-driven endpoints.
- `max_bytes` — optional override for assets that exceed the global cap.
- Read-only block: current hash, last fetched/changed, bytes, failures, last error.
- "Refresh now" button → POSTs to a controller action that runs `SriRefreshCommand` synchronously for this row.

**Review screen** (route `/twillSecurityHeaders/sri/{id}/review`, view `review.blade.php`):
- Side-by-side `<pre>` diff (truncated to first/last 200 lines + windows around scanner hits).
- `pending_diff_summary` rendered as a heuristics table.
- **Approve** → promote pending → current, dispatch `SriAssetUpdated`, clear pending.
- **Reject** → status `blocked`, clear pending, keep current intact.

## Fetching: jobs, commands, and the scheduler

All upstream fetches funnel through the same job:

**`A17\TwillSecurityHeaders\Jobs\FetchSriAsset`** (`implements ShouldQueue`) takes an asset ID, loads the row, and calls `AssetMirror::initialFetch($asset)` inside `handle()`. Configured with `$tries = 3` and `backoff = [30, 120, 300]` so transient upstream errors are retried automatically. With the default `sync` queue driver each dispatch runs inline; with `database` / `redis` the work moves off the request/cron cycle into queue workers.

Three entry points dispatch the job:

1. **Admin save (`SriAssetRepository::afterSave`).** When an admin creates a row or edits `upstream_url`, a `FetchSriAsset` is dispatched immediately so the new alias gets a fresh mirror without leaving the row stuck in `new`.

2. **Manual refresh — `twill-security-headers:sri-refresh {alias?}`.** Refresh a single alias (`php artisan twill-security-headers:sri-refresh htmx`) or every published row (no argument). `--sync` runs inline instead of dispatching, useful for `tinker` debugging or one-off scripts.

3. **Scheduled polling — `twill-security-headers:sri-poll`.** Picks all assets whose `last_fetched_at` is older than their `poll_interval_minutes` (falling back to `sri.default_poll_interval_minutes`, default 15) and dispatches `FetchSriAsset` for each, up to `sri.batch_size` (default 25). Guarded by a 5-minute `Cache::lock` so overlapping cron ticks don't double-fetch.

### Wire the poll command into your host scheduler

The package intentionally does **not** auto-schedule. Hosts wire it up themselves — typically in `routes/console.php` (Laravel 11+) or `app/Console/Kernel.php` (Laravel 10):

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('twill-security-headers:sri-poll')
    ->everyFifteenMinutes()   // or ->cron('*/5 * * * *') for GTM-heavy installs
    ->withoutOverlapping(10)
    ->onOneServer();
```

The cron tick frequency only needs to be **as often as the smallest `poll_interval_minutes` you set**. The per-asset filter inside the command means assets with a 60-minute interval don't get fetched every 5 minutes just because the scheduler runs that often.

### What the fetch does (current behavior)

1. `AssetFetcher` streams the upstream into a temp file, abort if `Content-Length` or actual bytes exceed `max_bytes` (per-asset override or `sri.max_bytes`).
2. `hash_file('sha384', $tmp)` produces the SRI integrity value.
3. `AssetMirror::initialFetch()` writes the bytes to the configured disk at `sri/{alias}/{hash12}.{ext}` and updates `current_hash`, `current_path`, `current_bytes`, `current_content_type`, `status = 'active'`, `last_fetched_at`, `last_changed_at`, resets `consecutive_failures`.
4. The `SriAsset` `saved` model event triggers `Manifest::rebuild()`, so the JSON manifest is always in sync with the freshly-mirrored file.

### What the fetch should do later (Phase 3+ — not yet shipped)

Once `DiffScanner` lands, the fetch will branch on `scanner_profile`:
- `notify_only` → always promote, mail the diff summary. (GTM profile.)
- `strict` → run the heuristic scan; `clean` promotes, `suspicious` writes to a `pending_*` mirror and flips `status = 'pending_review'`.
- `permissive` → same as `strict` but only the structural fences (size delta, MIME mismatch, content-type mismatch) block.

Until Phase 3 ships, every successful fetch is treated as a clean promote.

## Safety checker (host closure)

The earlier design called for a regex-based diff scanner with `strict` / `permissive` / `notify_only` profiles. That has been replaced with a **host-pluggable closure** — the host registers a function that receives the old and new file contents and decides whether to promote. Most hosts will call an AI agent inside the closure.

### Why a closure, not built-in heuristics

Regex heuristics produce noisy false positives on legitimately-churny content (minifier swaps, GTM tag updates, etc.) and miss novel attack shapes. An AI model reading the diff is both more accurate and easier to tune. The earlier `notify_only` carve-out — which auto-promoted regardless of scanner verdict — was unsafe by design (a known-bad file could ship) and has been removed.

**The closure verdict ALWAYS gates the promote when a closure is registered.** No profile-based bypass exists.

### Contract

```php
SafetyChecker::using(function (string $oldContent, string $newContent, SriAsset $asset) {
    // Decide whether $oldContent → $newContent is a safe change for $asset.
    // Return one of:
    //   - SafetyCheckResult::safe('message')   |  SafetyCheckResult::unsafe('message')
    //   - true | false                          (package supplies a default message)
    //   - ['safe' => bool, 'message' => string] (associative array shape)
});
```

- The closure runs synchronously inside `AssetMirror::initialFetch`, which is invoked from three places: `afterSave` (via the `FetchSriAsset` job), `sri-poll`, and `sri-refresh`.
- Closure exceptions are caught and treated as `unsafe` (fail-closed) — a broken checker can never silently promote.
- The closure is invoked **only when the upstream hash actually changed AND there's an existing baseline** (`current_hash` is filled). First-time fetches and re-fetches that returned the same bytes both skip the check.

### What the package does with the verdict

| Verdict           | Outcome                                                                                                                                       |
| ----------------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| safe              | Promote: `current_*` rotates, status stays `active`. `last_check_safe = true`, `last_check_message` and `last_checked_at` updated.            |
| unsafe            | Park: new content written to its content-addressed path, `pending_*` populated, status flips to `pending_review`. `current_*` is **untouched** — running pages keep serving the old (safe) file. `last_check_safe = false`, `last_check_message` records the verdict. |
| (no checker)      | Promote (legacy behaviour). `last_check_*` columns stay null. Admin UI shows `Safety: —`.                                                     |

### `scanner_profile` column

The column still exists on `sri_assets` for backwards compatibility but the package no longer interprets it. Hosts can read `$asset->scanner_profile` inside the closure as advisory context (e.g., apply a cheaper check for "permissive" rows). The form dropdown that exposed `strict` / `permissive` / `notify_only` has been removed.

### Worked example (host side, with an AI agent)

```php
// app/Providers/AppServiceProvider.php
use A17\TwillSecurityHeaders\Services\Sri\SafetyChecker;
use A17\TwillSecurityHeaders\Services\Sri\SafetyCheckResult;
use Illuminate\Support\Facades\Http;

public function boot(): void
{
    SafetyChecker::using(function (string $old, string $new, $asset) {
        // Short-circuit: if the file is tiny and the diff is whitespace-only, allow.
        if (trim($old) === trim($new)) {
            return SafetyCheckResult::safe('Whitespace-only change.');
        }

        $diff = SafetyChecker::unifiedDiff($old, $new);

        // Cap the prompt size — most changes are small, but a fresh GTM container
        // can be megabytes. Truncate so we don't run away on tokens.
        $diff = mb_substr($diff, 0, 20000);

        $response = Http::withToken(config('services.openai.key'))
            ->acceptJson()
            ->timeout(30)
            ->post('https://api.openai.com/v1/responses', [
                'model' => 'gpt-5-mini',
                'input' => "Audit this JS/CSS diff for {$asset->alias} ({$asset->upstream_url}). "
                    . "Reply with JSON {\"safe\": bool, \"message\": string}. Diff:\n\n{$diff}",
            ])->json();

        $payload = json_decode($response['output_text'] ?? '{}', true);

        return ($payload['safe'] ?? false)
            ? SafetyCheckResult::safe($payload['message'] ?? 'AI: safe')
            : SafetyCheckResult::unsafe($payload['message'] ?? 'AI: unsafe');
    });
}
```

### Recovering from a blocked change

A row in `pending_review` keeps serving the previously-known-safe file. To resolve:

1. Inspect the file at `pending_path` on the configured disk.
2. If you decide the upstream is legitimate, run `php artisan twill-security-headers:sri-refresh <alias> --sync`. The closure runs again — typically it'll still say unsafe unless you've adjusted its logic or prompt.
3. Alternatively, in `tinker`: `SriAsset::where('alias','htmx')->first()->forceFill(['status' => 'active', 'current_hash' => $pending_hash, ...])->save()`. (A proper admin Approve button is on the roadmap for a later round.)

### Diff helper

The package ships `SafetyChecker::unifiedDiff(string $old, string $new, int $context = 3): string` — a small line-based diff utility intended for AI prompts. It's stateless and free to call. If your closure needs a real DiffMatchPatch-style output, pull `phpunit/diff` or `sebastian/diff` from composer and use it directly.

## Storage & resolution

> **Prerequisite (default `public` disk):** the host must have run `php artisan storage:link` so `/storage/sri/...` resolves through the `public/storage` symlink. Without it the browser 404s the mirror file even when the asset is healthy in the DB and on disk.

- **Disk:** config `sri.disk`, default `public`.
- **Path:** `sri/{alias}/{hash12}.{ext}` where `hash12` = first 12 chars of SHA-384 hex. Content-addressed → old versions can linger harmlessly until cleanup.
- **Public URL:** `Storage::disk($disk)->url($path)`. Browsers fetch directly; no PHP per request.
- **Resolver:** `AssetResolver` is a per-request singleton. It reads the manifest cache (below) on first call and serves all subsequent resolves from in-memory data. Falls back to a DB lookup only when an alias is missing from the manifest.
- **GC:** out of scope for v1. Track separately.

### Manifest cache

The resolver consults a JSON manifest file before touching the database, so a typical page render with `@sriScript` / `@sriStyle` directives makes **zero `sri_assets` queries**.

- **Path:** `{sri.disk}/{sri.manifest_path}` — default `public/storage/sri/manifest.json`.
- **Shape:** `{"version": 1, "generated_at": ISO8601, "assets": {alias: {kind, url, integrity}}}`. Only rows where `status === 'active'`, `published === true`, and `current_hash` + `current_path` are filled appear in the manifest.
- **Write triggers:** `AssetMirror::initialFetch()` (success), `AssetMirror::recordFailure()` (drops out of active), and `SriAsset` model `saved` / `deleted` events (catches publish toggles, manual status edits, soft/force deletes). Belt-and-suspenders by design — the manifest write is idempotent, so double-rebuilds are harmless.
- **Atomic write:** the rebuild writes to `manifest.json.tmp.{random}` then moves into place. On local disks the rename is atomic; on cloud disks (S3) the worst case is a sub-second eventual-consistency window.
- **DB fallback:** if the manifest file is missing or unreadable, `AssetResolver` falls back to a direct `SriAsset` query and **opportunistically rebuilds the manifest** so the next request finds it in the cache. Same outcome — just one slow path on the first hit.
- **Manual rebuild:** `php artisan twill-security-headers:sri-rebuild-manifest` rewrites the manifest from the current DB state. Use after raw `DB::table('sri_assets')->update(...)` writes that bypass Eloquent events, after seeders, or as a deploy-time sanity step.

## Blade directive

Registered in `ServiceProvider::boot()`:

```php
Blade::directive('sriScript', fn($expr) =>
    "<?php echo \\A17\\TwillSecurityHeaders\\Services\\Sri\\TagRenderer::script($expr); ?>");
Blade::directive('sriStyle', fn($expr) =>
    "<?php echo \\A17\\TwillSecurityHeaders\\Services\\Sri\\TagRenderer::style($expr); ?>");
```

`TagRenderer::script($alias)` returns:
- `active` → `<script src="…" integrity="sha384-…" crossorigin="anonymous"></script>`
- unknown / `blocked` / `new` / `error` with no hash → empty string + warning log; HTML comment when `app.debug=true`.
- All attribute values pass through `e()`.

## Event

`A17\TwillSecurityHeaders\Events\SriAssetUpdated` — payload: the `SriAsset` model post-promote. Dispatched only from `AssetMirror::promote()`, which is the single funnel for both auto-update and admin-approve paths.

Host listener stub (lives in the host app):

```php
// app/Listeners/PurgeBunnyForSriAsset.php
public function __construct(private \App\Services\Bunny\Client $bunny) {}
public function handle(SriAssetUpdated $event): void {
    $this->bunny->purgeUrl(
        \Storage::disk(config('twill-security-headers.sri.disk'))
            ->url($event->asset->current_path)
    );
}
```

## Config additions

```php
'sri' => [
    'enabled'                       => env('TWILL_SRI_ENABLED', true),
    'disk'                          => env('TWILL_SRI_DISK', 'public'),
    'path_prefix'                   => 'sri',
    'default_poll_interval_minutes' => 15,                  // per-asset override available
    'batch_size'                    => 25,
    'http_timeout'                  => 15,
    'max_bytes'                     => 4 * 1024 * 1024,     // hard cap per fetch (per-asset override available)
    'error_threshold'               => 3,
    'size_growth_pct'               => 200,
    'allowed_hosts'                 => [],
    'notify_address'                => env('TWILL_SRI_NOTIFY'),
    'mail_from'                     => env('TWILL_SRI_MAIL_FROM'),
],
```

`max_bytes` is critical — fetcher streams + counts; aborts at threshold. GTM bundles for complex containers can grow beyond the global default, hence the per-asset override on the row itself.

## Implementation phases

1. **Walking skeleton.** Migration (includes `scanner_profile`, `poll_interval_minutes`, `max_bytes` columns even though they aren't read yet — avoids a follow-up schema change) + `SriAsset` model + `SriAssetRepository` + `SriController` (extends Twill's `ModuleController`, sets `$modelName = 'SriAsset'`) + `AssetFetcher` + `AssetMirror::initialFetch` (called from `afterSave`) + `AssetResolver` + `TagRenderer` + Blade directives + SRI admin routes file mounted at `/twillSecurityHeaders/sri/...` + new `twill-security-headers-sri::` view namespace + nested nav link + minimal `sri` config. After this: admin can add a row and `@sriScript('alias')` works.
2. **Scheduled polling.** `SriPollCommand` + `SriRefreshCommand` + schedule registration + per-asset due-time filtering + auto-promote on hash change (still no scanner) + `last_fetched_at` / `last_changed_at` / `consecutive_failures` / error state.
3. **Diff scanner + review queue + profiles.** `DiffScanner` (structural + content rule groups) + per-asset `scanner_profile` branch in the poll command + `pending_*` columns (second migration) + review screen + approve/reject actions + mail notification. `notify_only` also mails the diff summary on every auto-promote.
4. **Event + revisions + polish.** Dispatch `SriAssetUpdated` from `AssetMirror::promote()` + revisions table + `HasRevisions` trait + index filters + status badges + README docs (with worked GTM example).

Each phase ships independently; a host can adopt Phase 1 and stay there.

## Verification

**Phase 1:**
1. Admin creates `htmx` row with `https://unpkg.com/htmx.org@1.9.10/dist/htmx.min.js`.
2. `current_hash` populates; file lands under `public/storage/sri/htmx/{hash12}.js`.
3. `@sriScript('htmx')` in a Blade template renders the tag with matching `integrity`.
4. Browser Network tab: file loads from local origin, no SRI failure.

**Phase 2:** `php artisan twill-security-headers-sri:poll`; manually corrupt `current_hash` in DB; next poll swaps the file. Verify per-asset `poll_interval_minutes` is honored (set one row to 60, one to 5; only the 5-min row polls on a 6-minute-apart pair of ticks).

**Phase 3 — GTM end-to-end:**
1. Create a row: alias `gtm`, kind `script`, url `https://www.googletagmanager.com/gtm.js?id=GTM-XXXXX`, scanner_profile `notify_only`, poll_interval_minutes `5`.
2. Initial fetch succeeds; `@sriScript('gtm')` renders a local URL with valid SRI.
3. Edit a tag in the GTM admin UI; within one poll interval, `current_hash` rotates, file on disk swaps, diff summary email arrives.
4. Repeat with a strict-profile row pointed at a fixture that introduces `eval(...)` and confirm it lands in `pending_review` instead.

**Phase 4:** temporary listener writes to a log; confirm it fires on promote.

**Every phase:** `vendor/bin/phpstan analyse` must pass at level 8. New code: `Model::query()` not `DB::`, `blank()/filled()` not `empty()`, `json_encoder()` not `json_encode()`, constructor property promotion, union types, response-type union convention preserved on any new controller methods.

## Open risks

- **GTM-specific:** `notify_only` means we trust Google's edge to not serve a tampered `gtm.js`. The package's defense for GTM is "tampering eventually shows up in revisions + admin email," not "tampering is blocked at the gate." Document this in the form help text so users picking the profile understand what they're trading away.
- **GTM tag-chain:** `gtm.js` itself loads further scripts (`gtag.js`, tag-specific snippets) from Google's origin. Mirroring the entry point hashes that file, not its downstream loads. Out of scope for v1; flag in README as a known limitation.
- **Heuristic false positives** on legitimately re-minified upstream files (e.g. webpack-generated `eval(` in dev builds). The "newly added" qualifier helps; the review queue makes false positives annoying, not dangerous. Users with churny content can downgrade to `permissive` or `notify_only`.
- **Huge upstream files** — guarded by `max_bytes`; fetcher must stream and count, not buffer. Per-asset override exists for GTM.
- **Upstream down for a week** — current design serves the old mirror indefinitely (correct default). Later: `stale_after_days` warning.
- **Alias immutability** locks in typos. Revisit only if real demand appears.
- **GC of stale mirror files** — out of scope for v1. Track as follow-up.
- **Race** between poll and admin edit — scheduler lock serializes polls; admin edit just lands and gets reconciled next tick.
- **Disk default `public`** is world-readable, which is fine (these are public CDN files). Config override exists for hosts that want a private+CDN-fronted disk.
