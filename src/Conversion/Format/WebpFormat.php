<?php

namespace NextGenImages\Conversion\Format;

/**
 * WebP output format definition.
 */
class WebpFormat implements FormatInterface {

	public const EXTENSION = 'webp';
	public const MIME_TYPE = 'image/webp';

	public function get_extension(): string {
		return self::EXTENSION;
	}

	public function get_label(): string {
		return 'WebP';
	}

	public function get_mime_type(): string {
		return self::MIME_TYPE;
	}
}
