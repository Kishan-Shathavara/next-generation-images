<?php

namespace NextGenImages\Loader;

use NextGenImages\Conversion\Format\FormatFactory;
use NextGenImages\Conversion\PathResolver;
use NextGenImages\PluginInfo;
use NextGenImages\Settings\SettingsManager;

/**
 * Coordinates activation, deactivation, and frontend hooks for the selected delivery loader.
 */
class LoaderManager {

	/** @var array<string, LoaderInterface> */
	private array $loaders = [];
	private SettingsManager $settings_manager;

	public function __construct(
		PluginInfo $plugin_info,
		PathResolver $path_resolver,
		FormatFactory $format_factory,
		SettingsManager $settings_manager
	) {
		$this->settings_manager = $settings_manager;

		$htaccess  = new HtaccessLoader( $path_resolver, $format_factory );
		$bypassing = new HtaccessBypassingLoader( $path_resolver, $format_factory );
		$bypassing->set_settings_manager( $settings_manager );
		$passthru  = new PassthruLoader( $plugin_info, $path_resolver, $format_factory, $settings_manager );
		$picture   = new PictureLoader( $path_resolver, $format_factory, $settings_manager );

		$this->loaders = [
			$htaccess->get_type()  => $htaccess,
			$bypassing->get_type() => $bypassing,
			$passthru->get_type()  => $passthru,
			$picture->get_type()   => $picture,
		];
	}

	public function init_hooks(): void {
		$settings = $this->settings_manager->get_settings();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}
		if ( ! empty( $settings['enable_picture'] ) || ( $settings['loader_type'] ?? '' ) === PictureLoader::TYPE ) {
			$this->loaders[ PictureLoader::TYPE ]->init_front_end_hooks();
			return;
		}

		$active = $this->loaders[ $settings['loader_type'] ?? '' ] ?? null;
		if ( $active ) {
			$active->init_front_end_hooks();
		}
	}

	public function apply_settings( array $settings ): void {
		foreach ( $this->loaders as $loader ) {
			$loader->deactivate();
		}

		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$active = $this->loaders[ $settings['loader_type'] ?? '' ] ?? null;
		if ( $active ) {
			$active->activate( $settings );
		}
		if ( ! empty( $settings['enable_picture'] ) ) {
			$this->loaders[ PictureLoader::TYPE ]->activate( $settings );
		}
	}

	public function deactivate_all(): void {
		foreach ( $this->loaders as $loader ) {
			$loader->deactivate();
		}
	}
}
