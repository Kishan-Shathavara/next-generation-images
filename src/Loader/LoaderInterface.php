<?php

namespace NextGenImages\Loader;

/**
 * Contract for next-generation image delivery strategies.
 */
interface LoaderInterface {

	public function get_type(): string;

	public function init_front_end_hooks(): void;

	public function activate( array $settings ): void;

	public function deactivate(): void;
}
