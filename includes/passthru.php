<?php
/**
 * Standalone Pass-Thru image loader for Next Generation Images.
 * Serves AVIF or WebP files without bootstrapping WordPress core.
 */

class NgiPassthruLoader {

	public const ALLOWED_URL_PREFIXES = '';
	public const MIME_TYPES           = '';

	public function __construct() {
		if ( self::ALLOWED_URL_PREFIXES === '' || self::MIME_TYPES === '' ) {
			http_response_code( 404 );
			exit;
		}

		$image_url = filter_input( INPUT_GET, 'src', FILTER_SANITIZE_URL );
		if ( is_string( $image_url ) && $image_url !== '' ) {
			$this->serve_image( stripslashes( $image_url ) );
		}
	}

	private function serve_image( string $image_url ): void {
		if ( strpos( $image_url, '..' ) !== false || strpos( $image_url, '\\' ) !== false ) {
			return;
		}

		$url_path  = (string) ( parse_url( $image_url, PHP_URL_PATH ) ?: '' );
		$extension = strtolower( pathinfo( $url_path, PATHINFO_EXTENSION ) );
		if ( ! in_array( $extension, [ 'jpg', 'jpeg', 'png', 'gif' ], true ) ) {
			return;
		}

		$allowed_bases = json_decode( base64_decode( self::ALLOWED_URL_PREFIXES ) ?: '', true ) ?: [];
		foreach ( $allowed_bases as $base_url => $server_path ) {
			if ( strpos( $image_url, $base_url ) === 0 ) {
				$this->stream_converted( str_replace( $base_url, $server_path, $image_url ) );
				header( 'Location: ' . $image_url );
				exit;
			}
		}
	}

	private function stream_converted( string $base_output_path ): void {
		$mime_types    = json_decode( base64_decode( self::MIME_TYPES ) ?: '', true ) ?: [];
		$headers       = array_change_key_case(
			array_merge( function_exists( 'getallheaders' ) ? ( getallheaders() ?: [] ) : [], $_SERVER ),
			CASE_UPPER
		);
		$accept_header = $headers['ACCEPT'] ?? ( $headers['HTTP_ACCEPT'] ?? '' );
		$user_agent    = $headers['USER-AGENT'] ?? ( $headers['HTTP_USER_AGENT'] ?? '' );

		foreach ( $mime_types as $ext => $mime_type ) {
			if ( ! $this->browser_supports_format( $ext, $mime_type, $accept_header, $user_agent ) ) {
				continue;
			}
			$candidate = str_replace( '\\', '/', $base_output_path . '.' . $ext );
			$real      = str_replace( '\\', '/', realpath( $candidate ) ?: '' );
			if ( is_readable( $candidate ) && $candidate === $real ) {
				header( 'X-Content-Type-Options: nosniff' );
				header( 'Vary: Accept, User-Agent' );
				header( 'Content-Type: ' . $mime_type );
				header( 'Content-Length: ' . filesize( $candidate ) );
				readfile( $candidate );
				exit;
			}
		}
	}

	private function browser_supports_format( string $ext, string $mime_type, string $accept, string $ua ): bool {
		if ( stripos( $accept, $mime_type ) !== false ) {
			return true;
		}

		if ( $ext === 'avif' ) {
			return (bool) preg_match( '/(iPhone|iPad|iPod).*OS (1[6-9]|2\d)_|Version\/(1[6-9]|2\d)\..*Safari\//i', $ua );
		}

		if ( $ext === 'webp' ) {
			return (bool) preg_match( '/(iPhone|iPad|iPod).*OS (1[4-9]|2\d)_|Version\/(1[4-9]|2\d)\..*Safari\/|Android/i', $ua );
		}

		return false;
	}
}

new NgiPassthruLoader();
