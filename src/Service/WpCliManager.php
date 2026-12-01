<?php

namespace NextGenImages\Service;

use NextGenImages\Conversion\Method\MethodFactory;
use NextGenImages\Conversion\PathResolver;
use NextGenImages\Settings\SettingsManager;

/**
 * Registers WP-CLI commands: `wp ngi calculate` and `wp ngi regenerate`.
 */
class WpCliManager {

	private SettingsManager $settings_manager;
	private PathResolver $path_resolver;
	private MethodFactory $method_factory;

	public function __construct(
		SettingsManager $settings_manager,
		PathResolver $path_resolver,
		MethodFactory $method_factory
	) {
		$this->settings_manager = $settings_manager;
		$this->path_resolver    = $path_resolver;
		$this->method_factory   = $method_factory;
	}

	public function init_hooks(): void {
		add_action( 'cli_init', [ $this, 'register_commands' ] );
	}

	public function register_commands(): void {
		if ( ! class_exists( '\WP_CLI' ) ) {
			return;
		}

		\WP_CLI::add_command( 'ngi calculate', [ $this, 'calculate' ] );
		\WP_CLI::add_command(
			'ngi regenerate',
			[ $this, 'regenerate' ],
			[
				'synopsis' => [
					[
						'type'        => 'flag',
						'name'        => 'force',
						'description' => 'Force reconversion of all images.',
						'optional'    => true,
					],
				],
			]
		);
	}

	public function calculate(): void {
		$stats = $this->path_resolver->get_stats( $this->settings_manager->get_settings() );
		\WP_CLI::success(
			sprintf(
				'Total: %d | Remaining: %d | WebP: %d | AVIF: %d',
				$stats['total'],
				$stats['remaining'],
				$stats['converted']['webp'],
				$stats['converted']['avif']
			)
		);
	}

	/**
	 * @param string[]             $args
	 * @param array<string, mixed> $assoc_args
	 */
	public function regenerate( array $args, array $assoc_args ): void {
		$force    = ! empty( $assoc_args['force'] );
		$settings = $this->settings_manager->get_settings();
		$paths    = $this->path_resolver->find_source_paths( $settings, ! $force );
		$method   = $this->method_factory->get_method( (string) $settings['conversion_method'] );

		if ( ! $method ) {
			\WP_CLI::error( 'Configured conversion method is not available.' );
		}

		$result = $method->convert_paths( $paths, $settings, $force );
		\WP_CLI::success(
			sprintf(
				'Converted: %d | Skipped: %d | Errors: %d',
				$result['converted'],
				$result['skipped'],
				count( $result['errors'] )
			)
		);
	}
}
