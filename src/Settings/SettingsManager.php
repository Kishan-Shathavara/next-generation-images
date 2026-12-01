<?php

namespace NextGenImages\Settings;

use NextGenImages\Conversion\Method\GdMethod;
use NextGenImages\Conversion\Method\ImagickMethod;

/**
 * Manages plugin settings stored in WordPress options (no external licensing).
 */
class SettingsManager {

	public const OPTION_NAME = 'ngi_settings';

	public function get_defaults(): array {
		$formats = [];
		if ( GdMethod::supports_format( 'webp' ) || ImagickMethod::supports_format( 'webp' ) ) {
			$formats[] = 'webp';
		}
		if ( GdMethod::supports_format( 'avif' ) || ImagickMethod::supports_format( 'avif' ) ) {
			$formats[] = 'avif';
		}

		$method = GdMethod::is_installed()
			? GdMethod::NAME
			: ( ImagickMethod::is_installed() ? ImagickMethod::NAME : GdMethod::NAME );

		$server_software = (string) ( $_SERVER['SERVER_SOFTWARE'] ?? '' );
		$is_nginx        = stripos( $server_software, 'nginx' ) !== false;
		$htaccess_path   = rtrim( wp_normalize_path( WP_CONTENT_DIR ), '/' ) . '/.htaccess';
		$can_write_ht    = is_file( $htaccess_path ) ? is_writable( $htaccess_path ) : is_writable( WP_CONTENT_DIR );
		$loader          = ( $is_nginx || ! $can_write_ht ) ? 'passthru' : 'htaccess';

		return [
			'enabled'               => true,
			'output_formats'        => $formats,
			'conversion_method'     => $method,
			'quality'               => 80,
			'quality_webp'          => 80,
			'quality_avif'          => 65,
			'max_width'             => 0,
			'max_height'            => 0,
			'loader_type'           => $loader,
			'enable_picture'        => false,
			'supported_extensions'  => $method === GdMethod::NAME ? [ 'jpg', 'jpeg', 'png' ] : [ 'jpg', 'jpeg', 'png', 'gif' ],
			'supported_directories' => [ 'uploads' ],
			'excluded_directories'  => '',
			'auto_conversion'       => true,
			'only_smaller'          => true,
			'keep_metadata'         => false,
			'delete_on_uninstall'   => false,
		];
	}

	public function get_settings(): array {
		$saved = get_option( self::OPTION_NAME, [] );
		if ( ! is_array( $saved ) ) {
			$saved = [];
		}

		return array_merge( $this->get_defaults(), $saved );
	}

	public function save_settings( array $input ): array {
		$defaults = $this->get_defaults();

		$allowed_formats    = [ 'webp', 'avif' ];
		$allowed_methods    = [ 'gd', 'imagick' ];
		$allowed_loaders    = [ 'htaccess', 'htaccess_bypassing', 'passthru', 'picture' ];
		$allowed_extensions = [ 'jpg', 'jpeg', 'png', 'gif' ];
		$allowed_dirs       = [ 'uploads', 'themes', 'plugins' ];

		$formats = array_values(
			array_intersect(
				$allowed_formats,
				array_map( 'strval', (array) ( $input['output_formats'] ?? [] ) )
			)
		);

		$extensions = array_values(
			array_intersect(
				$allowed_extensions,
				array_map( 'strval', (array) ( $input['supported_extensions'] ?? [] ) )
			)
		);

		$dirs = array_values(
			array_intersect(
				$allowed_dirs,
				array_map( 'strval', (array) ( $input['supported_directories'] ?? [] ) )
			)
		);

		$method = in_array( $input['conversion_method'] ?? '', $allowed_methods, true )
			? (string) $input['conversion_method']
			: $defaults['conversion_method'];

		if ( $method === GdMethod::NAME ) {
			$extensions = array_values( array_diff( $extensions, [ 'gif' ] ) );
		}

		$loader = in_array( $input['loader_type'] ?? '', $allowed_loaders, true )
			? (string) $input['loader_type']
			: $defaults['loader_type'];

		$quality_webp = max( 0, min( 100, (int) ( $input['quality_webp'] ?? $input['quality'] ?? $defaults['quality_webp'] ) ) );
		$quality_avif = max( 0, min( 100, (int) ( $input['quality_avif'] ?? $defaults['quality_avif'] ) ) );

		$sanitized = [
			'enabled'               => array_key_exists( 'enabled', $input ) ? ! empty( $input['enabled'] ) : true,
			'output_formats'        => $formats,
			'conversion_method'     => $method,
			'quality'               => $quality_webp,
			'quality_webp'          => $quality_webp,
			'quality_avif'          => $quality_avif,
			'max_width'             => max( 0, min( 5000, (int) ( $input['max_width'] ?? 0 ) ) ),
			'max_height'            => max( 0, min( 5000, (int) ( $input['max_height'] ?? 0 ) ) ),
			'loader_type'           => $loader,
			'enable_picture'        => ! empty( $input['enable_picture'] ),
			'supported_extensions'  => $extensions ?: $defaults['supported_extensions'],
			'supported_directories' => $dirs ?: $defaults['supported_directories'],
			'excluded_directories'  => sanitize_textarea_field( (string) ( $input['excluded_directories'] ?? '' ) ),
			'auto_conversion'       => ! empty( $input['auto_conversion'] ),
			'only_smaller'          => ! empty( $input['only_smaller'] ),
			'keep_metadata'         => ! empty( $input['keep_metadata'] ),
			'delete_on_uninstall'   => ! empty( $input['delete_on_uninstall'] ),
		];

		update_option( self::OPTION_NAME, $sanitized );
		return $sanitized;
	}
}
