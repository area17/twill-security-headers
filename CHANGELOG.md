# Changelog

All notable changes to `area17/twill-security-headers` are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [3.0.0]

### Security
- **Nonce off by default.** New settings rows start with `csp_generate_nonce` off (it was on); `published` still starts off. Existing rows are not changed. Tick "Generate nonce" in the admin CSP form if your policy needs one.
- **Gate (F1).** Headers and SRI modules need the `manage-twill-security-headers` ability (`permissions.ability`), default published superadmin. Checked in both form requests and as controller middleware on every action. `permissions.gated` / `TWILL_SECURITY_HEADERS_GATED=false` turns it off (only for `false`, `0`, `off`, `no`); that lets any Twill user edit the CSP and SRI URLs. Upgrade: non-superadmins get 403; define your own ability to let them in.
- **SRI mass assignment (F2).** `SriAsset` is fillable only for form fields; hash, path and status cannot be posted.
- **SRI SSRF guard (F3).** Fetches only hosts in `sri.allowed_hosts` (empty: all refused), https, port 443, no credentials, no IP literals, no redirects; every resolved address must be public (NAT64 and similar fail closed); the address is pinned and proxies are ignored. Requires `ext-curl`. Upgrade: list your hosts; rows with an unlisted host go to `error` on the next poll.
- **SRI changes held (F4).** With no safety checker, a changed file is held as `pending_review` and the old file keeps being served. `sri.promote_without_checker` (default `false`) restores auto-promotion.
- **HSTS (F6).** Sent only on secure requests in `headers.hsts.environments` (default `production`). Behind a load balancer the app must trust the proxy for `isSecure()`.
- **Header value validation (F10).** CR/LF, NUL and control characters refused, length caps, `Set-Cookie` and `Content-Security-Policy` cannot be unwanted headers.
- **Safer defaults (F8).** Referrer-Policy `strict-origin-when-cross-origin`; CSP default adds `object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'self'`. New rows only.
- **COOP (F9).** The migration now leaves Cross-Origin-Opener-Policy off for existing rows; new rows start on.

### Added
- `middleware.keep_existing` (default `false`, `TWILL_SECURITY_HEADERS_KEEP_EXISTING`): keep a header already on the response. If the app's own CSP wins, the package nonce is not in it.
- `middleware.admin_csp`: CSP sent inside Twill (default `frame-ancestors 'self'; object-src 'none'; base-uri 'self'`). Missing or empty: none.
- `middleware.except`: route names or paths the package skips entirely.
- `middleware.csp_inside_twill` (default `false`).
- Cross-Origin-Opener-Policy, Cross-Origin-Resource-Policy, Cross-Origin-Embedder-Policy and
  X-Permitted-Cross-Domain-Policies, each with its admin form, config entry and migration. X-Permitted-Cross-Domain-Policies (`none`) starts enabled; CORP and COEP start disabled. COOP (`same-origin`) is on for new rows only and off for existing installs after migrate.
  Run `php artisan migrate`, and add the four entries to a published `config/twill-security-headers.php`
  (a published `headers` array replaces the package's).
- **Subresource Integrity (SRI) module.** New Twill admin section at `/twillSecurityHeaders/sri` for mirroring third-party JS/CSS to the local origin and rendering `<script>` / `<link>` tags with `integrity` attributes generated from the mirrored bytes. Includes Blade directives `@sriScript('alias')` / `@sriStyle('alias')`, per-asset scanner profiles (`strict` / `permissive` / `notify_only`) so even churny content like Google Tag Manager can be SRI-protected, and a JSON manifest cache that keeps the render path off the database.
- **Global SRI enabled toggle.** New `sri_enabled` boolean on the `twill_sec_head` singleton row, exposed as an *Enabled* checkbox in the *Subresource Integrity (SRI)* fieldset on the main Security Headers edit page. When unchecked, rendered tags keep the local mirror URL but drop the `integrity` and `crossorigin` attributes — a quick emergency lever for SRI breakage that preserves local hosting and keeps the scheduler running so re-enabling is instant. The flag is carried in the manifest (`settings.sri_enabled`, schema bumped to v2 with backwards-compatible default `true` for older v1 files), so the toggle stays on the zero-DB-query render path.
- `twill_sri_enabled()` global helper (and `Helpers::isSriEnabled()` static) so the toggle can gate `integrity` attributes generated outside the package — hand-written tags, anywhere.
- **Vite integrity is auto-wired.** The package's service provider calls `Vite::useIntegrityKey(twill_sri_enabled() ? 'integrity' : false)` during boot, so Laravel's `@vite(...)` directive picks up the same admin checkbox as `@sriScript`. One toggle controls SRI for the whole site — the package's mirrored aliases AND the host's Vite-built bundles — with zero host wiring. Two new config keys (`twill-security-headers.sri.auto_configure_vite`, `vite_integrity_key`) for opting out or customizing.
- Package `composer.json` now declares `autoload.files` for `src/Support/helpers.php`, so the helpers (`security_headers()`, `csp_nonce()`, `twill_csp_nonce()`, `twill_sri_enabled()`) load automatically without each host app having to add the file to its own `autoload.files`.
- Banner + discovery link to `/twillSecurityHeaders/sri` on the main Security Headers edit page so admins can find the SRI section without knowing the URL.
- **Host-pluggable safety checker.** New `A17\TwillSecurityHeaders\Services\Sri\SafetyChecker` lets the host register a closure (typically backed by an AI agent) that decides whether an upstream change is safe to promote. Closure receives `(string $oldContent, string $newContent, SriAsset $asset)` and returns a `SafetyCheckResult`, a `bool`, or an `array{safe, message}`. Unsafe verdicts park the new content as `pending_review` — running pages keep serving the previous (known-safe) file, never an unverified one. New `last_check_safe` / `last_check_message` / `last_checked_at` columns surface the verdict in the admin index and the row's edit page. Closure exceptions are caught and treated as unsafe (fail-closed). When no closure is registered, changed files are held as pending_review unless sri.promote_without_checker is true; admin UI distinguishes "no checker ran" from "checker said safe". Helper `SafetyChecker::unifiedDiff()` for compact AI prompts. See README "Safety check on every upstream change" + `docs/SRI.md` for a worked AI example.
- **Polling + job infrastructure.** New `A17\TwillSecurityHeaders\Jobs\FetchSriAsset` queueable job is the single funnel for every upstream fetch: triggered by `SriAssetRepository::afterSave` on admin saves, by the new manual `twill-security-headers:sri-refresh {alias?}` command, and by the new scheduled `twill-security-headers:sri-poll` command. The poll command picks rows whose `last_fetched_at` is older than their `poll_interval_minutes` (per-row override of `sri.default_poll_interval_minutes`), respects a 5-minute distributed `Cache::lock`, and dispatches one job per due asset up to `sri.batch_size`. Both commands accept `--sync` for inline runs. Hosts add the poll command to their own scheduler — the package intentionally does not register a schedule itself (see README "Polling for upstream changes").
- Artisan command `php artisan twill-security-headers:sri-rebuild-manifest` to rebuild the SRI manifest from the current DB state.
- Configuration block `twill-security-headers.sri.*` covering disk, manifest path, HTTP timeout/retries, max bytes, polling intervals, scanner thresholds, and notify settings.
- See `docs/SRI.md` for the full design (data model, scanner profiles, manifest internals, the global toggle, CDN purge via the `SriAssetUpdated` event).

### Changed
- Requires Twill `^3.3`, Laravel 11 or newer, PHP `^8.2`, `ext-curl`.
- The settings row is loaded once per request. If the read fails (table missing), the request goes out with no package headers and the error is reported once per request.
- A published config keeps its old nested arrays (shallow merge): copy the new keys (`middleware.admin_csp`, `middleware.except`, `middleware.keep_existing`, `headers.hsts.environments`, `sri.allowed_hosts`). `permissions` is a new top-level key, so the package's whole array applies.
- Env booleans: `gated` and `auto_configure_vite` turn off only for explicit `false`, `0`, `off`, `no`; `keep_existing` and `promote_without_checker` are on only for a true value.
- The CSP nonce is made at the start of each request, and only when the policy asks for one (CSP on, "Generate nonce"
  checked). Before, one was made at boot whatever the setting, so with the box unchecked the `@vite` script and style tags
  still carried a nonce the header never named, and a long-lived process (Octane) reused one value for every request.
  With the box unchecked, no tag carries a nonce and the header has none.
- **`scanner_profile` is no longer interpreted by the package.** The earlier design had `strict` / `permissive` / `notify_only` profiles control how upstream changes were gated. With the new host-pluggable safety checker, the closure verdict is the single source of truth — and the previous `notify_only` carve-out (which auto-promoted regardless of scanner verdict) was unsafe by design. The `scanner_profile` column stays on `sri_assets` for backwards compat and hosts can still read it inside their closure as advisory context, but the form dropdown that exposed it has been removed and validation rules dropped. Hosts that had `notify_only` rows in production should review them: those rows are now gated by the registered closure like every other row.
- **Minimum PHP raised to 8.2** (was 8.0). Required for Larastan 3 and modern Laravel.
- Dev dependency `nunomaduro/larastan: ^2.0` replaced with `larastan/larastan: ^3.0` — the package was renamed/moved; the old vendor is abandoned.
- `phpstan/phpstan` bumped from `^1.8` to `^2.0`.
- `phpstan.neon` migrated to PHPStan 2 schema: deprecated `checkMissingIterableValueType` and `checkGenericClassInNonGenericObjectType` options removed in favour of `ignoreErrors` identifiers (`missingType.iterableValue`, `missingType.generics`). Level remains `max`.
- `orchestra/testbench` widened to `^9.0 || ^10.0` (covers Laravel 11 + 12).
- `laravel/dusk` bumped from `^7.12` to `^8.0`.
- GitHub Actions workflow `.github/workflows/phpstan.yml` upgraded from PHP 8.0 to PHP 8.2.
- Pre-existing code hardened for PHPStan level `max`: typed config accessors (`Config::string` / `Config::integer` / `Config::array`) replace untyped `config()` casts throughout; the facade `@method` annotations now expose the full response union and the SRI helpers; the `nonce()` getter lazy-initializes so it never returns null; the legacy `RenameNonce` migration's `down()` was missing its `Schema::table` wrapper.

### Fixed
- `security_headers()` and the shared CSP nonce now work when `twill-security-headers.enabled` is false: the `TwillSecurityHeaders` scoped binding is made in `register()`.
- `middleware.enabled_inside_twill` was read as a top-level key, so turning it on had no effect: the admin never got any header.
- `security_headers()` returns the shared service instance (same as the facade), so it sees the per-request reset under Octane; the `security-headers` container alias is removed (anyone calling `app('security-headers')` gets a `BindingResolutionException`).

- Every header's admin fieldset now shows a short description and a link to its documentation (MDN, OWASP for
  X-Permitted-Cross-Domain-Policies). They come from `form.description` and `form.docs` in the header's config entry,
  so a published config can change or add them.
- `Models/TwillSecurityHeader::revisions()` typed via `class-string`-friendly direct reference + templated `@return HasMany<TwillSecurityHeaderRevision, $this>`.
- `Http/Middleware/Middleware::handleRequest` now asserts the pipeline produced a real `Response` subtype before forwarding to the security-headers middleware.
- Pre-existing PHPStan 2 errors in `ServiceProvider`, `TwillSecurityHeaderController`, `TwillSecurityHeaderRepository`, `Services\TwillSecurityHeaders`, `Services\Helpers`, `Services\Middleware`, and `Services\Headers\Header`.

### Removed
- Expect-CT (browsers no longer support it) and X-XSS-Protection (deprecated; it can create vulnerabilities in old
  browsers and modern ones ignore it). Their admin fieldsets, config entries, services and middleware are gone, and a
  migration drops their columns. If you published `config/twill-security-headers.php`, delete the `expect-ct` and
  `xss-protection-policy` entries.

### Migration notes for hosts upgrading from 2.x
1. **Bump your PHP runtime to 8.2 or newer** before pulling 3.x — the package will refuse to install otherwise.
2. Run `composer require area17/twill-security-headers:^3.0`.
3. Run `php artisan migrate` to create the `sri_assets` table (SRI is opt-in via the admin UI; if you don't add any rows, nothing changes for you).
4. To use SRI: run `php artisan storage:link` (idempotent), add a nav link in your `TwillServiceProvider` (snippet in the README), then use `@sriScript('alias')` / `@sriStyle('alias')` in Blade. See `docs/SRI.md` for details.

[Unreleased]: https://github.com/area17/twill-security-headers/compare/v3.0.0...HEAD
[3.0.0]: https://github.com/area17/twill-security-headers/compare/v2.1.1...v3.0.0
