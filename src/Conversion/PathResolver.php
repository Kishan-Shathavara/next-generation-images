<?php

namespace NextGenImages\Conversion;

/**
 * Resolves source directories, output paths under uploads-ngi, and conversion statistics.
 */
class PathResolver {

	public const OUTPUT_DIR_NAME     = 'uploads-ngi';
	public const DELETED_SUFFIX      = '.deleted';
	public const CHUNK_SIZE          = 10;

	public function get_wp_content_path(): string {
		return rtrim( wp_normalize_path( WP_CONTENT_DIR ), '/' );
	}

	public function get_output_root_path(): string {
		return $this->get_wp_content_path() . '/' . self::OUTPUT_DIR_NAME;
	}

	public function get_output_root_url(): string {
		return rtrim( content_url(), '/' ) . '/' . self::OUTPUT_DIR_NAME;
	}

	/**
	 * @param string[] $supported_directories
	 *
	 * @return array<string, string> Map of directory key => absolute filesystem path.
	 */
	public function get_source_directories( array $supported_directories ): array {
		$upload_dir = wp_upload_dir();
		$map        = [
			'uploads' => rtrim( wp_normalize_path( $upload_dir['basedir'] ), '/' ),
			'themes'  => rtrim( wp_normalize_path( get_theme_root() ), '/' ),
			'plugins' => rtrim( wp_normalize_path( WP_PLUGIN_DIR ), '/' ),
		];

		$result = [];
		foreach ( $supported_directories as $key ) {
			if ( isset( $map[ $key ] ) && is_dir( $map[ $key ] ) ) {
				$result[ $key ] = $map[ $key ];
			}
		}
		return $result;
	}

	/**
	 * Verifies that a user-supplied path resolves inside an allowed source directory.
	 */
	public function is_allowed_source_path( string $path, array $settings ): bool {
		$real = realpath( $path );
		if ( $real === false || ! is_file( $real ) ) {
			return false;
		}

		$normalized = wp_normalize_path( $real );
		if ( strpos( $normalized, '/' . self::OUTPUT_DIR_NAME . '/' ) !== false ) {
			return false;
		}

		$allowed_dirs = $this->get_source_directories( (array) ( $settings['supported_directories'] ?? [] ) );
		foreach ( $allowed_dirs as $dir ) {
			$real_dir = realpath( $dir );
			if ( $real_dir === false ) {
				continue;
			}
			$dir_prefix = rtrim( wp_normalize_path( $real_dir ), '/' ) . '/';
			if ( strpos( $normalized, $dir_prefix ) === 0 ) {
				return true;
			}
		}

		return false;
	}

	public static function is_animated_gif( string $path ): bool {
		$fh = @fopen( $path, 'rb' );
		if ( ! $fh ) {
			return false;
		}
		$count = 0;
		$tail  = '';
		while ( ! feof( $fh ) && $count < 2 ) {
			$chunk  = $tail . (string) fread( $fh, 1024 * 100 );
			$count += preg_match_all( '#\x00\x21\xF9\x04.{4}\x00(\x2C|\x21)#s', $chunk );
			$tail   = strlen( $chunk ) > 16 ? substr( $chunk, -16 ) : '';
		}
		fclose( $fh );
		return $count > 1;
	}

	/**
	 * Maps a source image path to its converted output path for a given format.
	 */
	public function get_output_path( string $source_path, string $format ): ?string {
		$source_path = wp_normalize_path( $source_path );
		$wp_content  = $this->get_wp_content_path() . '/';

		if ( strpos( $source_path, $wp_content ) === 0 ) {
			$relative = substr( $source_path, strlen( $wp_content ) );
			return $this->get_output_root_path() . '/' . $relative . '.' . $format;
		}

		$abspath = rtrim( wp_normalize_path( ABSPATH ), '/' ) . '/';
		if ( strpos( $source_path, $abspath ) === 0 ) {
			$relative = substr( $source_path, strlen( $abspath ) );
			return $this->get_output_root_path() . '/' . $relative . '.' . $format;
		}

		return null;
	}

	/**
	 * Scans configured directories for source image paths.
	 *
	 * @param array<string, mixed> $settings
	 * @param bool                 $only_unconverted
	 *
	 * @return string[]
	 */
	public function find_source_paths( array $settings, bool $only_unconverted = false ): array {
		$extensions = array_map( 'strtolower', (array) ( $settings['supported_extensions'] ?? [] ) );
		$formats    = (array) ( $settings['output_formats'] ?? [] );
		$dirs       = $this->get_source_directories( (array) ( $settings['supported_directories'] ?? [] ) );
		$excluded   = $this->parse_excluded_directories( (string) ( $settings['excluded_directories'] ?? '' ) );

		$paths = [];
		foreach ( $dirs as $dir_path ) {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $dir_path, \FilesystemIterator::SKIP_DOTS )
			);

			foreach ( $iterator as $file ) {
				if ( ! $file->isFile() ) {
					continue;
				}

				$full_path = wp_normalize_path( $file->getPathname() );
				if ( strpos( $full_path, '/' . self::OUTPUT_DIR_NAME . '/' ) !== false ) {
					continue;
				}

				if ( $this->is_excluded( $full_path, $excluded ) ) {
					continue;
				}

				$ext = strtolower( pathinfo( $full_path, PATHINFO_EXTENSION ) );
				if ( ! in_array( $ext, $extensions, true ) ) {
					continue;
				}

				if ( $only_unconverted && $this->is_fully_converted( $full_path, $formats, ! empty( $settings['only_smaller'] ) ) ) {
					continue;
				}

				$paths[] = $full_path;
			}
		}

		sort( $paths );
		return $paths;
	}

	/**
	 * Returns counts of total and converted images per format.
	 *
	 * @param array<string, mixed> $settings
	 *
	 * @return array<string, mixed>
	 */
	public function get_stats( array $settings ): array {
		$all_paths       = $this->find_source_paths( $settings, false );
		$only_smaller    = ! empty( $settings['only_smaller'] );
		$formats         = (array) ( $settings['output_formats'] ?? [] );
		$total           = count( $all_paths );
		$converted       = [
			'webp' => 0,
			'avif' => 0,
		];
		$remaining       = 0;
		$original_bytes  = 0;
		$optimized_bytes = 0;

		foreach ( $all_paths as $path ) {
			$all_done     = true;
			$smallest_out = null;

			foreach ( [ 'webp', 'avif' ] as $fmt ) {
				$out = $this->get_output_path( $path, $fmt );
				if ( $out && is_file( $out ) ) {
					$converted[ $fmt ]++;
					$out_size     = (int) filesize( $out );
					$smallest_out = ( $smallest_out === null ) ? $out_size : min( $smallest_out, $out_size );
				} elseif ( $out && $only_smaller && is_file( $out . self::DELETED_SUFFIX ) ) {
					$converted[ $fmt ]++;
				} elseif ( in_array( $fmt, $formats, true ) ) {
					$all_done = false;
				}
			}

			if ( $smallest_out !== null && is_file( $path ) ) {
				$original_bytes  += (int) filesize( $path );
				$optimized_bytes += $smallest_out;
			}

			if ( ! $all_done ) {
				$remaining++;
			}
		}

		$saved_bytes   = max( 0, $original_bytes - $optimized_bytes );
		$saved_percent = $original_bytes > 0 ? (int) round( ( $saved_bytes / $original_bytes ) * 100 ) : 0;

		return [
			'total'     => $total,
			'remaining' => $remaining,
			'converted' => $converted,
			'savings'   => [
				'original_bytes'  => $original_bytes,
				'optimized_bytes' => $optimized_bytes,
				'saved_bytes'     => $saved_bytes,
				'saved_percent'   => $saved_percent,
			],
		];
	}

	/**
	 * Deletes all generated WebP/AVIF and .deleted marker files for a source image.
	 */
	public function delete_converted_for_source( string $source_path ): void {
		foreach ( [ 'webp', 'avif' ] as $fmt ) {
			$out = $this->get_output_path( $source_path, $fmt );
			if ( ! $out ) {
				continue;
			}
			if ( is_file( $out ) ) {
				@unlink( $out );
			}
			if ( is_file( $out . self::DELETED_SUFFIX ) ) {
				@unlink( $out . self::DELETED_SUFFIX );
			}
		}
	}

	private function is_fully_converted( string $source_path, array $formats, bool $only_smaller ): bool {
		if ( empty( $formats ) ) {
			return true;
		}

		foreach ( $formats as $fmt ) {
			$out = $this->get_output_path( $source_path, $fmt );
			if ( ! $out ) {
				continue;
			}
			$exists = is_file( $out ) || ( $only_smaller && is_file( $out . self::DELETED_SUFFIX ) );
			if ( ! $exists ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @return string[]
	 */
	private function parse_excluded_directories( string $raw ): array {
		$lines = preg_split( '/[\r\n,]+/', $raw ) ?: [];
		return array_values( array_filter( array_map( 'trim', $lines ) ) );
	}

	/**
	 * @param string[] $excluded
	 */
	private function is_excluded( string $path, array $excluded ): bool {
		foreach ( $excluded as $fragment ) {
			if ( $fragment !== '' && strpos( $path, $fragment ) !== false ) {
				return true;
			}
		}
		return false;
	}
}
