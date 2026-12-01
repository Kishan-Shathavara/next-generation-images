<?php
/**
 * Uninstall cleanup for Next Generation Images.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$settings            = get_option( 'ngi_settings', [] );
$delete_on_uninstall = is_array( $settings ) && ! empty( $settings['delete_on_uninstall'] );

delete_option( 'ngi_cron_state' );

$wp_content = rtrim( str_replace( '\\', '/', WP_CONTENT_DIR ), '/' );
$passthru   = $wp_content . '/ngi-passthru.php';
if ( is_file( $passthru ) ) {
	@unlink( $passthru );
}

if ( ! $delete_on_uninstall ) {
	return;
}

delete_option( 'ngi_settings' );

$output_dir = $wp_content . '/uploads-ngi';
if ( is_dir( $output_dir ) ) {
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $output_dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $iterator as $item ) {
		if ( $item->isDir() ) {
			@rmdir( $item->getPathname() );
		} else {
			@unlink( $item->getPathname() );
		}
	}
	@rmdir( $output_dir );
}
