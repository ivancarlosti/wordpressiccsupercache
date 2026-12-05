<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Orphan images tab template.
 *
 * @package   ICC_GG_WordPress_Super_Cache
 * @category  General
 * @author    Ivan Carlos
 * @copyright 2007-2026 Ivan Carlos Consultoria
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GPL-3.0-or-later
 */

/** @var \ICC_GG_WordPress_Super_Cache_Plugin $roc */
$icc_orphans_service = ICC_GG_WordPress_Super_Cache_Orphan_Images::instance();
$icc_orphans_sites   = $icc_orphans_service->sites();
$icc_orphans_request = 0;

if ( isset( $_GET['icc_orphans_site'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$icc_orphans_request = (int) $_GET['icc_orphans_site']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

$icc_orphans_site = $icc_orphans_service->resolve_blog_id( $icc_orphans_request );
?>

<?php if ( is_wp_error( $icc_orphans_site ) ) : ?>

	<div class="notice notice-error inline">
		<p><?php echo esc_html( $icc_orphans_site->get_error_message() ); ?></p>
	</div>

<?php else : ?>

	<?php
	$icc_orphans_scan        = $icc_orphans_service->get_cached_scan( $icc_orphans_site );
	$icc_orphans_files       = $icc_orphans_scan ? $icc_orphans_scan['files'] : [];
	$icc_orphans_summary     = $icc_orphans_service->summarize( $icc_orphans_files );
	$icc_orphans_limit       = ICC_GG_WordPress_Super_Cache_Orphan_Images::BULK_LIMIT;
	$icc_orphans_visible     = array_slice( $icc_orphans_files, 0, $icc_orphans_limit, true );
	$icc_orphans_over_limit  = $icc_orphans_summary['count'] > $icc_orphans_limit;
	$icc_orphans_site_label  = isset( $icc_orphans_sites[ $icc_orphans_site ] ) ? $icc_orphans_sites[ $icc_orphans_site ] : '';
	$icc_orphans_confirm_one = __( 'Permanently delete this image? The file is removed from the server and this cannot be undone.', 'icc-gg-wordpress-super-cache' );
	$icc_orphans_confirm_all = sprintf(
		/* translators: %s = Number of orphan images. */
		_n(
			'Permanently delete %s orphan image? The file is removed from the server and this cannot be undone.',
			'Permanently delete all %s orphan images? The files are removed from the server and this cannot be undone.',
			$icc_orphans_summary['count'],
			'icc-gg-wordpress-super-cache'
		),
		number_format_i18n( $icc_orphans_summary['count'] )
	);
	?>

	<p>
		<?php esc_html_e( 'Finds image files inside the uploads folder that no attachment points at: leftovers of deleted attachments, failed uploads and files copied in by hand. Files that the media library still knows about, files referenced by your content and everything outside the WordPress month folders are never listed.', 'icc-gg-wordpress-super-cache' ); ?>
	</p>

	<p class="description">
		<?php esc_html_e( 'Deletions are permanent: there is no trash for these files. Back up wp-content/uploads before cleaning a large list.', 'icc-gg-wordpress-super-cache' ); ?>
	</p>

	<?php if ( is_multisite() ) : ?>

		<div class="notice notice-warning inline">
			<p>
				<strong><?php esc_html_e( 'Every site of the network has its own uploads folder.', 'icc-gg-wordpress-super-cache' ); ?></strong>
				<?php esc_html_e( 'This screen runs in Network Admin, which has no uploads folder of its own, so the scan only looks at the site selected below (the main site by default). To clean another site, select it, run the scan again and review the new list: the files of the other sites are never touched. Repeat that for every site whose media you want to clean.', 'icc-gg-wordpress-super-cache' ); ?>
			</p>

			<?php if ( '' !== $icc_orphans_site_label ) : ?>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s = Site name and URL. */
							__( 'Currently scanning: %s', 'icc-gg-wordpress-super-cache' ),
							$icc_orphans_site_label
						)
					);
					?>
				</p>
			<?php endif; ?>
		</div>

	<?php endif; ?>

	<h2 class="title"><?php esc_html_e( 'Scan the Uploads Folder', 'icc-gg-wordpress-super-cache' ); ?></h2>

	<form method="post" action="">
		<?php wp_nonce_field( 'icc_gg_wordpress_super_cache_orphans' ); ?>
		<input type="hidden" name="icc_gg_wordpress_super_cache_orphans" value="1" />
		<input type="hidden" name="task" value="scan" />

		<?php if ( is_multisite() && $icc_orphans_sites ) : ?>
			<p>
				<label for="icc-gg-wordpress-super-cache-orphans-site">
					<?php esc_html_e( 'Site:', 'icc-gg-wordpress-super-cache' ); ?>
				</label>
				<select id="icc-gg-wordpress-super-cache-orphans-site" name="icc_orphans_site">
					<?php foreach ( $icc_orphans_sites as $icc_orphans_site_id => $icc_orphans_site_name ) : ?>
						<option
							value="<?php echo esc_attr( $icc_orphans_site_id ); ?>"
							<?php selected( (int) $icc_orphans_site, (int) $icc_orphans_site_id ); ?>
						>
							<?php echo esc_html( $icc_orphans_site_name ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php else : ?>
			<input type="hidden" name="icc_orphans_site" value="<?php echo esc_attr( (int) $icc_orphans_site ); ?>" />
		<?php endif; ?>

		<p class="submit">
			<?php
			submit_button(
				$icc_orphans_scan ? __( 'Scan Again', 'icc-gg-wordpress-super-cache' ) : __( 'Scan Uploads Folder', 'icc-gg-wordpress-super-cache' ),
				'primary',
				'submit',
				false
			);
			?>
		</p>
	</form>

	<?php if ( ! $icc_orphans_scan ) : ?>

		<p class="description">
			<?php esc_html_e( 'Run a scan to list the orphan images of this site.', 'icc-gg-wordpress-super-cache' ); ?>
		</p>

	<?php elseif ( '' !== $icc_orphans_scan['error'] ) : ?>

		<h2 class="title"><?php esc_html_e( 'Last Scan', 'icc-gg-wordpress-super-cache' ); ?></h2>

		<div class="notice notice-error inline">
			<p><?php echo esc_html( $icc_orphans_scan['error'] ); ?></p>
		</div>

	<?php else : ?>

		<h2 class="title"><?php esc_html_e( 'Last Scan', 'icc-gg-wordpress-super-cache' ); ?></h2>

		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Orphan Images:', 'icc-gg-wordpress-super-cache' ); ?></th>
				<td>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: Number of orphan images, 2: Total size of the orphan images. */
							_n(
								'%1$s image (%2$s)',
								'%1$s images (%2$s)',
								$icc_orphans_summary['count'],
								'icc-gg-wordpress-super-cache'
							),
							number_format_i18n( $icc_orphans_summary['count'] ),
							size_format( $icc_orphans_summary['bytes'], 2 )
						)
					);
					?>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Files Inspected:', 'icc-gg-wordpress-super-cache' ); ?></th>
				<td><?php echo esc_html( number_format_i18n( (int) $icc_orphans_scan['scanned'] ) ); ?></td>
			</tr>

			<?php if ( $icc_orphans_scan['skipped'] > 0 ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Kept Because Referenced:', 'icc-gg-wordpress-super-cache' ); ?></th>
					<td>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s = Number of files left alone. */
								_n(
									'%s file is still referenced by your content and was left alone.',
									'%s files are still referenced by your content and were left alone.',
									(int) $icc_orphans_scan['skipped'],
									'icc-gg-wordpress-super-cache'
								),
								number_format_i18n( (int) $icc_orphans_scan['skipped'] )
							)
						);
						?>
					</td>
				</tr>
			<?php endif; ?>

			<tr>
				<th scope="row"><?php esc_html_e( 'Scanned:', 'icc-gg-wordpress-super-cache' ); ?></th>
				<td>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s = Human readable time difference. */
							__( '%s ago', 'icc-gg-wordpress-super-cache' ),
							human_time_diff( (int) $icc_orphans_scan['time'], time() )
						)
					);
					?>
					<br />
					<code>
						<?php
						echo esc_html(
							date_i18n(
								get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
								(int) $icc_orphans_scan['time']
							)
						);
						?>
					</code>
				</td>
			</tr>
		</table>

		<?php if ( ! empty( $icc_orphans_scan['truncated'] ) ) : ?>
			<div class="notice notice-warning inline">
				<p>
					<?php esc_html_e( 'The scan stopped early because it reached the time or file limit, so the list may be incomplete. Run it again to continue with the remaining files.', 'icc-gg-wordpress-super-cache' ); ?>
				</p>
			</div>
		<?php endif; ?>

		<h2 class="title"><?php esc_html_e( 'Orphan Images', 'icc-gg-wordpress-super-cache' ); ?></h2>

		<?php if ( 0 === $icc_orphans_summary['count'] ) : ?>

			<p><?php esc_html_e( 'No orphan images were found in the uploads folder of this site.', 'icc-gg-wordpress-super-cache' ); ?></p>

		<?php else : ?>

			<?php if ( $icc_orphans_over_limit ) : ?>

				<div class="notice notice-warning inline">
					<p>
						<strong><?php esc_html_e( 'Too many orphan images for a single click.', 'icc-gg-wordpress-super-cache' ); ?></strong>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: Number of orphan images found, 2: Number of images listed. */
								__( '%1$s orphan images were found. Only the %2$s largest are listed and "Delete All" is disabled, so one click cannot empty the whole uploads folder. Delete the listed files in smaller batches: the list fills up with the next largest files after every deletion, and scanning again rebuilds the full list.', 'icc-gg-wordpress-super-cache' ),
								number_format_i18n( $icc_orphans_summary['count'] ),
								number_format_i18n( $icc_orphans_limit )
							)
						);
						?>
					</p>
				</div>

				<p>
					<button type="button" class="button button-link-delete" disabled>
						<?php esc_html_e( 'Delete All Orphan Images', 'icc-gg-wordpress-super-cache' ); ?>
					</button>
					<span class="description">
						<?php esc_html_e( 'Unavailable while the scan holds more images than the limit.', 'icc-gg-wordpress-super-cache' ); ?>
					</span>
				</p>

			<?php else : ?>

				<form method="post" action="" data-confirm="<?php echo esc_attr( $icc_orphans_confirm_all ); ?>">
					<?php wp_nonce_field( 'icc_gg_wordpress_super_cache_orphans' ); ?>
					<input type="hidden" name="icc_gg_wordpress_super_cache_orphans" value="1" />
					<input type="hidden" name="task" value="delete_all" />
					<input type="hidden" name="icc_orphans_site" value="<?php echo esc_attr( (int) $icc_orphans_site ); ?>" />
					<button type="submit" class="button button-link-delete">
						<?php esc_html_e( 'Delete All Orphan Images', 'icc-gg-wordpress-super-cache' ); ?>
					</button>
				</form>

			<?php endif; ?>

			<table class="widefat striped icc-gg-wordpress-super-cache-orphans">
				<thead>
					<tr>
						<th scope="col" class="manage-column icc-gg-wordpress-super-cache-orphans-sortable" aria-sort="none">
							<button type="button" class="button-link icc-gg-wordpress-super-cache-orphans-sort" data-sort="name" data-default="asc">
								<?php esc_html_e( 'Name', 'icc-gg-wordpress-super-cache' ); ?>
								<span class="icc-gg-wordpress-super-cache-orphans-arrow" aria-hidden="true"></span>
							</button>
						</th>
						<th scope="col" class="manage-column icc-gg-wordpress-super-cache-orphans-sortable icc-gg-wordpress-super-cache-orphans-number" aria-sort="none">
							<button type="button" class="button-link icc-gg-wordpress-super-cache-orphans-sort" data-sort="size" data-default="desc">
								<?php esc_html_e( 'Size', 'icc-gg-wordpress-super-cache' ); ?>
								<span class="icc-gg-wordpress-super-cache-orphans-arrow" aria-hidden="true"></span>
							</button>
						</th>
						<th scope="col" class="manage-column icc-gg-wordpress-super-cache-orphans-sortable" aria-sort="none">
							<button type="button" class="button-link icc-gg-wordpress-super-cache-orphans-sort" data-sort="time" data-default="desc">
								<?php esc_html_e( 'Modified', 'icc-gg-wordpress-super-cache' ); ?>
								<span class="icc-gg-wordpress-super-cache-orphans-arrow" aria-hidden="true"></span>
							</button>
						</th>
						<th scope="col" class="manage-column"><?php esc_html_e( 'Action', 'icc-gg-wordpress-super-cache' ); ?></th>
					</tr>
				</thead>
				<tbody>

					<?php foreach ( $icc_orphans_visible as $icc_orphans_relative => $icc_orphans_file ) : ?>
						<?php
						$icc_orphans_filename  = wp_basename( $icc_orphans_relative );
						$icc_orphans_directory = str_replace( '\\', '/', dirname( $icc_orphans_relative ) );
						?>

						<tr
							data-name="<?php echo esc_attr( $icc_orphans_filename ); ?>"
							data-size="<?php echo esc_attr( (int) $icc_orphans_file['size'] ); ?>"
							data-time="<?php echo esc_attr( (int) $icc_orphans_file['time'] ); ?>"
						>
							<td>
								<strong><?php echo esc_html( $icc_orphans_filename ); ?></strong>

								<?php if ( '' !== $icc_orphans_directory && '.' !== $icc_orphans_directory ) : ?>
									<br />
									<code><?php echo esc_html( $icc_orphans_directory ); ?></code>
								<?php endif; ?>
							</td>

							<td class="icc-gg-wordpress-super-cache-orphans-number">
								<?php echo esc_html( size_format( (int) $icc_orphans_file['size'], 2 ) ); ?>
							</td>

							<td>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s = Human readable time difference. */
										__( '%s ago', 'icc-gg-wordpress-super-cache' ),
										human_time_diff( (int) $icc_orphans_file['time'], time() )
									)
								);
								?>
							</td>

							<td>
								<form method="post" action="" data-confirm="<?php echo esc_attr( $icc_orphans_confirm_one ); ?>">
									<?php wp_nonce_field( 'icc_gg_wordpress_super_cache_orphans' ); ?>
									<input type="hidden" name="icc_gg_wordpress_super_cache_orphans" value="1" />
									<input type="hidden" name="task" value="delete" />
									<input type="hidden" name="file" value="<?php echo esc_attr( $icc_orphans_relative ); ?>" />
									<input type="hidden" name="icc_orphans_site" value="<?php echo esc_attr( (int) $icc_orphans_site ); ?>" />

									<button type="submit" class="button button-small button-link-delete">
										<?php esc_html_e( 'Delete', 'icc-gg-wordpress-super-cache' ); ?>
									</button>
								</form>
							</td>
						</tr>

					<?php endforeach; ?>

				</tbody>
			</table>

			<?php if ( $icc_orphans_over_limit ) : ?>
				<p class="description">
					<?php esc_html_e( 'Only the largest files of the scan are listed. Delete a few of them and scan again to continue with the rest.', 'icc-gg-wordpress-super-cache' ); ?>
				</p>
			<?php endif; ?>

			<p class="description">
				<?php esc_html_e( 'Files that a theme or a plugin loads with a hardcoded URL cannot be recognized as used. Double check a file before deleting it when you are not sure where it comes from.', 'icc-gg-wordpress-super-cache' ); ?>
			</p>

		<?php endif; ?>

	<?php endif; ?>

<?php endif; ?>

