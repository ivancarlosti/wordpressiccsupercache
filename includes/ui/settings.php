<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Admin settings page template.
 *
 * @package   ICC_GG_WordPress_Super_Cache
 * @category  General
 * @author    Ivan Carlos
 * @copyright 2007-2026 Ivan Carlos Consultoria
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GPL-3.0-or-later
 */

$icc_page_cache_registry = ICC_GG_WordPress_Super_Cache_Page_Cache::instance();
$icc_page_cache_enabled = $icc_page_cache_registry->enabled_backends();
$icc_page_cache_labels = implode( ', ', array_map( [ $icc_page_cache_registry, 'label' ], $icc_page_cache_enabled ) );
$icc_page_cache_conflict = count( $icc_page_cache_enabled ) > 1 && $icc_page_cache_registry->is_exclusive();
?>
<div id="icc-gg-wordpress-super-cache" class="wrap">

	<h1>
		<?php esc_html_e( 'ICC.gg WordPress Super Cache', 'icc-gg-wordpress-super-cache' ); ?>
	</h1>

	<?php $this->render_admin_notices(); ?>

	<?php if ( $icc_page_cache_conflict ) : ?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'More than one page cache is enabled:', 'icc-gg-wordpress-super-cache' ); ?></strong>
				<?php echo esc_html( $icc_page_cache_labels ); ?>.
				<?php esc_html_e( 'Only one page cache backend can be active at a time. Disable the others below, tick "Allow more than one page cache backend" on the Page Cache tab, or remove the constants in wp-config.php that force them.', 'icc-gg-wordpress-super-cache' ); ?>
			</p>
		</div>
	<?php elseif ( count( $icc_page_cache_enabled ) > 1 ) : ?>
		<div class="notice notice-info">
			<p>
				<strong><?php esc_html_e( 'Page caches running together:', 'icc-gg-wordpress-super-cache' ); ?></strong>
				<?php echo esc_html( $icc_page_cache_labels ); ?>.
				<?php esc_html_e( 'Each one keeps its own flush action and its own statistics in the admin bar.', 'icc-gg-wordpress-super-cache' ); ?>
			</p>
		</div>
	<?php endif; ?>

	<div class="columns">

		<div class="content-column">

			<h2 class="nav-tab-wrapper">
				<?php foreach ( ICC_GG_WordPress_Super_Cache_UI::get_tabs() as $ui_tab ) : ?>
					<?php if ( $ui_tab->is_disabled() ) : ?>

						<span
							class="<?php echo esc_attr( $ui_tab->nav_classes() ); ?>"
							title="<?php echo esc_attr( $ui_tab->disabled_notice() ); ?>"
						>
							<?php echo esc_html( $ui_tab->label() ); ?>
						</span>

					<?php else : ?>

						<a
							id="<?php echo esc_attr( $ui_tab->nav_id() ); ?>"
							class="<?php echo esc_attr( $ui_tab->nav_classes() ); ?>"
							data-toggle="<?php echo esc_attr( $ui_tab->slug() ); ?>"
							href="#<?php echo esc_attr( $ui_tab->slug() ); ?>"
						>
							<?php echo esc_html( $ui_tab->label() ); ?>
						</a>

					<?php endif; ?>
				<?php endforeach; ?>
			</h2>

			<div class="tab-content">
				<?php foreach ( ICC_GG_WordPress_Super_Cache_UI::get_tabs() as $ui_tab ) : ?>
					<?php if ( ! $ui_tab->is_disabled() ) : ?>
						<div id="<?php echo esc_attr( $ui_tab->id() ); ?>"
							class="<?php echo esc_attr( $ui_tab->classes() ); ?>"
						>
							<?php $ui_tab->display(); ?>
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>

		</div>

	</div>

	<hr style="margin-top: 30px;">
	<p style="text-align: center; color: #666; font-size: 12px;">
		<?php esc_html_e( 'ICC.gg WordPress Super Cache - Redis object cache, Varnish Cache, AWS CloudFront and nginx FastCGI page caches in one plugin. Enable, configure and purge each layer independently.', 'icc-gg-wordpress-super-cache' ); ?><br>
		<a href="https://github.com/ivancarlosti/wordpressiccsupercache" target="_blank" rel="noopener noreferrer">
			github.com/ivancarlosti/wordpressiccsupercache
		</a><br>
		<?php echo esc_html( sprintf( 'v%s', ICC_GG_WORDPRESS_SUPER_CACHE_VERSION ) ); ?>
		<?php if ( current_user_can( 'update_plugins' ) ) : ?>
			&middot;
			<a href="<?php echo esc_url( ICC_GG_WordPress_Super_Cache_Github_Updater::check_url() ); ?>">
				<?php esc_html_e( 'Check for updates', 'icc-gg-wordpress-super-cache' ); ?>
			</a>
		<?php endif; ?>
		<?php $cached_update = ICC_GG_WordPress_Super_Cache_Github_Updater::get_cached_update(); ?>
		<?php if ( $cached_update ) : ?>
			<br>
			<strong>
				<?php
				printf(
					// translators: %s: New version number.
					esc_html__( 'Update available: v%s', 'icc-gg-wordpress-super-cache' ),
					esc_html( $cached_update['version'] )
				);
				?>
			</strong>
			<?php if ( current_user_can( 'update_plugins' ) ) : ?>
				&middot;
				<a href="<?php echo esc_url( ICC_GG_WordPress_Super_Cache_Github_Updater::update_url() ); ?>">
					<?php esc_html_e( 'Update now', 'icc-gg-wordpress-super-cache' ); ?>
				</a>
			<?php endif; ?>
			<?php if ( ! empty( $cached_update['url'] ) ) : ?>
				&middot;
				<a href="<?php echo esc_url( $cached_update['url'] ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Release notes', 'icc-gg-wordpress-super-cache' ); ?>
				</a>
			<?php endif; ?>
		<?php endif; ?>
	</p>

</div>
