<?php

namespace NextGenImages\Conversion\Format;

/**
 * Contract for supported output image formats.
 */
interface FormatInterface {

	public function get_extension(): string;

	public function get_label(): string;

	public function get_mime_type(): string;
}
