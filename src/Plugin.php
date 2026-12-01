<?php

namespace NextGenImages;

use NextGenImages\Action\AttachmentHooks;
use NextGenImages\Admin\MediaLibraryHooks;
use NextGenImages\Admin\SettingsPage;
use NextGenImages\Conversion\CronConverter;
use NextGenImages\Conversion\Format\FormatFactory;
use NextGenImages\Conversion\Method\MethodFactory;
use NextGenImages\Conversion\PathResolver;
use NextGenImages\Endpoint\RestController;
use NextGenImages\Loader\LoaderManager;
use NextGenImages\Service\CachePurger;
use NextGenImages\Service\WpCliManager;
use NextGenImages\Settings\SettingsManager;

/**
 * Main plugin composition root.
 */
class Plugin {

	private SettingsManager $settings_manager;
	private LoaderManager $loader_manager;
	private CronConverter $cron_converter;

	public function __construct( PluginInfo $plugin_info ) {
		$this->settings_manager = new SettingsManager();
		$path_resolver          = new PathResolver();
		$format_factory         = new FormatFactory();
		$method_factory         = new MethodFactory( $path_resolver );
		$cache_purger           = new CachePurger();
		$this->loader_manager   = new LoaderManager( $plugin_info, $path_resolver, $format_factory, $this->settings_manager );
		$attachment_hooks       = new AttachmentHooks( $this->settings_manager, $method_factory, $path_resolver );
		$this->cron_converter   = new CronConverter( $this->settings_manager, $path_resolver, $method_factory, $cache_purger );

		$attachment_hooks->init_hooks();
		$this->cron_converter->init_hooks();
		( new MediaLibraryHooks( $path_resolver ) )->init_hooks();
		( new RestController(
			$this->settings_manager,
			$path_resolver,
			$method_factory,
			$this->loader_manager,
			$attachment_hooks,
			$this->cron_converter,
			$cache_purger
		) )->init_hooks();
		( new SettingsPage( $plugin_info, $this->settings_manager, $this->loader_manager, $path_resolver ) )->init_hooks();
		( new WpCliManager( $this->settings_manager, $path_resolver, $method_factory ) )->init_hooks();
		$this->loader_manager->init_hooks();

		register_activation_hook( $plugin_info->get_plugin_file(), [ $this, 'on_activate' ] );
		register_deactivation_hook( $plugin_info->get_plugin_file(), [ $this, 'on_deactivate' ] );
		add_filter( 'plugin_action_links_' . $plugin_info->get_plugin_basename(), [ $this, 'add_settings_link' ] );
	}

	public function on_activate(): void {
		$settings = $this->settings_manager->get_settings();
		if ( get_option( SettingsManager::OPTION_NAME ) === false ) {
			update_option( SettingsManager::OPTION_NAME, $settings );
		}
		$this->loader_manager->apply_settings( $settings );
	}

	public function on_deactivate(): void {
		$this->cron_converter->stop();
		$this->loader_manager->deactivate_all();
	}

	/**
	 * @param string[] $links
	 *
	 * @return string[]
	 */
	public function add_settings_link( array $links ): array {
		$url = admin_url( 'admin.php?page=' . SettingsPage::PAGE_SLUG );
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Settings', 'next-generation-images' ) )
		);
		return $links;
	}
}
