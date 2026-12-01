<?php

namespace NextGenImages\Conversion\Method;

use NextGenImages\Conversion\Format\AvifFormat;
use NextGenImages\Conversion\Format\WebpFormat;

/**
 * Local image converter using PHP Imagick (supports WebP and AVIF when libheif/libaom is linked).
 */
class ImagickMethod extends AbstractMethod {

	public const NAME = 'imagick';

	public function get_name(): string {
		return self::NAME;
	}

	public function get_label(): string {
		return 'Imagick';
	}

	public static function is_installed(): bool {
		return extension_loaded( 'imagick' ) && class_exists( '\Imagick' );
	}

	public static function supports_format( string $format ): bool {
		if ( ! self::is_installed() ) {
			return false;
		}

		$imagick_format = self::map_format( $format );
		if ( ! $imagick_format ) {
			return false;
		}

		$supported = \Imagick::queryFormats( $imagick_format );
		return is_array( $supported ) && in_array( $imagick_format, $supported, true );
	}

	protected function convert_single( string $source_path, string $output_path, string $format, array $settings ): void {
		$imagick_format = self::map_format( $format );
		if ( ! $imagick_format ) {
			throw new \RuntimeException( sprintf( 'Unsupported format: %s', $format ) );
		}

		$imagick = new \Imagick( $source_path );
		try {
			$extension   = strtolower( pathinfo( $source_path, PATHINFO_EXTENSION ) );
			$is_animated = ( $extension === 'gif' && $imagick->getNumberImages() > 1 );
			if ( $is_animated && $format !== WebpFormat::EXTENSION ) {
				throw new SkippedException( 'Animated GIFs are only supported for WebP.' );
			}

			if ( $is_animated ) {
				$coalesced = $imagick->coalesceImages();
				$imagick->clear();
				$imagick->destroy();
				$imagick = $coalesced;

				$quality = $this->get_quality_for_format( $format, $settings );
				foreach ( $imagick as $frame ) {
					$frame->setImageFormat( $imagick_format );
					$frame->setImageCompressionQuality( $quality );
				}
				if ( ! $imagick->writeImages( $output_path, true ) ) {
					throw new \RuntimeException( 'Imagick failed to write animated WebP.' );
				}
				return;
			}

			if ( method_exists( $imagick, 'autoOrient' ) ) {
				$imagick->autoOrient();
			}

			$target = $this->compute_resize_dimensions( $imagick->getImageWidth(), $imagick->getImageHeight(), $settings );
			if ( $target !== null ) {
				$imagick->resizeImage( $target[0], $target[1], \Imagick::FILTER_LANCZOS, 1 );
			}

			if ( empty( $settings['keep_metadata'] ) ) {
				$profiles = $imagick->getImageProfiles( '*', false );
				foreach ( $profiles as $profile ) {
					if ( ! in_array( strtolower( $profile ), [ 'icc', 'icm' ], true ) ) {
						$imagick->removeImageProfile( $profile );
					}
				}
			}

			$quality = $this->get_quality_for_format( $format, $settings );
			$imagick->setImageFormat( $imagick_format );
			$imagick->setImageCompressionQuality( $quality );

			if ( ! $imagick->writeImage( $output_path ) ) {
				throw new \RuntimeException( sprintf( 'Imagick failed to write %s.', $imagick_format ) );
			}
		} finally {
			$imagick->clear();
			$imagick->destroy();
		}
	}

	private static function map_format( string $format ): ?string {
		return match ( $format ) {
			WebpFormat::EXTENSION => 'WEBP',
			AvifFormat::EXTENSION => 'AVIF',
			default               => null,
		};
	}
}
