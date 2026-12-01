<?php

namespace NextGenImages\Endpoint;

use NextGenImages\Action\AttachmentHooks;
use NextGenImages\Admin\MediaLibraryHooks;
use NextGenImages\Conversion\CronConverter;
use NextGenImages\Conversion\Method\GdMethod;
use NextGenImages\Conversion\Method\ImagickMethod;
use NextGenImages\Conversion\Method\MethodFactory;
use NextGenImages\Conversion\PathResolver;
use NextGenImages\Loader\LoaderManager;
use NextGenImages\Service\CachePurger;
use NextGenImages\Settings\SettingsManager;

/**
 * Registers REST API endpoints under next-gen-images/v1.
 */
class RestController {

	public const NAMESPACE = 'next-gen-images/v1';

	private SettingsManager $settings_manager;
	private PathResolver $path_resolver;
	private MethodFactory $method_factory;
	private LoaderManager $loader_manager;
	private AttachmentHooks $attachment_hooks;
	private CronConverter $cron_converter;
	private CachePurger $cache_purger;

	public function __construct(
		SettingsManager $settings_manager,
		PathResolver $path_resolver,
		MethodFactory $method_factory,
		LoaderManager $loader_manager,
		AttachmentHooks $attachment_hooks,
		CronConverter $cron_converter,
		CachePurger $cache_purger
	) {
		$this->settings_manager = $settings_manager;
		$this->path_resolver    = $path_resolver;
		$this->method_factory   = $method_factory;
		$this->loader_manager   = $loader_manager;
		$this->attachment_hooks = $attachment_hooks;
		$this->cron_converter   = $cron_converter;
		$this->cache_purger     = $cache_purger;
	}

	public function init_hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		$permission = static function (): bool {
			return current_user_can( 'manage_options' );
		};

		register_rest_route(
			self::NAMESPACE,
			'/settings',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'permission_callback' => $permission,
					'callback'            => [ $this, 'handle_get_settings' ],
				],
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'permission_callback' => $permission,
					'callback'            => [ $this, 'handle_save_settings' ],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/stats',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => $permission,
				'callback'            => [ $this, 'handle_stats' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/paths',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => $permission,
				'callback'            => [ $this, 'handle_paths' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/regenerate',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => $permission,
				'callback'            => [ $this, 'handle_regenerate' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/regenerate-attachment',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => $permission,
				'callback'            => [ $this, 'handle_regenerate_attachment' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/cron/start',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => $permission,
				'callback'            => [ $this, 'handle_cron_start' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/cron/stop',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => $permission,
				'callback'            => [ $this, 'handle_cron_stop' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/test-delivery',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => $permission,
				'callback'            => [ $this, 'handle_test_delivery' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/preview',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => $permission,
				'callback'            => [ $this, 'handle_preview' ],
			]
		);
	}

	public function handle_get_settings(): \WP_REST_Response {
		$settings        = $this->settings_manager->get_settings();
		$server_software = (string) ( $_SERVER['SERVER_SOFTWARE'] ?? '' );
		$htaccess_path   = $this->path_resolver->get_wp_content_path() . '/.htaccess';
		$can_write_ht    = is_file( $htaccess_path ) ? is_writable( $htaccess_path ) : is_writable( $this->path_resolver->get_wp_content_path() );
		$cron_state      = $this->cron_converter->get_state();
		unset( $cron_state['queue'] );

		return new \WP_REST_Response(
			[
				'settings'     => $settings,
				'stats'        => $this->path_resolver->get_stats( $settings ),
				'cron'         => $cron_state,
				'capabilities' => [
					'gd_webp'      => GdMethod::supports_format( 'webp' ),
					'gd_avif'      => GdMethod::supports_format( 'avif' ),
					'imagick_webp' => ImagickMethod::supports_format( 'webp' ),
					'imagick_avif' => ImagickMethod::supports_format( 'avif' ),
				],
				'environment'  => [
					'is_nginx'          => stripos( $server_software, 'nginx' ) !== false,
					'htaccess_writable' => $can_write_ht,
					'server_software'   => $server_software,
					'nginx_snippet'     => $this->build_nginx_snippet(),
				],
			],
			200
		);
	}

	public function handle_save_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$payload = $request->get_json_params();
		$saved   = $this->settings_manager->save_settings( is_array( $payload ) ? $payload : [] );
		$this->loader_manager->apply_settings( $saved );
		$this->cache_purger->purge_all();

		return new \WP_REST_Response(
			[
				'settings' => $saved,
				'stats'    => $this->path_resolver->get_stats( $saved ),
				'message'  => __( 'Settings saved, delivery rules updated, and caches purged.', 'next-generation-images' ),
			],
			200
		);
	}

	public function handle_stats(): \WP_REST_Response {
		$settings   = $this->settings_manager->get_settings();
		$cron_state = $this->cron_converter->get_state();
		unset( $cron_state['queue'] );

		return new \WP_REST_Response(
			array_merge(
				$this->path_resolver->get_stats( $settings ),
				[ 'cron' => $cron_state ]
			),
			200
		);
	}

	public function handle_paths( \WP_REST_Request $request ): \WP_REST_Response {
		$force      = (string) $request->get_param( 'force' ) === '1';
		$settings   = $this->settings_manager->get_settings();
		$paths      = $this->path_resolver->find_source_paths( $settings, ! $force );
		$has_avif   = in_array( 'avif', (array) ( $settings['output_formats'] ?? [] ), true );
		$chunk_size = $has_avif ? 2 : PathResolver::CHUNK_SIZE;

		return new \WP_REST_Response(
			[
				'total_paths' => count( $paths ),
				'chunks'      => array_chunk( $paths, $chunk_size ),
			],
			200
		);
	}

	public function handle_regenerate( \WP_REST_Request $request ): \WP_REST_Response {
		$raw_paths = array_map( 'strval', (array) $request->get_param( 'paths' ) );
		$force     = (bool) $request->get_param( 'force' );
		$settings  = $this->settings_manager->get_settings();

		$paths = array_values(
			array_filter(
				$raw_paths,
				fn( string $path ): bool => $this->path_resolver->is_allowed_source_path( $path, $settings )
			)
		);

		if ( empty( $paths ) ) {
			return new \WP_REST_Response( [ 'error' => 'No valid source image paths provided.' ], 400 );
		}

		$method = $this->method_factory->get_method( (string) $settings['conversion_method'] );
		if ( ! $method ) {
			return new \WP_REST_Response( [ 'error' => 'Invalid conversion method.' ], 400 );
		}

		$result          = $method->convert_paths( $paths, $settings, $force );
		$result['files'] = array_map( 'basename', $paths );

		return new \WP_REST_Response( $result, 200 );
	}

	public function handle_regenerate_attachment( \WP_REST_Request $request ): \WP_REST_Response {
		$attachment_id = (int) $request->get_param( 'attachment_id' );
		if ( $attachment_id <= 0 ) {
			return new \WP_REST_Response( [ 'error' => 'Invalid attachment_id.' ], 400 );
		}

		$show_usage            = (bool) $request->get_param( 'show_usage' );
		$result                = $this->attachment_hooks->convert_attachment( $attachment_id, true );
		$result['status_html'] = MediaLibraryHooks::build_status_html( $this->path_resolver, $attachment_id, $show_usage );

		return new \WP_REST_Response( $result, 200 );
	}

	public function handle_cron_start( \WP_REST_Request $request ): \WP_REST_Response {
		$force = (bool) $request->get_param( 'force' );
		return new \WP_REST_Response( $this->cron_converter->start( $force ), 200 );
	}

	public function handle_cron_stop(): \WP_REST_Response {
		return new \WP_REST_Response( $this->cron_converter->stop(), 200 );
	}

	public function handle_test_delivery(): \WP_REST_Response {
		$upload_dir = wp_upload_dir();
		$src_path   = wp_normalize_path( rtrim( $upload_dir['basedir'], '/' ) . '/ngi-selftest.png' );
		$src_url    = rtrim( $upload_dir['baseurl'], '/' ) . '/ngi-selftest.png';
		$settings   = $this->settings_manager->get_settings();

		if ( function_exists( 'imagecreatetruecolor' ) ) {
			$im = imagecreatetruecolor( 16, 16 );
			imagepng( $im, $src_path );
			imagedestroy( $im );
		} else {
			return new \WP_REST_Response( [ 'error' => 'GD is required to generate test image.' ], 500 );
		}

		$method = $this->method_factory->get_method( (string) $settings['conversion_method'] );
		if ( $method ) {
			$method->convert_paths(
				[ $src_path ],
				array_merge( $settings, [ 'only_smaller' => false ] ),
				true
			);
		}

		$probe = static function ( string $url, string $accept ): array {
			$res = wp_remote_get(
				$url,
				[
					'timeout'   => 10,
					'sslverify' => false,
					'headers'   => [ 'Accept' => $accept ],
				]
			);
			if ( is_wp_error( $res ) ) {
				return [ 'ok' => false, 'content_type' => $res->get_error_message() ];
			}
			$ct = (string) wp_remote_retrieve_header( $res, 'content-type' );
			return [
				'ok'           => stripos( $ct, $accept ) !== false,
				'content_type' => $ct ?: 'unknown',
			];
		};

		$avif_result = $probe( $src_url, 'image/avif' );
		$webp_result = $probe( $src_url, 'image/webp' );

		$this->path_resolver->delete_converted_for_source( $src_path );
		@unlink( $src_path );

		return new \WP_REST_Response(
			[
				'loader_type' => $settings['loader_type'],
				'avif'        => $avif_result,
				'webp'        => $webp_result,
			],
			200
		);
	}

	public function handle_preview( \WP_REST_Request $request ): \WP_REST_Response {
		$payload  = $request->get_json_params();
		$settings = array_merge(
			$this->settings_manager->get_settings(),
			is_array( $payload ) ? $payload : []
		);

		$temp_dir = sys_get_temp_dir() . '/ngi-preview-' . uniqid( '', true );
		wp_mkdir_p( $temp_dir );
		$src_path = $temp_dir . '/sample.png';

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			return new \WP_REST_Response( [ 'error' => 'GD is required to render preview.' ], 500 );
		}

		// Generate a rich gradient + geometric sample image for visual quality comparison.
		$im = imagecreatetruecolor( 320, 180 );
		for ( $y = 0; $y < 180; $y++ ) {
			$color = imagecolorallocate( $im, (int) ( 30 + $y ), (int) ( 80 + $y * 0.6 ), 220 );
			imageline( $im, 0, $y, 319, $y, $color );
		}
		$accent = imagecolorallocate( $im, 16, 185, 129 );
		imagefilledellipse( $im, 160, 90, 96, 96, $accent );
		imagepng( $im, $src_path );
		imagedestroy( $im );

		$orig_bytes = (int) filesize( $src_path );
		$orig_data  = 'data:image/png;base64,' . base64_encode( (string) file_get_contents( $src_path ) );

		$encode = static function ( string $src, string $dest, string $fmt, int $q ): ?array {
			$img = @imagecreatefrompng( $src );
			if ( ! $img ) {
				return null;
			}
			$ok = false;
			if ( $fmt === 'avif' && function_exists( 'imageavif' ) ) {
				$ok = @imageavif( $img, $dest, max( 1, min( 99, $q ) ) );
			} elseif ( $fmt === 'webp' && function_exists( 'imagewebp' ) ) {
				$ok = @imagewebp( $img, $dest, max( 1, min( 99, $q ) ) );
			}
			imagedestroy( $img );
			if ( ! $ok || ! is_file( $dest ) ) {
				return null;
			}
			$bytes = (int) filesize( $dest );
			return [
				'bytes' => $bytes,
				'data'  => 'data:image/' . $fmt . ';base64,' . base64_encode( (string) file_get_contents( $dest ) ),
			];
		};

		$avif = $encode( $src_path, $temp_dir . '/sample.avif', 'avif', (int) ( $settings['quality_avif'] ?? 65 ) );
		$webp = $encode( $src_path, $temp_dir . '/sample.webp', 'webp', (int) ( $settings['quality_webp'] ?? 80 ) );

		@unlink( $src_path );
		@unlink( $temp_dir . '/sample.avif' );
		@unlink( $temp_dir . '/sample.webp' );
		@rmdir( $temp_dir );

		return new \WP_REST_Response(
			[
				'original' => [ 'bytes' => $orig_bytes, 'data' => $orig_data ],
				'avif'     => $avif,
				'webp'     => $webp,
			],
			200
		);
	}

	private function build_nginx_snippet(): string {
		$content_rel = '/' . trim( (string) ( parse_url( content_url(), PHP_URL_PATH ) ?: '/wp-content' ), '/' );
		return implode(
			"\n",
			[
				'# Add inside http { ... }:',
				'map $http_accept $ngi_ext {',
				'    default "";',
				'    "~*image/avif" ".avif";',
				'    "~*image/webp" ".webp";',
				'}',
				'',
				'# Add inside server { ... }:',
				sprintf( 'location ~* ^(%s/.+\.(?:jpg|jpeg|png|gif))$ {', $content_rel ),
				'    add_header Vary Accept;',
				'    try_files $1$ngi_ext $uri =404;',
				'}',
			]
		);
	}
}
