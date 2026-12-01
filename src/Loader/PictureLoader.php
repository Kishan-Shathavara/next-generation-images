<?php

namespace NextGenImages\Loader;

use NextGenImages\Conversion\Format\FormatFactory;
use NextGenImages\Conversion\PathResolver;
use NextGenImages\Settings\SettingsManager;

/**
 * Wraps eligible <img> tags in <picture> (supporting src, data-src, srcset, sizes) and rewrites inline background-image URLs.
 */
class PictureLoader implements LoaderInterface {

	public const TYPE = 'picture';

	private PathResolver $path_resolver;
	private FormatFactory $format_factory;
	private SettingsManager $settings_manager;

	public function __construct(
		PathResolver $path_resolver,
		FormatFactory $format_factory,
		SettingsManager $settings_manager
	) {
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
				return $this->rewrite_html( $buffer );
			}
		);
	}

	public function activate( array $settings ): void {
		$output_dir = $this->path_resolver->get_output_root_path();
		if ( ! is_dir( $output_dir ) ) {
			wp_mkdir_p( $output_dir );
		}
	}

	public function deactivate(): void {
	}

	public function rewrite_html( string $html ): string {
		if ( stripos( $html, '<img' ) === false && stripos( $html, 'background-image' ) === false ) {
			return $html;
		}

		$settings   = $this->settings_manager->get_settings();
		$mime_types = $this->format_factory->get_mime_types( (array) ( $settings['output_formats'] ?? [] ) );
		if ( empty( $mime_types ) ) {
			return $html;
		}

		$content_url      = rtrim( content_url(), '/' );
		$content_rel_path = '/' . trim( (string) ( parse_url( $content_url, PHP_URL_PATH ) ?: '/wp-content' ), '/' );
		$content_path     = rtrim( $this->path_resolver->get_wp_content_path(), '/' );
		$output_url       = rtrim( $this->path_resolver->get_output_root_url(), '/' );
		$output_path      = rtrim( $this->path_resolver->get_output_root_path(), '/' );

		$parts = preg_split(
			'/(<picture\b[^>]*>.*?<\/picture>|<script\b[^>]*>.*?<\/script>|<style\b[^>]*>.*?<\/style>)/is',
			$html,
			-1,
			PREG_SPLIT_DELIM_CAPTURE
		);
		if ( ! is_array( $parts ) ) {
			return $html;
		}

		foreach ( $parts as $idx => $part ) {
			if ( preg_match( '/^<(picture|script|style)\b/i', $part ) ) {
				continue;
			}

			$part = (string) preg_replace_callback(
				'/<img\b[^>]*>/i',
				function ( array $match ) use ( $mime_types, $content_url, $content_rel_path, $content_path, $output_url, $output_path ): string {
					return $this->rewrite_img_tag(
						$match[0],
						$mime_types,
						$content_url,
						$content_rel_path,
						$content_path,
						$output_url,
						$output_path
					);
				},
				$part
			);

			$part = (string) preg_replace_callback(
				'/background-image\s*:\s*url\(\s*(["\']?)([^)"\']+)\1\s*\)/i',
				function ( array $match ) use ( $mime_types, $content_url, $content_rel_path, $content_path, $output_url, $output_path ): string {
					$orig_url = $match[2];
					$relative = $this->extract_content_relative_path( $orig_url, $content_url, $content_rel_path );
					if ( $relative === null || ! is_file( $content_path . $relative ) ) {
						return $match[0];
					}

					$candidates = [];
					foreach ( $mime_types as $ext => $mime ) {
						if ( is_file( $output_path . $relative . '.' . $ext ) ) {
							$candidates[] = sprintf( 'url("%s") type("%s")', esc_url( $output_url . $relative . '.' . $ext ), esc_attr( $mime ) );
						}
					}
					if ( empty( $candidates ) ) {
						return $match[0];
					}

					$candidates[] = sprintf( 'url("%s")', esc_url( $orig_url ) );
					return 'background-image: image-set(' . implode( ', ', $candidates ) . ')';
				},
				$part
			);

			$parts[ $idx ] = $part;
		}

		return implode( '', $parts );
	}

	private function rewrite_img_tag(
		string $img_tag,
		array $mime_types,
		string $content_url,
		string $content_rel_path,
		string $content_path,
		string $output_url,
		string $output_path
	): string {
		$src_url = '';
		if ( preg_match( '/\bdata-(?:lazy-)?src=(["\'])([^"\']+)\1/i', $img_tag, $lazy_match ) ) {
			$src_url = $lazy_match[2];
		} elseif ( preg_match( '/\bsrc=(["\'])([^"\']+)\1/i', $img_tag, $src_match ) ) {
			$src_url = $src_match[2];
		}

		if ( $src_url === '' ) {
			return $img_tag;
		}

		$src_relative = $this->extract_content_relative_path( $src_url, $content_url, $content_rel_path );
		if ( $src_relative === null || ! is_file( $content_path . $src_relative ) ) {
			return $img_tag;
		}

		$srcset_raw  = '';
		$is_lazyload = false;
		if ( preg_match( '/\bdata-(?:lazy-)?srcset=(["\'])([^"\']+)\1/i', $img_tag, $lazy_srcset ) ) {
			$srcset_raw  = $lazy_srcset[2];
			$is_lazyload = true;
		} elseif ( preg_match( '/\bsrcset=(["\'])([^"\']+)\1/i', $img_tag, $srcset_match ) ) {
			$srcset_raw = $srcset_match[2];
		} elseif ( preg_match( '/\bdata-(?:lazy-)?src=/i', $img_tag ) ) {
			$is_lazyload = true;
		}

		$sizes_attr = '';
		if ( preg_match( '/\bsizes=(["\'])([^"\']+)\1/i', $img_tag, $sizes_match ) ) {
			$sizes_attr = sprintf( ' sizes="%s"', esc_attr( $sizes_match[2] ) );
		}

		$sources = [];
		foreach ( $mime_types as $ext => $mime ) {
			$source_srcset = $this->build_format_srcset(
				$src_relative,
				$srcset_raw,
				$ext,
				$content_url,
				$content_rel_path,
				$output_url,
				$output_path
			);
			if ( $source_srcset !== '' ) {
				$attr_name = $is_lazyload ? 'data-srcset' : 'srcset';
				$sources[] = sprintf(
					'<source %s="%s"%s type="%s">',
					$attr_name,
					esc_attr( $source_srcset ),
					$sizes_attr,
					esc_attr( $mime )
				);
			}
		}

		if ( empty( $sources ) ) {
			return $img_tag;
		}

		return '<picture>' . implode( '', $sources ) . $img_tag . '</picture>';
	}

	private function extract_content_relative_path( string $url, string $content_url, string $content_rel_path ): ?string {
		$clean = strtok( trim( $url ), '?' ) ?: trim( $url );
		if ( strpos( $clean, $content_url . '/' ) === 0 ) {
			return substr( $clean, strlen( $content_url ) );
		}
		if ( strpos( $clean, $content_rel_path . '/' ) === 0 ) {
			return substr( $clean, strlen( $content_rel_path ) );
		}
		return null;
	}

	private function build_format_srcset(
		string $src_relative,
		string $srcset_raw,
		string $ext,
		string $content_url,
		string $content_rel_path,
		string $output_url,
		string $output_path
	): string {
		if ( $srcset_raw !== '' ) {
			$candidates = array_filter( array_map( 'trim', explode( ',', $srcset_raw ) ) );
			$converted  = [];
			foreach ( $candidates as $candidate ) {
				$tokens   = preg_split( '/\s+/', $candidate, 2 );
				$url      = $tokens[0] ?? '';
				$desc     = isset( $tokens[1] ) ? ' ' . $tokens[1] : '';
				$relative = $this->extract_content_relative_path( $url, $content_url, $content_rel_path );
				if ( $relative !== null && is_file( $output_path . $relative . '.' . $ext ) ) {
					$converted[] = esc_url( $output_url . $relative . '.' . $ext ) . $desc;
				}
			}
			if ( ! empty( $converted ) ) {
				return implode( ', ', $converted );
			}
		}

		if ( is_file( $output_path . $src_relative . '.' . $ext ) ) {
			return esc_url( $output_url . $src_relative . '.' . $ext );
		}

		return '';
	}
}
