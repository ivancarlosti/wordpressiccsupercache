# CloudFront (AWS) page cache

Amazon CloudFront caches HTML at the edge. It has no purge verb: removing an object means creating an
**invalidation** with the CloudFront API. The **CloudFront (AWS)** tab does exactly that, and it also
sends the `Cache-Control` header CloudFront needs before it will cache anything.

The plugin talks to the API directly: `includes/class-cloudfront-signer.php` builds the AWS Signature
Version 4 request, so no AWS SDK, Guzzle or Composer package is added to the plugin.

## How it works

1. A post, comment, menu or theme change triggers the shared page cache purge hooks.
2. The backend builds the invalidation paths: `/*` by default, or the path of the changed URL when
   **Invalidation Paths** is set to *Only the changed URL*.
3. The paths are sent as one `POST /2020-05-31/distribution/{id}/invalidation` request with an
   `<InvalidationBatch>` body, signed with the access key pair.
4. CloudFront answers `201 Created` with an invalidation id and the status `InProgress`; the tab shows
   both, and the invalidation becomes `Completed` a few seconds to a minute later.
5. Simultaneously, `send_headers` adds `Cache-Control: public, max-age=…, s-maxage=…` to anonymous page
   views so the next request is stored at the edge, and `no-store` to everything personal.

## Requirements

- A CloudFront distribution whose origin is this WordPress site.
- An IAM user (or role) able to invalidate that distribution:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Effect": "Allow",
      "Action": [
        "cloudfront:CreateInvalidation",
        "cloudfront:GetInvalidation",
        "cloudfront:ListInvalidations",
        "cloudfront:GetDistribution"
      ],
      "Resource": "arn:aws:cloudfront::ACCOUNT_ID:distribution/DISTRIBUTION_ID"
    }
  ]
}
```

`GetDistribution` and `ListInvalidations` are only used by **Test Connection**; `CreateInvalidation` is
the one a purge needs.

## Distribution settings

| Setting | Value | Why |
|---|---|---|
| Cache policy | `Managed-CachingOptimized` or a custom policy that does **not** forward cookies | Forwarded cookies make CloudFront stop caching; the plugin already marks personal requests `no-store` |
| Minimum TTL | `0` | A higher minimum overrides the `max-age` sent by the plugin |
| Origin | The site itself, with the local page cache enabled | A local cache hit answers from disk without booting WordPress |
| Compress objects automatically | On | The local engine serves `index.html.gz` when the browser accepts gzip |

If the distribution forwards query strings, keep the WordPress query-string settings of the Page Cache
tab in mind: the plugin does not send `Cache-Control` to requests it considers uncacheable, so the
exclusions and the cookie guards win over the distribution configuration.

## Settings

| Setting | Default | Description |
|---|---|---|
| CloudFront Cache | Off | Enables the backend and registers it in the page cache registry |
| Distribution ID | — | For example `E1PA6795UKMFR9`; the `*.cloudfront.net` domain is not accepted |
| Access Key ID | — | IAM access key id |
| Secret Access Key | — | Never printed back; leaving the field empty keeps the stored value |
| Session Token | — | Only for temporary credentials or an assumed role |
| Invalidation Paths | Everything (`/*`) | One path per invalidation, or the changed URL only |
| Throttle | `30` seconds | Merges a burst of edits into a single invalidation, `0` disables it |
| Browser and edge max-age | `600` seconds | Value of the `Cache-Control` header, `0` stops sending it |
| Cache-Control | On | Emit the header described below |
| Timeout | `5` seconds | Timeout of every API call |
| Auto Purge | On | Create an invalidation when content changes |

### Cache-Control behaviour

| Request | Header |
|---|---|
| Anonymous `GET`/`HEAD` of a public page | `public, max-age=600, s-maxage=600` plus `Expires` |
| Logged in visitor, commenter, password protected post | `no-store, private, max-age=0` |
| `POST`, `PUT`, `DELETE`, … | `no-store, private, max-age=0` |
| Feed, search, 404, preview, customizer, robots, trackback | `no-store, private, max-age=0` |
| Path excluded on the **Page Cache** tab or in the built-in list | `no-store, private, max-age=0` |
| `DONOTCACHEPAGE` defined | `no-store, private, max-age=0` |

The exclusions of the **Page Cache** tab are reused as-is: plain paths with `*` wildcards and `regex:`
lines.

When the local page cache is enabled, a hit is answered before WordPress boots, so the CloudFront backend
never runs for it. The engine therefore sends the edge lifetime itself: the CloudFront max-age is compiled
into `wp-content/icc-gg-page-cache/config.php` as `s_maxage` and a hit answers

```
Cache-Control: public, max-age=0, s-maxage=600, must-revalidate
```

so browsers still revalidate (unless **Send browser caching headers with cached pages** is ticked) while
CloudFront keeps the copy for 600 seconds. Saving the CloudFront tab rewrites the engine configuration, so
the two values never drift apart.

## Cost control

CloudFront bills per invalidation path above a monthly allowance. The defaults keep the number low:

- **Invalidation Paths: Everything (`/*`)** — a wildcard path counts as one path, whatever the site size.
- **Throttle: 30 seconds** — a bulk edit, an import or a chain of `save_post` calls creates one
  invalidation instead of dozens. A throttled purge is reported as *Skipped*, not as an error.
- **Manual purge** — the button on the tab, the admin bar entry and `wp ... cloudfront-purge` pass
  `$force = true` and always create an invalidation.
- **Purge a Single URL** — the manual form is capped at 20 URLs and never throttled, so it stays a
  deliberate action.

Only `CreateInvalidation` is billable; `GetDistribution` and `ListInvalidations` are free.

## Test Connection

**Test Connection** runs three checks and stores the result for two minutes in the
`icc_gg_wordpress_super_cache_cloudfront_test` transient:

1. `GetDistribution` — proves the distribution id and the credentials, and shows the distribution status
   and domain name.
2. `ListInvalidations` — proves the read permission and shows the id and status of the last invalidation.
3. `CreateInvalidation` for the configured paths — proves the permission a purge actually needs. This one
   spends a real invalidation.

`wp icc-gg-wordpress-super-cache cloudfront-status` reports the same values without creating anything.

## Constants

```php
define( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_ENABLED', true );
define( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_AUTO_PURGE', true );
define( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_DISTRIBUTION_ID', 'E1PA6795UKMFR9' );
define( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_ACCESS_KEY_ID', 'AKIA…' );
define( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_SECRET_ACCESS_KEY', '…' );
define( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_SESSION_TOKEN', '…' ); // optional
define( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_REGION', 'us-east-1' ); // optional, the CloudFront API is global
```

`ICC_GG_SUPER_CACHE_PAGE_CACHE` (`local`, `varnish`, `cloudfront`, `nginx`) forces the primary backend and
therefore overrides the `enabled` flag of every other backend.

## Filters and actions

- `icc_gg_wordpress_super_cache_cloudfront_invalidation_paths` — the paths of the next invalidation
  (`$paths`, `$url`); return `[ '/*' ]`, a list of paths or a mix of both.
- `icc_gg_wordpress_super_cache_cloudfront_max_age` — the `max-age`/`s-maxage` sent at the origin, and the
  value compiled into the local page cache configuration.
- `icc_gg_wordpress_super_cache_cloudfront_sslverify` — disable certificate verification for the API calls.
- `icc_gg_wordpress_super_cache_cloudfront_purged` — fired after CloudFront accepted an invalidation
  (`$paths`, `$id`, `$result`).

## WP-CLI

```bash
wp icc-gg-wordpress-super-cache cloudfront-status
wp icc-gg-wordpress-super-cache cloudfront-purge
```

## Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| `AccessDenied` | The IAM policy does not allow `cloudfront:CreateInvalidation` on that ARN | Use the `Resource` of the policy above, with the real account id |
| `SignatureDoesNotMatch` | Wrong secret, or a server clock that drifts by more than five minutes | Re-enter the secret and check the system time |
| `NoSuchDistribution` | The domain name was pasted instead of the distribution id | Copy the id from the console |
| `TooManyInvalidationsInProgress` | CloudFront is already running 15 invalidations on the distribution | Wait a few minutes; the throttle avoids it |
| Status stays `Disabled` | The backend is not enabled, or `ICC_GG_SUPER_CACHE_PAGE_CACHE` forces another one | Enable it on the tab, or tick **Allow more than one page cache backend** |
| Pages are not cached at the edge | The distribution forwards cookies, the minimum TTL is above the max-age, or `Cache-Control` is disabled | Fix the cache policy, or enable **Let CloudFront cache the pages of this site** |
| A page keeps the old content after a purge | The invalidation is still `InProgress` | Wait for `Completed`; check the id on the tab |

## Limitations

- The secret access key is stored in the `wp_options` table as plain text, like any plugin secret. The
  `wp-config.php` constants avoid the database; the admin field is masked and never printed back.
- CloudFront invalidations are asynchronous; the plugin reports the status instead of pretending the purge
  is instant.
- The plugin cannot change the distribution: the cache policy, the minimum TTL and the cookie forwarding
  configuration belong to AWS and are documented above.
