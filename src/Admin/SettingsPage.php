<?php

namespace NextGenImages\Admin;

use NextGenImages\Conversion\PathResolver;
use NextGenImages\Endpoint\RestController;
use NextGenImages\Loader\LoaderManager;
use NextGenImages\PluginInfo;
use NextGenImages\Settings\SettingsManager;

/**
 * Registers the Settings -> Next Generation Images admin page and mounts the React UI.
 */
class SettingsPage {

	public const PAGE_SLUG = 'next-generation-images';

	private PluginInfo $plugin_info;

	public function __construct(
		PluginInfo $plugin_info,
		SettingsManager $settings_manager,
		LoaderManager $loader_manager,
		PathResolver $path_resolver
	) {
		$this->plugin_info = $plugin_info;
	}

	public function init_hooks(): void {
		add_action( 'admin_menu', [ $this, 'register_menu' ] );
		if ( is_multisite() ) {
			add_action( 'network_admin_menu', [ $this, 'register_menu' ] );
		}
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	public function register_menu(): void {
		$icon_url = $this->plugin_info->get_directory_url() . 'assets/img/menu-icon.svg';

		add_menu_page(
			__( 'Next Generation Images', 'next-generation-images' ),
			__( 'Next-Gen Images', 'next-generation-images' ),
			'manage_options',
			self::PAGE_SLUG,
			[ $this, 'render_page' ],
			$icon_url,
			11
		);
	}

	public function enqueue_assets( string $hook_suffix ): void {
		if ( $hook_suffix !== 'toplevel_page_' . self::PAGE_SLUG ) {
			return;
		}

		wp_enqueue_style(
			'ngi-admin',
			$this->plugin_info->get_directory_url() . 'assets/build/admin.css',
			[],
			$this->plugin_info->get_version()
		);

		wp_enqueue_script(
			'ngi-admin',
			$this->plugin_info->get_directory_url() . 'assets/build/admin.js',
			[ 'wp-element' ],
			$this->plugin_info->get_version(),
			true
		);

		wp_localize_script(
			'ngi-admin',
			'ngiAdmin',
			[
				'restUrl' => esc_url_raw( rest_url( RestController::NAMESPACE ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'iconUrl' => esc_url_raw( $this->plugin_info->get_directory_url() . 'assets/img/menu-icon.svg' ),
			]
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<div id="ngi-react-root"></div>
		</div>
		<?php
	}
}
