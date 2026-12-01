<?php

namespace NextGenImages\Conversion\Method;

use NextGenImages\Conversion\PathResolver;

/**
 * Shared conversion orchestration: directory creation, size comparison, and stats aggregation.
 */
abstract class AbstractMethod implements MethodInterface {

	protected PathResolver $path_resolver;

	public function __construct( PathResolver $path_resolver ) {
		$this->path_resolver = $path_resolver;
	}

	/**
	 * Converts a single source file into a single target format at $output_path.
	 *
	 * @throws \RuntimeException When conversion fails or the source image is unsupported.
	 */
	abstract protected function convert_single( string $source_path, string $output_path, string $format, array $settings ): void;

	public function convert_paths( array $paths, array $settings, bool $force = false ): array {
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 );
		}

		$formats      = (array) ( $settings['output_formats'] ?? [] );
		$only_smaller = ! empty( $settings['only_smaller'] );

		$stats = [
			'converted'       => 0,
			'skipped'         => 0,
			'errors'          => [],
			'bytes_before'    => 0,
			'bytes_after'     => 0,
			'remaining_paths' => [],
		];

		$deadline = microtime( true ) + 22.0;

		foreach ( $paths as $index => $source_path ) {
			if ( $index > 0 && microtime( true ) >= $deadline ) {
				$stats['remaining_paths'] = array_slice( $paths, $index );
				break;
			}
			if ( ! is_readable( $source_path ) || ! is_file( $source_path ) ) {
				$stats['errors'][] = sprintf( 'Unreadable source file: %s', $source_path );
				continue;
			}

			$source_size = (int) filesize( $source_path );

			foreach ( $formats as $format ) {
				if ( ! static::supports_format( $format ) ) {
					$stats['errors'][] = sprintf( '%s does not support %s format on this server.', $this->get_label(), strtoupper( $format ) );
					continue;
				}

				$output_path = $this->path_resolver->get_output_path( $source_path, $format );
				if ( ! $output_path ) {
					$stats['errors'][] = sprintf( 'Cannot resolve output path for: %s', $source_path );
					continue;
				}

				$deleted_marker = $output_path . PathResolver::DELETED_SUFFIX;
				if ( ! $force && ( is_file( $output_path ) || ( $only_smaller && is_file( $deleted_marker ) ) ) ) {
					$stats['skipped']++;
					continue;
				}

				$output_dir = dirname( $output_path );
				if ( ! is_dir( $output_dir ) && ! wp_mkdir_p( $output_dir ) ) {
					$stats['errors'][] = sprintf( 'Unable to create output directory: %s', $output_dir );
					continue;
				}

				try {
					$this->convert_single( $source_path, $output_path, $format, $settings );

					if ( ! is_file( $output_path ) ) {
						throw new \RuntimeException( 'Output file was not created.' );
					}

					$output_size = (int) filesize( $output_path );
					if ( $only_smaller && $output_size >= $source_size ) {
						@unlink( $output_path );
						@file_put_contents( $deleted_marker, '' );
						$stats['skipped']++;
						continue;
					}

					if ( is_file( $deleted_marker ) ) {
						@unlink( $deleted_marker );
					}

					$stats['converted']++;
					$stats['bytes_before'] += $source_size;
					$stats['bytes_after']  += $output_size;
				} catch ( SkippedException $e ) {
					if ( is_file( $output_path ) ) {
						@unlink( $output_path );
					}
					$stats['skipped']++;
				} catch ( \Throwable $e ) {
					if ( is_file( $output_path ) ) {
						@unlink( $output_path );
					}
					$stats['errors'][] = sprintf( '%s (%s): %s', basename( $source_path ), strtoupper( $format ), $e->getMessage() );
				}
			}
		}

		return $stats;
	}

	protected function get_quality_for_format( string $format, array $settings ): int {
		$key = 'quality_' . $format;
		$raw = $settings[ $key ] ?? $settings['quality'] ?? 80;
		return max( 1, min( 99, (int) $raw ) );
	}

	/**
	 * Computes proportional target dimensions when max_width or max_height is exceeded.
	 *
	 * @return array{0: int, 1: int}|null Null if no resize is needed.
	 */
	protected function compute_resize_dimensions( int $width, int $height, array $settings ): ?array {
		$max_w = max( 0, (int) ( $settings['max_width'] ?? 0 ) );
		$max_h = max( 0, (int) ( $settings['max_height'] ?? 0 ) );

		if ( $width <= 0 || $height <= 0 || ( $max_w === 0 && $max_h === 0 ) ) {
			return null;
		}

		$ratio = 1.0;
		if ( $max_w > 0 && $width > $max_w ) {
			$ratio = min( $ratio, $max_w / $width );
		}
		if ( $max_h > 0 && $height > $max_h ) {
			$ratio = min( $ratio, $max_h / $height );
		}

		if ( $ratio >= 1.0 ) {
			return null;
		}

		return [
			max( 1, (int) round( $width * $ratio ) ),
			max( 1, (int) round( $height * $ratio ) ),
		];
	}

	protected function is_animated_gif( string $path ): bool {
		return PathResolver::is_animated_gif( $path );
	}
}
