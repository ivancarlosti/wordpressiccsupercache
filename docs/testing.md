# Testing

## Static checks

Every PHP file must lint cleanly:

```bash
find . -name '*.php' -not -path './dependencies/*' -not -path './vendor/*' -exec php -l {} \;
```

The packaged tree must also not look like several plugins. WordPress reads every `*.php` file in the plugin
root **and one directory below it** as a potential plugin, so any file carrying a `Plugin Name:` header is
listed as its own plugin and the uploader offers it for activation ("The plugin does not have a valid
header."). Drop-in templates therefore live in `includes/dropins/`. Both packaging workflows run the guard
before zipping and fail on a second header:

```bash
sh tests/validate-plugin-layout.sh
```

The plugin name is a brand and must never be translated: every catalog has to render `ICC.gg WordPress Super
Cache` verbatim, both as a standalone string (admin heading, plugin list, update notices) and inside longer
messages (update banner, settings footer). Both packaging workflows run the guard before zipping:

```bash
sh tests/validate-i18n.sh
```

## Page cache engine (no WordPress needed)

`includes/local-cache-engine.php` is standalone, so the pure helpers can be tested with a plain PHP
script:

```php
<?php
define( 'ABSPATH', '/tmp/e2e/wordpress/' );
define( 'ICC_GG_PAGE_CACHE_DIR', '/tmp/e2e/runtime' );
$_SERVER['HTTP_HOST'] = 'example.com';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/blog/post/';
$_SERVER['QUERY_STRING'] = '';

require __DIR__ . '/includes/local-cache-engine.php';

// Cache file path for the current request.
var_dump( icc_gg_page_cache_file( icc_gg_page_cache_config() ) );

// Store and serve.
icc_gg_page_cache_store( '<html><body>' . str_repeat( 'x', 400 ) . '</body></html>' );
icc_gg_page_cache_bootstrap(); // prints the cached page and exits
```

Covered this way: path sanitization (traversal, unsafe characters), wildcard and `regex:` exclusions,
cookie/user-agent/method/path blocking, gzip storage and gzip serving.

## End-to-end testing (optional)

The plugin runs as a normal WordPress plugin and does not ship a Docker test stack. For integration tests that
need nginx FastCGI cache, Varnish, MariaDB, PHP-FPM and WP-CLI, recreate the disposable environment described in
[Recreating the test environment](#recreating-the-test-environment) below. The commands in this document assume
that stack was saved as `compose.e2e.yml` in the repository root (it is git-ignored).

```bash
docker compose -f compose.e2e.yml up -d
until curl -fsS -o /dev/null http://localhost:8080/wp-admin/install.php; do sleep 2; done
docker compose -f compose.e2e.yml run --rm cli wp core install \
  --url=http://localhost:8080 --title="ICC Super Cache E2E" \
  --admin_user=admin --admin_password=admin --admin_email=admin@example.com
docker compose -f compose.e2e.yml run --rm cli wp plugin activate icc-gg-wordpress-super-cache
```

Then, through `http://localhost:8080`:

1. **Page Cache** — enable it, load the home page twice and check the `X-ICC-Page-Cache: HIT` header and
   `wp-content/cache/icc-gg-page-cache`. Use **Purge URLs** for a single post.
2. **Varnish** — enable it, run **Test Connection** and confirm the probe finds `X-Varnish`. The VCL in
   `tests/e2e/varnish.vcl` already accepts `PURGE` and `BAN` with the default `dev-purge-key`.
3. **nginx FastCGI** — enable it, set the cache zone to `/var/cache/nginx/wordpress` and purge.
4. **CloudFront** — without AWS credentials, **Test Connection** must report that the distribution and the
   credentials are missing instead of calling AWS, and the status must read *Enabled (not configured)*.
   With a real distribution, `wp icc-gg-wordpress-super-cache cloudfront-status` shows the id and the last
   invalidation, and `cloudfront-purge` creates one. `tests/cloudfront-signer.php` checks the signer against
   the published AWS `get-vanilla` vector and needs no account.

   Stacked over the local page cache (tick **Allow more than one page cache backend** first), saving the
   CloudFront tab rewrites `wp-content/icc-gg-page-cache/config.php`: `s_maxage` must match the saved
   `max-age`, and a page cache hit must answer
   `Cache-Control: public, max-age=0, s-maxage=600, must-revalidate` next to `X-ICC-Page-Cache: HIT`.
   Turning CloudFront off and saving must drop `s-maxage` from the same hit. A wrong access key id makes
   `cloudfront-purge` and **Test Connection** report
   `CloudFront answered with HTTP 403: InvalidClientTokenId…` instead of failing silently.
5. **Exclusivity** — try to enable a second backend and confirm the error message names the backend that
   is already enabled.
6. **Optimize Images** — upload a large JPEG, run the optimizer and compare the file sizes in
   `wp-content/uploads` with `wp-content/icc-gg-image-backups`.
7. **Loader recovery** — with the page cache enabled, replace `wp-content/advanced-cache.php` with a
   one-line PHP file (a "foreign" drop-in) and add `Test-Nope:` to its header to simulate a damaged file.
   The **Page Cache** tab must report *Installed by another plugin* / *Damaged or unreadable*, and
   **Write / Rewrite advanced-cache.php** must restore a working loader and leave
   `advanced-cache.icc-gg-backup.php` behind.
8. **Exclusions** — confirm the URL list is prefilled, add `/cart/`, request `/cart/` and check the page
   is not cached; remove every line and confirm `/wp-admin/options-general.php` is still skipped.
   **Restore default exclusions** must bring the list back.
9. **Snippets** — with `/cart/` saved as an exclusion, the **Varnish Cache** tab must show
   `req.url ~ "…^/cart…"` and the **nginx FastCGI** tab an `if ($request_uri ~* "^/cart")` line.

## Orphan images

`tests/e2e/orphan-images-e2e.php` creates the fixtures, runs the scanner and checks the listing rules, the
delete guards, the per-row and bulk deletions, the 100 file cap and the rendered tab:

```bash
docker compose -f compose.e2e.yml run --rm cli \
  wp eval-file wp-content/plugins/icc-gg-wordpress-super-cache/tests/e2e/orphan-images-e2e.php

# The same script checks the site selector after a conversion to multi site.
docker compose -f compose.e2e.yml run --rm cli wp core multisite-convert
docker compose -f compose.e2e.yml run --rm cli \
  wp site create --slug=second --title=Second --email=second@example.com
docker compose -f compose.e2e.yml run --rm cli \
  wp eval-file wp-content/plugins/icc-gg-wordpress-super-cache/tests/e2e/orphan-images-e2e.php
```

In the browser, on the **Orphan Images** tab: run the scan, sort by name, size and modified date (a second
click on the same header reverses the order), delete one file through its confirmation dialog, then delete
the rest with **Delete All Orphan Images**. A file that a post content still mentions must never appear in
the list, and above 100 orphans only the 100 largest must be rendered with the bulk delete disabled.

## Admin notices

`tests/e2e/admin-notices-e2e.php` guards the duplicated notice regression: it checks that the page hook is
`load-settings_page_icc-gg-wordpress-super-cache` (the `-network` suffix belongs to screen ids only, so
network admin uses the same hook), that the plugin prints its own `settings_errors()` messages exactly once,
that the messages of other plugins stay in the Settings API storage for core to print, that the markup keeps
`id="setting-error-{code}"` plus the `notice notice-{type} settings-error is-dismissible` classes, that the
HTML of a message survives, that the order is kept and that the `settings_errors` transient is consumed so a
reload does not repeat the message:

```bash
docker compose -f compose.e2e.yml run --rm cli \
  wp eval-file wp-content/plugins/icc-gg-wordpress-super-cache/tests/e2e/admin-notices-e2e.php
```

The transient is read only when the request carries `settings-updated`, so check the browser flow by
running a scan on the **Orphan Images** tab and reloading once: the *Scan finished* notice must appear once
after the redirect and not again on the reload, on both the single site and the network admin page.


The plugin proxies `api.github.com/repos/ivancarlosti/wordpressiccsupercache/releases/latest` into the
`update_plugins` transient. Force a check without waiting for the 12 hour cache:

```bash
# Drop the release cache plus the failure back-off, then run a forced check.
wp eval 'ICC_GG_WordPress_Super_Cache_Github_Updater::flush_cache(); var_export( ICC_GG_WordPress_Super_Cache_Github_Updater::check_for_updates() );'

# Inspect what WordPress now believes about the plugin.
wp eval '$t = get_site_transient( "update_plugins" ); var_export( array(
    "response"  => isset( $t->response[ ICC_GG_WORDPRESS_SUPER_CACHE_BASENAME ] ) ? $t->response[ ICC_GG_WORDPRESS_SUPER_CACHE_BASENAME ] : null,
    "no_update" => isset( $t->no_update[ ICC_GG_WORDPRESS_SUPER_CACHE_BASENAME ] ),
) );'
```

`check_for_updates()` returns `state=update` (newer release found), `state=current` (already latest) or
`state=error` (GitHub unreachable — the failure is cached for one hour and cleared by `flush_cache()`).
Exactly one of `response` / `no_update` must be set for the plugin, and after upgrading the stale entry must
be gone.

In the browser:

1. **Plugins → Installed Plugins → Check for updates** redirects back to the plugin list with a notice;
   with an older version installed the row also gains WordPress' own "new version available" link.
2. **Update now** from the notice (or from the settings footer) upgrades in place and does not create a
   second plugin folder — confirm with `ls wp-content/plugins`.
3. Set `WP_HTTP_BLOCK_EXTERNAL` in `wp-config.php` (or block `api.github.com`) and check again: the notice
   must report that GitHub could not be reached instead of silently doing nothing.
4. Upgrade the release asset by hand and confirm the extracted folder is `icc-gg-wordpress-super-cache/`:

```bash
unzip -l wp-content/upgrade/icc-gg-wordpress-super-cache.zip | head
```

## WP-CLI smoke tests

```bash
wp icc-gg-wordpress-super-cache status
wp icc-gg-wordpress-super-cache page-cache-status
wp icc-gg-wordpress-super-cache page-cache-enable
wp icc-gg-wordpress-super-cache page-cache-purge
wp icc-gg-wordpress-super-cache page-cache-preload
wp cron event run --due-now
wp icc-gg-wordpress-super-cache varnish-status
wp icc-gg-wordpress-super-cache varnish-test
wp icc-gg-wordpress-super-cache cloudfront-status
wp icc-gg-wordpress-super-cache images-optimize --limit=2
wp plugin update --dry-run icc-gg-wordpress-super-cache
```

## Recreating the test environment

No Docker files are kept in the repository. When integration testing is needed, save the compose file below as
`compose.e2e.yml` in the repository root (already listed in `.gitignore`) and remove it when finished. It uses
the fixtures under `tests/e2e/` (`nginx.conf`, `varnish.vcl`, `uploads.ini`) and current stable base images.

```yaml
name: icc-gg-super-cache-e2e

services:
  db:
    image: mariadb:12.3.4
    restart: unless-stopped
    environment:
      MARIADB_ROOT_PASSWORD: ${MYSQL_ROOT_PASSWORD:-root-secret}
      MARIADB_DATABASE: ${MYSQL_DATABASE:-wordpress}
      MARIADB_USER: ${MYSQL_USER:-wordpress}
      MARIADB_PASSWORD: ${MYSQL_PASSWORD:-wordpress-secret}
    volumes:
      - db:/var/lib/mysql
    healthcheck:
      test: ["CMD", "healthcheck.sh", "--connect", "--innodb_initialized"]
      interval: 10s
      timeout: 5s
      retries: 10

  wordpress:
    image: wordpress:php8.6-fpm-alpine
    restart: unless-stopped
    depends_on:
      db:
        condition: service_healthy
    environment:
      WORDPRESS_DB_HOST: db:3306
      WORDPRESS_DB_NAME: ${MYSQL_DATABASE:-wordpress}
      WORDPRESS_DB_USER: ${MYSQL_USER:-wordpress}
      WORDPRESS_DB_PASSWORD: ${MYSQL_PASSWORD:-wordpress-secret}
      WORDPRESS_DEBUG: 1
      WORDPRESS_CONFIG_EXTRA: |
        define( 'WP_CACHE', true );
        define( 'ICC_GG_SUPER_CACHE_ALLOW_WP_CONFIG_EDIT', false );
        define( 'ICC_GG_SUPER_CACHE_VARNISH_HOST', 'varnish' );
        define( 'ICC_GG_SUPER_CACHE_VARNISH_PORT', 80 );
        define( 'ICC_GG_SUPER_CACHE_VARNISH_KEY', 'dev-purge-key' );
        define( 'WP_DEBUG_LOG', '/var/www/html/wp-content/debug.log' );
    volumes:
      - wordpress:/var/www/html
      - .:/var/www/html/wp-content/plugins/icc-gg-wordpress-super-cache
      - ./tests/e2e/uploads.ini:/usr/local/etc/php/conf.d/uploads.ini:ro
      - nginx_cache:/var/cache/nginx/wordpress

  nginx:
    image: nginx:1.30-alpine
    restart: unless-stopped
    depends_on:
      - wordpress
    ports:
      - "${HTTP_PORT:-8080}:80"
    volumes:
      - wordpress:/var/www/html:ro
      - ./tests/e2e/nginx.conf:/etc/nginx/conf.d/default.conf:ro
      - nginx_cache:/var/cache/nginx/wordpress

  varnish:
    image: varnish:7.7.3-alpine
    restart: unless-stopped
    depends_on:
      - nginx
    environment:
      VARNISH_SIZE: 64M
    ports:
      - "${VARNISH_PORT:-6081}:80"
    volumes:
      - ./tests/e2e/varnish.vcl:/etc/varnish/default.vcl:ro

  # Creates the nginx cache zone with permissive ownership so both nginx and
  # PHP-FPM can use it. Development convenience only.
  nginx-cache-init:
    image: alpine:3.25
    command: ["sh", "-c", "mkdir -p /var/cache/nginx/wordpress && chmod -R 0777 /var/cache/nginx/wordpress"]
    volumes:
      - nginx_cache:/var/cache/nginx/wordpress

  cli:
    image: wordpress:cli-php8.6
    profiles: ["cli"]
    depends_on:
      db:
        condition: service_healthy
    user: "82:82"
    environment:
      WORDPRESS_DB_HOST: db:3306
      WORDPRESS_DB_NAME: ${MYSQL_DATABASE:-wordpress}
      WORDPRESS_DB_USER: ${MYSQL_USER:-wordpress}
      WORDPRESS_DB_PASSWORD: ${MYSQL_PASSWORD:-wordpress-secret}
    volumes:
      - wordpress:/var/www/html
      - .:/var/www/html/wp-content/plugins/icc-gg-wordpress-super-cache

volumes:
  db:
  wordpress:
  nginx_cache:
```

## Screenshots

The admin screens in [`docs/screenshots`](screenshots/README.md) were captured from a local end-to-end
environment like the one above, so they can be regenerated after a UI change:

1. Start the test environment and add a few posts plus a handful of media library images.
2. Enable the backend you want to document. The single-backend rule is on by default, so capture the **Page
   Cache**, **Varnish Cache** and **nginx FastCGI** tabs in separate passes; force a conflict by defining
   `ICC_GG_SUPER_CACHE_NGINX_ENABLED` in `wp-config.php` if you need the warning screenshot, and tick
   **Allow more than one page cache backend** for the stacked-layers screenshot. The **CloudFront (AWS)**
   tab is not captured because it needs a real distribution and credentials, and the stack runs without an
   AWS account.
3. Warm the cache by requesting a few front-end pages, then flush the one minute stats transient
   (`wp eval 'ICC_GG_WordPress_Super_Cache_Local_Cache::instance()->flush_stats_cache();'`) so the tab shows
   current numbers.
4. Capture at 1440 CSS pixels wide with a device scale factor of 2, following
   [`docs/screenshots/README.md`](screenshots/README.md).

Varnish reports its own headers only when the site URL is reachable from PHP. Inside Docker the published
port is not, so run the probe through a bridge that forwards the site URL to the Varnish service (for
example `socat TCP-LISTEN:<site-port>,fork,reuseaddr TCP:varnish:80` in the WordPress network namespace),
otherwise **Test Connection** correctly falls back to "purge accepted, headers not visible".

## Selective flush and translations

Validate the prefix and catalog changes before a release:

```bash
# Prefix allow-list, generation, origin detection and drop-in parity.
php tests/key-prefix.php

# AWS Signature Version 4 for CloudFront, checked against the published
# get-vanilla vector (no AWS account needed).
php tests/cloudfront-signer.php

# Ad-hoc resolve()/selective_flush_enabled() check.
php -r 'define("ABSPATH", "/tmp/"); define("DB_NAME", "demo"); $GLOBALS["table_prefix"] = "wp_"; require "includes/class-key-prefix.php"; $c = "ICC_GG_WordPress_Super_Cache_Key_Prefix"; echo $c::resolve(), PHP_EOL; echo var_export($c::selective_flush_enabled(), true), PHP_EOL;'

# Every catalog must compile without format-string errors.
for po in languages/*.po; do msgfmt --check -o "${po%.po}.mo" "$po" || exit 1; done
```

The **Orphan Images** tab is fully translated in every bundled catalog, so it doubles as a smoke test:
switch the site language to `fr_FR`, `es_MX`, `pt_BR`, `zh_CN`, `hi_IN` and `ar` and confirm the tab
reads from the catalog — the explanation, the summary labels (`Files Inspected:`,
`Kept Because Referenced:`, `Scanned:`), the table headers and the two deletion confirmations must all be
translated, and the plural strings (`%1$s image (%2$s)`, `Deleted %1$s orphan image …`) must use the form
count of the catalog (`ar` has six, `zh_CN` one, the rest two).

On the **Redis Object Cache** tab:

1. With no `WP_REDIS_SELECTIVE_FLUSH` in `wp-config.php`, the checkbox must be enabled and editable; unchecking it must show the red warning and, after saving, `wp_cache_flush()` must run `FLUSHDB`.
2. Define `WP_REDIS_SELECTIVE_FLUSH` as `true` or `false`: the checkbox must be disabled and the screen must explain that the value is read-only.
3. Define `WP_REDIS_PREFIX` with spaces or special characters (for example `demo*{site}`, `host:8080` or `<>##`): the screen must show an alphanumeric prefix (`demosite`, `host8080`, or the generated prefix when nothing usable remains), the `(from WP_REDIS_PREFIX)` origin and the warning about removed characters. A selective flush must delete only keys that start with the sanitized prefix.
4. Remove `WP_REDIS_PREFIX`: the screen must show an auto-generated `icc<hash>` prefix (12 hexadecimal characters, no punctuation) and selective flush must keep working.
5. Define `WP_CACHE_KEY_SALT` without `WP_REDIS_PREFIX`: the screen must show the sanitized value with `(from WP_CACHE_KEY_SALT)`, and **Diagnostics → Key Prefix Source** must report `Defined (WP_CACHE_KEY_SALT)`. The `WP_CACHE_KEY_SALT` constant row must show the sanitized value plus a `(sanitized; original length N)` marker.
6. Reproduce a host-injected salt with either reported value (`<$iIZ^o2xAd4-a>Ub3Vp4mYL0%oMZ1Xlo6dOCzJ:…` or ``bvCxv3~uT&TM~P1Mp837OS6=9cyC3M<yD`r;ZK0Ac:…``) as `WP_REDIS_PREFIX` and as the `WP_REDIS_PREFIX` environment variable: the effective prefix must contain only letters and digits, `redis-cli --scan` must show no key starting with a punctuation prefix, and `wp cache flush` must stay scoped to the sanitized prefix. `php tests/key-prefix.php` pins the exact expected values.
7. Switch the site language to each bundled locale and confirm the Redis tab is translated; for Arabic confirm `<html dir="rtl">` and the `rtl` body class.

## Manual checks before a release

- Enable the page cache on a site where `wp-config.php` is **not** writable: the must-use plugin loader
  must be installed and `bootstrap_mode()` must report `mu-plugin`.
- Delete the backup with **Revert wp-config.php Backup** and confirm the site still serves pages.
- Truncate `advanced-cache.php` (keep the header) and confirm `loaders_are_stale()` is true, the tab reports
  *Damaged or unreadable* and the loader is rewritten on the next admin request.
- Keep a foreign `advanced-cache.php` in place and confirm enabling the page cache still refuses to replace
  it, while **Write / Rewrite advanced-cache.php** does replace it and keeps a backup.
- Disable the page cache and confirm `advanced-cache.php` and the must-use plugin loader are removed.
- Trigger a post update and confirm exactly one purge per enabled backend (`wp-content/debug.log`).
- Run **Check for updates** twice in a row: both runs must reach GitHub (no 12 hour cache) and the second
  run must not leave a stale "update available" row behind after the plugin was upgraded.
- Upload the `icc-gg-wordpress-super-cache.zip` asset on a clean site: after "Plugin installed successfully" the
  **Activate Plugin** link must point at `icc-gg-wordpress-super-cache/icc-gg-wordpress-super-cache.php` and
  activation must succeed. The drop-in templates live in `includes/dropins/`, so WordPress's plugin scanner
  must never offer *"The plugin does not have a valid header."* for `includes/advanced-cache.php`.
- Check the **Diagnostics** tab for the page cache, Varnish Cache, nginx FastCGI and image optimizer sections.
