<?php

namespace NextGenImages\Loader;

use NextGenImages\Conversion\Format\FormatFactory;
use NextGenImages\Conversion\PathResolver;
use NextGenImages\PluginInfo;
use NextGenImages\Settings\SettingsManager;

/**
 * Generates wp-content/ngi-passthru.php and rewrites image URLs in HTML output to route through it.
 */
class PassthruLoader implements LoaderInterface {

	public const TYPE          = 'passthru';
	public const PASSTHRU_FILE = 'ngi-passthru.php';

	private PluginInfo $plugin_info;
	private PathResolver $path_resolver;
	private FormatFactory $format_factory;
	private SettingsManager $settings_manager;

	public function __construct(
		PluginInfo $plugin_info,
		PathResolver $path_resolver,
		FormatFactory $format_factory,
		SettingsManager $settings_manager
	) {
		$this->plugin_info      = $plugin_info;
		$this->path_resolver    = $path_resolver;
		$this->format_factory   = $format_factory;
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
		$source_file = $this->plugin_info->get_directory_path() . 'includes/passthru.php';
		$code        = is_readable( $source_file ) ? (string) file_get_contents( $source_file ) : '';
		if ( $code === '' ) {
			return;
		}

		$allowed_urls = [
			rtrim( content_url(), '/' ) . '/' => $this->path_resolver->get_output_root_path() . '/',
		];
		$mime_types   = $this->format_factory->get_mime_types( (array) ( $settings['output_formats'] ?? [] ) );

		$code = (string) preg_replace(
			"/(ALLOWED_URL_PREFIXES\s*=\s*')(')/",
			'$1' . base64_encode( (string) wp_json_encode( $allowed_urls ) ) . '$2',
			$code
		);
		$code = (string) preg_replace(
			"/(MIME_TYPES\s*=\s*')(')/",
			'$1' . base64_encode( (string) wp_json_encode( $mime_types ) ) . '$2',
			$code
		);

		$target = $this->path_resolver->get_wp_content_path() . '/' . self::PASSTHRU_FILE;
		@file_put_contents( $target, $code );
	}

	public function deactivate(): void {
		$target = $this->path_resolver->get_wp_content_path() . '/' . self::PASSTHRU_FILE;
		if ( is_file( $target ) ) {
			@unlink( $target );
		}
	}

	private function rewrite_urls_in_html( string $buffer ): string {
		$settings   = $this->settings_manager->get_settings();
		$extensions = implode( '|', array_map( 'preg_quote', (array) ( $settings['supported_extensions'] ?? [] ) ) );
		if ( $extensions === '' ) {
			return $buffer;
		}

		$passthru_url = rtrim( content_url(), '/' ) . '/' . self::PASSTHRU_FILE . '?src=';
		$content_base = rtrim( content_url(), '/' );
		$upload_dir   = wp_upload_dir();
		$upload_path  = (string) ( wp_parse_url( $upload_dir['baseurl'] ?? '', PHP_URL_PATH ) ?: '/wp-content/uploads' );
		$upload_path  = '/' . trim( $upload_path, '/' ) . '/';

		return (string) preg_replace_callback(
			'/(https?:\/\/[^"\'\s<>()]+?' . preg_quote( $upload_path, '/' ) . '[^"\'\s<>()]+?\.(' . $extensions . '))(?=["\'\s<>()]|$)/i',
			static function ( array $matches ) use ( $passthru_url, $content_base ): string {
				if ( strpos( $matches[1], self::PASSTHRU_FILE ) !== false ) {
					return $matches[1];
				}
				if ( strpos( $matches[1], $content_base ) !== 0 ) {
					return $matches[1];
				}
				return $passthru_url . rawurlencode( $matches[1] );
			},
			$buffer
		);
	}
}
