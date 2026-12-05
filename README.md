# ICC.gg WordPress Super Cache

A WordPress plugin that provides a persistent object cache backend powered by Redis®¹, four page cache backends (local PHP page cache, Varnish Cache, AWS CloudFront and nginx FastCGI) that are mutually exclusive by default, and a media library image optimizer. It supports Predis, PhpRedis, Relay, replication, sentinels, clustering and WP-CLI.

<!-- buttons -->
[![Stars](https://img.shields.io/github/stars/ivancarlosti/wordpressiccsupercache?label=⭐%20Stars&color=gold&style=flat)](https://github.com/ivancarlosti/wordpressiccsupercache/stargazers)
[![Watchers](https://img.shields.io/github/watchers/ivancarlosti/wordpressiccsupercache?label=Watchers&style=flat&color=red)](https://github.com/sponsors/ivancarlosti)
[![Forks](https://img.shields.io/github/forks/ivancarlosti/wordpressiccsupercache?label=Forks&style=flat&color=ff69b4)](https://github.com/sponsors/ivancarlosti)
[![Downloads](https://img.shields.io/github/downloads/ivancarlosti/wordpressiccsupercache/total?label=Downloads&color=success)](https://github.com/ivancarlosti/wordpressiccsupercache/releases)
[![GitHub commit activity](https://img.shields.io/github/commit-activity/m/ivancarlosti/wordpressiccsupercache?label=Activity)](https://github.com/ivancarlosti/wordpressiccsupercache/pulse)
[![GitHub Issues](https://img.shields.io/github/issues/ivancarlosti/wordpressiccsupercache?label=Issues&color=orange)](https://github.com/ivancarlosti/wordpressiccsupercache/issues)  
[![License](https://img.shields.io/github/license/ivancarlosti/wordpressiccsupercache?label=License)](LICENSE)
[![GitHub last commit](https://img.shields.io/github/last-commit/ivancarlosti/wordpressiccsupercache?label=Last%20Commit)](https://github.com/ivancarlosti/wordpressiccsupercache/commits)
[![Security](https://img.shields.io/badge/Security-View%20Here-purple)](https://github.com/ivancarlosti/wordpressiccsupercache/security)
[![Code of Conduct](https://img.shields.io/badge/Code%20of%20Conduct-2.1-4baaaa)](https://github.com/ivancarlosti/wordpressiccsupercache?tab=coc-ov-file)
<!-- endbuttons -->

![Settings → Super Cache, Page Cache tab](docs/screenshots/admin-overview.png)

## Features

- **Redis Object Cache Backend** — A drop-in [`object-cache.php`](includes/dropins/object-cache.php:1) replacement that stores WordPress object cache data in Redis
- **Multiple Clients** — Works with [Predis](https://github.com/predis/predis/) (bundled), [PhpRedis (PECL)](https://github.com/phpredis/phpredis) and [Relay](https://relaycache.com)
- **High Availability** — Supports replication, sentinels, clustering and sharding
- **One-Click Management** — Enable, disable, flush and update the object cache drop-in from **Settings → Super Cache**
- **Selective Flush by Default** — `wp_cache_flush()` deletes only keys that belong to this site instead of running `FLUSHDB`, so a shared Redis database is not wiped by other sites. The behaviour can be changed on the **Redis Object Cache** tab or forced in `wp-config.php`
- **Translations & RTL** — English fallback plus `pt-BR`, `es-MX`, `fr-FR`, `zh-CN`, `hi-IN` and `ar-SA` (right-to-left); the plugin name stays `ICC.gg WordPress Super Cache` in every locale
- **Local Page Cache** — Store pages as static HTML in `wp-content` and serve them before WordPress boots, configured on its own tab with clear cache, purge by URL and preload
- **Recoverable Loader** — Report the state of `advanced-cache.php` and rewrite it on demand, with a backup, when the file is missing, damaged, outdated or owned by another plugin
- **Varnish Cache Support** — Send `PURGE`/`BAN` requests to a Varnish instance, test the connection and copy the matching VCL snippets (purges and exclusions)
- **AWS CloudFront Invalidation** — Invalidate a CloudFront distribution with the AWS API signed directly by the plugin (no SDK), throttle bursts, purge single URLs and send the `Cache-Control` header CloudFront needs
- **nginx FastCGI Page Cache** — Purge a FastCGI, Proxy or uWSGI cache zone automatically or manually, with an nginx snippet generated from your exclusions
- **One Page Cache by Default** — The local, Varnish Cache, CloudFront and nginx FastCGI backends are mutually exclusive unless you tick **Allow more than one page cache backend**, so a page is never cached twice by accident
- **Image Optimizer** — Compress the media library, cap image dimensions and file size, and store new uploads as WebP; formats are detected at runtime
- **Orphan Images Scanner** — List the image files left in the uploads folder without an attachment, sort them by name, size or date, and delete them one by one or in one confirmed click
- **Metrics Dashboard** — Track hit ratio, hits, misses, cache size, calls and response time with charts
- **Diagnostics** — Inspect the Redis server, client, connection and key configuration
- **Dashboard Widget** — View cache performance directly from the WordPress dashboard
- **Admin Bar Integration** — A **Super Cache** menu split into a black flush block (Redis, Page Cache, Varnish Cache, CloudFront and nginx FastCGI), a gray settings block and a stats block with the counters of every enabled cache
- **Query Monitor Integration** — Inspect cache activity with the Query Monitor plugin
- **WP-CLI Support** — Enable, disable, update and inspect the object cache from the command line
- **Multisite Support** — Network-aware settings and cache groups
- **Graceful Degradation** — Optionally fall back to the default cache when Redis is unreachable

## Screenshots

Every image below is a real capture of **Settings → Super Cache** on WordPress 7.1.4 with PHP 8.3, six
images in the media library, Varnish 7.5 in front of the site and the local page cache warmed by real
traffic. The files live in [`docs/screenshots`](docs/screenshots), together with
[instructions to regenerate them](docs/screenshots/README.md).

| | |
|---|---|
| **Page Cache** — loader state, `advanced-cache.php` status, `WP_CACHE`, cached pages and size, expiry, behaviour, prefilled exclusions, clear cache and maintenance<br><img src="docs/screenshots/admin-page-cache.png" alt="Page Cache tab" width="440"> | **Varnish Cache** — purge endpoint plus a passing connection test with the headers it received and the VCL snippets to paste<br><img src="docs/screenshots/admin-varnish.png" alt="Varnish Cache tab" width="440"> |
| **nginx FastCGI** — cache zone, auto purge and the FastCGI configuration, including the generated exclusion bypasses<br><img src="docs/screenshots/admin-nginx.png" alt="nginx FastCGI tab" width="440"> | **Optimize Images** — library progress, formats detected at runtime, quality, dimensions, size cap and the batch optimizer<br><img src="docs/screenshots/admin-images.png" alt="Optimize Images tab" width="440"> |
| **One page cache at a time** — a second backend forced on by a `wp-config.php` constant is reported instead of silently fighting the active one<br><img src="docs/screenshots/admin-conflict.png" alt="Page cache conflict notice" width="440"> | **Admin bar** — flush actions for every enabled backend, a shortcut to each tab and a stats row per cache<br><img src="docs/screenshots/admin-bar.png" alt="Admin bar cache actions" width="440"> |

## Requirements

- WordPress 5.0+
- PHP 8.2+
- A running Redis server (for the Redis module)
- Varnish 4+ (optional, for the Varnish Cache module)
- An AWS account with a CloudFront distribution (optional, for the CloudFront module)
- nginx with `fastcgi_cache_path` or `proxy_cache_path` (optional, for the nginx FastCGI module)
- GD or Imagick (optional, for the image optimizer)
- One of the following clients:
  - [Predis](https://github.com/predis/predis/) (bundled with the plugin)
  - [PhpRedis](https://github.com/phpredis/phpredis) (PECL extension)
  - [Relay](https://relaycache.com) (extension)

## Installation

1. Download the plugin or clone this repository into `/wp-content/plugins/`
2. Activate the plugin through the WordPress admin panel
3. Go to **Settings → Super Cache** to configure and enable the object cache

## Updating

The plugin updates itself from [GitHub Releases](https://github.com/ivancarlosti/wordpressiccsupercache/releases):

1. Open **Plugins → Installed Plugins** and click **Check for updates** in the plugin row. That link performs a
   real, forced request to the GitHub API — the 12 hour release cache is bypassed, so the answer is fresh.
2. The result is reported in a notice: a newer release offers **Update now** (the native WordPress upgrader)
   plus a link to the release notes, otherwise the plugin confirms you are already running the latest version.
3. Nothing else changes: updates also show up in **Dashboard → Updates**, work with
   `wp plugin update icc-gg-wordpress-super-cache` and can be applied automatically by WordPress cron.
4. Use the `icc-gg-wordpress-super-cache.zip` asset when updating by hand — it extracts into the expected
   plugin folder. The other archives in a release (`wordpressiccsupercache-<version>.zip`, the generated
   source archive) extract into a versioned folder and would install as a *second* copy.

The **Check for updates** link in the settings footer reports the cached result, and when GitHub cannot be
reached the last known answer is kept while retries are throttled for one hour.


1. Activate the plugin and open **Settings → Super Cache**
2. (Optional) Define your connection settings in `wp-config.php` — see the [Configuration](#configuration) section below
3. Click **Enable Object Cache** to install the `object-cache.php` drop-in
4. Verify the status shows **Connected** in the **Redis Object Cache** tab
5. (Optional) Open the **Page Cache** tab to enable the local PHP page cache, or the **Varnish Cache** / **CloudFront (AWS)** / **nginx FastCGI** tabs to enable one of the other page cache backends
6. (Optional) Open the **Optimize Images** tab to compress the media library

The plugin defaults to connecting to `127.0.0.1:6379` with database `0` when no connection constants are defined.

## Translations

The plugin ships its own catalogs in [`languages`](languages). English (`en-US`) is the source language and the fallback; the following locales are bundled:

| Code | WordPress locale | Notes |
|---|---|---|
| `en-US` | `en_US` | Fallback language |
| `pt-BR` | `pt_BR` | |
| `es-MX` | `es_MX` | |
| `fr-FR` | `fr_FR` | |
| `zh-CN` | `zh_CN` | Mandarin (Simplified) |
| `hi-IN` | `hi_IN` | |
| `ar-SA` | `ar` | Right-to-left; sets `dir="rtl"` on `<html>` and the `rtl` admin body class |

The locale is selected by **Settings → General → Site Language** (or the per-user language). Arabic variants (`ar_SA`, `ar_AE`, …) use the `ar` catalog. The tab labels and the Redis settings, including the selective-flush control, are translated; technical names such as `WP_REDIS_PREFIX`, `SCAN` and `FLUSHDB` are intentionally kept as-is.

To update a catalog, edit the matching `.po` file and rebuild the `.mo` file:

```bash
msgfmt --check -o languages/icc-gg-wordpress-super-cache-pt_BR.mo \
  languages/icc-gg-wordpress-super-cache-pt_BR.po
```

The source template is [`languages/icc-gg-wordpress-super-cache.pot`](languages/icc-gg-wordpress-super-cache.pot).

## Configuration

All settings can be defined as PHP constants in `wp-config.php` for added security and CI/CD support.

### Connection

| Constant | Description | Default |
|---|---|---|
| `WP_REDIS_HOST` | The Redis server hostname or IP address | `127.0.0.1` |
| `WP_REDIS_PORT` | The Redis server port | `6379` |
| `WP_REDIS_DATABASE` | The Redis database index | `0` |
| `WP_REDIS_PASSWORD` | The Redis password (optional) | `null` |
| `WP_REDIS_USERNAME` | The Redis ACL username (optional) | `null` |
| `WP_REDIS_SCHEME` | The connection scheme (`tcp`, `unix`, `tls`, `rediss`, etc.) | `tcp` |
| `WP_REDIS_PATH` | The socket path when using a Unix socket | `null` |
| `WP_REDIS_TIMEOUT` | Connection timeout in seconds | `1` |
| `WP_REDIS_READ_TIMEOUT` | Read timeout in seconds | `1` |
| `WP_REDIS_RETRY_INTERVAL` | Retry interval in milliseconds | `null` |

### Replication, Clustering & Sharding

| Constant | Description |
|---|---|
| `WP_REDIS_SERVERS` | Array of servers for replication (e.g., `['tcp://127.0.0.1:6379', 'tcp://127.0.0.1:6380']`) |
| `WP_REDIS_SHARDS` | Array of shard groups for client-side sharding |
| `WP_REDIS_CLUSTER` | Array of cluster nodes for Redis Cluster |
| `WP_REDIS_SENTINEL` | Array of sentinel nodes for high availability |

### Keys & Expiration

| Constant | Description | Default |
|---|---|---|
| `WP_REDIS_PREFIX` | Key prefix for this site's cache. Only letters and digits are kept; every other character (Redis glob metacharacters, whitespace, `:`, `-`, `_`, punctuation) is removed automatically, so a host-injected random salt cannot reach Redis keys. When neither this constant nor `WP_CACHE_KEY_SALT` is defined, a stable prefix is generated from the site's database and installation path | Generated |
| `WP_REDIS_SELECTIVE_FLUSH` | Flush only keys with the effective site prefix. Defaults to `true`; set it to `false` only when Redis is dedicated to this site. Defining it makes the setting read-only on the Redis tab | `true` |
| `WP_REDIS_MAXTTL` | Maximum time-to-live for cache keys, in seconds | — |

### Selective flush and key prefixes

Every key is stored as `<prefix><blog>:<group>:<key>`, where `<blog>` is `$table_prefix` on a single site or the blog ID on multisite. The plugin does **not** derive the prefix from `wp:options:alloptions` or from existing Redis keys: the `wp:`/`id:` part is just the WordPress table prefix appended after the configured prefix.

`wp_cache_flush()` is **selective by default**. It scans and deletes only keys that start with the effective site prefix:

- The value comes from `WP_REDIS_PREFIX`, `WP_CACHE_KEY_SALT`, the `WP_REDIS_PREFIX` environment variable, or Cloudways' `HTTP_X_APP_USER`.
- Only letters and digits are kept in the prefix: glob metacharacters (`*`, `?`, `[`, `]`, `{`, `}`, `(`, `)`, `|`), whitespace, `:`, `-`, `_` and any other punctuation are removed before the prefix is used, so it cannot turn into a wider `SCAN` pattern.
- When no prefix is configured, a stable per-site prefix (`icc` + hash of database name and installation path) is generated. The generated value is alphanumeric, so it passes the same rule unchanged.
- If `WP_REDIS_SELECTIVE_FLUSH` is defined in `wp-config.php` (or the environment), the checkbox on the **Redis Object Cache** tab is read-only. Otherwise the tab stores the preference, defaulting to `true`.
- Setting it to `false` makes `wp_cache_flush()` run `FLUSHDB`, deleting **every key in the Redis database**, including keys from other sites that share it. Only use this when Redis is dedicated to the site.
- `wp_cache_flush_group()` always deletes only the requested group and is scoped to the current site. On multisite, global groups are shared by the network, while every other group belongs to the current blog.
- On multisite, the key prefix is shared by the whole network, so `wp_cache_flush()` clears the object cache of every blog in the network while still leaving other installations that share the same Redis database untouched.

Changing the effective prefix — because characters were sanitized, because 2.1.1 replaced the `icc…-` generated namespace from 2.1.0, or because a prefix is generated for the first time — starts a new key namespace. Keys written under the previous prefix are no longer read and expire according to their TTL, so expect one round of cache misses after upgrading a site whose prefix contained special characters.

### Groups

| Constant | Description |
|---|---|
| `WP_REDIS_GLOBAL_GROUPS` | Array of groups that are shared across a multisite network |
| `WP_REDIS_IGNORED_GROUPS` | Array of groups that are ignored by Redis |
| `WP_REDIS_UNFLUSHABLE_GROUPS` | Array of groups that are not flushed on `wp_cache_flush()` |

### Behavior

| Constant | Description |
|---|---|
| `WP_REDIS_CLIENT` | Force the Redis client (`predis`, `phpredis` or `relay`) |
| `WP_REDIS_DISABLED` | Disable the object cache entirely when set to `true` |
| `WP_REDIS_GRACEFUL` | Fail gracefully to the default cache when Redis is unreachable |
| `WP_REDIS_DISABLE_DROPIN_BANNERS` | Hide drop-in related admin notices |
| `WP_REDIS_DISABLE_DROPIN_AUTOUPDATE` | Disable automatic drop-in updates |
| `WP_REDIS_DISABLE_DROPIN_CHECK` | Skip filesystem write checks for the drop-in |
| `WP_REDIS_DISABLE_ADMINBAR` | Hide the admin bar menu item |
| `WP_REDIS_DISABLE_COMMENT` | Disable the HTML performance comment in the page source |
| `WP_REDIS_MANAGER_CAPABILITY` | Override the capability required to manage Redis |
| `WP_REDIS_SSL_CONTEXT` | SSL context options for TLS connections |
| `WP_REDIS_FLUSH_TIMEOUT` | Read timeout in seconds used when flushing the cache | `5` |

Example:

```php
define( 'WP_REDIS_HOST', '127.0.0.1' );
define( 'WP_REDIS_PORT', 6379 );
define( 'WP_REDIS_DATABASE', 0 );
define( 'WP_REDIS_PASSWORD', 'your-redis-password' );
define( 'WP_REDIS_CLIENT', 'phpredis' );
define( 'WP_REDIS_PREFIX', 'mysite' );
define( 'WP_REDIS_MAXTTL', 86400 );
define( 'WP_REDIS_GRACEFUL', true );
```

## nginx FastCGI Page Cache

The plugin can purge the directory used by nginx's `fastcgi_cache_path`, `proxy_cache_path` or `uwsgi_cache_path`. The module is fully independent from the Redis object cache: it can be enabled on its own, configured on the **nginx FastCGI** tab and purged manually at any time.

### nginx FastCGI constants

| Constant | Description | Default |
|---|---|---|
| `ICC_GG_SUPER_CACHE_NGINX_ENABLED` | Force the nginx FastCGI module on or off | Stored setting |
| `ICC_GG_SUPER_CACHE_NGINX_PATH` | Absolute path of the cache zone directory | Stored setting |
| `ICC_GG_SUPER_CACHE_NGINX_AUTO_PURGE` | Purge the zone automatically when content changes | Stored setting |
| `NGINX_CACHE_PATH` | Legacy alias for the cache zone path | — |

Example:

```php
define( 'ICC_GG_SUPER_CACHE_NGINX_ENABLED', true );
define( 'ICC_GG_SUPER_CACHE_NGINX_PATH', '/var/cache/nginx/example.com' );
define( 'ICC_GG_SUPER_CACHE_NGINX_AUTO_PURGE', true );
```

### Settings form

All three values can also be changed on the **nginx FastCGI** tab, which additionally shows the current status, the number of cached files and the cache size. Values defined as constants take precedence and the matching form field is disabled.

### nginx configuration

The plugin only empties the cache zone; nginx must be configured to store responses in it:

```nginx
# http {} block
fastcgi_cache_path /var/cache/nginx/example.com levels=1:2 keys_zone=icc_gg_super_cache:100m inactive=60m use_temp_path=off;

server {
    set $icc_gg_skip_cache 0;
    if ($request_method = POST) { set $icc_gg_skip_cache 1; }
    if ($query_string != "") { set $icc_gg_skip_cache 1; }
    if ($http_cookie ~* "comment_author|wordpress_|wp-postpass_|wordpress_logged_in_") {
        set $icc_gg_skip_cache 1;
    }

    # The URL exclusions from the Page Cache tab, repeated for nginx.
    if ($request_uri ~* "^/wp-admin") { set $icc_gg_skip_cache 1; }
    if ($request_uri ~* "^/wp-login\.php") { set $icc_gg_skip_cache 1; }
    if ($request_uri ~* "^/wp-json") { set $icc_gg_skip_cache 1; }

    location ~ \.php$ {
        fastcgi_cache icc_gg_super_cache;
        fastcgi_cache_key "$scheme$request_method$host$request_uri";
        fastcgi_cache_valid 200 301 302 60m;
        fastcgi_cache_bypass $icc_gg_skip_cache;
        fastcgi_no_cache $icc_gg_skip_cache;
        add_header X-FastCGI-Cache $upstream_cache_status;
    }
}
```

The tab renders this block with the stored path and the current exclusions already expanded. nginx answers before PHP runs, so the [Page Cache exclusions](#exclusions-across-backends) have to be repeated here. See [docs/nginx.md](docs/nginx.md).

Automatic purges run on `save_post`, `edit_post`, `delete_post`, `wp_trash_post`, `clean_post_cache`, comment and trackback actions, `switch_theme`, `wp_update_nav_menu` and `edit_user_profile_update`. Post types can be excluded with the `icc_gg_wordpress_super_cache_nginx_excluded_post_types` filter.

## Page Cache Backends

The plugin ships four page cache backends and only one of them can be enabled at a time:

| Backend | Tab | What it does |
|---|---|---|
| Local PHP page cache | **Page Cache** | Serves cached HTML from `wp-content` before WordPress boots |
| Varnish Cache | **Varnish Cache** | Purges an HTTP cache in front of the site with `PURGE` or `BAN` |
| CloudFront (AWS) | **CloudFront (AWS)** | Creates AWS invalidations for a CloudFront distribution and sends its `Cache-Control` header |
| nginx FastCGI | **nginx FastCGI** | Purges a `fastcgi_cache_path`, `proxy_cache_path` or `uwsgi_cache_path` zone |

See the [screenshots](#screenshots) for what each tab looks like once it is enabled.

Every page cache tab shows its own status, its own settings and its own clear cache action, and the admin
bar grows a **Clear Page Cache** / **Purge Varnish Cache** / **Purge CloudFront Cache** / **Purge nginx
FastCGI Cache** entry for each backend that is enabled. Trying to enable a second backend is rejected with
a message naming the backend that is already active — nothing is ever disabled behind your back.

Sites that intentionally run CloudFront in front of the local page cache, or Varnish in front of nginx,
can stack the layers: tick **Allow more than one page cache backend** on the **Page Cache** tab. The rule
stays on by default, and while it is off every backend keeps its own status, settings, flush action and
statistics. A filter can force either way:

```php
add_filter( 'icc_gg_wordpress_super_cache_page_cache_exclusive', '__return_false' );
```

The enabled backends are stored in the `icc_gg_wordpress_super_cache_page_cache` option, together with the
primary one, which can be forced with `ICC_GG_SUPER_CACHE_PAGE_CACHE` (`local`, `varnish`, `cloudfront` or
`nginx`).

### Exclusions across backends

The **Page Cache** tab owns the exclusion list and ships it prefilled with the WordPress paths that should
never be cached (`/wp-admin`, `/wp-login.php`, `/wp-json`, `wp-cron.php`, `xmlrpc.php`, feeds, search and
trackbacks). **Restore default exclusions** puts the list back.

Those exclusions are applied by the local PHP engine only. Varnish Cache and nginx FastCGI answer before
WordPress runs, so a hit never reaches the engine and the same paths must be repeated in their own
configuration. `Local_Cache::exclusion_regexes()` compiles the list into PCRE patterns, and both tabs
render snippets generated from it — copy them again after editing the list.

CloudFront is different: the plugin answers the request itself and decides there, with the same patterns,
whether the response may be stored (`Cache-Control: public`) or not (`no-store`). Nothing has to be copied
to AWS.

### Local page cache

Enabling the local page cache writes a standalone engine plus a compiled `config.php` into
`wp-content/icc-gg-page-cache/` and installs one of two loaders:

- `wp-content/advanced-cache.php`, used when `WP_CACHE` is defined. The plugin adds
  `define( 'WP_CACHE', true );` to `wp-config.php` when that is safe: it backs the file up to
  `wp-content/wp-config.icc-gg-backup.php`, writes a temporary file, verifies it and only then replaces
  the original. The **Revert wp-config.php Backup** button restores it.
- `wp-content/mu-plugins/icc-gg-page-cache.php`, installed when `wp-config.php` cannot be edited
  (read-only file, `DISALLOW_FILE_MODS`, non-standard `WP_CONTENT_DIR` or
  `ICC_GG_SUPER_CACHE_ALLOW_WP_CONFIG_EDIT = false`). It cannot fatal when the plugin is deleted.

Enabling never overwrites a loader owned by another plugin: the action reports `foreign_dropin` and leaves
the file untouched. The **Status** table then shows the state of `advanced-cache.php` (*Not installed*,
*Up to date*, *Outdated*, *Damaged or unreadable*, *Installed by another plugin*) and the **Maintenance**
section offers **Write / Rewrite advanced-cache.php**, which backs the current file up to
`wp-content/advanced-cache.icc-gg-backup.php` and writes a working loader even when the file was removed,
truncated or replaced. See [docs/page-cache.md](docs/page-cache.md#writing-or-rewriting-the-loader).

Cached pages live in `wp-content/cache/icc-gg-page-cache/<secret>/<host>/…` as `index.html` plus an
optional `index.html.gz`. Logged-in users, commenters, password protected posts, feeds, searches, 404s,
the REST API and the customizer are never cached, and responses that set cookies or are not `200 text/html`
are skipped. See [docs/page-cache.md](docs/page-cache.md) for the settings, exclusions, preloading and
constants.

```php
define( 'ICC_GG_SUPER_CACHE_LOCAL_ENABLED', true );
define( 'ICC_GG_SUPER_CACHE_LOCAL_AUTO_PURGE', true );
define( 'ICC_GG_SUPER_CACHE_ALLOW_WP_CONFIG_EDIT', false ); // always use the must-use plugin loader
```

### Varnish Cache

The **Varnish Cache** tab configures the purge endpoint (host, port, scheme, timeout), the purge method
(`PURGE` for a single URL, `BAN` for Varnish 4+ patterns), an optional `X-Purge-Key` and automatic
purging. **Test Connection** probes the home page for `X-Varnish`, `Via`, `Age` and `X-Cache` headers and
sends a purge request, and the tab renders two VCL snippets: the one that accepts those requests and the
one that repeats the page cache exclusions plus the cookie/`Authorization` bypasses. See
[docs/varnish.md](docs/varnish.md).

```php
define( 'ICC_GG_SUPER_CACHE_VARNISH_ENABLED', true );
define( 'ICC_GG_SUPER_CACHE_VARNISH_HOST', '127.0.0.1' );
define( 'ICC_GG_SUPER_CACHE_VARNISH_PORT', 6081 );
define( 'ICC_GG_SUPER_CACHE_VARNISH_KEY', 'change-me' );
```

### CloudFront (AWS)

The **CloudFront (AWS)** tab invalidates a distribution through the CloudFront API. The plugin signs every
request itself (AWS Signature Version 4), so no AWS SDK is bundled. It configures the distribution id, the
access key pair (plus an optional session token), the invalidation paths (`/*` by default, or the changed
URL only), a throttle that merges a burst of edits into one invalidation, the max-age and automatic
purging. **Test Connection** reads the distribution, lists its invalidations and creates one real
invalidation, reporting the `InProgress`/`Completed` status instead of claiming an instant purge.

The same tab sends `Cache-Control: public, max-age=…, s-maxage=…` to anonymous visitors, because CloudFront
stores nothing otherwise, and `no-store` to logged-in users, commenters, feeds, previews, 404s, searches
and the excluded paths. With the local page cache in front, the header is compiled into the engine
configuration, so a cache hit is stored at the edge too. See [docs/cloudfront.md](docs/cloudfront.md) for
the IAM policy, the distribution requirements and the troubleshooting table.

```php
define( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_ENABLED', true );
define( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_DISTRIBUTION_ID', 'E1PA6795UKMFR9' );
define( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_ACCESS_KEY_ID', 'AKIA…' );
define( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_SECRET_ACCESS_KEY', '…' );
```

## Image Optimizer

The **Optimize Images** tab compresses the media library in batches, caps image dimensions and file size,
keeps a backup of every original in `wp-content/icc-gg-image-backups` and can store new JPEG/PNG uploads
as WebP. Formats are discovered at runtime with `wp_image_editor_supports()`, so a server without WebP or
AVIF support simply does not offer them. See [docs/image-optimizer.md](docs/image-optimizer.md) and the
[screenshot](#screenshots) of a half optimized library.

## Orphan Images

The **Orphan Images** tab goes the other way: it walks the uploads folder of a site and lists the image
files that no attachment points at — the leftovers of deleted attachments, failed uploads and files
copied in by hand. The list can be sorted by name, size or date and deleted one file at a time or all at
once, each with its own confirmation dialog. Every deletion is validated again on the server: the path
must stay inside the uploads folder, the file must still be unregistered and its name must not appear in
the content tables. On multisite the tab scans one site at a time from a site selector, and once more
than 100 orphans are found only the 100 largest are listed and the bulk delete is disabled. See
[docs/orphan-images.md](docs/orphan-images.md).

## WP-CLI

The plugin registers the `icc-gg-wordpress-super-cache` command:

```bash
wp icc-gg-wordpress-super-cache status
wp icc-gg-wordpress-super-cache enable
wp icc-gg-wordpress-super-cache disable
wp icc-gg-wordpress-super-cache update-dropin
wp icc-gg-wordpress-super-cache page-cache-status
wp icc-gg-wordpress-super-cache page-cache-enable
wp icc-gg-wordpress-super-cache page-cache-disable
wp icc-gg-wordpress-super-cache page-cache-purge
wp icc-gg-wordpress-super-cache page-cache-purge /about/ '/blog/*'
wp icc-gg-wordpress-super-cache page-cache-preload
wp icc-gg-wordpress-super-cache varnish-status
wp icc-gg-wordpress-super-cache varnish-test
wp icc-gg-wordpress-super-cache varnish-purge
wp icc-gg-wordpress-super-cache images-optimize --limit=10
wp icc-gg-wordpress-super-cache nginx-status
wp icc-gg-wordpress-super-cache nginx-purge
wp icc-gg-wordpress-super-cache cloudfront-status
wp icc-gg-wordpress-super-cache cloudfront-purge
```

To flush the cache from the command line, use the built-in `wp cache flush` command.

## Hooks & Filters

The plugin provides actions and filters for customization. See [`object-cache.php`](includes/dropins/object-cache.php:1) for the complete list including:

**Actions**

- `icc_gg_wordpress_super_cache_enable` — Fired after the object cache is enabled
- `icc_gg_wordpress_super_cache_disable` — Fired after the object cache is disabled
- `icc_gg_wordpress_super_cache_update_dropin` — Fired after the drop-in is updated
- `icc_gg_wordpress_super_cache_delete` — Fired when a key is deleted
- `icc_gg_wordpress_super_cache_get` — Fired when a key is retrieved
- `icc_gg_wordpress_super_cache_get_multiple` — Fired when multiple keys are retrieved
- `icc_gg_wordpress_super_cache_set` — Fired when a key is stored
- `icc_gg_wordpress_super_cache_flush` — Fired when the cache is flushed
- `icc_gg_wordpress_super_cache_flush_group` — Fired when a cache group is flushed
- `icc_gg_wordpress_super_cache_error` — Fired when an error occurs
- `icc_gg_wordpress_super_cache_nginx_cache_purged` — Fired after the nginx FastCGI cache zone was purged

**Page cache, Varnish and image optimizer actions**

- `icc_gg_wordpress_super_cache_page_cache_changed` — Fired after a page cache backend is enabled or disabled (`$active`, `$backend`, `$enabled`)
- `icc_gg_wordpress_super_cache_local_cache_purged` — Fired after the local page cache was purged
- `icc_gg_wordpress_super_cache_varnish_purged` — Fired after a Varnish purge request was accepted (`$url`, `$method`)
- `icc_gg_wordpress_super_cache_cloudfront_purged` — Fired after CloudFront accepted an invalidation (`$paths`, `$id`, `$result`)

**Filters**

- `icc_gg_wordpress_super_cache_expiration` — Modify the expiration of a cache key
- `icc_gg_wordpress_super_cache_get_value` — Modify a value before it is returned
- `icc_gg_wordpress_super_cache_add_non_persistent_groups` — Modify non-persistent groups
- `icc_gg_wordpress_super_cache_validate_dropin` — Modify the drop-in validation state
- `icc_gg_wordpress_super_cache_manager_capability` — Modify the capability required to manage Redis
- `icc_gg_wordpress_super_cache_nginx_purge_actions` — Modify the hooks that trigger an automatic Nginx cache purge
- `icc_gg_wordpress_super_cache_nginx_excluded_post_types` — Exclude post types from triggering an Nginx cache purge
- `icc_gg_wordpress_super_cache_page_cache_exclusive` — Override the **Allow more than one page cache backend** setting (`false` allows several at once)
- `icc_gg_wordpress_super_cache_page_cache_backends` — Modify the registered page cache backends (`slug => label`)
- `icc_gg_wordpress_super_cache_page_cache_purge_actions` — Modify the hooks that trigger a page cache purge
- `icc_gg_wordpress_super_cache_local_cache_config` — Modify the configuration compiled for the page cache engine
- `icc_gg_wordpress_super_cache_local_default_exclude_urls` — Modify the default URL exclusions and what **Restore default exclusions** writes
- `icc_gg_wordpress_super_cache_local_preload_urls` — Modify the URLs queued for preloading
- `icc_gg_wordpress_super_cache_preload_sslverify` — Disable SSL verification for preload requests
- `icc_gg_wordpress_super_cache_varnish_sslverify` — Disable SSL verification for Varnish probe and purge requests
- `icc_gg_wordpress_super_cache_cloudfront_invalidation_paths` — Modify the paths of the next CloudFront invalidation (`$paths`, `$url`)
- `icc_gg_wordpress_super_cache_cloudfront_max_age` — Modify the `max-age`/`s-maxage` sent to CloudFront and compiled into the local page cache configuration
- `icc_gg_wordpress_super_cache_cloudfront_sslverify` — Disable SSL verification for the CloudFront API calls
- `icc_gg_wordpress_super_cache_image_optimizer_mimes` — Modify the image formats offered by the optimizer

## Troubleshooting

Answers to common questions and troubleshooting of common errors can be found in the upstream [Redis Object Cache FAQ](https://github.com/rhubarbgroup/redis-cache/blob/develop/FAQ.md).

¹ Redis is a registered trademark of Redis Ltd. Any rights therein are reserved to Redis Ltd. Any use by ICC.gg WordPress Super Cache is for referential purposes only and does not indicate any sponsorship, endorsement or affiliation between Redis and ICC.gg WordPress Super Cache.

## Credits

**ICC.gg WordPress Super Cache** is maintained by [Ivan Carlos](https://github.com/ivancarlosti).

This plugin is a fork of [Redis Object Cache](https://github.com/rhubarbgroup/redis-cache).

The nginx FastCGI page cache module is derived from the [Nginx Cache](https://wordpress.org/plugins/nginx-cache/) plugin by [Till Krüss](https://till.im), released under the GPLv3.

<!-- footer -->
---

## 🧑‍💻 Consulting and technical support
* For personal support and queries, please submit a new issue to have it addressed.
* For commercial related questions, please [**contact me**][ivancarlos] for consulting costs.

[cc]: https://docs.github.com/en/communities/setting-up-your-project-for-healthy-contributions/adding-a-code-of-conduct-to-your-project
[contributing]: https://docs.github.com/en/articles/setting-guidelines-for-repository-contributors
[security]: https://docs.github.com/en/code-security/getting-started/adding-a-security-policy-to-your-repository
[support]: https://docs.github.com/en/articles/adding-support-resources-to-your-project
[it]: https://docs.github.com/en/communities/using-templates-to-encourage-useful-issues-and-pull-requests/configuring-issue-templates-for-your-repository#configuring-the-template-chooser
[prt]: https://docs.github.com/en/communities/using-templates-to-encourage-useful-issues-and-pull-requests/creating-a-pull-request-template-for-your-repository
[funding]: https://docs.github.com/en/articles/displaying-a-sponsor-button-in-your-repository
[ivancarlos]: https://ivancarlos.me
