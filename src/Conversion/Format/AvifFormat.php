<?php

namespace NextGenImages\Conversion\Format;

/**
 * AVIF output format definition.
 */
class AvifFormat implements FormatInterface {

	public const EXTENSION = 'avif';
	public const MIME_TYPE = 'image/avif';

	public function get_extension(): string {
		return self::EXTENSION;
	}

	public function get_label(): string {
		return 'AVIF';
	}

	public function get_mime_type(): string {
		return self::MIME_TYPE;
	}
}
