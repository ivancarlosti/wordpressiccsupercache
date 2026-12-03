# CloudFront (AWS) page cache backend

## Context

The plugin ships three page cache backends (local PHP page cache, Varnish Cache and
nginx FastCGI) registered in `includes/class-page-cache.php`. The registry owns the
`enabled[]` selection, the mutual exclusion rule and the shared auto-purge hooks
(`purge_enabled_once()` → `purge_backend()` → `$backend->purge()`), so a new backend
only has to implement the same small controller contract as
`includes/class-varnish-cache.php` to be purgeable from the admin bar, the settings
page, WP-CLI and every content-change hook.

Amazon CloudFront has no `PURGE` verb: invalidation is the AWS API call
`POST /2020-05-31/distribution/{DistributionId}/invalidation`, an XML body signed with
AWS Signature V4 (service `cloudfront`, signing region `us-east-1`). Bundling
`aws/aws-sdk-php` would add ~40 MB and Guzzle to an otherwise dependency-free plugin.

CloudFront also only caches what the origin tells it to: today no response except a
local page cache hit (`includes/local-cache-engine.php:491`) carries a `Cache-Control`
header, so invalidating a CloudFront distribution would purge an empty cache.

## Goal

- A fourth page cache backend, `cloudfront`, purged through `CreateInvalidation` with
  a hand-rolled SigV4 signer and no new Composer dependency.
- Origin-side `Cache-Control` emission (opt-out) so HTML is cacheable at the edge
  while logged-in users, feeds, previews, 404s and the saved page cache exclusions
  stay uncached.
- Cost guards: wildcard invalidation by default (`/*` counts as a single path),
  a throttle that absorbs bursts, and a manual purge that bypasses it.
- A **Test Connection** that validates the credentials with read-only calls and then
  proves `cloudfront:CreateInvalidation`, reporting the invalidation state
  (`InProgress` / `Completed`) instead of pretending the purge is instant.

## Steps

1. **Signer** (`includes/class-cloudfront-signer.php`, new)
   - `ICC_GG_WordPress_Super_Cache_CloudFront_Signer` exposes `canonical_request()`,
     `string_to_sign()` and `sign()`, all static and free of WordPress functions so
     `tests/cloudfront-signer.php` can include the file directly.
   - RFC 3986 canonical URI per path segment, sorted canonical headers, payload hash,
     `AWS4-HMAC-SHA256 …/{region}/cloudfront/aws4_request` credential scope and the
     `X-Amz-Date`, `X-Amz-Content-Sha256` and `X-Amz-Security-Token` headers.
2. **Controller** (`includes/class-cloudfront-cache.php`, new)
   - Same method names as `Varnish_Cache`: `defaults()`, `get_settings()`,
     `get_setting()`, `flush_settings_cache()`, `is_enabled()`,
     `auto_purge_enabled()`, `is_overridden()`, `sanitize_settings()`, `get_status()`,
     `purge()`, `probe()`, `test()`.
   - `invalidate()` posts the signed XML batch, stores `Id`/`Status` in the
     `icc_gg_wordpress_super_cache_cloudfront_last_invalidation` option, maps
     `AccessDenied`, `NoSuchDistribution`, `TooManyInvalidationsInProgress` and
     `BatchTooLarge` to translated `WP_Error`s and honours the throttle transient
     (a throttled purge returns success, it is not an error).
   - `purge( $url = '', $force = false )` builds `/*` in wildcard mode or the
     normalised path of `$url` (with and without the trailing slash) in URL mode.
   - `probe()` = `GetDistribution` + `ListInvalidations` (read-only), `test()` adds
     one real invalidation and stores the result in the
     `icc_gg_wordpress_super_cache_cloudfront_test` transient.
   - `send_cache_headers()` on `send_headers` emits `public, max-age/s-maxage` for
     anonymous GET/HEAD requests and `no-store` for everything else.
   - Constants `ICC_GG_SUPER_CACHE_CLOUDFRONT_*`; filters
     `…_cloudfront_invalidation_paths` and `…_cloudfront_sslverify`.
3. **Registry** (`includes/class-page-cache.php`): `const CLOUDFRONT`,
   `backends()`, `backend()`, `option_key()` and the `maybe_migrate()` scan list.
4. **Tab** (`includes/ui/tabs/cloudfront.php`, new): status, last invalidation, last
   test, settings form (masked secret with keep-if-empty semantics), single-URL purge
   form and a setup block with the IAM policy and the cache behaviour caveats.
5. **Glue** (`includes/class-plugin.php`): actions `enable-cloudfront-cache`,
   `disable-cloudfront-cache`, `purge-cloudfront-cache`, `test-cloudfront-cache` and
   `purge-cloudfront-urls`; `save_cloudfront_settings()`, `purge_cloudfront_urls()`,
   `handle_cloudfront_action()`, `tab_fragment_for_action()` entries, tab
   registration, admin bar flush action, settings shortcut and stats row.
6. **CLI and diagnostics**: `wp icc-gg-wordpress-super-cache
   cloudfront-status|cloudfront-purge`, three diagnostics rows plus the new
   constants in the dump.
7. **Docs, i18n and validation**: `docs/cloudfront.md`, README,
   `docs/page-cache.md`, `docs/testing.md`, `docs/screenshots/README.md`, the
   `includes/ui/settings.php` footer and the plugin header description; catalogs
   refreshed and `.mo` files recompiled with `msgfmt`; `php -l`,
   `tests/cloudfront-signer.php`, `tests/validate-plugin-layout.sh` and
   `tests/validate-i18n.sh`.

## Risks

- The secret access key lives in `wp_options` as plain text, like any plugin secret.
  The constants in `wp-config.php` are the documented first choice; the UI field is
  masked and keeps the stored value when submitted empty.
- CloudFront plus the local page cache is the natural combination and needs
  **Allow more than one page cache backend** on the Page Cache tab; the rule is
  documented, not changed.
- Invalidations are asynchronous and can take a minute: the tab shows
  `InProgress`/`Completed` and never claims an immediate purge.
- CloudFront caches responses that carry `Set-Cookie` when the cache policy ignores
  cookies, so the `no-store` guards only cover what the plugin can see; the setup
  block documents the distribution-side requirements.
- The shared purge hooks also fire for revisions and autosaves; the throttle absorbs
  the burst, and `purge()` accepts a `$force` argument so manual purges are never
  throttled.
- No AWS account is available in CI: the signer test asserts the published SigV4
  `get-vanilla` vector, and the tab degrades to an explicit "not configured" state.

## Outcome

Shipped in v3.6.0 and exercised on the `docker/docker-compose.yml` stack (WordPress,
PHP 8.3, nginx and Varnish in front) with a throwaway `wp eval-file` probe:

- `cloudfront-status` moves from *Disabled* to *Enabled (manual purge)* and reports the
  stored distribution id, the credentials and the `/*` path list.
- The settings form round-trips through the real save handler; the tab renders ~11.5 kB
  with no PHP warning and never prints the stored secret.
- Stacked over the local page cache, a hit answers
  `Cache-Control: public, max-age=0, s-maxage=600, must-revalidate` next to
  `X-ICC-Page-Cache: HIT`, and anonymous dynamic responses answer
  `public, max-age=600, s-maxage=600` plus `Expires`.
- A purge with a fake key reaches the AWS API and reports
  `CloudFront answered with HTTP 403: InvalidClientTokenId … (check the access key id.)`,
  the same message shown by the Test Connection probe.
- Saving the tab now rewrites `wp-content/icc-gg-page-cache/config.php`. Without that
  refresh the compiled `s_maxage` stayed at `0`, so a site that cached pages before
  enabling CloudFront never told the edge to keep them; that gap was found during this
  verification and fixed on top of v3.6.0.
- Still unverified: a real invalidation (`201 Created`, `InProgress` → `Completed`) needs
  an AWS account and a live distribution, and the tab screenshot waits for one.
