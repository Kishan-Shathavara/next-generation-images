<?php

namespace NextGenImages\Conversion\Method;

/**
 * Contract for local image conversion engines (GD, Imagick).
 */
interface MethodInterface {

	public function get_name(): string;

	public function get_label(): string;

	public static function is_installed(): bool;

	public static function supports_format( string $format ): bool;

	/**
	 * Converts a list of source file paths into all enabled output formats.
	 *
	 * @param string[]             $paths
	 * @param array<string, mixed> $settings
	 * @param bool                 $force
	 *
	 * @return array{converted: int, skipped: int, errors: string[], bytes_before: int, bytes_after: int}
	 */
	public function convert_paths( array $paths, array $settings, bool $force = false ): array;
}
