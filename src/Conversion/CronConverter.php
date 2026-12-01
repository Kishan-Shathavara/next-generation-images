<?php

namespace NextGenImages\Conversion;

use NextGenImages\Conversion\Method\MethodFactory;
use NextGenImages\Service\CachePurger;
use NextGenImages\Settings\SettingsManager;

/**
 * Processes bulk image conversion unattended via WP-Cron batches.
 */
class CronConverter {

	public const HOOK_NAME     = 'ngi_cron_convert_batch';
	public const SCHEDULE_NAME = 'ngi_every_minute';
	public const STATE_OPTION  = 'ngi_cron_state';

	private SettingsManager $settings_manager;
	private PathResolver $path_resolver;
	private MethodFactory $method_factory;
	private CachePurger $cache_purger;

	public function __construct(
		SettingsManager $settings_manager,
		PathResolver $path_resolver,
		MethodFactory $method_factory,
		CachePurger $cache_purger
	) {
		$this->settings_manager = $settings_manager;
		$this->path_resolver    = $path_resolver;
		$this->method_factory   = $method_factory;
		$this->cache_purger     = $cache_purger;
	}

	public function init_hooks(): void {
		add_filter( 'cron_schedules', [ $this, 'register_schedule' ] );
		add_action( self::HOOK_NAME, [ $this, 'process_batch' ] );
	}

	/**
	 * @param array<string, array<string, mixed>> $schedules
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function register_schedule( array $schedules ): array {
		$schedules[ self::SCHEDULE_NAME ] = [
			'interval' => 60,
			'display'  => __( 'Every Minute (Next Generation Images)', 'next-generation-images' ),
		];
		return $schedules;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_state(): array {
		$state = get_option( self::STATE_OPTION, [] );
		return array_merge(
			[
				'active'    => false,
				'total'     => 0,
				'processed' => 0,
				'converted' => 0,
				'force'     => false,
			],
			is_array( $state ) ? $state : []
		);
	}

	public function start( bool $force = false ): array {
		$settings = $this->settings_manager->get_settings();
		$paths    = $this->path_resolver->find_source_paths( $settings, ! $force );

		$state = [
			'active'    => ! empty( $paths ),
			'total'     => count( $paths ),
			'processed' => 0,
			'converted' => 0,
			'force'     => $force,
			'queue'     => $paths,
		];
		update_option( self::STATE_OPTION, $state, false );

		wp_clear_scheduled_hook( self::HOOK_NAME );
		if ( ! empty( $paths ) ) {
			wp_schedule_event( time(), self::SCHEDULE_NAME, self::HOOK_NAME );
		}

		return $this->public_state( $state );
	}

	public function stop(): array {
		wp_clear_scheduled_hook( self::HOOK_NAME );
		$state           = $this->get_state();
		$state['active'] = false;
		$state['queue']  = [];
		update_option( self::STATE_OPTION, $state, false );

		return $this->public_state( $state );
	}

	public function process_batch(): void {
		$state = get_option( self::STATE_OPTION, [] );
		if ( empty( $state['active'] ) || empty( $state['queue'] ) || ! is_array( $state['queue'] ) ) {
			$this->stop();
			return;
		}

		$settings = $this->settings_manager->get_settings();
		if ( empty( $settings['enabled'] ) ) {
			$this->stop();
			return;
		}
		$has_avif   = in_array( 'avif', (array) ( $settings['output_formats'] ?? [] ), true );
		$batch_size = $has_avif ? 5 : 10;
		$batch      = array_splice( $state['queue'], 0, $batch_size );

		$method = $this->method_factory->get_method( (string) $settings['conversion_method'] );
		if ( $method && ! empty( $batch ) ) {
			$res       = $method->convert_paths( $batch, $settings, ! empty( $state['force'] ) );
			$remaining = (array) ( $res['remaining_paths'] ?? [] );
			if ( ! empty( $remaining ) ) {
				array_splice( $state['queue'], 0, 0, $remaining );
			}
			$done_count         = count( $batch ) - count( $remaining );
			$state['processed'] = (int) ( $state['processed'] ?? 0 ) + $done_count;
			$state['converted'] = (int) ( $state['converted'] ?? 0 ) + (int) ( $res['converted'] ?? 0 );
		}

		if ( empty( $state['queue'] ) ) {
			$state['active'] = false;
			wp_clear_scheduled_hook( self::HOOK_NAME );
			$this->cache_purger->purge_all();
		}

		update_option( self::STATE_OPTION, $state, false );
	}

	private function public_state( array $state ): array {
		unset( $state['queue'] );
		return $state;
	}
}
