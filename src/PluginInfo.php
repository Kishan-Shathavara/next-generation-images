<?php

namespace NextGenImages;

/**
 * Holds immutable plugin metadata and filesystem/URL helpers.
 */
class PluginInfo {

	private string $plugin_file;
	private string $version;

	public function __construct( string $plugin_file, string $version ) {
		$this->plugin_file = $plugin_file;
		$this->version     = $version;
	}

	public function get_plugin_file(): string {
		return $this->plugin_file;
	}

	public function get_plugin_basename(): string {
		return plugin_basename( $this->plugin_file );
	}

	public function get_version(): string {
		return $this->version;
	}

	public function get_directory_path(): string {
		return rtrim( wp_normalize_path( plugin_dir_path( $this->plugin_file ) ), '/' ) . '/';
	}

	public function get_directory_url(): string {
		return rtrim( plugin_dir_url( $this->plugin_file ), '/' ) . '/';
	}
}
