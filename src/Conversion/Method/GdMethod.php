<?php

namespace NextGenImages\Conversion\Method;

use NextGenImages\Conversion\Format\AvifFormat;
use NextGenImages\Conversion\Format\WebpFormat;

/**
 * Local image converter using PHP GD (supports both WebP and AVIF when compiled into GD).
 */
class GdMethod extends AbstractMethod {

	public const NAME = 'gd';

	public function get_name(): string {
		return self::NAME;
	}

	public function get_label(): string {
		return 'GD';
	}

	public static function is_installed(): bool {
		return extension_loaded( 'gd' );
	}

	public static function supports_format( string $format ): bool {
		if ( ! self::is_installed() ) {
			return false;
		}

		return match ( $format ) {
			WebpFormat::EXTENSION => function_exists( 'imagewebp' ),
			AvifFormat::EXTENSION => function_exists( 'imageavif' ),
			default               => false,
		};
	}

	protected function convert_single( string $source_path, string $output_path, string $format, array $settings ): void {
		$extension = strtolower( pathinfo( $source_path, PATHINFO_EXTENSION ) );

		$image = match ( $extension ) {
			'jpg', 'jpeg' => function_exists( 'imagecreatefromjpeg' ) ? @imagecreatefromjpeg( $source_path ) : false,
			'png'         => function_exists( 'imagecreatefrompng' ) ? @imagecreatefrompng( $source_path ) : false,
			default       => false,
		};

		if ( ! $image ) {
			throw new \RuntimeException( 'Unable to decode source image with GD.' );
		}

		try {
			$image   = $this->normalize_orientation( $image, $source_path );
			$image   = $this->prepare_alpha( $image );
			$image   = $this->maybe_resize( $image, $settings );
			$quality = $this->get_quality_for_format( $format, $settings );

			$success = match ( $format ) {
				WebpFormat::EXTENSION => @imagewebp( $image, $output_path, $quality ),
				AvifFormat::EXTENSION => @imageavif( $image, $output_path, $quality ),
				default               => false,
			};

			if ( ! $success ) {
				throw new \RuntimeException( sprintf( 'GD failed to encode %s.', strtoupper( $format ) ) );
			}
		} finally {
			imagedestroy( $image );
		}
	}

	/**
	 * @param \GdImage $image
	 *
	 * @return \GdImage
	 */
	private function maybe_resize( $image, array $settings ) {
		$target = $this->compute_resize_dimensions( imagesx( $image ), imagesy( $image ), $settings );
		if ( $target === null ) {
			return $image;
		}

		$resized = imagecreatetruecolor( $target[0], $target[1] );
		if ( ! $resized ) {
			return $image;
		}

		imagealphablending( $resized, false );
		imagesavealpha( $resized, true );
		$transparent = imagecolorallocatealpha( $resized, 0, 0, 0, 127 );
		imagefilledrectangle( $resized, 0, 0, $target[0], $target[1], $transparent );
		imagecopyresampled( $resized, $image, 0, 0, 0, 0, $target[0], $target[1], imagesx( $image ), imagesy( $image ) );
		imagedestroy( $image );

		return $resized;
	}

	/**
	 * @param \GdImage $image
	 *
	 * @return \GdImage
	 */
	private function normalize_orientation( $image, string $source_path ) {
		if ( ! function_exists( 'exif_read_data' ) ) {
			return $image;
		}

		$exif = @exif_read_data( $source_path ) ?: [];
		switch ( $exif['Orientation'] ?? 0 ) {
			case 2:
				imageflip( $image, IMG_FLIP_HORIZONTAL );
				break;
			case 3:
				$image = imagerotate( $image, 180, 0 ) ?: $image;
				break;
			case 4:
				imageflip( $image, IMG_FLIP_VERTICAL );
				break;
			case 5:
				imageflip( $image, IMG_FLIP_VERTICAL );
				$image = imagerotate( $image, -90, 0 ) ?: $image;
				break;
			case 6:
				$image = imagerotate( $image, -90, 0 ) ?: $image;
				break;
			case 7:
				imageflip( $image, IMG_FLIP_HORIZONTAL );
				$image = imagerotate( $image, -90, 0 ) ?: $image;
				break;
			case 8:
				$image = imagerotate( $image, 90, 0 ) ?: $image;
				break;
		}

		return $image;
	}

	/**
	 * Ensures palette images are converted to truecolor with alpha transparency preserved.
	 *
	 * @param \GdImage $image
	 *
	 * @return \GdImage
	 */
	private function prepare_alpha( $image ) {
		if ( ! imageistruecolor( $image ) ) {
			if ( function_exists( 'imagepalettetotruecolor' ) ) {
				imagepalettetotruecolor( $image );
			} else {
				$w    = imagesx( $image );
				$h    = imagesy( $image );
				$true = imagecreatetruecolor( $w, $h );
				if ( $true ) {
					imagealphablending( $true, false );
					imagesavealpha( $true, true );
					imagecopy( $true, $image, 0, 0, 0, 0, $w, $h );
					imagedestroy( $image );
					$image = $true;
				}
			}
		}
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		return $image;
	}
}
