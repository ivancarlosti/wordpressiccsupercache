<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Orphan image scanner.
 *
 * Finds the image files that live inside the uploads folder of a site without
 * an attachment pointing at them, and deletes them on request.
 *
 * @package   ICC_GG_WordPress_Super_Cache
 * @category  General
 * @author    Ivan Carlos
 * @copyright 2007-2026 Ivan Carlos Consultoria
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GPL-3.0-or-later
 */

/**
 * Orphan image scanner class definition
 */
class ICC_GG_WordPress_Super_Cache_Orphan_Images
{
	/**
	 * Prefix of the transient holding one scan.
	 *
	 * @var string
	 */
	const TRANSIENT_PREFIX = 'icc_gg_wordpress_super_cache_orphan_images_';

	/**
	 * How long a scan result stays cached, in seconds.
	 *
	 * @var int
	 */
	const TRANSIENT_TTL = 1800;

	/**
	 * Number of orphans listed at once and accepted by the bulk delete.
	 *
	 * @var int
	 */
	const BULK_LIMIT = 100;

	/**
	 * Maximum number of filesystem entries visited by one scan.
	 *
	 * @var int
	 */
	const MAX_SCAN_FILES = 50000;

	/**
	 * Seconds the scan may spend after the directory walk, in seconds.
	 *
	 * @var int
	 */
	const SCAN_TIME_LIMIT = 20;

	/**
	 * Number of sites offered by the network site selector.
	 *
	 * @var int
	 */
	const SITE_LIMIT = 500;

	/**
	 * Singleton instance of self.
	 *
	 * @var ICC_GG_WordPress_Super_Cache_Orphan_Images|null
	 */
	private static $instance;

	/**
	 * Retrieves the singleton instance.
	 *
	 * @return ICC_GG_WordPress_Super_Cache_Orphan_Images
	 */
	public static function instance()
	{
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct()
	{
	}


	/**
	 * Scans the uploads folder of a site and caches the result.
	 *
	 * @param int $blog_id Site to scan.
	 * @return array|WP_Error Scan result.
	 */
	public function scan( $blog_id )
	{
		$blog_id = $this->resolve_blog_id( $blog_id );

		if ( is_wp_error( $blog_id ) ) {
			return $blog_id;
		}

		$switched = $this->switch_site( $blog_id );
		$scan     = $this->collect();
		$this->restore_site( $switched );

		$scan['blog_id'] = (int) $blog_id;

		$this->store_scan( $blog_id, $scan );

		return $scan;
	}

	/**
	 * Reads the cached scan of a site.
	 *
	 * @param int $blog_id Site the scan belongs to.
	 * @return array|null
	 */
	public function get_cached_scan( $blog_id )
	{
		$blog_id = $this->resolve_blog_id( $blog_id );

		if ( is_wp_error( $blog_id ) ) {
			return null;
		}

		$scan = get_transient( $this->transient_key( $blog_id ) );

		if ( ! is_array( $scan ) || ! isset( $scan['files'] ) || ! is_array( $scan['files'] ) ) {
			return null;
		}

		return array_merge(
			[
				'files'     => [],
				'skipped'   => 0,
				'scanned'   => 0,
				'truncated' => false,
				'error'     => '',
				'time'      => 0,
				'blog_id'   => (int) $blog_id,
			],
			$scan
		);
	}

	/**
	 * Counts the files and the bytes of a list of orphans.
	 *
	 * @param array $files List of orphans keyed by relative path.
	 * @return array{count:int,bytes:int}
	 */
	public function summarize( array $files )
	{
		$bytes = 0;

		foreach ( $files as $file ) {
			if ( isset( $file['size'] ) ) {
				$bytes += (int) $file['size'];
			}
		}

		return [
			'count' => count( $files ),
			'bytes' => $bytes,
		];
	}

	/**
	 * Validates the site a request refers to.
	 *
	 * @param int $blog_id Requested site, 0 for the current one.
	 * @return int|WP_Error
	 */
	public function resolve_blog_id( $blog_id )
	{
		$blog_id = (int) $blog_id;

		if ( ! is_multisite() ) {
			return (int) get_current_blog_id();
		}

		if ( $blog_id <= 0 ) {
			return (int) get_current_blog_id();
		}

		if ( ! get_site( $blog_id ) ) {
			return new WP_Error(
				'icc_orphans_unknown_site',
				__( 'The selected site does not exist on this network.', 'icc-gg-wordpress-super-cache' )
			);
		}

		return $blog_id;
	}

	/**
	 * Lists the sites of the network for the site selector.
	 *
	 * @return array Site labels keyed by site id.
	 */
	public function sites()
	{
		$sites = [];

		if ( ! is_multisite() ) {
			return $sites;
		}

		$network_sites = get_sites(
			[
				'number'  => self::SITE_LIMIT,
				'orderby' => 'blog_id',
				'order'   => 'ASC',
			]
		);

		foreach ( $network_sites as $site ) {
			$details = get_blog_details( $site->blog_id );
			$label   = $details && ! empty( $details->blogname ) ? $details->blogname : $site->domain . $site->path;

			$sites[ (int) $site->blog_id ] = sprintf(
				/* translators: 1: Site name, 2: Site URL. */
				__( '%1$s (%2$s)', 'icc-gg-wordpress-super-cache' ),
				$label,
				$site->domain . $site->path
			);
		}

		return $sites;
	}

	/**
	 * Deletes one orphan of the last scan of a site.
	 *
	 * @param int    $blog_id  Site the scan belongs to.
	 * @param string $relative Path relative to the uploads folder.
	 * @return array|WP_Error Deleted file information.
	 */
	public function delete_one( $blog_id, $relative )
	{
		$blog_id = $this->resolve_blog_id( $blog_id );

		if ( is_wp_error( $blog_id ) ) {
			return $blog_id;
		}

		$scan = $this->get_cached_scan( $blog_id );

		if ( ! $scan ) {
			return new WP_Error(
				'icc_orphans_not_scanned',
				__( 'Scan the uploads folder again before deleting files.', 'icc-gg-wordpress-super-cache' )
			);
		}

		$relative = $this->normalize_relative( $relative );

		if ( '' === $relative || ! isset( $scan['files'][ $relative ] ) ) {
			return new WP_Error(
				'icc_orphans_unknown_file',
				__( 'That file is not part of the last scan. Scan the uploads folder again.', 'icc-gg-wordpress-super-cache' )
			);
		}

		$switched = $this->switch_site( $blog_id );
		$result   = $this->delete_file( $relative );
		$this->restore_site( $switched );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$size = isset( $scan['files'][ $relative ]['size'] ) ? (int) $scan['files'][ $relative ]['size'] : 0;

		unset( $scan['files'][ $relative ] );

		$this->store_scan( $blog_id, $scan );

		return [
			'file'  => $relative,
			'bytes' => $size,
		];
	}

	/**
	 * Deletes every orphan of the last scan of a site.
	 *
	 * Refuses to run when the scan holds more than BULK_LIMIT files, because the
	 * tab only shows that many and the operation cannot be undone.
	 *
	 * @param int $blog_id Site the scan belongs to.
	 * @return array|WP_Error Summary of the deletion.
	 */
	public function delete_all( $blog_id )
	{
		$blog_id = $this->resolve_blog_id( $blog_id );

		if ( is_wp_error( $blog_id ) ) {
			return $blog_id;
		}

		$scan = $this->get_cached_scan( $blog_id );

		if ( ! $scan ) {
			return new WP_Error(
				'icc_orphans_not_scanned',
				__( 'Scan the uploads folder again before deleting files.', 'icc-gg-wordpress-super-cache' )
			);
		}

		$count = count( $scan['files'] );

		if ( $count > self::BULK_LIMIT ) {
			return new WP_Error(
				'icc_orphans_too_many',
				sprintf(
					/* translators: %s = Number of orphan images the scan may delete at once. */
					__( 'More than %s orphan images were found, so the bulk delete is disabled. Delete them in smaller batches and scan again.', 'icc-gg-wordpress-super-cache' ),
					number_format_i18n( self::BULK_LIMIT )
				)
			);
		}

		$summary = [
			'deleted' => 0,
			'bytes'   => 0,
			'kept'    => 0,
			'failed'  => 0,
		];

		if ( 0 === $count ) {
			return $summary;
		}

		$switched   = $this->switch_site( $blog_id );
		$registered = $this->registered_files();

		foreach ( array_keys( $scan['files'] ) as $relative ) {
			$result = $this->delete_file( $relative, $registered );

			if ( is_wp_error( $result ) ) {
				$code = $result->get_error_code();

				if ( 'icc_orphans_registered' === $code || 'icc_orphans_referenced' === $code ) {
					++$summary['kept'];
				} else {
					++$summary['failed'];
				}

				unset( $scan['files'][ $relative ] );

				continue;
			}

			++$summary['deleted'];
			$summary['bytes'] += isset( $scan['files'][ $relative ]['size'] ) ? (int) $scan['files'][ $relative ]['size'] : 0;

			unset( $scan['files'][ $relative ] );
		}

		$this->restore_site( $switched );

		$this->store_scan( $blog_id, $scan );

		return $summary;
	}

	/**
	 * Walks the uploads folder of the current site.
	 *
	 * @return array
	 */
	protected function collect()
	{
		$scan = [
			'files'     => [],
			'skipped'   => 0,
			'scanned'   => 0,
			'truncated' => false,
			'error'     => '',
			'time'      => time(),
		];

		$basedir = $this->uploads_basedir();

		if ( null === $basedir ) {
			$scan['error'] = __( 'The uploads folder could not be read. Check the folder permissions.', 'icc-gg-wordpress-super-cache' );

			return $scan;
		}

		$registered = $this->registered_files();
		$extensions = $this->allowed_extensions();
		$sites_dir  = $this->sites_directory( $basedir );
		$deadline   = microtime( true ) + self::SCAN_TIME_LIMIT;
		$candidates = [];
		$visited    = 0;

		try {
			$filter = new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( $basedir, FilesystemIterator::SKIP_DOTS ),
				function ( $current ) use ( $sites_dir ) {
					if ( '' === $sites_dir || ! $current->isDir() ) {
						return true;
					}

					return rtrim( str_replace( '\\', '/', $current->getPathname() ), '/' ) !== $sites_dir;
				}
			);

			$iterator = new RecursiveIteratorIterator(
				$filter,
				RecursiveIteratorIterator::LEAVES_ONLY,
				RecursiveIteratorIterator::CATCH_GET_CHILD
			);

			foreach ( $iterator as $item ) {
				++$visited;

				if ( $visited > self::MAX_SCAN_FILES ) {
					$scan['truncated'] = true;
					break;
				}

				if ( 0 === $visited % 500 && microtime( true ) > $deadline ) {
					$scan['truncated'] = true;
					break;
				}

				$relative = $this->relative_path( $item->getPathname(), $basedir );

				if ( '' === $relative || ! $this->is_candidate( $relative, $extensions ) ) {
					continue;
				}

				if ( isset( $registered[ $relative ] ) ) {
					continue;
				}

				$candidates[ $relative ] = [
					'size' => (int) $item->getSize(),
					'time' => (int) $item->getMTime(),
				];
			}
		} catch ( Exception $exception ) {
			// Unreadable sub folders are reported as an incomplete scan.
			$scan['truncated'] = true;
			unset( $exception );
		}

		$scan['scanned'] = $visited;
		$deadline        = microtime( true ) + self::SCAN_TIME_LIMIT;

		foreach ( $candidates as $relative => $info ) {
			if ( microtime( true ) > $deadline ) {
				$scan['truncated'] = true;
				break;
			}

			if ( $this->is_referenced( $relative ) ) {
				++$scan['skipped'];
				continue;
			}

			$scan['files'][ $relative ] = $info;
		}

		// Largest first: the tab renders the heaviest files when the list is capped.
		uasort(
			$scan['files'],
			function ( $a, $b ) {
				return (int) $b['size'] - (int) $a['size'];
			}
		);

		return $scan;
	}

	/**
	 * Validates and deletes one file of the current site.
	 *
	 * @param string     $relative   Path relative to the uploads folder.
	 * @param array|null $registered Registered files of the current site.
	 * @return true|WP_Error
	 */
	protected function delete_file( $relative, $registered = null )
	{
		$relative = $this->normalize_relative( $relative );
		$path     = $this->resolve_path( $relative );

		if ( is_wp_error( $path ) ) {
			return $path;
		}

		$registered = null === $registered ? $this->registered_files() : $registered;

		if ( isset( $registered[ $relative ] ) ) {
			return new WP_Error(
				'icc_orphans_registered',
				__( 'That file is registered in the media library and was kept.', 'icc-gg-wordpress-super-cache' )
			);
		}

		if ( $this->is_referenced( $relative ) ) {
			return new WP_Error(
				'icc_orphans_referenced',
				__( 'That file is still referenced by your content and was kept.', 'icc-gg-wordpress-super-cache' )
			);
		}

		wp_delete_file( $path );

		clearstatcache( true, $path );

		if ( file_exists( $path ) ) {
			return new WP_Error(
				'icc_orphans_delete_failed',
				__( 'The file could not be deleted. Check the file permissions.', 'icc-gg-wordpress-super-cache' )
			);
		}

		return true;
	}

	/**
	 * Resolves a relative path to a file inside the uploads folder.
	 *
	 * @param string $relative Path relative to the uploads folder.
	 * @return string|WP_Error
	 */
	protected function resolve_path( $relative )
	{
		$relative = $this->normalize_relative( $relative );

		if ( '' === $relative || ! $this->is_candidate( $relative ) ) {
			return new WP_Error(
				'icc_orphans_invalid_path',
				__( 'That path is outside the WordPress media folders.', 'icc-gg-wordpress-super-cache' )
			);
		}

		$basedir = $this->uploads_basedir();

		if ( null === $basedir ) {
			return new WP_Error(
				'icc_orphans_no_uploads',
				__( 'The uploads folder could not be read. Check the folder permissions.', 'icc-gg-wordpress-super-cache' )
			);
		}

		$path = realpath( $basedir . '/' . $relative );

		if ( false === $path || ! is_file( $path ) ) {
			return new WP_Error(
				'icc_orphans_missing',
				__( 'That file no longer exists.', 'icc-gg-wordpress-super-cache' )
			);
		}

		$path = str_replace( '\\', '/', $path );

		// Symbols links must not lead outside the uploads folder.
		if ( 0 !== strpos( $path, $basedir . '/' ) ) {
			return new WP_Error(
				'icc_orphans_outside_uploads',
				__( 'That file is outside the uploads folder.', 'icc-gg-wordpress-super-cache' )
			);
		}

		return $path;
	}

	/**
	 * Absolute path of the uploads folder of the current site.
	 *
	 * @return string|null
	 */
	protected function uploads_basedir()
	{
		$uploads = wp_get_upload_dir();

		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return null;
		}

		$basedir = realpath( $uploads['basedir'] );

		if ( false === $basedir || ! is_dir( $basedir ) ) {
			return null;
		}

		return rtrim( str_replace( '\\', '/', $basedir ), '/' );
	}

	/**
	 * Uploads folder holding the media of the other sites of the network.
	 *
	 * Scanning the main site must not walk into the folders of the other sites.
	 *
	 * @param string $basedir Uploads folder of the current site.
	 * @return string Empty when there is nothing to skip.
	 */
	protected function sites_directory( $basedir )
	{
		if ( ! is_multisite() || $this->is_site_directory( $basedir ) ) {
			return '';
		}

		return $basedir . '/sites';
	}

	/**
	 * Whether an uploads folder belongs to one site of a network.
	 *
	 * @param string $basedir Uploads folder.
	 * @return bool
	 */
	protected function is_site_directory( $basedir )
	{
		return 1 === preg_match( '#/sites/[0-9]+$#', str_replace( '\\', '/', $basedir ) );
	}

	/**
	 * Collects every file the media library of the current site points at.
	 *
	 * Reads the attachment bookkeeping meta directly, so attachments with
	 * thousands of rows do not have to be loaded as posts.
	 *
	 * @return array Relative paths as keys.
	 */
	protected function registered_files()
	{
		global $wpdb;

		$basedir     = $this->uploads_basedir();
		$basedir     = null === $basedir ? '' : $basedir;
		$files       = [];
		$directories = [];
		$batch       = 500;
		$last_id     = 0;

		do {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_id > %d ORDER BY meta_id ASC LIMIT %d",
					'_wp_attached_file',
					$last_id,
					$batch
				)
			);

			$rows = is_array( $rows ) ? $rows : [];

			foreach ( $rows as $row ) {
				$last_id  = (int) $row->meta_id;
				$relative = $this->normalize_registered( $row->meta_value, $basedir );

				if ( '' === $relative ) {
					continue;
				}

				$files[ $relative ] = true;

				$post_id = (int) $row->post_id;

				if ( ! isset( $directories[ $post_id ] ) ) {
					$directories[ $post_id ] = $this->directory_of( $relative );
				}
			}
		} while ( count( $rows ) === $batch );

		$last_id = 0;

		do {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_id > %d ORDER BY meta_id ASC LIMIT %d",
					'_wp_attachment_metadata',
					$last_id,
					$batch
				)
			);

			$rows = is_array( $rows ) ? $rows : [];

			foreach ( $rows as $row ) {
				$last_id = (int) $row->meta_id;
				$meta    = maybe_unserialize( $row->meta_value );

				if ( ! is_array( $meta ) ) {
					continue;
				}

				$post_id   = (int) $row->post_id;
				$directory = isset( $directories[ $post_id ] ) ? $directories[ $post_id ] : '';

				foreach ( $this->metadata_files( $meta ) as $file ) {
					$relative = $this->normalize_registered( $this->meta_relative( $file, $directory ), $basedir );

					if ( '' !== $relative ) {
						$files[ $relative ] = true;
					}
				}
			}
		} while ( count( $rows ) === $batch );

		$last_id = 0;

		do {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_id > %d ORDER BY meta_id ASC LIMIT %d",
					'_wp_attachment_backup_sizes',
					$last_id,
					$batch
				)
			);

			$rows = is_array( $rows ) ? $rows : [];

			foreach ( $rows as $row ) {
				$last_id = (int) $row->meta_id;
				$meta    = maybe_unserialize( $row->meta_value );

				if ( ! is_array( $meta ) ) {
					continue;
				}

				$post_id   = (int) $row->post_id;
				$directory = isset( $directories[ $post_id ] ) ? $directories[ $post_id ] : '';

				foreach ( $meta as $size ) {
					if ( ! is_array( $size ) || empty( $size['file'] ) || ! is_string( $size['file'] ) ) {
						continue;
					}

					$relative = $this->normalize_registered( $this->meta_relative( $size['file'], $directory ), $basedir );

					if ( '' !== $relative ) {
						$files[ $relative ] = true;
					}
				}
			}
		} while ( count( $rows ) === $batch );

		return $files;
	}

	/**
	 * Lists the file names stored in an attachment metadata array.
	 *
	 * @param array $meta Attachment metadata.
	 * @return string[]
	 */
	protected function metadata_files( $meta )
	{
		$files = [];

		if ( ! empty( $meta['file'] ) && is_string( $meta['file'] ) ) {
			$files[] = $meta['file'];
		}

		if ( ! empty( $meta['original_image'] ) && is_string( $meta['original_image'] ) ) {
			$files[] = $meta['original_image'];
		}

		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size ) {
				if ( is_array( $size ) && ! empty( $size['file'] ) && is_string( $size['file'] ) ) {
					$files[] = $size['file'];
				}
			}
		}

		return $files;
	}

	/**
	 * Prepends the attachment folder to a metadata file name.
	 *
	 * @param string $file      File name from the metadata.
	 * @param string $directory Folder of the attachment, empty when unknown.
	 * @return string
	 */
	protected function meta_relative( $file, $directory )
	{
		$file = (string) $file;

		if ( '' === $directory || false !== strpos( $file, '/' ) ) {
			return $file;
		}

		return $directory . '/' . $file;
	}

	/**
	 * Whether a relative path can be an orphan image of the current site.
	 *
	 * Accepts the file layouts WordPress writes into the uploads folder, so
	 * plugin folders such as `wpforms/` are never treated as orphans.
	 *
	 * @param string     $relative   Path relative to the uploads folder.
	 * @param array|null $extensions Allowed image extensions.
	 * @return bool
	 */
	protected function is_candidate( $relative, $extensions = null )
	{
		if ( 1 !== preg_match( '#^(?:[0-9]{4}/[0-9]{2}/)?[^/]+$#', $relative ) ) {
			return false;
		}

		$extensions = null === $extensions ? $this->allowed_extensions() : $extensions;
		$extension  = strtolower( pathinfo( $relative, PATHINFO_EXTENSION ) );

		return '' !== $extension && isset( $extensions[ $extension ] );
	}

	/**
	 * Image extensions accepted by the media library on this server.
	 *
	 * @return array Extensions as keys.
	 */
	protected function allowed_extensions()
	{
		$extensions = [];

		foreach ( wp_get_mime_types() as $file_extensions => $mime ) {
			if ( 0 !== strpos( $mime, 'image/' ) ) {
				continue;
			}

			foreach ( explode( '|', $file_extensions ) as $extension ) {
				$extensions[ strtolower( $extension ) ] = true;
			}
		}

		$extensions = apply_filters( 'icc_gg_wordpress_super_cache_orphan_images_extensions', $extensions );

		return is_array( $extensions ) ? $extensions : [];
	}

	/**
	 * Turns an absolute path into a path relative to the uploads folder.
	 *
	 * @param string $pathname Absolute path.
	 * @param string $basedir  Absolute uploads folder.
	 * @return string
	 */
	protected function relative_path( $pathname, $basedir )
	{
		$pathname = str_replace( '\\', '/', (string) $pathname );
		$base     = rtrim( str_replace( '\\', '/', $basedir ), '/' ) . '/';

		if ( 0 !== strpos( $pathname, $base ) ) {
			return '';
		}

		return $this->normalize_relative( substr( $pathname, strlen( $base ) ) );
	}

	/**
	 * Cleans a relative path and rejects traversal.
	 *
	 * @param string $relative Raw path.
	 * @return string Empty when the path is not usable.
	 */
	protected function normalize_relative( $relative )
	{
		$relative = str_replace( '\\', '/', (string) $relative );
		$relative = ltrim( trim( $relative ), '/' );

		if ( '' === $relative ) {
			return '';
		}

		if ( 1 === preg_match( '#(^|/)\.\.(/|$)#', $relative ) || false !== strpos( $relative, "\0" ) ) {
			return '';
		}

		return rtrim( $relative, '/' );
	}

	/**
	 * Normalizes a path stored by the media library.
	 *
	 * @param string $relative Raw meta value.
	 * @param string $basedir  Uploads folder of the current site.
	 * @return string Empty when the path cannot describe a local file.
	 */
	protected function normalize_registered( $relative, $basedir )
	{
		$relative = $this->normalize_relative( $relative );

		if ( '' === $relative ) {
			return '';
		}

		$basedir = str_replace( '\\', '/', (string) $basedir );

		if ( 1 === preg_match( '#/sites/([0-9]+)$#', $basedir, $matches ) ) {
			$prefix = 'sites/' . $matches[1] . '/';

			if ( 0 === strpos( $relative, $prefix ) ) {
				$relative = substr( $relative, strlen( $prefix ) );
			}
		}

		if ( 0 === strpos( $relative, 'sites/' ) ) {
			return '';
		}

		return $relative;
	}

	/**
	 * Folder of a relative path, empty when the file sits in the uploads root.
	 *
	 * @param string $relative Path relative to the uploads folder.
	 * @return string
	 */
	protected function directory_of( $relative )
	{
		$directory = str_replace( '\\', '/', dirname( (string) $relative ) );

		if ( '.' === $directory || '/' === $directory ) {
			return '';
		}

		return trim( $directory, '/' );
	}

	/**
	 * Whether a file name is still mentioned somewhere in the site content.
	 *
	 * @param string $relative Path relative to the uploads folder.
	 * @return bool
	 */
	protected function is_referenced( $relative )
	{
		global $wpdb;

		$basename = wp_basename( $relative );

		if ( '' === $basename ) {
			return true;
		}

		if ( ! apply_filters( 'icc_gg_wordpress_super_cache_orphan_images_reference_check', true, $relative ) ) {
			return false;
		}

		$needle = '%' . $wpdb->esc_like( $basename ) . '%';

		// Attachment bookkeeping only describes the attachment: a stale row of a
		// deleted attachment must not protect every file of the uploads folder.
		$meta_keys = [
			'_wp_attached_file',
			'_wp_attachment_metadata',
			'_wp_attachment_backup_sizes',
			'_wp_attachment_image_alt',
			ICC_GG_WordPress_Super_Cache_Image_Optimizer::META_KEY,
		];

		$placeholders = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );

		$queries = [
			$wpdb->prepare( "SELECT 1 FROM {$wpdb->posts} WHERE post_content LIKE %s LIMIT 1", $needle ),
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_value LIKE %s AND meta_key NOT IN ({$placeholders}) LIMIT 1",
				array_merge( [ $needle ], $meta_keys )
			),
			// The scan itself is cached in a transient, which lives in this table
			// when no external object cache is in use.
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->options} WHERE option_value LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s LIMIT 1",
				$needle,
				$wpdb->esc_like( '_transient_' ) . '%',
				$wpdb->esc_like( '_site_transient_' ) . '%'
			),
		];

		if ( ! empty( $wpdb->termmeta ) ) {
			$queries[] = $wpdb->prepare( "SELECT 1 FROM {$wpdb->termmeta} WHERE meta_value LIKE %s LIMIT 1", $needle );
		}

		foreach ( $queries as $query ) {
			if ( $wpdb->get_var( $query ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
				return true;
			}
		}

		return false;
	}

	/**
	 * Switches to a site of the network while its files are read or deleted.
	 *
	 * @param int $blog_id Site id.
	 * @return bool Whether the site was switched.
	 */
	protected function switch_site( $blog_id )
	{
		if ( ! is_multisite() || (int) $blog_id === (int) get_current_blog_id() ) {
			return false;
		}

		switch_to_blog( (int) $blog_id );

		return true;
	}

	/**
	 * Restores the site that was active before scanning or deleting.
	 *
	 * @param bool $switched Whether switch_site() switched the site.
	 * @return void
	 */
	protected function restore_site( $switched )
	{
		if ( $switched ) {
			restore_current_blog();
		}
	}

	/**
	 * Option name holding the scan of one site for the current user.
	 *
	 * @param int $blog_id Site the scan belongs to.
	 * @return string
	 */
	protected function transient_key( $blog_id )
	{
		return self::TRANSIENT_PREFIX . (int) $blog_id . '_' . get_current_user_id();
	}

	/**
	 * Caches a scan result.
	 *
	 * @param int   $blog_id Site the scan belongs to.
	 * @param array $scan    Scan result.
	 * @return void
	 */
	protected function store_scan( $blog_id, array $scan )
	{
		set_transient( $this->transient_key( $blog_id ), $scan, self::TRANSIENT_TTL );
	}
}
