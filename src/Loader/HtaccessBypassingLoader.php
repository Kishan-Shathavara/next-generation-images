<?php

namespace NextGenImages\Loader;

use NextGenImages\Settings\SettingsManager;

/**
 * Appends -optimized suffix to image URLs in HTML output so CDN/proxy caches do not collide with .htaccess rewrites.
 */
class HtaccessBypassingLoader extends HtaccessLoader {

	public const TYPE            = 'htaccess_bypassing';
	public const FILENAME_SUFFIX = '-optimized';

	private ?SettingsManager $settings_manager = null;

	public function set_settings_manager( SettingsManager $settings_manager ): void {
		$this->settings_manager = $settings_manager;
	}

	public function get_type(): string {
		return self::TYPE;
	}

	public function init_front_end_hooks(): void {
		add_action( 'template_redirect', [ $this, 'start_buffering' ], 0 );
	}

	public function start_buffering(): void {
		if (
			is_admin()
			|| is_network_admin()
			|| wp_doing_ajax()
			|| is_feed()
			|| is_robots()
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| ( defined( 'WP_CLI' ) && WP_CLI )
		) {
			return;
		}

		ob_start(
			function ( string $buffer ): string {
				return $this->rewrite_urls_in_html( $buffer );
			}
		);
	}

	public function activate( array $settings ): void {
		$this->deactivate();

		$wp_content = $this->path_resolver->get_wp_content_path();
		$output_dir = $this->path_resolver->get_output_root_path();

		if ( ! is_dir( $output_dir ) ) {
			wp_mkdir_p( $output_dir );
		}

		$this->write_htaccess_block( $wp_content . '/.htaccess', $this->build_rewrite_rules( $settings, self::FILENAME_SUFFIX ) );
		$this->write_htaccess_block( $output_dir . '/.htaccess', $this->build_output_headers_rules( $settings ) );
	}

	private function rewrite_urls_in_html( string $buffer ): string {
		$settings   = $this->settings_manager ? $this->settings_manager->get_settings() : [];
		$extensions = implode( '|', array_map( 'preg_quote', (array) ( $settings['supported_extensions'] ?? [ 'jpg', 'jpeg', 'png', 'gif' ] ) ) );
		if ( $extensions === '' ) {
			return $buffer;
		}

		$upload_dir  = wp_upload_dir();
		$upload_path = (string) ( wp_parse_url( $upload_dir['baseurl'] ?? '', PHP_URL_PATH ) ?: '/wp-content/uploads' );
		$upload_path = '/' . trim( $upload_path, '/' ) . '/';

		return (string) preg_replace_callback(
			'/(' . preg_quote( $upload_path, '/' ) . '[^"\'\s<>()]+?)\.(' . $extensions . ')/i',
			static function ( array $matches ): string {
				$base = str_replace( self::FILENAME_SUFFIX, '', $matches[1] );
				return $base . self::FILENAME_SUFFIX . '.' . $matches[2];
			},
			$buffer
		);
	}
}
