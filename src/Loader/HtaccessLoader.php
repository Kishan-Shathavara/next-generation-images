<?php

namespace NextGenImages\Loader;

use NextGenImages\Conversion\Format\FormatFactory;
use NextGenImages\Conversion\PathResolver;

/**
 * Serves AVIF/WebP images via Apache/LiteSpeed .htaccess mod_rewrite rules.
 */
class HtaccessLoader implements LoaderInterface {

	public const TYPE         = 'htaccess';
	public const MARKER_START = '# BEGIN Next Generation Images';
	public const MARKER_END   = '# END Next Generation Images';

	protected PathResolver $path_resolver;
	protected FormatFactory $format_factory;

	public function __construct( PathResolver $path_resolver, FormatFactory $format_factory ) {
		$this->path_resolver  = $path_resolver;
		$this->format_factory = $format_factory;
	}

	public function get_type(): string {
		return self::TYPE;
	}

	public function init_front_end_hooks(): void {
	}

	public function activate( array $settings ): void {
		$this->deactivate();

		$wp_content = $this->path_resolver->get_wp_content_path();
		$output_dir = $this->path_resolver->get_output_root_path();

		if ( ! is_dir( $output_dir ) ) {
			wp_mkdir_p( $output_dir );
		}

		$this->write_htaccess_block( $wp_content . '/.htaccess', $this->build_rewrite_rules( $settings ) );
		$this->write_htaccess_block( $output_dir . '/.htaccess', $this->build_output_headers_rules( $settings ) );
	}

	public function deactivate(): void {
		$wp_content = $this->path_resolver->get_wp_content_path();
		$output_dir = $this->path_resolver->get_output_root_path();

		$this->write_htaccess_block( $wp_content . '/.htaccess', '' );
		$this->write_htaccess_block( $output_dir . '/.htaccess', '' );
	}

	protected function build_rewrite_rules( array $settings, string $filename_suffix = '' ): string {
		$extensions = implode( '|', array_map( 'preg_quote', (array) ( $settings['supported_extensions'] ?? [] ) ) );
		$mime_types = $this->format_factory->get_mime_types( (array) ( $settings['output_formats'] ?? [] ) );
		if ( ! $extensions || ! $mime_types ) {
			return '';
		}

		$output_dir_name = PathResolver::OUTPUT_DIR_NAME;
		$output_root     = $this->path_resolver->get_output_root_path();
		$lines           = [ '<IfModule mod_rewrite.c>', '  RewriteEngine On' ];

		foreach ( $mime_types as $ext => $mime ) {
			$lines[] = sprintf( '  RewriteCond %%{HTTP_ACCEPT} %s [OR]', $mime );
			if ( $ext === 'avif' ) {
				$lines[] = '  RewriteCond %{HTTP_USER_AGENT} (iPhone|iPad|iPod).*OS\ (1[6-9]|2[0-9])_ [OR]';
				$lines[] = '  RewriteCond %{HTTP_USER_AGENT} Version/(1[6-9]|2[0-9])\..*Safari/';
			} else {
				$lines[] = '  RewriteCond %{HTTP_USER_AGENT} (iPhone|iPad|iPod).*OS\ (1[4-9]|2[0-9])_ [OR]';
				$lines[] = '  RewriteCond %{HTTP_USER_AGENT} Version/(1[4-9]|2[0-9])\..*Safari/ [OR]';
				$lines[] = '  RewriteCond %{HTTP_USER_AGENT} Android';
			}

			if ( $filename_suffix !== '' ) {
				$lines[] = sprintf(
					'  RewriteCond "%s/$1.$2.%s" -f',
					$output_root,
					$ext
				);
				$lines[] = sprintf(
					'  RewriteRule ^(.+)%s\.(%s)$ %s/$1.$2.%s [NC,T=%s,L]',
					preg_quote( $filename_suffix, '/' ),
					$extensions,
					$output_dir_name,
					$ext,
					$mime
				);
			} else {
				$lines[] = '  RewriteCond %{REQUEST_FILENAME} -f';
				$lines[] = sprintf(
					'  RewriteCond "%s/$1.$2.%s" -f',
					$output_root,
					$ext
				);
				$lines[] = sprintf(
					'  RewriteRule ^(.+)\.(%s)$ %s/$1.$2.%s [NC,T=%s,L]',
					$extensions,
					$output_dir_name,
					$ext,
					$mime
				);
			}
		}

		$lines[] = '</IfModule>';
		return implode( "\n", $lines );
	}

	protected function build_output_headers_rules( array $settings ): string {
		$mime_types = $this->format_factory->get_mime_types( (array) ( $settings['output_formats'] ?? [] ) );
		if ( ! $mime_types ) {
			return '';
		}

		$lines = [ '<IfModule mod_mime.c>' ];
		foreach ( $mime_types as $ext => $mime ) {
			$lines[] = sprintf( '  AddType %s .%s', $mime, $ext );
		}
		$lines[] = '</IfModule>';
		$lines[] = '<IfModule mod_headers.c>';
		$lines[] = '  Header append Vary Accept';
		$lines[] = '  Header append Vary User-Agent';
		$lines[] = '</IfModule>';

		return implode( "\n", $lines );
	}

	protected function write_htaccess_block( string $file_path, string $content ): void {
		$existing = is_file( $file_path ) ? (string) file_get_contents( $file_path ) : '';
		$pattern  = '/' . preg_quote( self::MARKER_START, '/' ) . '.*?' . preg_quote( self::MARKER_END, '/' ) . '\s*/s';
		$cleaned  = trim( (string) preg_replace( $pattern, '', $existing ) );

		if ( $content === '' ) {
			if ( is_file( $file_path ) ) {
				@file_put_contents( $file_path, $cleaned === '' ? '' : $cleaned . "\n" );
			}
			return;
		}

		$block = self::MARKER_START . "\n" . $content . "\n" . self::MARKER_END . "\n";
		$final = $block . ( $cleaned !== '' ? "\n" . $cleaned . "\n" : '' );
		@file_put_contents( $file_path, $final );
	}
}
