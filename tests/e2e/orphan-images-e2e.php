<?php
/**
 * Manual end-to-end harness for the Orphan Images tab.
 *
 * Creates files inside the uploads folder of a WordPress installation, runs the
 * scanner against them and checks what is listed and what is protected.
 *
 * Usage, from the e2e Docker stack in docs/testing.md#recreating-the-test-environment:
 *
 *   docker compose -f compose.e2e.yml run --rm cli wp eval-file \
 *     wp-content/plugins/icc-gg-wordpress-super-cache/tests/e2e/orphan-images-e2e.php
 *
 * Run it once on a single site and once after `wp core multisite-convert`: the
 * multi site block at the bottom is skipped on a single site.
 *
 * @package   ICC_GG_WordPress_Super_Cache
 * @category  Tests
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GPL-3.0-or-later
 */

$icc_orphans_failures = 0;

$icc_orphans_assert = function ( $condition, $message ) use ( &$icc_orphans_failures ) {
	if ( $condition ) {
		WP_CLI::log( 'PASS ' . $message );

		return;
	}

	++$icc_orphans_failures;
	WP_CLI::warning( 'FAIL ' . $message );
};

$icc_orphans_service = ICC_GG_WordPress_Super_Cache_Orphan_Images::instance();
$icc_orphans_uploads = wp_upload_dir( '2026/12' );

wp_mkdir_p( $icc_orphans_uploads['path'] );

$icc_orphans_basedir = $icc_orphans_uploads['basedir'];
$icc_orphans_dir     = '2026/12';

$icc_orphans_make = function ( $relative, $bytes = 128 ) use ( $icc_orphans_basedir ) {
	$path = $icc_orphans_basedir . '/' . $relative;

	wp_mkdir_p( dirname( $path ) );
	file_put_contents( $path, str_repeat( 'x', $bytes ) );

	return $path;
};

$icc_orphans_clean = function ( $relative ) use ( $icc_orphans_basedir ) {
	$path = $icc_orphans_basedir . '/' . $relative;

	if ( file_exists( $path ) ) {
		@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
};

// Remove the fixtures of a previous run, so a failed run never pollutes the next.
$icc_orphans_reset = function () use ( $icc_orphans_clean, $icc_orphans_dir, $icc_orphans_basedir ) {
	$patterns = [
		$icc_orphans_dir . '/ghost.png',
		$icc_orphans_dir . '/ghost-2.png',
		$icc_orphans_dir . '/ghost-site.png',
		$icc_orphans_dir . '/bulk-*.png',
		$icc_orphans_dir . '/registered.png',
		$icc_orphans_dir . '/registered-150x150.png',
		$icc_orphans_dir . '/in-post.png',
		$icc_orphans_dir . '/notes.txt',
		$icc_orphans_dir . '/a.png',
		$icc_orphans_dir . '/b.png',
		$icc_orphans_dir . '/render-*.png',
		$icc_orphans_dir . '/sub/nested.png',
		'wpforms/keep.png',
	];

	foreach ( $patterns as $icc_orphans_pattern ) {
		foreach ( (array) glob( $icc_orphans_basedir . '/' . $icc_orphans_pattern ) as $icc_orphans_path ) {
			$icc_orphans_clean( str_replace( $icc_orphans_basedir . '/', '', $icc_orphans_path ) );
		}
	}
};

$icc_orphans_reset();

// Fixtures: a registered attachment, a content reference, a plugin folder, a
// nested folder and two real orphans.
$icc_orphans_make( $icc_orphans_dir . '/registered.png' );
$icc_orphans_make( $icc_orphans_dir . '/registered-150x150.png' );
$icc_orphans_make( $icc_orphans_dir . '/in-post.png' );
$icc_orphans_make( 'wpforms/keep.png' );
$icc_orphans_make( $icc_orphans_dir . '/sub/nested.png' );
$icc_orphans_make( $icc_orphans_dir . '/notes.txt' );
$icc_orphans_make( $icc_orphans_dir . '/ghost.png', 300 );
$icc_orphans_make( $icc_orphans_dir . '/ghost-2.png', 500 );

$icc_orphans_attachment = wp_insert_post(
	[
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'post_title'     => 'Registered fixture',
		'post_mime_type' => 'image/png',
	]
);

update_post_meta( $icc_orphans_attachment, '_wp_attached_file', $icc_orphans_dir . '/registered.png' );
update_post_meta(
	$icc_orphans_attachment,
	'_wp_attachment_metadata',
	[
		'file'  => $icc_orphans_dir . '/registered.png',
		'sizes' => [
			'thumbnail' => [ 'file' => 'registered-150x150.png' ],
		],
	]
);

$icc_orphans_post = wp_insert_post(
	[
		'post_status'  => 'publish',
		'post_title'   => 'Uses an image',
		'post_content' => '<!-- wp:image --><img src="http://localhost:8080/wp-content/uploads/2026/12/in-post.png" /><!-- /wp:image -->',
	]
);

// Scan.
$icc_orphans_scan = $icc_orphans_service->scan( 0 );

$icc_orphans_assert( ! is_wp_error( $icc_orphans_scan ), 'the scan returns a result array' );
$icc_orphans_assert( '' === $icc_orphans_scan['error'], 'the scan reports no error' );

$icc_orphans_files = $icc_orphans_scan['files'];

$icc_orphans_assert( isset( $icc_orphans_files[ $icc_orphans_dir . '/ghost.png' ] ), 'the orphan ghost.png is listed' );
$icc_orphans_assert( isset( $icc_orphans_files[ $icc_orphans_dir . '/ghost-2.png' ] ), 'the orphan ghost-2.png is listed' );
$icc_orphans_assert( ! isset( $icc_orphans_files[ $icc_orphans_dir . '/registered.png' ] ), 'the attached file is not listed' );
$icc_orphans_assert( ! isset( $icc_orphans_files[ $icc_orphans_dir . '/registered-150x150.png' ] ), 'the attached thumbnail is not listed' );
$icc_orphans_assert( ! isset( $icc_orphans_files[ $icc_orphans_dir . '/in-post.png' ] ), 'the file referenced by a post is not listed' );
$icc_orphans_assert( ! isset( $icc_orphans_files['wpforms/keep.png'] ), 'a file in a plugin folder is not listed' );
$icc_orphans_assert( ! isset( $icc_orphans_files[ $icc_orphans_dir . '/sub/nested.png' ] ), 'a file in a nested folder is not listed' );
$icc_orphans_assert( ! isset( $icc_orphans_files[ $icc_orphans_dir . '/notes.txt' ] ), 'a non image file is not listed' );
$icc_orphans_assert( $icc_orphans_scan['skipped'] >= 1, 'the referenced file is counted as skipped' );

// The cached scan must not protect its own file names.
$icc_orphans_again = $icc_orphans_service->scan( 0 );

$icc_orphans_assert( isset( $icc_orphans_again['files'][ $icc_orphans_dir . '/ghost-2.png' ] ), 'a new scan still lists the orphan while the previous result is cached' );

// Guards.
$icc_orphans_traversal = $icc_orphans_service->delete_one( 0, '../wp-config.php' );

$icc_orphans_assert( is_wp_error( $icc_orphans_traversal ), 'a traversal path is rejected' );

$icc_orphans_outside = $icc_orphans_service->delete_one( 0, 'wpforms/keep.png' );

$icc_orphans_assert(
	is_wp_error( $icc_orphans_outside ) && 'icc_orphans_unknown_file' === $icc_orphans_outside->get_error_code(),
	'a file that is not part of the scan is rejected'
);

$icc_orphans_registered = $icc_orphans_service->delete_one( 0, $icc_orphans_dir . '/registered.png' );

$icc_orphans_assert( is_wp_error( $icc_orphans_registered ), 'a registered file cannot be deleted through the tab' );

// Single delete.
$icc_orphans_deleted = $icc_orphans_service->delete_one( 0, $icc_orphans_dir . '/ghost.png' );

$icc_orphans_assert( ! is_wp_error( $icc_orphans_deleted ), 'the single delete succeeds' );
$icc_orphans_assert( ! file_exists( $icc_orphans_basedir . '/' . $icc_orphans_dir . '/ghost.png' ), 'the single delete removes the file from disk' );

$icc_orphans_cache = $icc_orphans_service->get_cached_scan( 0 );

$icc_orphans_assert( ! isset( $icc_orphans_cache['files'][ $icc_orphans_dir . '/ghost.png' ] ), 'the deleted file leaves the cached list' );
$icc_orphans_assert( isset( $icc_orphans_cache['files'][ $icc_orphans_dir . '/ghost-2.png' ] ), 'the remaining orphan stays listed' );

// Bulk delete below the limit.
$icc_orphans_summary = $icc_orphans_service->delete_all( 0 );

$icc_orphans_assert( ! is_wp_error( $icc_orphans_summary ), 'the bulk delete runs below the limit' );
$icc_orphans_assert( $icc_orphans_summary['deleted'] >= 1, 'the bulk delete reports a deleted file' );
$icc_orphans_assert( ! file_exists( $icc_orphans_basedir . '/' . $icc_orphans_dir . '/ghost-2.png' ), 'the bulk delete removes the file from disk' );

// Bulk limit.
for ( $icc_orphans_index = 1; $icc_orphans_index <= 105; $icc_orphans_index++ ) {
	$icc_orphans_make( sprintf( '%s/bulk-%03d.png', $icc_orphans_dir, $icc_orphans_index ), 128 + $icc_orphans_index );
}

$icc_orphans_scan = $icc_orphans_service->scan( 0 );

$icc_orphans_assert( count( $icc_orphans_scan['files'] ) >= 105, 'every bulk fixture is listed' );

$icc_orphans_too_many = $icc_orphans_service->delete_all( 0 );

$icc_orphans_assert(
	is_wp_error( $icc_orphans_too_many ) && 'icc_orphans_too_many' === $icc_orphans_too_many->get_error_code(),
	'the bulk delete is refused above the limit'
);

$icc_orphans_visible = array_slice( $icc_orphans_scan['files'], 0, ICC_GG_WordPress_Super_Cache_Orphan_Images::BULK_LIMIT, true );

$icc_orphans_assert( 100 === count( $icc_orphans_visible ), 'only 100 files are rendered above the limit' );

$icc_orphans_sizes  = array_values( array_column( array_values( $icc_orphans_visible ), 'size' ) );
$icc_orphans_sorted = $icc_orphans_sizes;

rsort( $icc_orphans_sorted );

$icc_orphans_assert( $icc_orphans_sizes === $icc_orphans_sorted, 'the listed files are ordered largest first' );

$icc_orphans_removed = 0;

foreach ( array_keys( $icc_orphans_service->get_cached_scan( 0 )['files'] ) as $icc_orphans_relative ) {
	if ( ! is_wp_error( $icc_orphans_service->delete_one( 0, $icc_orphans_relative ) ) ) {
		++$icc_orphans_removed;
	}
}

$icc_orphans_assert( 105 === $icc_orphans_removed, 'deleting one by one drains the capped list' );

$icc_orphans_empty = $icc_orphans_service->scan( 0 );

$icc_orphans_assert( 0 === count( $icc_orphans_empty['files'] ), 'the folder is clean after the deletions' );

// Multi site.
if ( is_multisite() ) {
	$icc_orphans_sites = $icc_orphans_service->sites();

	$icc_orphans_assert( count( $icc_orphans_sites ) >= 2, 'the site selector lists the network sites' );
	$icc_orphans_assert( is_wp_error( $icc_orphans_service->resolve_blog_id( 999999 ) ), 'an unknown site is rejected' );

	$icc_orphans_second = 0;

	foreach ( array_keys( $icc_orphans_sites ) as $icc_orphans_site_id ) {
		if ( (int) get_current_blog_id() !== (int) $icc_orphans_site_id ) {
			$icc_orphans_second = (int) $icc_orphans_site_id;
			break;
		}
	}

	if ( $icc_orphans_second > 0 ) {
		switch_to_blog( $icc_orphans_second );

		$icc_orphans_other_uploads = wp_upload_dir( '2026/12' );

		wp_mkdir_p( $icc_orphans_other_uploads['path'] );

		$icc_orphans_other_basedir = $icc_orphans_other_uploads['basedir'];

		file_put_contents( $icc_orphans_other_basedir . '/' . $icc_orphans_dir . '/ghost-site.png', str_repeat( 'x', 256 ) );

		restore_current_blog();

		$icc_orphans_main_scan = $icc_orphans_service->scan( 0 );

		$icc_orphans_assert(
			! isset( $icc_orphans_main_scan['files'][ $icc_orphans_dir . '/ghost-site.png' ] ),
			'the main site scan ignores the uploads of the other sites'
		);

		$icc_orphans_other_scan = $icc_orphans_service->scan( $icc_orphans_second );

		$icc_orphans_assert(
			isset( $icc_orphans_other_scan['files'][ $icc_orphans_dir . '/ghost-site.png' ] ),
			'the scan of the other site lists its own orphan'
		);

		$icc_orphans_other_delete = $icc_orphans_service->delete_one( $icc_orphans_second, $icc_orphans_dir . '/ghost-site.png' );

		$icc_orphans_assert(
			! is_wp_error( $icc_orphans_other_delete ) && ! file_exists( $icc_orphans_other_basedir . '/' . $icc_orphans_dir . '/ghost-site.png' ),
			'the other site orphan is deleted inside its own uploads folder'
		);
	}
}

// Tab rendering.
require_once ABSPATH . 'wp-admin/includes/template.php';

$roc = ICC_GG_WordPress_Super_Cache_Plugin::instance();

wp_set_current_user( 1 );

$icc_orphans_make( $icc_orphans_dir . '/render-1.png', 100 );
$icc_orphans_make( $icc_orphans_dir . '/render-2.png', 200 );
$icc_orphans_make( $icc_orphans_dir . '/render-3.png', 300 );

$icc_orphans_service->scan( 0 );

$icc_orphans_render = function () use ( $roc ) {
	ob_start();
	include ICC_GG_WORDPRESS_SUPER_CACHE_PLUGIN_PATH . '/includes/ui/tabs/orphans.php';

	return ob_get_clean();
};

$icc_orphans_html = $icc_orphans_render();

$icc_orphans_assert( false !== strpos( $icc_orphans_html, 'data-sort="size"' ), 'the tab renders the sortable size header' );
$icc_orphans_assert( false !== strpos( $icc_orphans_html, 'render-3.png' ), 'the tab lists an orphan file' );
$icc_orphans_assert( false !== strpos( $icc_orphans_html, 'data-confirm=' ), 'the delete forms carry a confirmation message' );

if ( is_multisite() ) {
	$icc_orphans_assert( false !== strpos( $icc_orphans_html, 'id="icc-gg-wordpress-super-cache-orphans-site"' ), 'the network tab renders the site selector' );
}

// Above the limit only the 100 largest files are rendered and the bulk delete is disabled.
for ( $icc_orphans_index = 1; $icc_orphans_index <= 105; $icc_orphans_index++ ) {
	$icc_orphans_make( sprintf( '%s/render-%03d.png', $icc_orphans_dir, $icc_orphans_index ), 200 + $icc_orphans_index );
}

$icc_orphans_service->scan( 0 );

$icc_orphans_html = $icc_orphans_render();

$icc_orphans_assert( false !== strpos( $icc_orphans_html, 'Too many orphan images for a single click.' ), 'the tab warns above the limit' );
$icc_orphans_assert(
	false !== strpos( $icc_orphans_html, 'Delete All Orphan Images' ) && false !== strpos( $icc_orphans_html, 'disabled' ),
	'the bulk delete is disabled above the limit'
);
$icc_orphans_assert( 100 >= substr_count( $icc_orphans_html, 'data-name=' ), 'the tab renders at most 100 rows' );

foreach ( (array) glob( $icc_orphans_basedir . '/' . $icc_orphans_dir . '/render-*.png' ) as $icc_orphans_path ) {
	$icc_orphans_clean( str_replace( $icc_orphans_basedir . '/', '', $icc_orphans_path ) );
}

// Fixtures cleanup.
$icc_orphans_clean( $icc_orphans_dir . '/registered.png' );
$icc_orphans_clean( $icc_orphans_dir . '/registered-150x150.png' );
$icc_orphans_clean( $icc_orphans_dir . '/in-post.png' );
$icc_orphans_clean( 'wpforms/keep.png' );
$icc_orphans_clean( $icc_orphans_dir . '/sub/nested.png' );
$icc_orphans_clean( $icc_orphans_dir . '/notes.txt' );

wp_delete_post( $icc_orphans_attachment, true );
wp_delete_post( $icc_orphans_post, true );

if ( $icc_orphans_failures > 0 ) {
	WP_CLI::error( sprintf( '%d orphan images checks failed.', $icc_orphans_failures ) );
}

WP_CLI::success( 'All orphan images checks passed.' );
