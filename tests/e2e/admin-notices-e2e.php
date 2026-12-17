<?php
/**
 * Manual end-to-end harness for the admin notices of the plugin.
 *
 * Every admin action of the plugin answers its POST with a redirect, storing the
 * messages in the `settings_errors` transient, and the redirected page prints
 * them. This harness reproduces that pair of requests and counts how many times
 * each notice reaches the page: on a single site `wp-admin/admin-header.php`
 * includes `wp-admin/options-head.php`, which printed a second copy of every
 * message before `capture_admin_notices()` moved them out of the Settings API
 * storage.
 *
 * Usage, from the e2e Docker stack in docs/testing.md#recreating-the-test-environment:
 *
 *   docker compose -f compose.e2e.yml run --rm cli wp eval-file \
 *     wp-content/plugins/icc-gg-wordpress-super-cache/tests/e2e/admin-notices-e2e.php
 *
 * Run it once on a single site and once after `wp core multisite-convert`.
 *
 * @package   ICC_GG_WordPress_Super_Cache
 * @category  Tests
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GPL-3.0-or-later
 */

$icc_notices_failures = 0;

$icc_notices_assert = function ( $condition, $message ) use ( &$icc_notices_failures ) {
	if ( $condition ) {
		WP_CLI::log( 'PASS ' . $message );

		return;
	}

	++$icc_notices_failures;
	WP_CLI::warning( 'FAIL ' . $message );
};

$icc_notices_plugin  = ICC_GG_WordPress_Super_Cache_Plugin::instance();
$icc_notices_scan    = 'Scan finished: 52 orphan images (45,13 MB).';
$icc_notices_link    = 'The page cache is stale. <a href="https://example.com/docs">Read the documentation</a>.';
$icc_notices_error   = 'The orphan scan could not run.';
$icc_notices_foreign = 'Saved by another plugin.';

// The page hook of `add_submenu_page()` is `settings_page_{slug}` on a single
// site and on network admin alike, while the `-network` suffix belongs to
// screen ids only. Registering the hooks from the screen id left every admin
// action of the plugin dead under network admin.
$icc_notices_assert(
	false !== has_action( 'load-settings_page_icc-gg-wordpress-super-cache', [ $icc_notices_plugin, 'do_admin_actions' ] ),
	'the admin actions run on the settings page hook'
);

$icc_notices_assert(
	false !== has_action( 'load-settings_page_icc-gg-wordpress-super-cache', [ $icc_notices_plugin, 'capture_admin_notices' ] ),
	'the notices are captured on the settings page hook'
);

$icc_notices_assert(
	false === has_action( 'load-settings_page_icc-gg-wordpress-super-cache-network', [ $icc_notices_plugin, 'capture_admin_notices' ] ),
	'the notices are not captured twice on network admin'
);

// Request 1: the POST that runs the scan. It registers the messages and stores
// them for the redirect, exactly like redirect_with_messages().
delete_transient( 'settings_errors' );
$GLOBALS['wp_settings_errors'] = [];

add_settings_error( 'icc-gg-wordpress-super-cache', 'images_orphans', $icc_notices_scan, 'updated' );
add_settings_error( 'icc-gg-wordpress-super-cache', 'page_cache', $icc_notices_link, 'updated' );
add_settings_error( 'icc-gg-wordpress-super-cache', 'images_orphans_failed', $icc_notices_error, 'error' );

$icc_notices_pending = get_settings_errors( 'icc-gg-wordpress-super-cache' );

set_transient( 'settings_errors', $icc_notices_pending, 30 );

// Request 2: the redirected GET. It starts with an empty storage, another
// plugin registers a message of its own and settings-updated=1 is present.
$GLOBALS['wp_settings_errors'] = [];
$_GET['settings-updated']      = '1';

add_settings_error( 'someone-else', 'foreign', $icc_notices_foreign, 'error' );

// load-{screen}: the plugin takes its own messages out of the storage.
$icc_notices_plugin->capture_admin_notices();

// wp-admin/options-head.php, included by admin-header.php on single site
// installs, prints whatever is still pending.
ob_start();
settings_errors();
$icc_notices_core = ob_get_clean();

// includes/ui/settings.php prints the messages of the plugin.
ob_start();
$icc_notices_plugin->render_admin_notices();
$icc_notices_page = ob_get_clean();

$icc_notices_all = $icc_notices_core . $icc_notices_page;

$icc_notices_assert(
	1 === substr_count( $icc_notices_all, $icc_notices_scan ),
	'only one scan finished notice is printed'
);

$icc_notices_assert(
	1 === substr_count( $icc_notices_all, $icc_notices_error ),
	'only one error notice is printed'
);

$icc_notices_assert(
	1 === substr_count( $icc_notices_all, 'Read the documentation' ),
	'only one notice with a link is printed'
);

$icc_notices_assert(
	false === strpos( $icc_notices_core, $icc_notices_scan ),
	'WordPress does not print the messages of the plugin itself'
);

$icc_notices_assert(
	false !== strpos( $icc_notices_core, $icc_notices_foreign ),
	'WordPress still prints the messages of other plugins'
);

$icc_notices_assert(
	false === strpos( $icc_notices_page, $icc_notices_foreign ),
	'the plugin page does not print the messages of other plugins'
);

$icc_notices_assert(
	1 === substr_count( $icc_notices_page, 'id="setting-error-images_orphans"' ),
	'the notice keeps the settings error id'
);

$icc_notices_assert(
	2 === substr_count( $icc_notices_page, 'notice-success settings-error is-dismissible' ),
	'the updated messages keep the success class and the dismiss button'
);

$icc_notices_assert(
	1 === substr_count( $icc_notices_page, 'notice-error settings-error is-dismissible' ),
	'an error message keeps the error class and the dismiss button'
);

$icc_notices_assert(
	false !== strpos( $icc_notices_page, '<a href="https://example.com/docs">Read the documentation</a>' ),
	'the HTML of a message survives'
);

$icc_notices_assert(
	strpos( $icc_notices_page, $icc_notices_scan ) < strpos( $icc_notices_page, $icc_notices_error ),
	'the messages keep the order they were registered in'
);

$icc_notices_assert(
	false === get_transient( 'settings_errors' ),
	'the transient is consumed, so a reload does not repeat the message'
);

$icc_notices_assert(
	false === strpos( wp_json_encode( get_settings_errors() ), 'icc-gg-wordpress-super-cache' ),
	'the Settings API storage keeps no message of the plugin'
);

// Request 3: a reload of the same URL, without the transient.
$GLOBALS['wp_settings_errors'] = [];

$icc_notices_plugin->capture_admin_notices();

ob_start();
$icc_notices_plugin->render_admin_notices();
$icc_notices_reload = ob_get_clean();

$icc_notices_assert(
	'' === $icc_notices_reload,
	'a reload prints no notice'
);

// Clean up the request emulation.
delete_transient( 'settings_errors' );
$GLOBALS['wp_settings_errors'] = [];
unset( $_GET['settings-updated'] );

if ( $icc_notices_failures > 0 ) {
	WP_CLI::error( sprintf( '%d admin notices checks failed.', $icc_notices_failures ) );
}

WP_CLI::success( 'All admin notices checks passed.' );
