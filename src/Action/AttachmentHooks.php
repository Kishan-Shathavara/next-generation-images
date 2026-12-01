<?php

namespace NextGenImages\Action;

use NextGenImages\Conversion\Method\MethodFactory;
use NextGenImages\Conversion\PathResolver;
use NextGenImages\Settings\SettingsManager;

/**
 * Automatically converts new Media Library uploads and cleans up converted files on deletion.
 */
class AttachmentHooks {

	private SettingsManager $settings_manager;
	private MethodFactory $method_factory;
	private PathResolver $path_resolver;

	public function __construct(
		SettingsManager $settings_manager,
		MethodFactory $method_factory,
		PathResolver $path_resolver
	) {
		$this->settings_manager = $settings_manager;
		$this->method_factory   = $method_factory;
		$this->path_resolver    = $path_resolver;
	}

	public function init_hooks(): void {
		add_filter( 'wp_generate_attachment_metadata', [ $this, 'convert_on_upload' ], 10, 2 );
		add_action( 'delete_attachment', [ $this, 'delete_on_attachment_remove' ] );
	}

	/**
	 * @param array<string, mixed> $metadata
	 *
	 * @return array<string, mixed>
	 */
	public function convert_on_upload( array $metadata, int $attachment_id ): array {
		$settings = $this->settings_manager->get_settings();
		if ( empty( $settings['enabled'] ) || empty( $settings['auto_conversion'] ) ) {
			return $metadata;
		}

		$this->convert_attachment( $attachment_id, false, $metadata );
		return $metadata;
	}

	/**
	 * Converts a single attachment (main file + all registered image sizes).
	 *
	 * @param array<string, mixed>|null $metadata
	 *
	 * @return array<string, mixed>
	 */
	public function convert_attachment( int $attachment_id, bool $force = false, ?array $metadata = null ): array {
		if ( $metadata === null ) {
			$raw      = wp_get_attachment_metadata( $attachment_id );
			$metadata = is_array( $raw ) ? $raw : [];
		}

		$paths = $this->collect_attachment_paths( $attachment_id, $metadata );
		if ( empty( $paths ) ) {
			return [ 'converted' => 0, 'skipped' => 0, 'errors' => [] ];
		}

		$settings = $this->settings_manager->get_settings();
		$method   = $this->method_factory->get_method( (string) $settings['conversion_method'] );
		if ( ! $method ) {
			return [ 'converted' => 0, 'skipped' => 0, 'errors' => [ 'Invalid conversion method.' ] ];
		}

		return $method->convert_paths( $paths, $settings, $force );
	}

	public function delete_on_attachment_remove( int $attachment_id ): void {
		$metadata = wp_get_attachment_metadata( $attachment_id );
		$paths    = $this->collect_attachment_paths( $attachment_id, is_array( $metadata ) ? $metadata : [] );

		foreach ( $paths as $path ) {
			$this->path_resolver->delete_converted_for_source( $path );
		}
	}

	/**
	 * @param array<string, mixed> $metadata
	 *
	 * @return string[]
	 */
	private function collect_attachment_paths( int $attachment_id, array $metadata ): array {
		$main_file = get_attached_file( $attachment_id );
		if ( ! $main_file ) {
			return [];
		}

		$paths    = [ wp_normalize_path( $main_file ) ];
		$base_dir = dirname( $main_file );

		if ( ! empty( $metadata['original_image'] ) && is_string( $metadata['original_image'] ) ) {
			$paths[] = wp_normalize_path( $base_dir . '/' . $metadata['original_image'] );
		}

		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_data ) {
				if ( ! empty( $size_data['file'] ) ) {
					$paths[] = wp_normalize_path( $base_dir . '/' . $size_data['file'] );
				}
			}
		}

		return array_values( array_unique( $paths ) );
	}
}
