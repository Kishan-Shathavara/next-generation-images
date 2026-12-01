<?php

namespace NextGenImages\Conversion\Method;

use NextGenImages\Conversion\PathResolver;

/**
 * Factory for local image conversion engines.
 */
class MethodFactory {

	private PathResolver $path_resolver;

	public function __construct( PathResolver $path_resolver ) {
		$this->path_resolver = $path_resolver;
	}

	/**
	 * @return array<string, MethodInterface>
	 */
	public function get_methods(): array {
		return [
			GdMethod::NAME      => new GdMethod( $this->path_resolver ),
			ImagickMethod::NAME => new ImagickMethod( $this->path_resolver ),
		];
	}

	public function get_method( string $name ): ?MethodInterface {
		$methods = $this->get_methods();
		return $methods[ $name ] ?? null;
	}
}
