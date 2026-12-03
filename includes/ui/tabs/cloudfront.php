<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * CloudFront (AWS) cache tab template.
 *
 * @package   ICC_GG_WordPress_Super_Cache
 * @category  General
 * @author    Ivan Carlos
 * @copyright 2007-2026 Ivan Carlos Consultoria
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GPL-3.0-or-later
 */

/** @var \ICC_GG_WordPress_Super_Cache_Plugin $roc */
$cloudfront = ICC_GG_WordPress_Super_Cache_CloudFront_Cache::instance();
$registry = ICC_GG_WordPress_Super_Cache_Page_Cache::instance();

$cloudfront_settings = $cloudfront->get_settings();
$cloudfront_enabled = $cloudfront->is_enabled();
$cloudfront_configured = $cloudfront->is_configured();
$cloudfront_test = get_transient( 'icc_gg_wordpress_super_cache_cloudfront_test' );
$cloudfront_last = $cloudfront->last_invalidation();
$cloudfront_throttle = $cloudfront->throttle_remaining();
$cloudfront_has_secret = '' !== (string) $cloudfront_settings['secret_access_key'];
?>

<table class="form-table" style="margin-top: 20px;">

	<tr>
		<th><?php esc_html_e( 'Status:', 'icc-gg-wordpress-super-cache' ); ?></th>
		<td>
			<span class="<?php echo $cloudfront_enabled && $cloudfront_configured ? 'success' : 'warning'; ?>">
				<span class="dashicons <?php echo $cloudfront_enabled && $cloudfront_configured ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>"></span>
				<?php echo esc_html( $cloudfront->get_status() ); ?>
			</span>
		</td>
	</tr>

	<tr>
		<th><?php esc_html_e( 'Distribution:', 'icc-gg-wordpress-super-cache' ); ?></th>
		<td>
			<code><?php echo esc_html( '' !== $cloudfront->distribution_id() ? $cloudfront->distribution_id() : __( '(not set)', 'icc-gg-wordpress-super-cache' ) ); ?></code>

			<p class="description">
				<?php esc_html_e( 'Invalidations are created with the CloudFront API and signed with AWS Signature Version 4, without the AWS SDK.', 'icc-gg-wordpress-super-cache' ); ?>
			</p>
		</td>
	</tr>

	<tr>
		<th><?php esc_html_e( 'Last Invalidation:', 'icc-gg-wordpress-super-cache' ); ?></th>
		<td>
			<?php if ( '' === (string) $cloudfront_last['id'] ) : ?>
				<?php esc_html_e( 'No invalidation was created yet.', 'icc-gg-wordpress-super-cache' ); ?>
			<?php else : ?>
				<code><?php echo esc_html( (string) $cloudfront_last['id'] ); ?></code>
				&mdash;
				<?php echo esc_html( '' === (string) $cloudfront_last['status'] ? __( 'InProgress', 'icc-gg-wordpress-super-cache' ) : (string) $cloudfront_last['status'] ); ?>,
				<?php
				printf(
					// translators: %s = Human readable time difference.
					esc_html__( '%s ago', 'icc-gg-wordpress-super-cache' ),
					esc_html( human_time_diff( (int) $cloudfront_last['time'], time() ) )
				);
				?>
				<br />
				<code><?php echo esc_html( implode( ', ', array_map( 'strval', (array) $cloudfront_last['paths'] ) ) ); ?></code>

				<p class="description">
					<?php esc_html_e( 'CloudFront applies an invalidation asynchronously: while the status is InProgress the old copies may still be served.', 'icc-gg-wordpress-super-cache' ); ?>
				</p>
			<?php endif; ?>
		</td>
	</tr>

	<?php if ( $cloudfront_throttle > 0 ) : ?>
		<tr>
			<th><?php esc_html_e( 'Throttle:', 'icc-gg-wordpress-super-cache' ); ?></th>
			<td>
				<?php
				printf(
					// translators: %d = Number of seconds left before the next automatic invalidation.
					esc_html__( 'Automatic invalidations are paused for another %d seconds. The manual purge ignores the throttle.', 'icc-gg-wordpress-super-cache' ),
					(int) $cloudfront_throttle
				);
				?>
			</td>
		</tr>
	<?php endif; ?>

	<?php if ( is_array( $cloudfront_test ) ) : ?>
		<tr>
			<th><?php esc_html_e( 'Last Test:', 'icc-gg-wordpress-super-cache' ); ?></th>
			<td>
				<span class="<?php echo ! empty( $cloudfront_test['ok'] ) ? 'success' : 'warning'; ?>">
					<?php echo esc_html( isset( $cloudfront_test['message'] ) ? $cloudfront_test['message'] : '' ); ?>
				</span>

				<?php if ( ! empty( $cloudfront_test['probe']['distribution']['status'] ) || ! empty( $cloudfront_test['probe']['distribution']['domain'] ) ) : ?>
					<ul class="description">
						<?php if ( ! empty( $cloudfront_test['probe']['distribution']['status'] ) ) : ?>
							<li>
								<?php
								printf(
									// translators: %s = Distribution status reported by CloudFront.
									esc_html__( 'Distribution status: %s', 'icc-gg-wordpress-super-cache' ),
									esc_html( (string) $cloudfront_test['probe']['distribution']['status'] )
								);
								?>
							</li>
						<?php endif; ?>
						<?php if ( ! empty( $cloudfront_test['probe']['distribution']['domain'] ) ) : ?>
							<li><code><?php echo esc_html( (string) $cloudfront_test['probe']['distribution']['domain'] ); ?></code></li>
						<?php endif; ?>
					</ul>
				<?php endif; ?>

				<?php if ( isset( $cloudfront_test['purge']['message'] ) ) : ?>
					<p class="description">
						<?php echo esc_html( $cloudfront_test['purge']['message'] ); ?>
					</p>
				<?php endif; ?>
			</td>
		</tr>
	<?php endif; ?>

</table>

<h2 class="title"><?php esc_html_e( 'CloudFront Cache Settings', 'icc-gg-wordpress-super-cache' ); ?></h2>

<form method="post" action="">
	<?php wp_nonce_field( 'icc_gg_wordpress_super_cache_cloudfront' ); ?>

	<table class="form-table">

		<tr>
			<th scope="row"><?php esc_html_e( 'CloudFront Cache', 'icc-gg-wordpress-super-cache' ); ?></th>
			<td>
				<input type="hidden" name="icc_gg_wordpress_super_cache_cloudfront[enabled]" value="0" />
				<input
					type="checkbox"
					id="icc-gg-wordpress-super-cache-cloudfront-enabled"
					name="icc_gg_wordpress_super_cache_cloudfront[enabled]"
					value="1"
					<?php checked( $cloudfront_enabled ); ?>
					<?php disabled( $cloudfront->is_overridden( 'enabled' ) ); ?>
				/>
				<label for="icc-gg-wordpress-super-cache-cloudfront-enabled">
					<?php esc_html_e( 'Create invalidations on the CloudFront distribution in front of this site', 'icc-gg-wordpress-super-cache' ); ?>
				</label>

				<p class="description">
					<?php if ( $registry->is_exclusive() ) : ?>
						<?php esc_html_e( 'Only one page cache backend can be enabled at a time: enabling CloudFront requires disabling the local page cache, Varnish and the nginx FastCGI cache first, or ticking "Allow more than one page cache backend" on the Page Cache tab. CloudFront in front of the local page cache is the usual combination.', 'icc-gg-wordpress-super-cache' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'CloudFront can stay enabled together with the other page caches; the edge serves the local page cache hits.', 'icc-gg-wordpress-super-cache' ); ?>
					<?php endif; ?>
				</p>

				<?php if ( $cloudfront->is_overridden( 'enabled' ) ) : ?>
					<p class="description">
						<?php esc_html_e( 'Overridden by the ICC_GG_SUPER_CACHE_CLOUDFRONT_ENABLED constant in wp-config.php.', 'icc-gg-wordpress-super-cache' ); ?>
					</p>
				<?php endif; ?>
			</td>
		</tr>

		<tr>
			<th scope="row">
				<label for="icc-gg-wordpress-super-cache-cloudfront-distribution">
					<?php esc_html_e( 'Distribution ID', 'icc-gg-wordpress-super-cache' ); ?>
				</label>
			</th>
			<td>
				<input
					type="text"
					class="regular-text code"
					id="icc-gg-wordpress-super-cache-cloudfront-distribution"
					name="icc_gg_wordpress_super_cache_cloudfront[distribution_id]"
					value="<?php echo esc_attr( (string) $cloudfront->distribution_id() ); ?>"
					placeholder="E1PA6795UKMFR9"
					autocomplete="off"
					<?php disabled( $cloudfront->is_overridden( 'distribution_id' ) ); ?>
				/>

				<p class="description">
					<?php esc_html_e( 'The distribution id from the CloudFront console, for example E1PA6795UKMFR9. The domain name is not accepted.', 'icc-gg-wordpress-super-cache' ); ?>
				</p>
			</td>
		</tr>

		<tr>
			<th scope="row">
				<label for="icc-gg-wordpress-super-cache-cloudfront-access-key">
					<?php esc_html_e( 'Access Key ID', 'icc-gg-wordpress-super-cache' ); ?>
				</label>
			</th>
			<td>
				<input
					type="text"
					class="regular-text code"
					id="icc-gg-wordpress-super-cache-cloudfront-access-key"
					name="icc_gg_wordpress_super_cache_cloudfront[access_key_id]"
					value="<?php echo esc_attr( (string) $cloudfront->get_setting( 'access_key_id' ) ); ?>"
					autocomplete="off"
					<?php disabled( $cloudfront->is_overridden( 'access_key_id' ) ); ?>
				/>

				<p class="description">
					<?php esc_html_e( 'An IAM user with cloudfront:CreateInvalidation. Prefer the ICC_GG_SUPER_CACHE_CLOUDFRONT_ACCESS_KEY_ID constant in wp-config.php over the database.', 'icc-gg-wordpress-super-cache' ); ?>
				</p>
			</td>
		</tr>

		<tr>
			<th scope="row">
				<label for="icc-gg-wordpress-super-cache-cloudfront-secret">
					<?php esc_html_e( 'Secret Access Key', 'icc-gg-wordpress-super-cache' ); ?>
				</label>
			</th>
			<td>
				<input
					type="password"
					class="regular-text code"
					id="icc-gg-wordpress-super-cache-cloudfront-secret"
					name="icc_gg_wordpress_super_cache_cloudfront[secret_access_key]"
					value=""
					placeholder="<?php echo esc_attr( $cloudfront_has_secret ? __( 'Saved: leave empty to keep it', 'icc-gg-wordpress-super-cache' ) : __( 'Secret access key', 'icc-gg-wordpress-super-cache' ) ); ?>"
					autocomplete="new-password"
					<?php disabled( $cloudfront->is_overridden( 'secret_access_key' ) ); ?>
				/>

				<p class="description">
					<?php esc_html_e( 'The value is never printed back: leaving the field empty keeps the stored secret. It is stored in the database unless the ICC_GG_SUPER_CACHE_CLOUDFRONT_SECRET_ACCESS_KEY constant is defined.', 'icc-gg-wordpress-super-cache' ); ?>
				</p>
			</td>
		</tr>

		<tr>
			<th scope="row">
				<label for="icc-gg-wordpress-super-cache-cloudfront-token">
					<?php esc_html_e( 'Session Token', 'icc-gg-wordpress-super-cache' ); ?>
				</label>
			</th>
			<td>
				<input
					type="password"
					class="regular-text code"
					id="icc-gg-wordpress-super-cache-cloudfront-token"
					name="icc_gg_wordpress_super_cache_cloudfront[session_token]"
					value="<?php echo esc_attr( (string) $cloudfront->get_setting( 'session_token' ) ); ?>"
					autocomplete="off"
					<?php disabled( $cloudfront->is_overridden( 'session_token' ) ); ?>
				/>

				<p class="description">
					<?php esc_html_e( 'Optional. Only needed when the credentials come from an assumed role or from temporary security credentials.', 'icc-gg-wordpress-super-cache' ); ?>
				</p>

				<?php if ( $cloudfront->is_overridden( 'session_token' ) ) : ?>
					<p class="description">
						<?php esc_html_e( 'Overridden by the ICC_GG_SUPER_CACHE_CLOUDFRONT_SESSION_TOKEN constant in wp-config.php.', 'icc-gg-wordpress-super-cache' ); ?>
					</p>
				<?php endif; ?>
			</td>
		</tr>

		<tr>
			<th scope="row">
				<label for="icc-gg-wordpress-super-cache-cloudfront-paths">
					<?php esc_html_e( 'Invalidation Paths', 'icc-gg-wordpress-super-cache' ); ?>
				</label>
			</th>
			<td>
				<select
					id="icc-gg-wordpress-super-cache-cloudfront-paths"
					name="icc_gg_wordpress_super_cache_cloudfront[paths]"
				>
					<option value="wildcard" <?php selected( 'wildcard', $cloudfront->get_setting( 'paths' ) ); ?>>
						<?php esc_html_e( 'Everything (/*) &mdash; one path per invalidation', 'icc-gg-wordpress-super-cache' ); ?>
					</option>
					<option value="url" <?php selected( 'url', $cloudfront->get_setting( 'paths' ) ); ?>>
						<?php esc_html_e( 'Only the changed URL &mdash; one path per URL', 'icc-gg-wordpress-super-cache' ); ?>
					</option>
				</select>

				<p class="description">
					<?php esc_html_e( 'CloudFront bills per invalidation path: the wildcard keeps the monthly allowance for a heavy publishing site, while the URL mode only removes the pages that changed. Either way the manual purge uses the selection above.', 'icc-gg-wordpress-super-cache' ); ?>
				</p>
			</td>
		</tr>

		<tr>
			<th scope="row">
				<label for="icc-gg-wordpress-super-cache-cloudfront-throttle">
					<?php esc_html_e( 'Throttle (seconds)', 'icc-gg-wordpress-super-cache' ); ?>
				</label>
			</th>
			<td>
				<input
					type="number"
					min="0"
					max="600"
					class="small-text"
					id="icc-gg-wordpress-super-cache-cloudfront-throttle"
					name="icc_gg_wordpress_super_cache_cloudfront[throttle]"
					value="<?php echo esc_attr( (int) $cloudfront->get_setting( 'throttle' ) ); ?>"
				/>

				<label for="icc-gg-wordpress-super-cache-cloudfront-max-age">
					<?php esc_html_e( 'Browser and edge max-age (seconds)', 'icc-gg-wordpress-super-cache' ); ?>
				</label>
				<input
					type="number"
					min="0"
					max="604800"
					class="small-text"
					id="icc-gg-wordpress-super-cache-cloudfront-max-age"
					name="icc_gg_wordpress_super_cache_cloudfront[max_age]"
					value="<?php echo esc_attr( (int) $cloudfront->get_setting( 'max_age' ) ); ?>"
				/>

				<p class="description">
					<?php esc_html_e( 'The throttle merges a burst of edits into one invalidation; 0 disables it. The max-age is sent as Cache-Control and 0 stops the plugin from sending the header.', 'icc-gg-wordpress-super-cache' ); ?>
				</p>
			</td>
		</tr>

		<tr>
			<th scope="row"><?php esc_html_e( 'Cache-Control', 'icc-gg-wordpress-super-cache' ); ?></th>
			<td>
				<input type="hidden" name="icc_gg_wordpress_super_cache_cloudfront[send_cache_headers]" value="0" />
				<input
					type="checkbox"
					id="icc-gg-wordpress-super-cache-cloudfront-headers"
					name="icc_gg_wordpress_super_cache_cloudfront[send_cache_headers]"
					value="1"
					<?php checked( (bool) $cloudfront->get_setting( 'send_cache_headers' ) ); ?>
				/>
				<label for="icc-gg-wordpress-super-cache-cloudfront-headers">
					<?php esc_html_e( 'Let CloudFront cache the pages of this site', 'icc-gg-wordpress-super-cache' ); ?>
				</label>

				<p class="description">
					<?php esc_html_e( 'WordPress sends no Cache-Control of its own, so CloudFront stores nothing without this header. Logged in visitors, commenters, feeds, previews, 404s, search results and the URL exclusions of the Page Cache tab always get no-store.', 'icc-gg-wordpress-super-cache' ); ?>
				</p>
			</td>
		</tr>

		<tr>
			<th scope="row">
				<label for="icc-gg-wordpress-super-cache-cloudfront-timeout">
					<?php esc_html_e( 'Timeout (seconds)', 'icc-gg-wordpress-super-cache' ); ?>
				</label>
			</th>
			<td>
				<input
					type="number"
					min="1"
					max="30"
					class="small-text"
					id="icc-gg-wordpress-super-cache-cloudfront-timeout"
					name="icc_gg_wordpress_super_cache_cloudfront[timeout]"
					value="<?php echo esc_attr( (int) $cloudfront->get_setting( 'timeout' ) ); ?>"
				/>
			</td>
		</tr>

		<tr>
			<th scope="row"><?php esc_html_e( 'Auto Purge', 'icc-gg-wordpress-super-cache' ); ?></th>
			<td>
				<input type="hidden" name="icc_gg_wordpress_super_cache_cloudfront[auto_purge]" value="0" />
				<input
					type="checkbox"
					id="icc-gg-wordpress-super-cache-cloudfront-auto-purge"
					name="icc_gg_wordpress_super_cache_cloudfront[auto_purge]"
					value="1"
					<?php checked( $cloudfront->auto_purge_enabled() ); ?>
					<?php disabled( $cloudfront->is_overridden( 'auto_purge' ) ); ?>
				/>
				<label for="icc-gg-wordpress-super-cache-cloudfront-auto-purge">
					<?php esc_html_e( 'Create an invalidation when posts, comments, menus or themes change', 'icc-gg-wordpress-super-cache' ); ?>
				</label>

				<?php if ( $cloudfront->is_overridden( 'auto_purge' ) ) : ?>
					<p class="description">
						<?php esc_html_e( 'Overridden by the ICC_GG_SUPER_CACHE_CLOUDFRONT_AUTO_PURGE constant in wp-config.php.', 'icc-gg-wordpress-super-cache' ); ?>
					</p>
				<?php endif; ?>
			</td>
		</tr>

	</table>

	<p class="submit">
		<?php submit_button( __( 'Save CloudFront Settings', 'icc-gg-wordpress-super-cache' ), 'primary', 'submit', false ); ?>

		<?php if ( $cloudfront_enabled ) : ?>
			<a class="button button-secondary" href="<?php echo esc_attr( $roc->action_link( 'purge-cloudfront-cache' ) ); ?>">
				<?php esc_html_e( 'Purge CloudFront Cache', 'icc-gg-wordpress-super-cache' ); ?>
			</a>
		<?php endif; ?>

		<a class="button" href="<?php echo esc_attr( $roc->action_link( 'test-cloudfront-cache' ) ); ?>">
			<?php esc_html_e( 'Test Connection', 'icc-gg-wordpress-super-cache' ); ?>
		</a>
	</p>

</form>


<h2 class="title"><?php esc_html_e( 'Purge a Single URL', 'icc-gg-wordpress-super-cache' ); ?></h2>

<form method="post" action="">
	<?php wp_nonce_field( 'icc_gg_wordpress_super_cache_cloudfront_urls' ); ?>

	<table class="form-table">

		<tr>
			<th scope="row">
				<label for="icc-gg-wordpress-super-cache-cloudfront-urls">
					<?php esc_html_e( 'URLs', 'icc-gg-wordpress-super-cache' ); ?>
				</label>
			</th>
			<td>
				<textarea
					id="icc-gg-wordpress-super-cache-cloudfront-urls"
					name="icc_gg_wordpress_super_cache_cloudfront_urls[urls]"
					rows="3"
					class="large-text code"
					placeholder="<?php echo esc_attr( home_url( '/sample-page/' ) ); ?>"
				></textarea>

				<p class="description">
					<?php esc_html_e( 'One URL per line, up to 20 lines. Each line creates its own invalidation and is never throttled, so use it for a handful of pages, not for a bulk edit.', 'icc-gg-wordpress-super-cache' ); ?>
				</p>
			</td>
		</tr>

	</table>

	<p class="submit">
		<?php submit_button( __( 'Invalidate URLs', 'icc-gg-wordpress-super-cache' ), 'secondary', 'submit', false ); ?>
	</p>

</form>

<h2 class="title"><?php esc_html_e( 'CloudFront Configuration', 'icc-gg-wordpress-super-cache' ); ?></h2>

<p>
	<?php esc_html_e( 'The plugin signs its requests with an access key pair, so the IAM user only needs the invalidation permissions of this distribution:', 'icc-gg-wordpress-super-cache' ); ?>
</p>

<pre class="icc-gg-wordpress-super-cache-code">{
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
}</pre>

<p class="description">
	<?php esc_html_e( 'Replace ACCOUNT_ID and DISTRIBUTION_ID, then paste the access key id and the secret access key in the form above. Test Connection reads the distribution, lists its invalidations and creates one real invalidation, so the permission is proven instead of assumed.', 'icc-gg-wordpress-super-cache' ); ?>
</p>

<p>
	<?php esc_html_e( 'On the distribution side:', 'icc-gg-wordpress-super-cache' ); ?>
</p>

<ul class="description">
	<li><?php esc_html_e( 'The origin has to answer with the Cache-Control header sent by this plugin: the PHP page cache keeps it, and a dynamic WordPress origin gets it from the send_headers hook.', 'icc-gg-wordpress-super-cache' ); ?></li>
	<li><?php esc_html_e( 'Use a cache policy that does not forward cookies (for example Managed-CachingOptimized). When cookies are forwarded, CloudFront stops caching instead of serving a personalised page.', 'icc-gg-wordpress-super-cache' ); ?></li>
	<li><?php esc_html_e( 'Set the Minimum TTL of the cache policy to 0, otherwise it overrides the max-age of the plugin.', 'icc-gg-wordpress-super-cache' ); ?></li>
	<li><?php esc_html_e( 'Keep the local page cache enabled: CloudFront in front of the local cache answers most requests without reaching PHP at all.', 'icc-gg-wordpress-super-cache' ); ?></li>
	<li><?php esc_html_e( 'An invalidation is asynchronous. The status is InProgress until CloudFront removed the objects, which usually takes from a few seconds to a minute.', 'icc-gg-wordpress-super-cache' ); ?></li>
</ul>

<p class="description">
	<?php esc_html_e( 'The same values can be defined in wp-config.php with the ICC_GG_SUPER_CACHE_CLOUDFRONT_ENABLED, ICC_GG_SUPER_CACHE_CLOUDFRONT_DISTRIBUTION_ID, ICC_GG_SUPER_CACHE_CLOUDFRONT_ACCESS_KEY_ID, ICC_GG_SUPER_CACHE_CLOUDFRONT_SECRET_ACCESS_KEY, ICC_GG_SUPER_CACHE_CLOUDFRONT_SESSION_TOKEN, ICC_GG_SUPER_CACHE_CLOUDFRONT_REGION and ICC_GG_SUPER_CACHE_CLOUDFRONT_AUTO_PURGE constants.', 'icc-gg-wordpress-super-cache' ); ?>
</p>

