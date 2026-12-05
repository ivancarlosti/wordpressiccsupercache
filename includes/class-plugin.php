<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Main plugin class.
 *
 * @package   ICC_GG_WordPress_Super_Cache
 * @category  General
 * @author    Ivan Carlos
 * @copyright 2007-2026 Ivan Carlos Consultoria
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GPL-3.0-or-later
 */

/**
 * Main plugin class definition
 */
class ICC_GG_WordPress_Super_Cache_Plugin
{
	/**
	 * Option that stores the selective flush preference.
	 *
	 * On multisite the network option with the same name is used.
	 *
	 * @var string
	 */
	const SELECTIVE_FLUSH_OPTION = 'icc_gg_wordpress_super_cache_selective_flush';

	/**
	 * Settings page uri
	 *
	 * @var string $page
	 */
	private $page = '';

	/**
	 * Settings page slug
	 *
	 * Screen id of the settings page. On multisite it ends with `-network`,
	 * like every other network admin screen.
	 *
	 * @var string $screen
	 */
	private $screen = '';

	/**
	 * Settings page hook suffix
	 *
	 * Hook fired by `add_submenu_page()` for the settings page, which is the
	 * same on single site and on network admin, because the parent menu file
	 * is mapped to the `settings` prefix in both cases. It must not be
	 * replaced by `$screen`: the `-network` suffix belongs to screen ids
	 * only, so hooks built from it never run under network admin.
	 *
	 * @var string $page_hook
	 */
	private $page_hook = 'settings_page_icc-gg-wordpress-super-cache';

	/**
	 * Allowed setting page actions
	 *
	 * @var string[] $actions
	 */
	private $actions = [
		'enable-cache',
		'disable-cache',
		'flush-cache',
		'update-dropin',
		'purge-nginx-cache',
		'enable-local-cache',
		'disable-local-cache',
		'purge-local-cache',
		'preload-local-cache',
		'replace-advanced-cache',
		'write-page-cache-loader',
		'reset-local-exclusions',
		'revert-wp-config',
		'enable-varnish-cache',
		'disable-varnish-cache',
		'purge-varnish-cache',
		'test-varnish-cache',
		'enable-cloudfront-cache',
		'disable-cloudfront-cache',
		'purge-cloudfront-cache',
		'test-cloudfront-cache',
		'purge-cloudfront-urls',
		'reset-image-optimizer',
	];

	/**
	 * Settings messages of this plugin waiting to be printed on its page
	 *
	 * They are taken out of the Settings API storage by
	 * `capture_admin_notices()` before the admin header is printed, because
	 * `wp-admin/admin-header.php` prints every pending settings error through
	 * `wp-admin/options-head.php` on pages under "Settings".
	 *
	 * @var array[] $settings_notices
	 */
	private $settings_notices = [];

	/**
	 * Plugin instance property
	 *
	 * @var ICC_GG_WordPress_Super_Cache_Plugin|null
	 */
	private static $instance;

	/**
	 * Plugin instantiation method
	 *
	 * @return ICC_GG_WordPress_Super_Cache_Plugin
	 */
	public static function instance()
	{
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct()
	{
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		if ( is_multisite() ) {
			$this->page = 'settings.php?page=icc-gg-wordpress-super-cache';
			$this->screen = 'settings_page_icc-gg-wordpress-super-cache-network';
		} else {
			$this->page = 'options-general.php?page=icc-gg-wordpress-super-cache';
			$this->screen = 'settings_page_icc-gg-wordpress-super-cache';
		}

		ICC_GG_WordPress_Super_Cache_Metrics::init();
		ICC_GG_WordPress_Super_Cache_Nginx_Cache::instance();
		ICC_GG_WordPress_Super_Cache_Page_Cache::instance();
		ICC_GG_WordPress_Super_Cache_Local_Cache::instance();
		ICC_GG_WordPress_Super_Cache_Varnish_Cache::instance();
		ICC_GG_WordPress_Super_Cache_CloudFront_Cache::instance();
		ICC_GG_WordPress_Super_Cache_Image_Optimizer::instance();
		ICC_GG_WordPress_Super_Cache_Orphan_Images::instance();

		$this->add_actions_and_filters();
	}

	/**
	 * Adds all necessary hooks
	 *
	 * @return void
	 */
	public function add_actions_and_filters()
	{
		add_action( 'deactivate_plugin', [ $this, 'on_deactivation' ] );
		add_action( 'admin_init', [ $this, 'maybe_update_dropin' ] );
		add_action( 'admin_init', [ $this, 'maybe_redirect' ] );
		add_action( 'init', [ $this, 'init' ] );

		if ( did_action( 'plugins_loaded' ) ) {
			$this->define_selective_flush_constant();
		} else {
			add_action( 'plugins_loaded', [ $this, 'define_selective_flush_constant' ], 1 );
		}

		add_action( is_multisite() ? 'network_admin_menu' : 'admin_menu', [ $this, 'add_admin_menu_page' ] );

		add_action( 'admin_notices', [ $this, 'show_admin_notices' ] );
		add_action( 'network_admin_notices', [ $this, 'show_admin_notices' ] );

		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_styles' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_scripts' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_redis_metrics' ] );

		add_action( 'admin_bar_menu', [ $this, 'render_admin_bar' ], 998 );

		add_action( sprintf( 'load-%s', $this->page_hook ), [ $this, 'do_admin_actions' ] );

		// After do_admin_actions(), which ends every POST request with a redirect.
		add_action( sprintf( 'load-%s', $this->page_hook ), [ $this, 'capture_admin_notices' ], 20 );

		add_action( 'wp_dashboard_setup', [ $this, 'setup_dashboard_widget' ] );
		add_action( 'wp_network_dashboard_setup', [ $this, 'setup_dashboard_widget' ] );

		add_action( 'wp_ajax_icc_gg_wordpress_super_cache_flush_cache', [ $this, 'ajax_flush_cache' ] );
		add_action( 'wp_ajax_icc_gg_wordpress_super_cache_optimize_images', [ $this, 'ajax_optimize_images' ] );

		add_action( 'admin_post_icc_gg_wordpress_super_cache_check_updates', [ $this, 'handle_check_updates' ] );

		add_filter( 'plugin_row_meta', [ $this, 'add_plugin_row_meta' ], 10, 2 );
		add_filter( sprintf( '%splugin_action_links_%s', is_multisite() ? 'network_admin_' : '', ICC_GG_WORDPRESS_SUPER_CACHE_BASENAME ), [ $this, 'add_plugin_actions_links' ] );

		add_action( 'wp_head', [ $this, 'register_shutdown_hooks' ] );

		add_action( 'icc_gg_wordpress_super_cache_enable', [ $this, 'maybe_delete_transients' ] );

		add_filter( 'qm/collectors', [ $this, 'register_qm_collector' ], 25 );
		add_filter( 'qm/outputter/html', [ $this, 'register_qm_output' ] );

		add_filter( 'perflab_disable_object_cache_dropin', '__return_true' );
		add_filter( 'w3tc_config_item_objectcache.enabled', '__return_false' );
		add_action( 'litespeed_init', [ $this, 'litespeed_disable_objectcache' ] );
	}

	/**
	 * Callback of the `init` hook.
	 *
	 * @return void
	 */
	public function init()
	{
		if ( is_admin() && ! wp_next_scheduled( 'icc_gg_wordpress_super_cache_discard_metrics' ) ) {
			wp_schedule_event( time(), 'hourly', 'icc_gg_wordpress_super_cache_discard_metrics' );
		}
	}

	/**
	 * Adds a submenu page to "Settings"
	 *
	 * @return void
	 */
	public function add_admin_menu_page()
	{
		add_submenu_page(
			is_multisite() ? 'settings.php' : 'options-general.php',
			__( 'ICC.gg WordPress Super Cache', 'icc-gg-wordpress-super-cache' ),
			__( 'Super Cache', 'icc-gg-wordpress-super-cache' ),
			$this->manage_redis_capability(),
			'icc-gg-wordpress-super-cache',
			[ $this, 'show_admin_page' ]
		);
	}

	/**
	 * Displays the settings page
	 *
	 * @return void
	 */
	public function show_admin_page()
	{
		// Request filesystem credentials?
		if ( isset( $_GET['_wpnonce'], $_GET['action'] ) ) {
			$action = sanitize_key( $_GET['action'] );
			$nonce = sanitize_key( $_GET['_wpnonce'] );

			foreach ( $this->actions as $name ) {
				// Nonce verification.
				if ( $action === $name && wp_verify_nonce( $nonce, $action ) ) {
					$url = $this->action_link( $action );

					if ( $this->initialize_filesystem( $url ) === false ) {
						return; // Request filesystem credentials.
					}
				}
			}
		}

		if ( wp_next_scheduled( 'icc_gg_wordpress_super_cache_gather_metrics' ) ) {
			wp_clear_scheduled_hook( 'icc_gg_wordpress_super_cache_gather_metrics' );
		}

		ICC_GG_WordPress_Super_Cache_UI::register_tab(
			'redis',
			__( 'Redis Object Cache', 'icc-gg-wordpress-super-cache' ),
			[ 'default' => true ]
		);

		ICC_GG_WordPress_Super_Cache_UI::register_tab(
			'local',
			__( 'Page Cache', 'icc-gg-wordpress-super-cache' )
		);

		ICC_GG_WordPress_Super_Cache_UI::register_tab(
			'varnish',
			__( 'Varnish Cache', 'icc-gg-wordpress-super-cache' )
		);

		ICC_GG_WordPress_Super_Cache_UI::register_tab(
			'nginx',
			__( 'nginx FastCGI', 'icc-gg-wordpress-super-cache' )
		);

		ICC_GG_WordPress_Super_Cache_UI::register_tab(
			'cloudfront',
			__( 'CloudFront (AWS)', 'icc-gg-wordpress-super-cache' )
		);

		ICC_GG_WordPress_Super_Cache_UI::register_tab(
			'images',
			__( 'Optimize Images', 'icc-gg-wordpress-super-cache' )
		);

		ICC_GG_WordPress_Super_Cache_UI::register_tab(
			'orphans',
			__( 'Orphan Images', 'icc-gg-wordpress-super-cache' )
		);

		ICC_GG_WordPress_Super_Cache_UI::register_tab(
			'diagnostics',
			__( 'Diagnostics', 'icc-gg-wordpress-super-cache' )
		);

		// Show the admin page.
		require_once ICC_GG_WORDPRESS_SUPER_CACHE_PLUGIN_PATH . '/includes/ui/settings.php';
	}

	/**
	 * Collects the settings messages of this plugin before the admin header runs
	 *
	 * `wp-admin/admin-header.php` includes `wp-admin/options-head.php` for every
	 * page whose `$parent_file` is `options-general.php`, and that file calls
	 * `settings_errors()`. On a single site install the messages stored by
	 * `redirect_with_messages()` were therefore printed once there and once more
	 * by `includes/ui/settings.php`, so every notice of this plugin showed up
	 * twice on the settings page.
	 *
	 * Taking the messages of this plugin out of the Settings API storage before
	 * the header is printed leaves a single copy of each notice, in the same
	 * place, on single site and network admin installs alike. Messages of
	 * WordPress and of other plugins are left untouched.
	 *
	 * @return void
	 */
	public function capture_admin_notices()
	{
		global $wp_settings_errors;

		$this->settings_notices = [];

		$settings_errors = get_settings_errors();

		if ( empty( $settings_errors ) ) {
			return;
		}

		$foreign_errors = [];

		foreach ( $settings_errors as $settings_error ) {
			if ( 'icc-gg-wordpress-super-cache' === $settings_error['setting'] ) {
				$this->settings_notices[] = $settings_error;

				continue;
			}

			$foreign_errors[] = $settings_error;
		}

		$wp_settings_errors = $foreign_errors;
	}

	/**
	 * Prints the settings messages collected by `capture_admin_notices()`
	 *
	 * The markup mirrors the one of `settings_errors()`, so the notices keep the
	 * WordPress look, their dismiss button and their accessible role.
	 *
	 * @return void
	 */
	public function render_admin_notices()
	{
		foreach ( $this->settings_notices as $settings_notice ) {
			$type = isset( $settings_notice['type'] ) ? $settings_notice['type'] : 'error';
			$type = 'updated' === $type ? 'success' : $type;
			$type = in_array( $type, [ 'error', 'success', 'warning', 'info' ], true ) ? 'notice-' . $type : $type;
			$code = isset( $settings_notice['code'] ) ? $settings_notice['code'] : 'icc_gg_action';

			printf(
				'<div id="%1$s" class="notice %2$s settings-error is-dismissible"><p><strong>%3$s</strong></p></div>',
				esc_attr( 'setting-error-' . $code ),
				esc_attr( $type ),
				wp_kses_post( $settings_notice['message'] )
			);
		}
	}

	/**
	 * Adds the dashboard metrics widget
	 *
	 * @return void
	 */
	public function setup_dashboard_widget()
	{
		if ( ! $this->current_user_can_manage_redis() ) {
			return;
		}

		if ( ! ICC_GG_WordPress_Super_Cache_Metrics::is_enabled() ) {
			return;
		}

		wp_add_dashboard_widget(
			'dashboard_icc_gg_wordpress_super_cache',
			__( 'ICC.gg WordPress Super Cache', 'icc-gg-wordpress-super-cache' ),
			[ $this, 'show_dashboard_widget' ],
			null,
			null,
			'normal',
			'high'
		);
	}

	/**
	 * Displays the dashboard widget
	 *
	 * @return void
	 */
	public function show_dashboard_widget()
	{
		require_once ICC_GG_WORDPRESS_SUPER_CACHE_PLUGIN_PATH . '/includes/ui/widget.php';
	}

	/**
	 * Adds the settings page to the plugin action links on the plugin page
	 *
	 * @param string[] $links The current plugin action links.
	 * @return string[]
	 */
	public function add_plugin_actions_links( $links )
	{
		$settings = sprintf(
			'<a href="%s">%s</a>',
			network_admin_url( $this->page ),
			esc_html__( 'Settings', 'icc-gg-wordpress-super-cache' )
		);

		return array_merge( [ $settings ], $links );
	}

	/**
	 * Adds plugin meta links on the plugin page.
	 *
	 * The "Check for updates" link performs a real, forced GitHub Releases
	 * lookup instead of opening the repository, so the result is reported in an
	 * admin notice and in the native WordPress update row.
	 *
	 * @param string[] $plugin_meta An array of the plugin's metadata.
	 * @param string   $plugin_file Path to the plugin file relative to the plugins directory.
	 * @return string[] An array of the plugin's metadata.
	 */
	public function add_plugin_row_meta( array $plugin_meta, $plugin_file )
	{
		if ( strpos( $plugin_file, 'icc-gg-wordpress-super-cache.php' ) === false ) {
			return $plugin_meta;
		}

		if ( current_user_can( 'update_plugins' ) ) {
			$plugin_meta[] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( ICC_GG_WordPress_Super_Cache_Github_Updater::check_url() ),
				esc_html__( 'Check for updates', 'icc-gg-wordpress-super-cache' )
			);
		}

		$plugin_meta[] = sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
			'https://github.com/ivancarlosti/wordpressiccsupercache/releases',
			esc_html__( 'Release notes', 'icc-gg-wordpress-super-cache' )
		);

		return $plugin_meta;
	}

	/**
	 * Forces a GitHub Releases lookup and reports the result on the Plugins
	 * screen.
	 *
	 * @return void
	 */
	public function handle_check_updates()
	{
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to check for plugin updates on this site.', 'icc-gg-wordpress-super-cache' ) );
		}

		check_admin_referer( 'icc_gg_wordpress_super_cache_check_updates' );

		if ( ! class_exists( 'ICC_GG_WordPress_Super_Cache_Github_Updater' ) ) {
			wp_die( esc_html__( 'The update checker is not available.', 'icc-gg-wordpress-super-cache' ) );
		}

		$result = ICC_GG_WordPress_Super_Cache_Github_Updater::check_for_updates();

		set_transient(
			ICC_GG_WordPress_Super_Cache_Github_Updater::RESULT_CACHE_KEY . '_' . get_current_user_id(),
			$result,
			5 * MINUTE_IN_SECONDS
		);

		wp_safe_redirect( self_admin_url( 'plugins.php' ) );
		exit;
	}

	/**
	 * Enqueues admin style resources
	 *
	 * @return void
	 */
	public function enqueue_admin_styles()
	{
		$screen = get_current_screen();

		if ( ! isset( $screen->id ) ) {
			return;
		}

		$screens = [
			$this->screen,
			'dashboard',
			'dashboard-network',
		];

		if ( ! in_array( $screen->id, $screens, true ) ) {
			return;
		}

		wp_enqueue_style(
			'icc-gg-wordpress-super-cache',
			trailingslashit( ICC_GG_WORDPRESS_SUPER_CACHE_PLUGIN_DIR ) . 'assets/css/admin.css',
			[],
			ICC_GG_WORDPRESS_SUPER_CACHE_VERSION
		);

		if ( function_exists( 'icc_gg_wordpress_super_cache_is_rtl_locale' ) && icc_gg_wordpress_super_cache_is_rtl_locale() ) {
			wp_enqueue_style(
				'icc-gg-wordpress-super-cache-rtl',
				trailingslashit( ICC_GG_WORDPRESS_SUPER_CACHE_PLUGIN_DIR ) . 'assets/css/admin-rtl.css',
				[ 'icc-gg-wordpress-super-cache' ],
				ICC_GG_WORDPRESS_SUPER_CACHE_VERSION
			);
		}
	}

	/**
	 * Enqueues admin script resources
	 *
	 * @return void
	 */
	public function enqueue_admin_scripts()
	{
		$screen = get_current_screen();

		if ( ! isset( $screen->id ) ) {
			return;
		}

		$screens = [
			$this->screen,
			'dashboard',
			'dashboard-network',
		];

		if ( ! in_array( $screen->id, $screens, true ) ) {
			return;
		}

		$clipboard = file_exists( ABSPATH . WPINC . '/js/clipboard.min.js' );

		wp_enqueue_script(
			'icc-gg-wordpress-super-cache',
			plugins_url( 'assets/js/admin.js', ICC_GG_WORDPRESS_SUPER_CACHE_FILE ),
			array_merge( [ 'jquery', 'underscore' ], $clipboard ? [ 'clipboard' ] : [] ),
			ICC_GG_WORDPRESS_SUPER_CACHE_VERSION,
			true
		);

		wp_localize_script(
			'icc-gg-wordpress-super-cache',
			'icc_gg_wordpress_super_cache',
			[
				'jQuery' => 'jQuery',
				'is_wp7' => version_compare( get_bloginfo( 'version' ), '7.0-dev', '>=' ),
				'l10n' => [
					'time' => __( 'Time', 'icc-gg-wordpress-super-cache' ),
					'bytes' => __( 'Bytes', 'icc-gg-wordpress-super-cache' ),
					'ratio' => __( 'Ratio', 'icc-gg-wordpress-super-cache' ),
					'calls' => __( 'Calls', 'icc-gg-wordpress-super-cache' ),
					'no_data' => __( 'Not enough data collected, yet.', 'icc-gg-wordpress-super-cache' ),
					'no_cache' => __( 'Enable object cache to collect data.', 'icc-gg-wordpress-super-cache' ),
					'optimizing' => __( 'Optimizing…', 'icc-gg-wordpress-super-cache' ),
					'optimize_done' => __( 'All images were optimized.', 'icc-gg-wordpress-super-cache' ),
					'optimize_error' => __( 'The images could not be optimized.', 'icc-gg-wordpress-super-cache' ),
				],
				'images' => [
					'ajax_url' => admin_url( 'admin-ajax.php' ),
					'action' => 'icc_gg_wordpress_super_cache_optimize_images',
					'nonce' => wp_create_nonce( 'icc_gg_wordpress_super_cache_images_batch' ),
					'batch' => (int) ICC_GG_WordPress_Super_Cache_Image_Optimizer::instance()->get_setting( 'batch' ),
				],
			]
		);
	}

	/**
	 * Enqueues scripts to display recorded metrics
	 *
	 * @return void
	 */
	public function enqueue_redis_metrics()
	{
		if ( ! ICC_GG_WordPress_Super_Cache_Metrics::is_enabled() ) {
			return;
		}

		$screen = get_current_screen();

		if ( ! isset( $screen->id ) ) {
			return;
		}

		if ( ! in_array( $screen->id, [ $this->screen, 'dashboard', 'dashboard-network' ], true ) ) {
			return;
		}

		wp_enqueue_script(
			'icc-gg-wordpress-super-cache-charts',
			plugins_url( 'assets/js/apexcharts.min.js', ICC_GG_WORDPRESS_SUPER_CACHE_FILE ),
			[],
			ICC_GG_WORDPRESS_SUPER_CACHE_VERSION,
			true
		);

		if ( ! $this->get_redis_status() ) {
			return;
		}

		$min_time = $screen->id === $this->screen
			? ICC_GG_WordPress_Super_Cache_Metrics::max_time()
			: MINUTE_IN_SECONDS * 30;

		$metrics = ICC_GG_WordPress_Super_Cache_Metrics::get( $min_time );

		wp_localize_script( 'icc-gg-wordpress-super-cache', 'icc_gg_wordpress_super_cache_metrics', $metrics );
	}

	/**
	 * Registers a new cache collector for the Query Monitor plugin
	 *
	 * @param array $collectors Array of currently registered collectors.
	 * @return array
	 */
	public function register_qm_collector( array $collectors )
	{
		$collectors['cache'] = new ICC_GG_WordPress_Super_Cache_QM_Collector();

		return $collectors;
	}

	/**
	 * Registers a new cache output using our collector for the Query Monitor plugin
	 *
	 * @param array $output Array of current QM_Output handlers.
	 * @return array
	 */
	public function register_qm_output( $output )
	{
		$collector = \QM_Collectors::get( 'cache' );

		if (
			$collector instanceof ICC_GG_WordPress_Super_Cache_QM_Collector &&
			method_exists( 'QM_Output_Html', 'before_non_tabular_output' )
		) {
			$output['cache'] = new ICC_GG_WordPress_Super_Cache_QM_Output( $collector );
		}

		return $output;
	}

	/**
	 * Checks if the `object-cache.php` drop-in exists
	 *
	 * @return bool
	 */
	public function object_cache_dropin_exists()
	{
		return file_exists( WP_CONTENT_DIR . '/object-cache.php' );
	}

	/**
	 * Returns the `PluginURI` values used by earlier versions of the plugin.
	 *
	 * Existing installations still carry a drop-in file that was written before
	 * the plugin was renamed, so those URIs must keep validating as our own.
	 *
	 * @return string[]
	 */
	protected function legacy_plugin_uris()
	{
		return [
			'https://github.com/ivancarlosti/wordpressiccredisobjectcache',
		];
	}

	/**
	 * Checks whether a drop-in `PluginURI` belongs to this plugin.
	 *
	 * @param string $uri The `PluginURI` of the drop-in.
	 * @return bool
	 */
	protected function is_own_dropin_uri( $uri )
	{
		$plugin = get_plugin_data( ICC_GG_WORDPRESS_SUPER_CACHE_PLUGIN_PATH . '/includes/dropins/object-cache.php' );

		if ( isset( $plugin['PluginURI'] ) && $uri === $plugin['PluginURI'] ) {
			return true;
		}

		return in_array( $uri, $this->legacy_plugin_uris(), true );
	}

	/**
	 * Validates the `object-cache.php` drop-in
	 *
	 * @return bool
	 */
	public function validate_object_cache_dropin()
	{
		if ( ! $this->object_cache_dropin_exists() ) {
			return false;
		}

		$dropin = get_plugin_data( WP_CONTENT_DIR . '/object-cache.php' );
		$plugin = get_plugin_data( ICC_GG_WORDPRESS_SUPER_CACHE_PLUGIN_PATH . '/includes/dropins/object-cache.php' );

		/**
		 * Filters the drop-in validation state
		 *
		 * @since 2.0.16
		 * @param bool   $state      The validation state of the drop-in.
		 * @param string $dropin     The `PluginURI` of the drop-in.
		 * @param string $plugin     The `PluginURI` of the plugin.
		 */
		return apply_filters(
			'icc_gg_wordpress_super_cache_validate_dropin',
			$dropin['PluginURI'] === $plugin['PluginURI'] || $this->is_own_dropin_uri( $dropin['PluginURI'] ),
			$dropin['PluginURI'],
			$plugin['PluginURI']
		);
	}

	/**
	 * Checks if the `object-cache.php` drop-in is outdated
	 *
	 * @return bool
	 */
	public function object_cache_dropin_outdated()
	{
		if ( ! $this->object_cache_dropin_exists() ) {
			return false;
		}

		$dropin = get_plugin_data( WP_CONTENT_DIR . '/object-cache.php' );
		$plugin = get_plugin_data( ICC_GG_WORDPRESS_SUPER_CACHE_PLUGIN_PATH . '/includes/dropins/object-cache.php' );

		// Drop-ins created by earlier versions are always updated.
		if ( $dropin['PluginURI'] !== $plugin['PluginURI'] && $this->is_own_dropin_uri( $dropin['PluginURI'] ) ) {
			return true;
		}

		if ( $dropin['PluginURI'] === $plugin['PluginURI'] ) {
			return version_compare( $dropin['Version'], $plugin['Version'], '<' );
		}

		return false;
	}

	/**
	 * Retrieves the current human-readable status
	 *
	 * @return string
	 */
	public function get_status()
	{
		global $wp_object_cache;

		if ( defined( 'WP_REDIS_DISABLED' ) && WP_REDIS_DISABLED ) {
			return __( 'Disabled', 'icc-gg-wordpress-super-cache' );
		}

		if ( ! $this->object_cache_dropin_exists() ) {
			return __( 'Not enabled', 'icc-gg-wordpress-super-cache' );
		}

		if ( $this->object_cache_dropin_outdated() ) {
			return __( 'Drop-in is outdated', 'icc-gg-wordpress-super-cache' );
		}

		if ( ! $this->validate_object_cache_dropin() ) {
			return __( 'Drop-in is invalid', 'icc-gg-wordpress-super-cache' );
		}

		if ( method_exists( $wp_object_cache, 'redis_status' ) ) {
			return $wp_object_cache->redis_status()
				? __( 'Connected', 'icc-gg-wordpress-super-cache' )
				: __( 'Not connected', 'icc-gg-wordpress-super-cache' );
		}

		return __( 'Unknown', 'icc-gg-wordpress-super-cache' );
	}

	/**
	 * Retrieves the Redis connection status
	 *
	 * @return bool|null Boolean Redis connection status if available, null otherwise.
	 */
	public function get_redis_status()
	{
		global $wp_object_cache;

		if ( defined( 'WP_REDIS_DISABLED' ) && WP_REDIS_DISABLED ) {
			return null;
		}

		if ( $this->object_cache_dropin_outdated() ) {
			return null;
		}

		if ( ! $this->validate_object_cache_dropin() ) {
			return null;
		}

		if ( ! method_exists( $wp_object_cache, 'redis_status' ) ) {
			return null;
		}

		return $wp_object_cache->redis_status();
	}

	/**
	 * Check whether we can connect to Redis via Predis.
	 *
	 * @return bool|string
	 */
	public function check_redis_connection()
	{
		try {
			$predis = new ICC_GG_WordPress_Super_Cache_Predis();
			$predis->connect();
		} catch ( Exception $error ) {
			return $error->getMessage();
		}

		return true;
	}

	/**
	 * Returns the redis version if possible
	 *
	 * @see WP_Object_Cache::redis_version()
	 * @return null|string
	 */
	public function get_redis_version()
	{
		global $wp_object_cache;

		if ( defined( 'WP_REDIS_DISABLED' ) && WP_REDIS_DISABLED ) {
			return null;
		}

		if ( ! $this->validate_object_cache_dropin() || ! method_exists( $wp_object_cache, 'redis_version' ) ) {
			return null;
		}

		return $wp_object_cache->redis_version();
	}

	/**
	 * Returns the currently used redis client (if any)
	 *
	 * @return null|string
	 */
	public function get_redis_client_name()
	{
		global $wp_object_cache;

		if ( isset( $wp_object_cache->diagnostics[ 'client' ] ) ) {
			return $wp_object_cache->diagnostics[ 'client' ];
		}

		if ( ! defined( 'WP_REDIS_CLIENT' ) ) {
			return null;
		}

		return WP_REDIS_CLIENT;
	}

	/**
	 * Fetches the redis diagnostics data
	 *
	 * @return null|array
	 */
	public function get_diagnostics()
	{
		global $wp_object_cache;

		if ( ! $this->validate_object_cache_dropin() || ! property_exists( $wp_object_cache, 'diagnostics' ) ) {
			return null;
		}

		return $wp_object_cache->diagnostics;
	}

	/**
	 * Retrieves the effective Redis key prefix.
	 *
	 * The drop-in knows whether the prefix was defined or generated and returns
	 * the sanitized value. Without an active drop-in the configured constant is
	 * sanitized locally so the screen never shows punctuation from a host
	 * injected salt.
	 *
	 * @return string|null
	 */
	public function get_redis_prefix()
	{
		global $wp_object_cache;

		if (
			$this->validate_object_cache_dropin() &&
			is_object( $wp_object_cache ) &&
			method_exists( $wp_object_cache, 'get_key_prefix' )
		) {
			return $wp_object_cache->get_key_prefix();
		}

		if ( defined( 'WP_REDIS_PREFIX' ) ) {
			$configured = ICC_GG_WordPress_Super_Cache_Key_Prefix::sanitize( WP_REDIS_PREFIX );

			if ( '' !== $configured ) {
				return $configured;
			}

			/*
			 * The constant only contained punctuation. Show the generated prefix
			 * the client will actually use together with the sanitized warning
			 * instead of hiding the row.
			 */
			return ICC_GG_WordPress_Super_Cache_Key_Prefix::resolve();
		}

		if ( 'defined' === ICC_GG_WordPress_Super_Cache_Key_Prefix::source() ) {
			return ICC_GG_WordPress_Super_Cache_Key_Prefix::resolve();
		}

		return null;
	}

	/**
	 * Tells whether the effective prefix was generated by the plugin.
	 *
	 * @return bool
	 */
	public function is_redis_prefix_generated()
	{
		global $wp_object_cache;

		if (
			$this->validate_object_cache_dropin() &&
			is_object( $wp_object_cache ) &&
			method_exists( $wp_object_cache, 'get_key_prefix_source' )
		) {
			return 'generated' === $wp_object_cache->get_key_prefix_source();
		}

		return 'generated' === ICC_GG_WordPress_Super_Cache_Key_Prefix::source();
	}

	/**
	 * Tells whether the configured prefix had to be sanitized.
	 *
	 * Compares the raw configured value with the effective prefix so every
	 * source is covered: a constant in wp-config.php, a value the drop-in mapped
	 * from the environment, and `WP_CACHE_KEY_SALT`.
	 *
	 * @return bool
	 */
	public function is_redis_prefix_sanitized()
	{
		$raw = null;

		if ( defined( 'WP_REDIS_PREFIX' ) ) {
			$raw = (string) WP_REDIS_PREFIX;
		} elseif ( defined( 'WP_CACHE_KEY_SALT' ) ) {
			$raw = (string) WP_CACHE_KEY_SALT;
		} else {
			$env_prefix = getenv( 'WP_REDIS_PREFIX' );

			if ( false !== $env_prefix && '' !== trim( (string) $env_prefix ) ) {
				$raw = (string) $env_prefix;
			}
		}

		if ( null === $raw ) {
			return false;
		}

		$effective = $this->get_redis_prefix();

		return null !== $effective && $raw !== $effective;
	}

	/**
	 * Returns where the configured prefix came from.
	 *
	 * @return string One of the `ICC_GG_WordPress_Super_Cache_Key_Prefix::SOURCE_*` constants.
	 */
	public function get_redis_prefix_source_detail()
	{
		return ICC_GG_WordPress_Super_Cache_Key_Prefix::source_detail();
	}

	/**
	 * Returns a human-readable label for the configured prefix source.
	 *
	 * @return string
	 */
	public function get_redis_prefix_source_label()
	{
		return ICC_GG_WordPress_Super_Cache_Key_Prefix::source_label(
			$this->get_redis_prefix_source_detail()
		);
	}

	/**
	 * Reads the selective flush preference stored by the Redis tab.
	 *
	 * @return bool
	 */
	protected function get_selective_flush_option()
	{
		$value = is_multisite()
			? get_site_option( self::SELECTIVE_FLUSH_OPTION, true )
			: get_option( self::SELECTIVE_FLUSH_OPTION, true );

		return ICC_GG_WordPress_Super_Cache_Key_Prefix::to_bool( $value );
	}

	/**
	 * Tells whether selective flush is defined in wp-config.php or the environment.
	 *
	 * @return bool
	 */
	public function is_selective_flush_locked()
	{
		return defined( 'WP_REDIS_SELECTIVE_FLUSH' );
	}

	/**
	 * Returns the effective selective flush value.
	 *
	 * @return bool
	 */
	public function is_selective_flush_enabled()
	{
		if ( defined( 'WP_REDIS_SELECTIVE_FLUSH' ) ) {
			return ICC_GG_WordPress_Super_Cache_Key_Prefix::to_bool( WP_REDIS_SELECTIVE_FLUSH );
		}

		if ( defined( 'ICC_GG_SUPER_CACHE_SELECTIVE_FLUSH' ) ) {
			return ICC_GG_WordPress_Super_Cache_Key_Prefix::to_bool( ICC_GG_SUPER_CACHE_SELECTIVE_FLUSH );
		}

		return $this->get_selective_flush_option();
	}

	/**
	 * Exposes the Redis tab setting to the object cache drop-in.
	 *
	 * The drop-in is loaded before plugins, so the selected value is bridged
	 * through a constant as soon as the plugin is available.
	 *
	 * @return void
	 */
	public function define_selective_flush_constant()
	{
		if ( defined( 'ICC_GG_SUPER_CACHE_SELECTIVE_FLUSH' ) ) {
			return;
		}

		$enabled = defined( 'WP_REDIS_SELECTIVE_FLUSH' )
			? ICC_GG_WordPress_Super_Cache_Key_Prefix::to_bool( WP_REDIS_SELECTIVE_FLUSH )
			: $this->get_selective_flush_option();

		define( 'ICC_GG_SUPER_CACHE_SELECTIVE_FLUSH', $enabled );
	}

	/**
	 * Retrieves the redis maximum time to live
	 *
	 * @return null|mixed
	 */
	public function get_redis_maxttl()
	{
		return defined( 'WP_REDIS_MAXTTL' ) ? WP_REDIS_MAXTTL : null;
	}

	/**
	 * Displays admin notices
	 *
	 * @return void
	 */
	public function show_admin_notices()
	{
		/*
		 * Report the result of a manual "Check for updates" request first: the
		 * result transient is stored per user, so it must not be hidden by the
		 * Redis capability check below.
		 */
		$this->show_update_check_notice();

		// Only show admin notices to users with the right capability.
		if ( ! $this->current_user_can_manage_redis() ) {
			return;
		}

		// Do not display the dropin message if you want
		if ( defined( 'WP_REDIS_DISABLE_DROPIN_BANNERS' ) && WP_REDIS_DISABLE_DROPIN_BANNERS ) {
			return;
		}

		if ( $this->object_cache_dropin_exists() ) {
			if ( $this->validate_object_cache_dropin() ) {
				if ( $this->object_cache_dropin_outdated() ) {
					$message = sprintf(
						// translators: %s = Action link to update the drop-in.
						__( 'The Redis object cache drop-in is outdated. Please <a href="%s">update the drop-in</a>.', 'icc-gg-wordpress-super-cache' ),
						$this->action_link( 'update-dropin' )
					);
				}
			} else {
				$message = sprintf(
					// translators: %s = Link to settings page.
					__( 'A foreign object cache drop-in was found. To use Redis for object caching, please <a href="%s">enable the drop-in</a>.', 'icc-gg-wordpress-super-cache' ),
					esc_url( network_admin_url( $this->page ) )
				);
			}

			if ( isset( $message ) ) {
				printf( '<div class="update-nag notice notice-warning inline">%s</div>', wp_kses_post( $message ) );
			}
		}
	}

	/**
	 * Displays the result of a manual "Check for updates" request.
	 *
	 * The result is stored in a short-lived per-user transient by
	 * `handle_check_updates()` and removed once rendered.
	 *
	 * @return void
	 */
	public function show_update_check_notice()
	{
		if ( ! class_exists( 'ICC_GG_WordPress_Super_Cache_Github_Updater' ) ) {
			return;
		}

		$key    = ICC_GG_WordPress_Super_Cache_Github_Updater::RESULT_CACHE_KEY . '_' . get_current_user_id();
		$result = get_transient( $key );

		if ( ! is_array( $result ) || empty( $result['state'] ) ) {
			return;
		}

		delete_transient( $key );

		$version   = isset( $result['version'] ) ? $result['version'] : '';
		$installed = isset( $result['installed'] ) ? $result['installed'] : ICC_GG_WORDPRESS_SUPER_CACHE_VERSION;
		$release   = isset( $result['url'] ) ? $result['url'] : '';

		if ( 'update' === $result['state'] ) {
			$message = sprintf(
				// translators: 1: New version number, 2: Installed version number.
				__( '<strong>ICC.gg WordPress Super Cache %1$s is available.</strong> You are running version %2$s.', 'icc-gg-wordpress-super-cache' ),
				esc_html( $version ),
				esc_html( $installed )
			);

			$actions = '';

			if ( current_user_can( 'update_plugins' ) ) {
				$actions .= sprintf(
					'<a class="button button-primary" href="%1$s">%2$s</a>',
					esc_url( ICC_GG_WordPress_Super_Cache_Github_Updater::update_url() ),
					esc_html__( 'Update now', 'icc-gg-wordpress-super-cache' )
				);
			}

			if ( '' !== $release ) {
				$actions .= sprintf(
					' <a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
					esc_url( $release ),
					esc_html__( 'Release notes', 'icc-gg-wordpress-super-cache' )
				);
			}

			printf(
				'<div class="notice notice-warning"><p>%1$s</p><p>%2$s</p></div>',
				wp_kses_post( $message ),
				wp_kses_post( $actions )
			);

			return;
		}

		if ( 'current' === $result['state'] ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html(
					sprintf(
						// translators: %s: Installed version number.
						__( 'ICC.gg WordPress Super Cache is up to date (version %s).', 'icc-gg-wordpress-super-cache' ),
						$installed
					)
				)
			);

			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'The update check could not reach GitHub. Please try again in a few minutes.', 'icc-gg-wordpress-super-cache' )
		);
	}

	/**
	 * Display the admin bar menu item.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar
	 *
	 * @return void
	 */
	public function render_admin_bar( $wp_admin_bar )
	{
		if ( defined( 'WP_REDIS_DISABLE_ADMINBAR' ) && WP_REDIS_DISABLE_ADMINBAR ) {
			return;
		}

		if ( ! $this->current_user_can_manage_redis() ) {
			return;
		}

		$nodeTitle = __( 'Super Cache', 'icc-gg-wordpress-super-cache' );

		$style = preg_replace( '/\s+/', ' ', $this->admin_bar_style() );
		$script = preg_replace( '/\s+/', ' ', $this->admin_bar_script() );
		$html = "\n{$style}\n{$script}\n";

		$redis_status = $this->get_redis_status();

		$wp_admin_bar->add_node([
			'id' => 'icc-gg-wordpress-super-cache',
			'title' => $nodeTitle,
			'meta' => [
				'html' => $html,
				'class' => $redis_status === false ? 'icc-gg-wordpress-super-cache-error' : '',
			],
		]);

		// Black block: one flush action per enabled cache, in a fixed order.
		if ( $redis_status ) {
			$wp_admin_bar->add_node([
				'parent' => 'icc-gg-wordpress-super-cache',
				'id' => 'icc-gg-wordpress-super-cache-flush',
				'title' => __( 'Flush Redis Object Cache', 'icc-gg-wordpress-super-cache' ),
				'href' => $this->action_link( 'flush-cache' ),
				'meta' => [
					'title' => __( 'Delete every object stored in Redis.', 'icc-gg-wordpress-super-cache' ),
				],
			]);
		}

		$local = ICC_GG_WordPress_Super_Cache_Local_Cache::instance();
		$varnish = ICC_GG_WordPress_Super_Cache_Varnish_Cache::instance();
		$nginx = ICC_GG_WordPress_Super_Cache_Nginx_Cache::instance();
		$cloudfront = ICC_GG_WordPress_Super_Cache_CloudFront_Cache::instance();

		if ( $local->is_enabled() ) {
			$wp_admin_bar->add_node([
				'parent' => 'icc-gg-wordpress-super-cache',
				'id' => 'icc-gg-wordpress-super-cache-purge-local',
				'title' => __( 'Clear Page Cache', 'icc-gg-wordpress-super-cache' ),
				'href' => $this->action_link( 'purge-local-cache' ),
				'meta' => [
					'title' => __( 'Delete every page cached on disk.', 'icc-gg-wordpress-super-cache' ),
				],
			]);
		}

		if ( $varnish->is_enabled() ) {
			$wp_admin_bar->add_node([
				'parent' => 'icc-gg-wordpress-super-cache',
				'id' => 'icc-gg-wordpress-super-cache-purge-varnish',
				'title' => __( 'Purge Varnish Cache', 'icc-gg-wordpress-super-cache' ),
				'href' => $this->action_link( 'purge-varnish-cache' ),
				'meta' => [
					'title' => __( 'Send a ban request to the Varnish endpoint.', 'icc-gg-wordpress-super-cache' ),
				],
			]);
		}

		if ( $nginx->is_enabled() ) {
			$wp_admin_bar->add_node([
				'parent' => 'icc-gg-wordpress-super-cache',
				'id' => 'icc-gg-wordpress-super-cache-purge-nginx',
				'title' => __( 'Purge nginx FastCGI Cache', 'icc-gg-wordpress-super-cache' ),
				'href' => $this->action_link( 'purge-nginx-cache' ),
				'meta' => [
					'title' => __( 'Drop the files stored in the nginx cache zone.', 'icc-gg-wordpress-super-cache' ),
				],
			]);
		}

		if ( $cloudfront->is_enabled() ) {
			$wp_admin_bar->add_node([
				'parent' => 'icc-gg-wordpress-super-cache',
				'id' => 'icc-gg-wordpress-super-cache-purge-cloudfront',
				'title' => __( 'Purge CloudFront Cache', 'icc-gg-wordpress-super-cache' ),
				'href' => $this->action_link( 'purge-cloudfront-cache' ),
				'meta' => [
					'title' => __( 'Create an AWS invalidation for the distribution.', 'icc-gg-wordpress-super-cache' ),
				],
			]);
		}

		// Gray block: one shortcut per settings tab, in the same order as the tabs.
		$wp_admin_bar->add_group(
			[
				'id' => 'icc-gg-wordpress-super-cache-tabs',
				'parent' => 'icc-gg-wordpress-super-cache',
				'meta' => [
					'class' => 'ab-sub-secondary',
				],
			]
		);

		$tab_links = [
			'redis' => __( 'Redis Object Cache Settings', 'icc-gg-wordpress-super-cache' ),
			'local' => __( 'Page Cache Settings', 'icc-gg-wordpress-super-cache' ),
			'varnish' => __( 'Varnish Cache Settings', 'icc-gg-wordpress-super-cache' ),
			'nginx' => __( 'nginx FastCGI Settings', 'icc-gg-wordpress-super-cache' ),
			'cloudfront' => __( 'CloudFront (AWS) Settings', 'icc-gg-wordpress-super-cache' ),
			'images' => __( 'Optimize Images Settings', 'icc-gg-wordpress-super-cache' ),
		];

		foreach ( $tab_links as $tab => $label ) {
			$wp_admin_bar->add_node([
				'parent' => 'icc-gg-wordpress-super-cache-tabs',
				'id' => 'icc-gg-wordpress-super-cache-tab-' . $tab,
				'title' => $label,
				'href' => network_admin_url( $this->page . '#' . $tab ),
			]);
		}

		// Third block: the counters of every enabled cache.
		$stats = $this->admin_bar_stats( $redis_status, $local, $varnish, $nginx, $cloudfront );

		if ( $stats ) {
			$wp_admin_bar->add_group(
				[
					'id' => 'icc-gg-wordpress-super-cache-stats',
					'parent' => 'icc-gg-wordpress-super-cache',
					'meta' => [
						'class' => 'icc-gg-wordpress-super-cache-stats',
					],
				]
			);

			foreach ( $stats as $stat ) {
				$wp_admin_bar->add_node([
					'parent' => 'icc-gg-wordpress-super-cache-stats',
					'id' => 'icc-gg-wordpress-super-cache-stats-' . $stat['slug'],
					'title' => $stat['title'],
					'href' => network_admin_url( $this->page . '#' . $stat['slug'] ),
					'meta' => [
						'title' => $stat['tooltip'],
					],
				]);
			}
		}
	}

	/**
	 * Builds the statistics rows shown in the admin bar.
	 *
	 * Only enabled caches get a row, so the block mirrors the flush actions
	 * above it. Varnish does not expose counters; its row shows the state of
	 * the cache and the purge endpoint instead.
	 *
	 * @param bool                                        $redis_status Whether Redis answered.
	 * @param ICC_GG_WordPress_Super_Cache_Local_Cache    $local        Local page cache instance.
	 * @param ICC_GG_WordPress_Super_Cache_Varnish_Cache  $varnish      Varnish instance.
	 * @param ICC_GG_WordPress_Super_Cache_Nginx_Cache    $nginx        nginx instance.
	 * @param ICC_GG_WordPress_Super_Cache_CloudFront_Cache $cloudfront CloudFront instance.
	 * @return array<int, array<string, string>>
	 */
	protected function admin_bar_stats( $redis_status, $local, $varnish, $nginx, $cloudfront )
	{
		$stats = [];

		if ( $redis_status ) {
			global $wp_object_cache;

			$info = is_object( $wp_object_cache ) && method_exists( $wp_object_cache, 'info' )
				? $wp_object_cache->info()
				: null;

			if ( $info ) {
				$hits = number_format_i18n( $info->hits );
				$misses = number_format_i18n( $info->misses );
				$size = size_format( $info->bytes );

				$stats[] = [
					'slug' => 'redis',
					'title' => sprintf(
						'%s &mdash; %s',
						esc_html__( 'Redis Object Cache', 'icc-gg-wordpress-super-cache' ),
						sprintf(
							/* translators: 1: Hit ratio, 2: Cache hits, 3: Cache misses, 4: Human-readable cache size. */
							esc_html__( '%1$s%% %2$s/%3$s %4$s', 'icc-gg-wordpress-super-cache' ),
							esc_html( $info->ratio ),
							esc_html( $hits ),
							esc_html( $misses ),
							esc_html( $size )
						)
					),
					'tooltip' => sprintf(
						/* translators: 1: Hit ratio, 2: Hits, 3: Misses. 4: Human-readable size of cache. */
						__( '(Current page) Hit Ratio: %1$s%%, Hits %2$s, Misses: %3$s, Size: %4$s', 'icc-gg-wordpress-super-cache' ),
						$info->ratio,
						$hits,
						$misses,
						$size
					),
				];
			}
		}

		if ( $local->is_enabled() ) {
			$local_stats = $local->cache_stats();
			$pages = number_format_i18n( $local_stats['pages'] );
			$local_size = size_format( $local_stats['size'], 2 );

			$stats[] = [
				'slug' => 'local',
				'title' => sprintf(
					'%s &mdash; %s',
					esc_html__( 'Page Cache', 'icc-gg-wordpress-super-cache' ),
					sprintf(
						/* translators: 1: Number of cached pages, 2: Human-readable cache size. */
						esc_html( _n( '%1$s page, %2$s', '%1$s pages, %2$s', $local_stats['pages'], 'icc-gg-wordpress-super-cache' ) ),
						esc_html( $pages ),
						esc_html( $local_size )
					)
				),
				'tooltip' => sprintf(
					/* translators: 1: Number of cached pages, 2: Human-readable cache size, 3: Human readable time difference. */
					__( 'Cached pages: %1$s, Size: %2$s, Newest entry %3$s ago', 'icc-gg-wordpress-super-cache' ),
					$pages,
					$local_size,
					human_time_diff( $local_stats['newest'], time() )
				),
			];
		}

		if ( $varnish->is_enabled() ) {
			$status = $varnish->get_status();
			$endpoint = $varnish->endpoint_url();

			$stats[] = [
				'slug' => 'varnish',
				'title' => sprintf(
					'%s &mdash; %s',
					esc_html__( 'Varnish Cache', 'icc-gg-wordpress-super-cache' ),
					sprintf(
						/* translators: %s = The status of the Varnish cache. */
						esc_html__( 'Status: %s', 'icc-gg-wordpress-super-cache' ),
						esc_html( $status )
					)
				),
				'tooltip' => is_wp_error( $endpoint )
					? $status
					: sprintf(
						/* translators: 1: Varnish status, 2: URL of the purge endpoint. */
						__( 'Varnish status: %1$s. Purge endpoint: %2$s', 'icc-gg-wordpress-super-cache' ),
						$status,
						$endpoint
					),
			];
		}

		if ( $nginx->is_enabled() ) {
			$nginx_stats = $nginx->get_cache_stats();
			$files = number_format_i18n( $nginx_stats['files'] );
			$nginx_size = size_format( $nginx_stats['size'], 2 );

			$stats[] = [
				'slug' => 'nginx',
				'title' => sprintf(
					'%s &mdash; %s',
					esc_html__( 'nginx FastCGI', 'icc-gg-wordpress-super-cache' ),
					sprintf(
						/* translators: 1: Number of cached files, 2: Human-readable cache size. */
						esc_html( _n( '%1$s file, %2$s', '%1$s files, %2$s', $nginx_stats['files'], 'icc-gg-wordpress-super-cache' ) ),
						esc_html( $files ),
						esc_html( $nginx_size )
					)
				),
				'tooltip' => sprintf(
					/* translators: 1: Number of cached files, 2: Human-readable cache size. */
					__( 'Cached files: %1$s, Size: %2$s', 'icc-gg-wordpress-super-cache' ),
					$files,
					$nginx_size
				),
			];
		}

		if ( $cloudfront->is_enabled() ) {
			$last = $cloudfront->last_invalidation();
			$status = $cloudfront->get_status();

			$stats[] = [
				'slug' => 'cloudfront',
				'title' => sprintf(
					'%s &mdash; %s',
					esc_html__( 'CloudFront (AWS)', 'icc-gg-wordpress-super-cache' ),
					sprintf(
						/* translators: %s = The status of the CloudFront cache. */
						esc_html__( 'Status: %s', 'icc-gg-wordpress-super-cache' ),
						esc_html( $status )
					)
				),
				'tooltip' => '' === (string) $last['id']
					? sprintf(
						/* translators: %s = The status of the CloudFront cache. */
						__( 'CloudFront status: %s. No invalidation was created yet.', 'icc-gg-wordpress-super-cache' ),
						$status
					)
					: sprintf(
						/* translators: 1: CloudFront status, 2: Invalidation id, 3: Invalidation status, 4: Human readable time difference. */
						__( 'CloudFront status: %1$s. Last invalidation %2$s is %3$s, created %4$s ago.', 'icc-gg-wordpress-super-cache' ),
						$status,
						$last['id'],
						'' === (string) $last['status'] ? __( 'InProgress', 'icc-gg-wordpress-super-cache' ) : $last['status'],
						human_time_diff( (int) $last['time'], time() )
					),
			];
		}

		return $stats;
	}

	/**
	 * Returns the admin-bar <style> tag.
	 *
	 * @return string
	 */
	protected function admin_bar_style()
	{
		// phpcs:disable Squiz.PHP.Heredoc.NotAllowed
		return <<<HTML
			<style id="icc-gg-wordpress-super-cache-admin-bar-style">
				#wpadminbar ul li.icc-gg-wordpress-super-cache-error {
					background: #b30000;
				}

				#wpadminbar:not(.mobile) .ab-top-menu > li.icc-gg-wordpress-super-cache-error:hover > .ab-item {
					background: #b30000;
					color: #fff;
				}

				/* Flush actions: black block. */
				#wpadminbar #wp-admin-bar-icc-gg-wordpress-super-cache-default {
					background: #000;
				}

				#wpadminbar #wp-admin-bar-icc-gg-wordpress-super-cache-default > li > .ab-item {
					color: #f0f0f1;
				}

				#wpadminbar #wp-admin-bar-icc-gg-wordpress-super-cache-default > li > .ab-item:hover,
				#wpadminbar #wp-admin-bar-icc-gg-wordpress-super-cache-default > li > .ab-item:focus {
					background: #1d2327;
					color: #72aee6;
				}

				/* Settings shortcuts: gray block. */
				#wpadminbar #wp-admin-bar-icc-gg-wordpress-super-cache-tabs {
					background: #2c3338;
				}

				#wpadminbar #wp-admin-bar-icc-gg-wordpress-super-cache-tabs > li > .ab-item {
					color: #f0f0f1;
				}

				#wpadminbar #wp-admin-bar-icc-gg-wordpress-super-cache-tabs > li > .ab-item:hover,
				#wpadminbar #wp-admin-bar-icc-gg-wordpress-super-cache-tabs > li > .ab-item:focus {
					background: #3c434a;
					color: #72aee6;
				}

				/* Cache statistics: its own colour, so it never looks like another settings list. */
				#wpadminbar #wp-admin-bar-icc-gg-wordpress-super-cache-stats {
					background: #135e96;
				}

				#wpadminbar #wp-admin-bar-icc-gg-wordpress-super-cache-stats > li > .ab-item {
					color: #fff;
				}

				#wpadminbar #wp-admin-bar-icc-gg-wordpress-super-cache-stats > li > .ab-item:hover,
				#wpadminbar #wp-admin-bar-icc-gg-wordpress-super-cache-stats > li > .ab-item:focus {
					background: #1c6bb0;
					color: #fff;
				}
			</style>
HTML;
	}

	/**
	 * Returns the admin-bar <script> tag.
	 *
	 * @return string
	 */
	protected function admin_bar_script()
	{
		$nonce = wp_create_nonce();
		$ajaxurl = esc_url( admin_url( 'admin-ajax.php' ) );
		$flushMessage = __( 'Flushing cache...', 'icc-gg-wordpress-super-cache' );

		return <<<HTML
			<script id="icc-gg-wordpress-super-cache-admin-bar">
				(function (element) {
					if (! element) {
						return;
					}

					element.addEventListener('click', async function (event) {
						event.preventDefault();

						var node = document.querySelector('#wp-admin-bar-icc-gg-wordpress-super-cache');
						var textNode = node.querySelector('.ab-item:first-child');

						if (! textNode.dataset.text) {
							textNode.dataset.text = textNode.innerText;
						}

						node.classList.remove('hover');
						textNode.innerText = '{$flushMessage}';

						try {
							var data = new FormData();
							data.append('action', 'icc_gg_wordpress_super_cache_flush_cache');
							data.append('nonce', '{$nonce}');

							var response = await fetch('{$ajaxurl}', {
								method: 'POST',
								body: data,
							});

							textNode.innerText = await response.text();

							setTimeout(function () {
								textNode.innerText = textNode.dataset.text;
							}, 3000);
						} catch (error) {
							textNode.innerText = textNode.dataset.text;
							alert('Object cache could not be flushed: ' + error);
						}
					});
				})(
					document.querySelector('#wp-admin-bar-icc-gg-wordpress-super-cache-flush > a')
				);
			</script>
HTML;
	}

	/**
	 * Executes admin actions
	 *
	 * @return void
	 */
	public function do_admin_actions()
	{
		global $wp_filesystem;

		if ( isset( $_POST['icc_gg_wordpress_super_cache_redis'] ) ) {
			$this->save_redis_settings();

			return;
		}

		if ( isset( $_POST['icc_gg_wordpress_super_cache_nginx'] ) ) {
			$this->save_nginx_settings();

			return;
		}

		if ( isset( $_POST['icc_gg_wordpress_super_cache_local'] ) ) {
			$this->save_local_settings();

			return;
		}

		if ( isset( $_POST['icc_gg_wordpress_super_cache_local_urls'] ) ) {
			$this->purge_local_urls();

			return;
		}

		if ( isset( $_POST['icc_gg_wordpress_super_cache_varnish'] ) ) {
			$this->save_varnish_settings();

			return;
		}

		if ( isset( $_POST['icc_gg_wordpress_super_cache_cloudfront'] ) ) {
			$this->save_cloudfront_settings();

			return;
		}

		if ( isset( $_POST['icc_gg_wordpress_super_cache_cloudfront_urls'] ) ) {
			$this->purge_cloudfront_urls();

			return;
		}

		if ( isset( $_POST['icc_gg_wordpress_super_cache_images'] ) ) {
			$this->save_image_settings();

			return;
		}

		if ( isset( $_POST['icc_gg_wordpress_super_cache_orphans'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$this->handle_orphan_images_request();

			return;
		}

		if ( isset( $_GET['_wpnonce'], $_GET['action'] ) ) {
			$action = sanitize_key( $_GET['action'] );
			$nonce = sanitize_key( $_GET['_wpnonce'] );

			// Nonce verification.
			foreach ( $this->actions as $name ) {
				if ( $action === $name && ! wp_verify_nonce( $nonce, $action ) ) {
					return;
				}
			}

			if ( in_array( $action, $this->actions, true ) ) {
				$url = $this->action_link( $action );

				if ( $action === 'flush-cache' ) {
					wp_cache_flush()
						? add_settings_error(
							'icc-gg-wordpress-super-cache',
							'flush',
							__( 'Object cache flushed.', 'icc-gg-wordpress-super-cache' ),
							'updated'
						)
						: add_settings_error(
							'icc-gg-wordpress-super-cache',
							'flush',
							__( 'Object cache could not be flushed.', 'icc-gg-wordpress-super-cache' ),
							'error'
						);
				}

				if ( $action === 'purge-nginx-cache' ) {
					$result = ICC_GG_WordPress_Super_Cache_Nginx_Cache::instance()->purge_zone();

					if ( true === $result ) {
						add_settings_error(
							'icc-gg-wordpress-super-cache',
							'nginx',
							__( 'nginx FastCGI cache purged.', 'icc-gg-wordpress-super-cache' ),
							'updated'
						);
					} elseif ( is_wp_error( $result ) ) {
						add_settings_error(
							'icc-gg-wordpress-super-cache',
							'nginx',
							sprintf(
								// translators: %s = The reason the nginx FastCGI cache could not be purged.
								__( 'nginx FastCGI cache could not be purged: %s', 'icc-gg-wordpress-super-cache' ),
								$result->get_error_message()
							),
							'error'
						);
					} else {
						add_settings_error(
							'icc-gg-wordpress-super-cache',
							'nginx',
							__( 'nginx FastCGI cache purge was skipped.', 'icc-gg-wordpress-super-cache' ),
							'error'
						);
					}
				}

				$handled = $this->handle_extra_actions( $action );

				// do we have filesystem credentials?
				if ( ! $handled && $this->initialize_filesystem( $url, true ) ) {

					if ( $action === 'enable-cache' ) {
						$result = $wp_filesystem->copy(
							ICC_GG_WORDPRESS_SUPER_CACHE_PLUGIN_PATH . '/includes/dropins/object-cache.php',
							WP_CONTENT_DIR . '/object-cache.php',
							true,
							FS_CHMOD_FILE
						);

						if ( $result ) {
							(new ICC_GG_WordPress_Super_Cache_Predis)->flush();
						}

						/**
						 * Fires on cache enable event
						 *
						 * @since 1.3.5
						 * @param bool $result Whether the filesystem event (copy of the `object-cache.php` file) was successful.
						 */
						do_action( 'icc_gg_wordpress_super_cache_enable', $result );

						$result
							? add_settings_error(
								'icc-gg-wordpress-super-cache',
								'dropin',
								__( 'Object cache enabled.', 'icc-gg-wordpress-super-cache' ),
								'updated'
							)
							: add_settings_error(
								'icc-gg-wordpress-super-cache',
								'dropin',
								__( 'Object cache could not be enabled.', 'icc-gg-wordpress-super-cache' ),
								'error'
							);
					}

					if ( $action === 'disable-cache' ) {
						$result = $wp_filesystem->delete( WP_CONTENT_DIR . '/object-cache.php' );

						if ( $result ) {
							(new ICC_GG_WordPress_Super_Cache_Predis)->flush();
						}

						/**
						 * Fires on cache disable event
						 *
						 * @since 1.3.5
						 * @param bool $result Whether the filesystem event (deletion of the `object-cache.php` file) was successful.
						 */
						do_action( 'icc_gg_wordpress_super_cache_disable', $result );

						$result
							? add_settings_error(
								'icc-gg-wordpress-super-cache',
								'dropin',
								__( 'Object cache disabled.', 'icc-gg-wordpress-super-cache' ),
								'updated'
							)
							: add_settings_error(
								'icc-gg-wordpress-super-cache',
								'dropin',
								__( 'Object cache could not be disabled.', 'icc-gg-wordpress-super-cache' ),
								'error'
							);
					}

					if ( $action === 'update-dropin' ) {
						$result = $wp_filesystem->copy(
							ICC_GG_WORDPRESS_SUPER_CACHE_PLUGIN_PATH . '/includes/dropins/object-cache.php',
							WP_CONTENT_DIR . '/object-cache.php',
							true,
							FS_CHMOD_FILE
						);

						/**
						 * Fires on cache update-dropin event
						 *
						 * @since 1.3.5
						 * @param bool $result Whether the filesystem event (copy of the `object-cache.php` file) was successful.
						 */
						do_action( 'icc_gg_wordpress_super_cache_update_dropin', $result );

						$result
							? add_settings_error(
								'icc-gg-wordpress-super-cache',
								'dropin',
								__( 'Updated object cache drop-in and enabled Redis object cache.', 'icc-gg-wordpress-super-cache' ),
								'updated'
							)
							: add_settings_error(
								'icc-gg-wordpress-super-cache',
								'dropin',
								__( 'Object cache drop-in could not be updated.', 'icc-gg-wordpress-super-cache' ),
								'error'
							);
					}
				}

				$messages = get_settings_errors( 'icc-gg-wordpress-super-cache' );

				if ( count( $messages ) !== 0 ) {
					set_transient( 'settings_errors', $messages, 30 );

					$fragment = $this->tab_fragment_for_action( $action );

					wp_safe_redirect(
						network_admin_url( add_query_arg( 'settings-updated', 1, $this->page ) . $fragment )
					);
					exit;
				}
			}
		}
	}

	/**
	 * Saves the Redis tab settings.
	 *
	 * Selective flush is read-only when `WP_REDIS_SELECTIVE_FLUSH` is defined in
	 * wp-config.php (or provided by the environment). Otherwise the preference
	 * is stored as an option, defaulting to `true` when it has never been saved.
	 *
	 * @return void
	 */
	protected function save_redis_settings()
	{
		check_admin_referer( 'icc_gg_wordpress_super_cache_redis' );

		if ( ! $this->current_user_can_manage_redis() ) {
			return;
		}

		if ( $this->is_selective_flush_locked() ) {
			add_settings_error(
				'icc-gg-wordpress-super-cache',
				'redis',
				__( 'Selective flush is defined in wp-config.php and cannot be changed from this screen. Remove the WP_REDIS_SELECTIVE_FLUSH constant to manage it here.', 'icc-gg-wordpress-super-cache' ),
				'error'
			);

			$this->redirect_with_messages( '#redis' );
		}

		$input = isset( $_POST['icc_gg_wordpress_super_cache_redis'] ) && is_array( $_POST['icc_gg_wordpress_super_cache_redis'] )
			? wp_unslash( $_POST['icc_gg_wordpress_super_cache_redis'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			: [];

		$enabled = ! empty( $input['selective_flush'] );

		/*
		 * Store strings instead of booleans: `update_option( $key, false )`
		 * does nothing when the option is absent (the old value is also false),
		 * and the getter would then fall back to its `true` default.
		 */
		$value = $enabled ? '1' : '0';

		if ( is_multisite() ) {
			update_site_option( self::SELECTIVE_FLUSH_OPTION, $value );
		} else {
			update_option( self::SELECTIVE_FLUSH_OPTION, $value );
		}

		add_settings_error(
			'icc-gg-wordpress-super-cache',
			'redis',
			$enabled
				? __( 'Selective flush enabled. Cache flushes now delete only keys that belong to this site.', 'icc-gg-wordpress-super-cache' )
				: __( 'Selective flush disabled. Cache flushes now run FLUSHDB and delete every key in the Redis database, including other sites.', 'icc-gg-wordpress-super-cache' ),
			'updated'
		);

		$this->redirect_with_messages( '#redis' );
	}

	/**
	 * Saves the nginx FastCGI cache settings submitted from the nginx FastCGI tab.
	 *
	 * @return void
	 */
	protected function save_nginx_settings()
	{
		check_admin_referer( 'icc_gg_wordpress_super_cache_nginx' );

		if ( ! $this->current_user_can_manage_redis() ) {
			return;
		}

		$nginx = ICC_GG_WordPress_Super_Cache_Nginx_Cache::instance();

		$settings = $nginx->sanitize_settings(
			wp_unslash( $_POST['icc_gg_wordpress_super_cache_nginx'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		);

		$registry = ICC_GG_WordPress_Super_Cache_Page_Cache::instance();
		$registry_error = null;

		if ( ! empty( $settings['enabled'] ) && ! $registry->is_active( ICC_GG_WordPress_Super_Cache_Page_Cache::NGINX ) ) {
			$result = $registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::NGINX, true );

			if ( is_wp_error( $result ) ) {
				$registry_error = $result;
				$settings['enabled'] = false;
			}
		} elseif ( empty( $settings['enabled'] ) && $registry->is_active( ICC_GG_WordPress_Super_Cache_Page_Cache::NGINX ) ) {
			$registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::NGINX, false );
		}

		update_option( ICC_GG_WordPress_Super_Cache_Nginx_Cache::OPTION_KEY, $settings );

		$nginx->flush_settings_cache();
		$nginx->flush_stats_cache();

		$path_error = $settings['path'] === '' ? null : $nginx->is_valid_path();

		if ( is_wp_error( $path_error ) ) {
			add_settings_error(
				'icc-gg-wordpress-super-cache',
				'nginx',
				sprintf(
					// translators: %s = The cache zone path validation error.
					__( 'nginx FastCGI cache settings saved, but the cache zone is unusable: %s', 'icc-gg-wordpress-super-cache' ),
					$path_error->get_error_message()
				),
				'error'
			);
		} else {
			add_settings_error(
				'icc-gg-wordpress-super-cache',
				'nginx',
				__( 'nginx FastCGI cache settings saved.', 'icc-gg-wordpress-super-cache' ),
				'updated'
			);
		}

		if ( $registry_error instanceof WP_Error ) {
			add_settings_error(
				'icc-gg-wordpress-super-cache',
				'page_cache_conflict',
				$registry_error->get_error_message(),
				'error'
			);
		}

		set_transient( 'settings_errors', get_settings_errors( 'icc-gg-wordpress-super-cache' ), 30 );

		wp_safe_redirect(
			network_admin_url( add_query_arg( 'settings-updated', 1, $this->page ) . '#nginx' )
		);
		exit;
	}

	/**
	 * Returns the tab fragment a given action should redirect to.
	 *
	 * @param string $action Action name.
	 * @return string
	 */
	protected function tab_fragment_for_action( $action )
	{
		$fragments = [
			'flush-cache' => '#redis',
			'purge-nginx-cache' => '#nginx',
			'enable-local-cache' => '#local',
			'disable-local-cache' => '#local',
			'purge-local-cache' => '#local',
			'preload-local-cache' => '#local',
			'replace-advanced-cache' => '#local',
			'write-page-cache-loader' => '#local',
			'reset-local-exclusions' => '#local',
			'revert-wp-config' => '#local',
			'enable-varnish-cache' => '#varnish',
			'disable-varnish-cache' => '#varnish',
			'purge-varnish-cache' => '#varnish',
			'test-varnish-cache' => '#varnish',
			'enable-cloudfront-cache' => '#cloudfront',
			'disable-cloudfront-cache' => '#cloudfront',
			'purge-cloudfront-cache' => '#cloudfront',
			'test-cloudfront-cache' => '#cloudfront',
			'purge-cloudfront-urls' => '#cloudfront',
			'reset-image-optimizer' => '#images',
		];

		return isset( $fragments[ $action ] ) ? $fragments[ $action ] : '';
	}

	/**
	 * Adds a settings error shown at the top of the settings page.
	 *
	 * @param string $message Message to display.
	 * @param string $type    Either `updated` or `error`.
	 * @param string $code    Optional error code.
	 * @return void
	 */
	protected function add_action_message( $message, $type = 'updated', $code = 'icc_gg_action' )
	{
		add_settings_error( 'icc-gg-wordpress-super-cache', $code, $message, $type );
	}

	/**
	 * Stores the collected messages and redirects back to the settings page.
	 *
	 * @param string $fragment Optional tab fragment.
	 * @return void
	 */
	protected function redirect_with_messages( $fragment = '' )
	{
		$messages = get_settings_errors( 'icc-gg-wordpress-super-cache' );

		if ( $messages ) {
			set_transient( 'settings_errors', $messages, 30 );
		}

		wp_safe_redirect(
			network_admin_url( add_query_arg( 'settings-updated', 1, $this->page ) . $fragment )
		);
		exit;
	}

	/**
	 * Handles the page cache and image optimizer actions.
	 *
	 * @param string $action Action name.
	 * @return bool Whether the action was handled.
	 */
	protected function handle_extra_actions( $action )
	{
		$handlers = [
			'enable-local-cache' => 'handle_local_cache_action',
			'disable-local-cache' => 'handle_local_cache_action',
			'purge-local-cache' => 'handle_local_cache_action',
			'preload-local-cache' => 'handle_local_cache_action',
			'replace-advanced-cache' => 'handle_local_cache_action',
			'write-page-cache-loader' => 'handle_local_cache_action',
			'reset-local-exclusions' => 'handle_local_cache_action',
			'revert-wp-config' => 'handle_local_cache_action',
			'enable-varnish-cache' => 'handle_varnish_action',
			'disable-varnish-cache' => 'handle_varnish_action',
			'purge-varnish-cache' => 'handle_varnish_action',
			'test-varnish-cache' => 'handle_varnish_action',
			'enable-cloudfront-cache' => 'handle_cloudfront_action',
			'disable-cloudfront-cache' => 'handle_cloudfront_action',
			'purge-cloudfront-cache' => 'handle_cloudfront_action',
			'test-cloudfront-cache' => 'handle_cloudfront_action',
			'purge-cloudfront-urls' => 'handle_cloudfront_action',
			'reset-image-optimizer' => 'handle_image_action',
		];

		if ( ! isset( $handlers[ $action ] ) ) {
			return false;
		}

		$method = $handlers[ $action ];

		return (bool) $this->$method( $action );
	}

	/**
	 * Enables, disables, purges or preloads the local page cache.
	 *
	 * @param string $action Action name.
	 * @return bool
	 */
	protected function handle_local_cache_action( $action )
	{
		$registry = ICC_GG_WordPress_Super_Cache_Page_Cache::instance();
		$local = ICC_GG_WordPress_Super_Cache_Local_Cache::instance();

		switch ( $action ) {
			case 'enable-local-cache':
				$result = $registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::LOCAL, true );

				if ( is_wp_error( $result ) ) {
					$this->add_action_message( $result->get_error_message(), 'error', 'page_cache' );

					break;
				}

				$result = $local->install();

				if ( is_wp_error( $result ) ) {
					$this->add_action_message(
						sprintf(
							// translators: %s = The reason the loader could not be installed.
							__( 'The page cache was enabled, but its loader could not be installed: %s', 'icc-gg-wordpress-super-cache' ),
							$result->get_error_message()
						),
						'error',
						'page_cache'
					);

					if ( in_array( $result->get_error_code(), [ 'foreign_dropin', 'foreign_mu_plugin' ], true ) ) {
						$this->add_action_message(
							__( 'Use "Write / Rewrite advanced-cache.php" in the Maintenance section of the Page Cache tab to replace it; the current file is copied to a backup first.', 'icc-gg-wordpress-super-cache' ),
							'error',
							'page_cache'
						);
					}

					break;
				}

				$this->add_action_message(
					__( 'The local page cache is enabled.', 'icc-gg-wordpress-super-cache' ),
					'updated',
					'page_cache'
				);

				$wp_config_error = $local->get_last_error();

				if ( $wp_config_error instanceof WP_Error ) {
					$this->add_action_message(
						sprintf(
							// translators: %s = The reason wp-config.php could not be edited.
							__( 'WP_CACHE was not added to wp-config.php (%s); the must-use plugin loader was installed instead.', 'icc-gg-wordpress-super-cache' ),
							$wp_config_error->get_error_message()
						),
						'error',
						'page_cache'
					);
				}

				break;

			case 'disable-local-cache':
				$registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::LOCAL, false );

				$result = $local->install();

				if ( is_wp_error( $result ) ) {
					$this->add_action_message( $result->get_error_message(), 'error', 'page_cache' );

					break;
				}

				$this->add_action_message(
					__( 'The local page cache is disabled and its loader was removed.', 'icc-gg-wordpress-super-cache' ),
					'updated',
					'page_cache'
				);

				break;

			case 'purge-local-cache':
				$local->purge();

				$this->add_action_message(
					__( 'The local page cache was purged.', 'icc-gg-wordpress-super-cache' ),
					'updated',
					'page_cache'
				);

				break;

			case 'preload-local-cache':
				if ( ! $local->is_enabled() ) {
					$this->add_action_message(
						__( 'The local page cache is disabled, so it cannot be preloaded.', 'icc-gg-wordpress-super-cache' ),
						'error',
						'page_cache'
					);

					break;
				}

				$queued = $local->start_preload();

				$local->run_preload_batch( (int) $local->get_setting( 'preload_batch' ) );

				$this->add_action_message(
					sprintf(
						// translators: %d = Number of queued URLs.
						_n(
							'%d URL was queued for preloading.',
							'%d URLs were queued for preloading.',
							$queued,
							'icc-gg-wordpress-super-cache'
						),
						$queued
					),
					'updated',
					'page_cache'
				);

				break;

			case 'replace-advanced-cache':
				$result = $local->install();

				if ( is_wp_error( $result ) ) {
					$this->add_action_message( $result->get_error_message(), 'error', 'page_cache' );

					break;
				}

				$this->add_action_message(
					__( 'The page cache loader was regenerated.', 'icc-gg-wordpress-super-cache' ),
					'updated',
					'page_cache'
				);

				break;

			case 'write-page-cache-loader':
				$result = $local->force_write_loader();

				if ( is_wp_error( $result ) ) {
					$this->add_action_message( $result->get_error_message(), 'error', 'page_cache' );

					break;
				}

				$state = $local->loader_state();

				if ( 'mu-plugin' === $state['mode'] ) {
					$this->add_action_message(
						__( 'The must-use plugin loader was written because WP_CACHE could not be added to wp-config.php.', 'icc-gg-wordpress-super-cache' ),
						'updated',
						'page_cache'
					);
				} else {
					$this->add_action_message(
						__( 'advanced-cache.php was written.', 'icc-gg-wordpress-super-cache' ),
						'updated',
						'page_cache'
					);
				}

				$backup = $local->get_last_backup_path();

				if ( '' !== $backup ) {
					$this->add_action_message(
						sprintf(
							// translators: %s = Path of the backup file.
							__( 'The previous file was backed up to %s.', 'icc-gg-wordpress-super-cache' ),
							$backup
						),
						'updated',
						'page_cache'
					);
				}

				if ( ! $local->is_enabled() ) {
					$this->add_action_message(
						__( 'The page cache is disabled, so caching stays off until it is enabled.', 'icc-gg-wordpress-super-cache' ),
						'error',
						'page_cache'
					);
				}

				break;

			case 'reset-local-exclusions':
				$result = $local->reset_exclusions();

				if ( is_wp_error( $result ) ) {
					$this->add_action_message( $result->get_error_message(), 'error', 'page_cache' );

					break;
				}

				$this->add_action_message(
					__( 'The default URL exclusions were restored.', 'icc-gg-wordpress-super-cache' ),
					'updated',
					'page_cache'
				);

				break;

			case 'revert-wp-config':
				$result = $local->revert_wp_config();

				if ( is_wp_error( $result ) ) {
					$this->add_action_message( $result->get_error_message(), 'error', 'page_cache' );

					break;
				}

				$this->add_action_message(
					__( 'wp-config.php was restored from the backup. The page cache keeps working through the must-use plugin loader.', 'icc-gg-wordpress-super-cache' ),
					'updated',
					'page_cache'
				);

				break;
		}

		$this->redirect_with_messages( '#local' );

		return true;
	}

	/**
	 * Enables, disables, purges or tests the Varnish cache.
	 *
	 * @param string $action Action name.
	 * @return bool
	 */
	protected function handle_varnish_action( $action )
	{
		$registry = ICC_GG_WordPress_Super_Cache_Page_Cache::instance();
		$varnish = ICC_GG_WordPress_Super_Cache_Varnish_Cache::instance();

		switch ( $action ) {
			case 'enable-varnish-cache':
				$result = $registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::VARNISH, true );

				if ( is_wp_error( $result ) ) {
					$this->add_action_message( $result->get_error_message(), 'error', 'varnish' );

					break;
				}

				$settings = $varnish->get_settings();
				$settings['enabled'] = true;

				update_option( ICC_GG_WordPress_Super_Cache_Varnish_Cache::OPTION_KEY, $settings );

				$varnish->flush_settings_cache();

				$this->add_action_message(
					__( 'Varnish is enabled.', 'icc-gg-wordpress-super-cache' ),
					'updated',
					'varnish'
				);

				$test = $varnish->test();

				// Shown by the "Last Test" row, not repeated as a settings error.
				set_transient( 'icc_gg_wordpress_super_cache_varnish_test', $test, 120 );

				break;

			case 'disable-varnish-cache':
				$registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::VARNISH, false );

				$settings = $varnish->get_settings();
				$settings['enabled'] = false;

				update_option( ICC_GG_WordPress_Super_Cache_Varnish_Cache::OPTION_KEY, $settings );

				$varnish->flush_settings_cache();

				$this->add_action_message(
					__( 'Varnish is disabled.', 'icc-gg-wordpress-super-cache' ),
					'updated',
					'varnish'
				);

				break;

			case 'purge-varnish-cache':
				$result = $varnish->purge();

				if ( is_wp_error( $result ) ) {
					$this->add_action_message(
						sprintf(
							// translators: %s = The reason the purge failed.
							__( 'Varnish could not be purged: %s', 'icc-gg-wordpress-super-cache' ),
							$result->get_error_message()
						),
						'error',
						'varnish'
					);

					break;
				}

				$this->add_action_message(
					__( 'Varnish cache purged.', 'icc-gg-wordpress-super-cache' ),
					'updated',
					'varnish'
				);

				break;

			case 'test-varnish-cache':
				$test = $varnish->test();

				// The result is stored so the tab can keep showing it; no
				// settings error is queued to avoid printing the same message
				// twice on the same screen.
				set_transient( 'icc_gg_wordpress_super_cache_varnish_test', $test, 120 );

				break;
		}

		$this->redirect_with_messages( '#varnish' );

		return true;
	}

	/**
	 * Enables, disables, purges or tests the CloudFront cache.
	 *
	 * @param string $action Action name.
	 * @return bool
	 */
	protected function handle_cloudfront_action( $action )
	{
		$registry = ICC_GG_WordPress_Super_Cache_Page_Cache::instance();
		$cloudfront = ICC_GG_WordPress_Super_Cache_CloudFront_Cache::instance();

		switch ( $action ) {
			case 'enable-cloudfront-cache':
				$result = $registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::CLOUDFRONT, true );

				if ( is_wp_error( $result ) ) {
					$this->add_action_message( $result->get_error_message(), 'error', 'cloudfront' );

					break;
				}

				$settings = $cloudfront->get_settings();
				$settings['enabled'] = true;

				update_option( ICC_GG_WordPress_Super_Cache_CloudFront_Cache::OPTION_KEY, $settings );

				$cloudfront->flush_settings_cache();

				$this->add_action_message(
					__( 'CloudFront is enabled.', 'icc-gg-wordpress-super-cache' ),
					'updated',
					'cloudfront'
				);

				// Shown by the "Last Test" row, not repeated as a settings error.
				set_transient( 'icc_gg_wordpress_super_cache_cloudfront_test', $cloudfront->test(), 120 );

				break;

			case 'disable-cloudfront-cache':
				$registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::CLOUDFRONT, false );

				$settings = $cloudfront->get_settings();
				$settings['enabled'] = false;

				update_option( ICC_GG_WordPress_Super_Cache_CloudFront_Cache::OPTION_KEY, $settings );

				$cloudfront->flush_settings_cache();

				$this->add_action_message(
					__( 'CloudFront is disabled.', 'icc-gg-wordpress-super-cache' ),
					'updated',
					'cloudfront'
				);

				break;

			case 'purge-cloudfront-cache':
				$result = $cloudfront->purge( '', true );

				if ( is_wp_error( $result ) ) {
					$this->add_action_message(
						sprintf(
							// translators: %s = The reason the invalidation failed.
							__( 'CloudFront could not be purged: %s', 'icc-gg-wordpress-super-cache' ),
							$result->get_error_message()
						),
						'error',
						'cloudfront'
					);

					break;
				}

				$this->add_action_message(
					__( 'CloudFront accepted the invalidation. It is applied in a few seconds.', 'icc-gg-wordpress-super-cache' ),
					'updated',
					'cloudfront'
				);

				break;

			case 'test-cloudfront-cache':
				$test = $cloudfront->test();

				// The result is stored so the tab can keep showing it; no
				// settings error is queued to avoid printing the same message
				// twice on the same screen.
				set_transient( 'icc_gg_wordpress_super_cache_cloudfront_test', $test, 120 );

				break;
		}

		$this->redirect_with_messages( '#cloudfront' );

		return true;
	}

	/**
	 * Handles the image optimizer actions.
	 *
	 * @param string $action Action name.
	 * @return bool
	 */
	protected function handle_image_action( $action )
	{
		if ( 'reset-image-optimizer' === $action ) {
			ICC_GG_WordPress_Super_Cache_Image_Optimizer::instance()->reset_batch_state();

			$this->add_action_message(
				__( 'The image optimization progress was reset.', 'icc-gg-wordpress-super-cache' ),
				'updated',
				'images'
			);
		}

		$this->redirect_with_messages( '#images' );

		return true;
	}

	/**
	 * Saves the local page cache settings submitted from the Page Cache tab.
	 *
	 * @return void
	 */
	protected function save_local_settings()
	{
		check_admin_referer( 'icc_gg_wordpress_super_cache_local' );

		if ( ! $this->current_user_can_manage_redis() ) {
			return;
		}

		$input = wp_unslash( $_POST['icc_gg_wordpress_super_cache_local'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$input = is_array( $input ) ? $input : [];

		$local = ICC_GG_WordPress_Super_Cache_Local_Cache::instance();
		$registry = ICC_GG_WordPress_Super_Cache_Page_Cache::instance();

		// The opt-in has to be stored before the backend is switched, otherwise
		// enabling a second page cache would be refused by the default rule.
		$registry->set_exclusive( empty( $input['allow_multiple'] ) );

		$settings = $local->sanitize_settings( $input );

		update_option( ICC_GG_WordPress_Super_Cache_Local_Cache::OPTION_KEY, $settings );

		$local->flush_settings_cache();

		$want_enabled = ! empty( $input['enabled'] );

		if ( $want_enabled && ! $local->is_enabled() ) {
			$result = $registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::LOCAL, true );

			if ( is_wp_error( $result ) ) {
				$this->add_action_message( $result->get_error_message(), 'error', 'page_cache' );
			}
		} elseif ( ! $want_enabled && $local->is_enabled() ) {
			$registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::LOCAL, false );
		}

		$install = $local->install();

		if ( is_wp_error( $install ) ) {
			$this->add_action_message(
				sprintf(
					// translators: %s = The reason the loader could not be written.
					__( 'Settings saved, but the page cache loader could not be written: %s', 'icc-gg-wordpress-super-cache' ),
					$install->get_error_message()
				),
				'error',
				'page_cache'
			);
		} else {
			$this->add_action_message(
				__( 'Page cache settings saved.', 'icc-gg-wordpress-super-cache' ),
				'updated',
				'page_cache'
			);

			$wp_config_error = $local->get_last_error();

			if ( $local->is_enabled() && $wp_config_error instanceof WP_Error ) {
				$this->add_action_message(
					sprintf(
						// translators: %s = The reason wp-config.php could not be edited.
						__( 'WP_CACHE was not added to wp-config.php (%s); the must-use plugin loader was installed instead.', 'icc-gg-wordpress-super-cache' ),
						$wp_config_error->get_error_message()
					),
					'error',
					'page_cache'
				);
			}
		}

		$this->redirect_with_messages( '#local' );
	}

	/**
	 * Purges a list of URLs from the local page cache.
	 *
	 * @return void
	 */
	protected function purge_local_urls()
	{
		check_admin_referer( 'icc_gg_wordpress_super_cache_local_urls' );

		if ( ! $this->current_user_can_manage_redis() ) {
			return;
		}

		$urls = '';

		if ( isset( $_POST['icc_gg_wordpress_super_cache_local_urls']['urls'] ) ) {
			$urls = wp_unslash( $_POST['icc_gg_wordpress_super_cache_local_urls']['urls'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}

		$deleted = ICC_GG_WordPress_Super_Cache_Local_Cache::instance()->purge_urls( (string) $urls );

		$this->add_action_message(
			sprintf(
				// translators: %d = Number of purged cache entries.
				_n(
					'%d cached entry was purged.',
					'%d cached entries were purged.',
					$deleted,
					'icc-gg-wordpress-super-cache'
				),
				$deleted
			),
			$deleted > 0 ? 'updated' : 'error',
			'page_cache'
		);

		$this->redirect_with_messages( '#local' );
	}

	/**
	 * Saves the Varnish settings submitted from the Varnish tab.
	 *
	 * @return void
	 */
	protected function save_varnish_settings()
	{
		check_admin_referer( 'icc_gg_wordpress_super_cache_varnish' );

		if ( ! $this->current_user_can_manage_redis() ) {
			return;
		}

		$input = wp_unslash( $_POST['icc_gg_wordpress_super_cache_varnish'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$input = is_array( $input ) ? $input : [];

		$varnish = ICC_GG_WordPress_Super_Cache_Varnish_Cache::instance();
		$registry = ICC_GG_WordPress_Super_Cache_Page_Cache::instance();

		$settings = $varnish->sanitize_settings( $input );

		update_option( ICC_GG_WordPress_Super_Cache_Varnish_Cache::OPTION_KEY, $settings );

		$varnish->flush_settings_cache();

		$want_enabled = ! empty( $input['enabled'] );

		if ( $want_enabled && ! $varnish->is_enabled() ) {
			$result = $registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::VARNISH, true );

			if ( is_wp_error( $result ) ) {
				$this->add_action_message( $result->get_error_message(), 'error', 'varnish' );
			}
		} elseif ( ! $want_enabled && $varnish->is_enabled() ) {
			$registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::VARNISH, false );
		}

		$this->add_action_message(
			__( 'Varnish settings saved.', 'icc-gg-wordpress-super-cache' ),
			'updated',
			'varnish'
		);

		$this->redirect_with_messages( '#varnish' );
	}

	/**
	 * Saves the CloudFront settings submitted from the CloudFront tab.
	 *
	 * @return void
	 */
	protected function save_cloudfront_settings()
	{
		check_admin_referer( 'icc_gg_wordpress_super_cache_cloudfront' );

		if ( ! $this->current_user_can_manage_redis() ) {
			return;
		}

		$input = wp_unslash( $_POST['icc_gg_wordpress_super_cache_cloudfront'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$input = is_array( $input ) ? $input : [];

		$cloudfront = ICC_GG_WordPress_Super_Cache_CloudFront_Cache::instance();
		$registry = ICC_GG_WordPress_Super_Cache_Page_Cache::instance();

		$settings = $cloudfront->sanitize_settings( $input );

		update_option( ICC_GG_WordPress_Super_Cache_CloudFront_Cache::OPTION_KEY, $settings );

		$cloudfront->flush_settings_cache();

		$want_enabled = ! empty( $input['enabled'] );

		if ( $want_enabled && ! $cloudfront->is_enabled() ) {
			$result = $registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::CLOUDFRONT, true );

			if ( is_wp_error( $result ) ) {
				$this->add_action_message( $result->get_error_message(), 'error', 'cloudfront' );
			}
		} elseif ( ! $want_enabled && $cloudfront->is_enabled() ) {
			$registry->set_active( ICC_GG_WordPress_Super_Cache_Page_Cache::CLOUDFRONT, false );
		}

		// A page cache hit is answered before WordPress boots, so the engine keeps
		// its own copy of the CloudFront lifetime. Refresh it on every save, or a
		// new max-age (or a toggle) would never reach the cached responses.
		$local = ICC_GG_WordPress_Super_Cache_Local_Cache::instance();

		if ( $local->is_enabled() ) {
			$runtime = $local->write_runtime_files();

			if ( is_wp_error( $runtime ) ) {
				$this->add_action_message(
					sprintf(
						// translators: %s = The reason the page cache configuration could not be written.
						__( 'CloudFront settings saved, but the page cache configuration could not be refreshed: %s', 'icc-gg-wordpress-super-cache' ),
						$runtime->get_error_message()
					),
					'error',
					'cloudfront'
				);
			}
		}

		$this->add_action_message(
			__( 'CloudFront settings saved.', 'icc-gg-wordpress-super-cache' ),
			'updated',
			'cloudfront'
		);

		if ( $cloudfront->is_enabled() && ! $cloudfront->is_configured() ) {
			$this->add_action_message(
				__( 'CloudFront is enabled but not configured: the distribution id and the AWS credentials are still missing.', 'icc-gg-wordpress-super-cache' ),
				'error',
				'cloudfront'
			);
		}

		$this->redirect_with_messages( '#cloudfront' );
	}

	/**
	 * Creates one invalidation per URL submitted from the CloudFront tab.
	 *
	 * @return void
	 */
	protected function purge_cloudfront_urls()
	{
		check_admin_referer( 'icc_gg_wordpress_super_cache_cloudfront_urls' );

		if ( ! $this->current_user_can_manage_redis() ) {
			return;
		}

		$urls = '';

		if ( isset( $_POST['icc_gg_wordpress_super_cache_cloudfront_urls']['urls'] ) ) {
			$urls = wp_unslash( $_POST['icc_gg_wordpress_super_cache_cloudfront_urls']['urls'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}

		$cloudfront = ICC_GG_WordPress_Super_Cache_CloudFront_Cache::instance();

		// One invalidation per line; the cap keeps a paste accident from
		// spending the whole monthly allowance.
		$lines = array_slice( (array) preg_split( '/[\r\n]+/', (string) $urls ), 0, 20 );

		$created = 0;
		$error = '';

		foreach ( $lines as $line ) {
			$line = trim( (string) $line );

			if ( '' === $line ) {
				continue;
			}

			$result = $cloudfront->invalidate( $cloudfront->url_paths( $line ), true );

			if ( is_wp_error( $result ) ) {
				if ( '' === $error ) {
					$error = $result->get_error_message();
				}

				continue;
			}

			++$created;
		}

		if ( '' !== $error ) {
			$this->add_action_message(
				sprintf(
					// translators: %s = The reason the invalidation failed.
					__( 'CloudFront could not be purged: %s', 'icc-gg-wordpress-super-cache' ),
					$error
				),
				'error',
				'cloudfront'
			);
		}

		if ( $created > 0 ) {
			$this->add_action_message(
				sprintf(
					// translators: %d = Number of invalidations created.
					_n(
						'%d CloudFront invalidation was created.',
						'%d CloudFront invalidations were created.',
						$created,
						'icc-gg-wordpress-super-cache'
					),
					$created
				),
				'updated',
				'cloudfront'
			);
		}

		$this->redirect_with_messages( '#cloudfront' );
	}

	/**
	 * Saves the image optimizer settings submitted from the Optimize Images tab.
	 *
	 * @return void
	 */
	protected function save_image_settings()
	{
		check_admin_referer( 'icc_gg_wordpress_super_cache_images' );

		if ( ! $this->current_user_can_manage_redis() ) {
			return;
		}

		$input = wp_unslash( $_POST['icc_gg_wordpress_super_cache_images'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$input = is_array( $input ) ? $input : [];

		$optimizer = ICC_GG_WordPress_Super_Cache_Image_Optimizer::instance();

		$settings = $optimizer->sanitize_settings( $input );

		update_option( ICC_GG_WordPress_Super_Cache_Image_Optimizer::OPTION_KEY, $settings );

		$optimizer->flush_settings_cache();

		$this->add_action_message(
			__( 'Image optimization settings saved.', 'icc-gg-wordpress-super-cache' ),
			'updated',
			'images'
		);

		$this->redirect_with_messages( '#images' );
	}

	/**
	 * Handles the scan, the per-row delete and the bulk delete of the Orphan
	 * Images tab.
	 *
	 * @return void
	 */
	protected function handle_orphan_images_request()
	{
		check_admin_referer( 'icc_gg_wordpress_super_cache_orphans' );

		if ( ! $this->current_user_can_manage_redis() ) {
			return;
		}

		$orphans = ICC_GG_WordPress_Super_Cache_Orphan_Images::instance();
		$task    = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		$site    = $orphans->resolve_blog_id( isset( $_POST['icc_orphans_site'] ) ? (int) $_POST['icc_orphans_site'] : 0 );

		if ( is_wp_error( $site ) ) {
			$this->add_action_message( $site->get_error_message(), 'error', 'images_orphans' );
			$this->redirect_with_messages( $this->orphan_images_fragment( 0 ) );
		}

		if ( 'scan' === $task ) {
			$this->scan_orphan_images( $orphans, $site );
		} elseif ( 'delete' === $task ) {
			$this->delete_orphan_image( $orphans, $site );
		} elseif ( 'delete_all' === $task ) {
			$this->delete_all_orphan_images( $orphans, $site );
		}

		$this->redirect_with_messages( $this->orphan_images_fragment( $site ) );
	}

	/**
	 * Scans the uploads folder of a site and queues the result messages.
	 *
	 * @param ICC_GG_WordPress_Super_Cache_Orphan_Images $orphans Orphan images service.
	 * @param int                                        $site    Site to scan.
	 * @return void
	 */
	protected function scan_orphan_images( $orphans, $site )
	{
		$scan = $orphans->scan( $site );

		if ( is_wp_error( $scan ) ) {
			$this->add_action_message( $scan->get_error_message(), 'error', 'images_orphans' );

			return;
		}

		if ( '' !== $scan['error'] ) {
			$this->add_action_message( $scan['error'], 'error', 'images_orphans' );

			return;
		}

		$summary = $orphans->summarize( $scan['files'] );

		$this->add_action_message(
			sprintf(
				/* translators: 1: Number of orphan images, 2: Total size of the orphan images. */
				_n(
					'Scan finished: %1$s orphan image (%2$s).',
					'Scan finished: %1$s orphan images (%2$s).',
					$summary['count'],
					'icc-gg-wordpress-super-cache'
				),
				number_format_i18n( $summary['count'] ),
				size_format( $summary['bytes'], 2 )
			),
			'updated',
			'images_orphans'
		);

		if ( $scan['skipped'] > 0 ) {
			$this->add_action_message(
				sprintf(
					/* translators: %s = Number of files left alone. */
					_n(
						'%s file is still referenced by your content and was left alone.',
						'%s files are still referenced by your content and were left alone.',
						(int) $scan['skipped'],
						'icc-gg-wordpress-super-cache'
					),
					number_format_i18n( (int) $scan['skipped'] )
				),
				'updated',
				'images_orphans'
			);
		}

		if ( ! empty( $scan['truncated'] ) ) {
			$this->add_action_message(
				__( 'The scan stopped early because it reached the time or file limit, so the list may be incomplete.', 'icc-gg-wordpress-super-cache' ),
				'error',
				'images_orphans'
			);
		}

		if ( $summary['count'] > ICC_GG_WordPress_Super_Cache_Orphan_Images::BULK_LIMIT ) {
			$this->add_action_message(
				sprintf(
					/* translators: %s = Number of orphan images that may be listed at once. */
					__( 'More than %s orphan images were found, so only the largest ones are listed and the bulk delete is disabled. Delete them in smaller batches.', 'icc-gg-wordpress-super-cache' ),
					number_format_i18n( ICC_GG_WordPress_Super_Cache_Orphan_Images::BULK_LIMIT )
				),
				'error',
				'images_orphans'
			);
		}
	}

	/**
	 * Deletes one orphan image of the last scan and queues the result message.
	 *
	 * @param ICC_GG_WordPress_Super_Cache_Orphan_Images $orphans Orphan images service.
	 * @param int                                        $site    Site the scan belongs to.
	 * @return void
	 */
	protected function delete_orphan_image( $orphans, $site )
	{
		$file   = isset( $_POST['file'] ) ? sanitize_text_field( wp_unslash( $_POST['file'] ) ) : '';
		$result = $orphans->delete_one( $site, $file );

		if ( is_wp_error( $result ) ) {
			$this->add_action_message( $result->get_error_message(), 'error', 'images_orphans' );

			return;
		}

		$this->add_action_message(
			sprintf(
				/* translators: 1: File path relative to the uploads folder, 2: File size. */
				__( 'Deleted %1$s (%2$s).', 'icc-gg-wordpress-super-cache' ),
				$result['file'],
				size_format( $result['bytes'], 2 )
			),
			'updated',
			'images_orphans'
		);
	}

	/**
	 * Deletes every orphan image of the last scan and queues the result messages.
	 *
	 * @param ICC_GG_WordPress_Super_Cache_Orphan_Images $orphans Orphan images service.
	 * @param int                                        $site    Site the scan belongs to.
	 * @return void
	 */
	protected function delete_all_orphan_images( $orphans, $site )
	{
		$result = $orphans->delete_all( $site );

		if ( is_wp_error( $result ) ) {
			$this->add_action_message( $result->get_error_message(), 'error', 'images_orphans' );

			return;
		}

		$this->add_action_message(
			sprintf(
				/* translators: 1: Number of deleted orphan images, 2: Space freed. */
				_n(
					'Deleted %1$s orphan image and freed %2$s.',
					'Deleted %1$s orphan images and freed %2$s.',
					$result['deleted'],
					'icc-gg-wordpress-super-cache'
				),
				number_format_i18n( $result['deleted'] ),
				size_format( $result['bytes'], 2 )
			),
			'updated',
			'images_orphans'
		);

		if ( $result['kept'] > 0 ) {
			$this->add_action_message(
				sprintf(
					/* translators: %s = Number of files left alone. */
					_n(
						'%s file was registered or referenced again and was left alone.',
						'%s files were registered or referenced again and were left alone.',
						(int) $result['kept'],
						'icc-gg-wordpress-super-cache'
					),
					number_format_i18n( (int) $result['kept'] )
				),
				'updated',
				'images_orphans'
			);
		}

		if ( $result['failed'] > 0 ) {
			$this->add_action_message(
				sprintf(
					/* translators: %s = Number of files that could not be deleted. */
					_n(
						'%s file could not be deleted. Check the file permissions.',
						'%s files could not be deleted. Check the file permissions.',
						(int) $result['failed'],
						'icc-gg-wordpress-super-cache'
					),
					number_format_i18n( (int) $result['failed'] )
				),
				'error',
				'images_orphans'
			);
		}
	}

	/**
	 * URL fragment that reopens the Orphan Images tab of a site.
	 *
	 * @param int $site Site the fragment points at.
	 * @return string
	 */
	protected function orphan_images_fragment( $site )
	{
		if ( ! is_multisite() || (int) $site <= 0 ) {
			return '#orphans';
		}

		return '&icc_orphans_site=' . (int) $site . '#orphans';
	}

	/**
	 * Optimizes a batch of images over AJAX.
	 *
	 * @return void
	 */
	public function ajax_optimize_images()
	{
		check_ajax_referer( 'icc_gg_wordpress_super_cache_images_batch' );

		if ( ! $this->current_user_can_manage_redis() ) {
			wp_send_json_error(
				[
					'message' => __( 'You are not allowed to optimize images.', 'icc-gg-wordpress-super-cache' ),
				],
				403
			);
		}

		$optimizer = ICC_GG_WordPress_Super_Cache_Image_Optimizer::instance();

		$limit = isset( $_POST['limit'] ) ? (int) $_POST['limit'] : 0;

		$result = $optimizer->optimize_batch( $limit > 0 ? $limit : null );

		$result['stats'] = $optimizer->stats();

		wp_send_json_success( $result );
	}

	/**
	 * Flushes object cache
	 *
	 * @return void
	 */
	public function ajax_flush_cache()
	{
		if ( ! wp_verify_nonce( $_POST['nonce'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			wp_die( esc_html__( 'Invalid Nonce.', 'icc-gg-wordpress-super-cache' ) );
		} else if ( wp_cache_flush() ) {
			wp_die( esc_html__( 'Object cache flushed.', 'icc-gg-wordpress-super-cache' ) );
		} else {
			wp_die( esc_html__( 'Object cache could not be flushed.', 'icc-gg-wordpress-super-cache' ) );
		}
	}

	/**
	 * Registers all hooks associated with the shutdown hook
	 *
	 * @return void
	 */
	public function register_shutdown_hooks()
	{
		if ( ! defined( 'WP_REDIS_DISABLE_COMMENT' ) || ! WP_REDIS_DISABLE_COMMENT ) {
			add_action( 'shutdown', [ $this, 'maybe_print_comment' ], 0 );
		}
	}

	/**
	 * Delete all transients if the cache was enabled successfully.
	 * Callback for `icc_gg_wordpress_super_cache_enable` action.
	 *
	 * @param bool $should_delete
	 * @return void
	 */
	public function maybe_delete_transients( $should_delete )
	{
		global $wpdb;

		if ( ! $should_delete ) {
			return;
		}

		if ( is_multisite() ) {
			$this->delete_multisite_transients();

			return;
		}

		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			'_transient_%',
			'_site_transient_%'
		) );
	}

	/**
	 * Deletes the transients for all blogs on the multisite network.
	 *
	 * @return void
	 */
	protected function delete_multisite_transients()
	{
		global $wpdb;

		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", '_site_transient_%'
		) );

		$sites = get_sites([ 'fields' => 'ids', 'number' => 0 ]);

		foreach ( $sites as $id ) {
			try {
				$prefix = $wpdb->get_blog_prefix( $id );

				$wpdb->query( $wpdb->prepare(
					"DELETE FROM {$prefix}options WHERE option_name LIKE %s", '_transient_%'
				) );
			} catch ( Exception $error ) {
				error_log($error->getMessage());
			}
		}
	}

	/**
	 * Displays the redis cache html comment
	 *
	 * @return void
	 */
	public function maybe_print_comment()
	{
		/** @var \WP_Object_Cache $wp_object_cache */
		global $wp_object_cache;

		if (
			( defined( 'WP_CLI' ) && WP_CLI ) ||
			( defined( 'DOING_CRON' ) && DOING_CRON ) ||
			( defined( 'DOING_AJAX' ) && DOING_AJAX ) ||
			( defined( 'REST_REQUEST' ) && REST_REQUEST ) ||
			( defined( 'JSON_REQUEST' ) && JSON_REQUEST ) ||
			( defined( 'IFRAME_REQUEST' ) && IFRAME_REQUEST ) ||
			( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ||
			( defined( 'WC_API_REQUEST' ) && WC_API_REQUEST )
		) {
			return;
		}

		if ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) {
			return;
		}

		if (
			! isset( $wp_object_cache->cache, $wp_object_cache->diagnostics ) ||
			! is_array( $wp_object_cache->cache )
		) {
			return;
		}

		if ($this->incompatible_content_type()) {
			return;
		}

		$message = 'Performance optimized by ICC.gg WordPress Super Cache.';

		if ( ! WP_DEBUG_DISPLAY ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			printf( "\n<!-- %s -->\n", $message );

			return;
		}

		$bytes = strlen( serialize( $wp_object_cache->cache ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize

		$debug = sprintf(
			// translators: %1$d = number of objects. %2$s = human-readable size of cache. %3$s = name of the used client.
			__( 'Retrieved %1$d objects (%2$s) from Redis using %3$s.', 'icc-gg-wordpress-super-cache' ),
			$wp_object_cache->cache_hits,
			function_exists( 'size_format' ) ? size_format( $bytes ) : "{$bytes} bytes",
			$wp_object_cache->diagnostics['client']
		);

		printf(
			"<!--\n%s\n\n%s\n-->\n",
			$message, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_html( $debug )
		);
	}

	/**
	 * Whether incompatible content type headers were sent.
	 *
	 * @return bool
	 */
	protected function incompatible_content_type()
	{
		$jsonContentType = static function ($headers) {
			foreach ($headers as $header => $value) {
				if (stripos((string) $header, 'content-type') === false) {
					continue;
				}

				if (stripos((string) $value, '/json') === false) {
					continue;
				}

				return true;
			}

			return false;
		};

		if (function_exists('headers_list')) {
			$headers = [];

			foreach (headers_list() as $header) {
				[$name, $value] = explode(':', $header);
				$headers[$name] = $value;
			}

			if ($jsonContentType($headers)) {
				return true;
			}
		}

		if (function_exists('apache_response_headers')) {
			if ($headers = apache_response_headers()) {
				return $jsonContentType($headers);
			}
		}

		return false;
	}

	/**
	 * Initializes the WP filesystem API to be ready for use
	 *
	 * @param string       $url     The URL to post the form to.
	 * @param bool         $silent  Whether to ask the user for credentials if necessary or not.
	 * @param string|false $context The directory the filesystem API is used for.
	 * @return bool
	 */
	public function initialize_filesystem( $url, $silent = false, $context = false )
	{
		if ( $silent ) {
			ob_start();
		}

		$credentials = request_filesystem_credentials( $url, '', false, $context );

		if ( false === $credentials ) {
			if ( $silent ) {
				ob_end_clean();
			}

			return false;
		}

		if ( ! WP_Filesystem( $credentials, $context ) ) {
			request_filesystem_credentials( $url, '', false, $context );

			if ( $silent ) {
				ob_end_clean();
			}

			return false;
		}

		return true;
	}

	/**
	 * Determines whether object cache file modifications are allowed.
	 *
	 * @return bool
	 */
	function is_file_mod_allowed()
	{
		return apply_filters(
			'file_mod_allowed',
			! defined( 'DISALLOW_FILE_MODS' ) || ! DISALLOW_FILE_MODS,
			'object_cache_dropin'
		);
	}

	/**
	 * Test if we can write in the WP_CONTENT_DIR and modify the `object-cache.php` drop-in
	 *
	 * @return true|WP_Error
	 */
	public function test_filesystem_writing()
	{
		/** @var \WP_Filesystem_Base $wp_filesystem */
		global $wp_filesystem;

		if ( ! $this->is_file_mod_allowed() ) {
			return new WP_Error( 'disallowed', __( 'File modifications are not allowed.', 'icc-gg-wordpress-super-cache' ) );
		}

		if ( ! $this->initialize_filesystem( '', true ) ) {
			return new WP_Error( 'fs', __( 'Could not initialize filesystem.', 'icc-gg-wordpress-super-cache' ) );
		}

		$dropin_check = ! defined( 'WP_REDIS_DISABLE_DROPIN_CHECK' ) || ! WP_REDIS_DISABLE_DROPIN_CHECK;

		if ( ! $dropin_check ) {
			if ( ! $wp_filesystem->exists( WP_CONTENT_DIR . '/object-cache.php' ) ) {
				return true;
			}

			if ( ! $wp_filesystem->is_writable( WP_CONTENT_DIR . '/object-cache.php' ) ) {
				return new WP_Error( 'writable', __( 'Object cache drop-in is not writable.', 'icc-gg-wordpress-super-cache' ) );
			}

			return true;
		}

		$cachefile = ICC_GG_WORDPRESS_SUPER_CACHE_PLUGIN_PATH . '/includes/dropins/object-cache.php';
		$testfile = WP_CONTENT_DIR . '/object-cache.tmp';

		if ( ! $wp_filesystem->exists( $cachefile ) ) {
			return new WP_Error( 'exists', __( 'Object cache file doesn’t exist.', 'icc-gg-wordpress-super-cache' ) );
		}

		if ( $wp_filesystem->exists( $testfile ) ) {
			if ( ! $wp_filesystem->delete( $testfile ) ) {
				return new WP_Error( 'delete', __( 'Test file exists, but couldn’t be deleted.', 'icc-gg-wordpress-super-cache' ) );
			}
		}

		if ( ! $wp_filesystem->is_writable( WP_CONTENT_DIR ) ) {
			return new WP_Error( 'writable', __( 'Content directory is not writable.', 'icc-gg-wordpress-super-cache' ) );
		}

		if ( ! $wp_filesystem->copy( $cachefile, $testfile, true, FS_CHMOD_FILE ) ) {
			return new WP_Error( 'copy', __( 'Failed to copy test file.', 'icc-gg-wordpress-super-cache' ) );
		}

		if ( ! $wp_filesystem->exists( $testfile ) ) {
			return new WP_Error( 'exists', __( 'Copied test file doesn’t exist.', 'icc-gg-wordpress-super-cache' ) );
		}

		$meta = get_file_data( $testfile, [ 'Version' => 'Version' ] );

		if ( $meta['Version'] !== ICC_GG_WORDPRESS_SUPER_CACHE_VERSION ) {
			return new WP_Error( 'version', __( 'Couldn’t verify test file contents.', 'icc-gg-wordpress-super-cache' ) );
		}

		if ( ! $wp_filesystem->delete( $testfile ) ) {
			return new WP_Error( 'delete', __( 'Copied test file couldn’t be deleted.', 'icc-gg-wordpress-super-cache' ) );
		}

		return true;
	}

	/**
	 * Calls the drop-in update method if necessary
	 *
	 * @return void
	 */
	public function maybe_update_dropin()
	{
		if ( defined( 'WP_REDIS_DISABLE_DROPIN_AUTOUPDATE' ) && WP_REDIS_DISABLE_DROPIN_AUTOUPDATE ) {
			return;
		}

		if ( $this->object_cache_dropin_outdated() ) {
			add_action( 'shutdown', [ $this, 'update_dropin' ] );
		}
	}

	/**
	 * Redirects to the plugin settings if the plugin was just activated
	 *
	 * @return void
	 */
	public function maybe_redirect()
	{
		if ( ! get_transient( '_icc_gg_wordpress_super_cache_activation_redirect' ) ) {
			return;
		}

		if ( ! $this->current_user_can_manage_redis() ) {
			return;
		}

		delete_transient( '_icc_gg_wordpress_super_cache_activation_redirect' );

		wp_safe_redirect( network_admin_url( $this->page ) );
	}

	/**
	 * Updates the `object-cache.php` drop-in
	 *
	 * @return void
	 */
	public function update_dropin()
	{
		global $wp_filesystem;

		if ( ! $this->validate_object_cache_dropin() ) {
			return;
		}

		if ( $this->initialize_filesystem( '', true ) ) {
			$result = $wp_filesystem->copy(
				ICC_GG_WORDPRESS_SUPER_CACHE_PLUGIN_PATH . '/includes/dropins/object-cache.php',
				WP_CONTENT_DIR . '/object-cache.php',
				true,
				FS_CHMOD_FILE
			);

			/**
			 * Fires on cache update-dropin event
			 *
			 * @since 1.3.5
			 * @param bool $result Whether the filesystem event (copy of the `object-cache.php` file) was successful.
			 */
			do_action( 'icc_gg_wordpress_super_cache_update_dropin', $result );
		}
	}

	/**
	 * Plugin activation hook
	 *
	 * @return void
	 */
	public static function on_activation()
	{
		set_transient( '_icc_gg_wordpress_super_cache_activation_redirect', 1, 30 );
	}

	/**
	 * Plugin deactivation hook
	 *
	 * @param string $plugin Plugin basename.
	 * @return void
	 */
	public function on_deactivation( $plugin )
	{
		global $wp_filesystem;

		ob_start();

		if ( $plugin === ICC_GG_WORDPRESS_SUPER_CACHE_BASENAME ) {
			$timestamp = wp_next_scheduled( 'icc_gg_wordpress_super_cache_discard_metrics' );

			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, 'icc_gg_wordpress_super_cache_discard_metrics' );
			}

			(new ICC_GG_WordPress_Super_Cache_Predis)->flush();

			if ( $this->validate_object_cache_dropin() && $this->initialize_filesystem( '', true ) ) {
				$wp_filesystem->delete( WP_CONTENT_DIR . '/object-cache.php' );
			}

			// Stop page caching while the plugin is inactive; the cached files stay.
			$local = ICC_GG_WordPress_Super_Cache_Local_Cache::instance();

			$local->remove_loaders();
			$local->unschedule_preload();
		}

		ob_end_clean();
	}

	/**
	 * Helper method to retrieve a nonced plugin action link
	 *
	 * @param string $action The action to be executed once the link is followed.
	 * @return string
	 */
	public function action_link( $action )
	{
		if ( ! in_array( $action, $this->actions, true ) ) {
			return '';
		}

		return wp_nonce_url(
			network_admin_url( add_query_arg( 'action', $action, $this->page ) ),
			$action
		);
	}

	/**
	 * Obscure `password` URL parameter.
	 *
	 * @param string $url
	 * @return string
	 */
	public function obscure_url_secrets( $url )
	{
		return preg_replace(
			'/password=[^&]+/',
			'password=*****',
			(string) $url
		);
	}

	/**
	 * The capability required to manage Redis.
	 *
	 * @return string
	 */
	public function manage_redis_capability()
	{
		if ( defined( 'WP_REDIS_MANAGER_CAPABILITY' ) && WP_REDIS_MANAGER_CAPABILITY ) {
			return WP_REDIS_MANAGER_CAPABILITY;
		}

		$capability = is_multisite() ? 'manage_network_options' : 'manage_options';

		/**
		 * Filters the capability used to determine if a user can manage Redis.
		 *
		 * @since 2.6.0
		 * @param string   $capability The default capability to determine if the user can manage cache.
		 */
		return apply_filters( 'icc_gg_wordpress_super_cache_manager_capability', $capability );
	}

	/**
	 * Does the current user have the capability to manage Redis?
	 *
	 * @return bool
	 */
	public function current_user_can_manage_redis()
	{
		return current_user_can( $this->manage_redis_capability() );
	}

	/**
	 * Prevent LiteSpeed Cache from overwriting the `object-cache.php` drop-in.
	 *
	 * @return void
	 */
	public function litespeed_disable_objectcache()
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST['LSCWP_CTRL'], $_POST['LSCWP_NONCE'], $_POST['object'] ) ) {
			$_POST['object'] = '0';
		}
	}

}
