<?php
/**
 * Plugin Name: Next Generation Images
 * Description: Convert uploaded images to WebP and AVIF locally using GD or Imagick and serve them automatically without any external API or licensing.
 * Version: 1.0.0
 * Requires PHP: 8.1
 * Requires at least: 7+
 * Text Domain: next-generation-images
 * Network: true
 * Author:Kishan Shathavara
 * Author URI: https://github.com/Kishan-Shathavara
 * Plugin URI: https://kishan-shathavara.github.io/next-generation-images/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * 
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( version_compare( PHP_VERSION, '8.1.0', '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						'Next Generation Images requires PHP 8.1 or higher. Your server is running PHP %s.',
						PHP_VERSION
					)
				)
			);
		}
	);
	return;
}

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'NextGenImages\\';
		if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$file     = __DIR__ . '/src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

new NextGenImages\Plugin(
	new NextGenImages\PluginInfo( __FILE__, '1.0.0' )
);
