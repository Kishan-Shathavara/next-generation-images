<?php

namespace NextGenImages\Conversion\Format;

/**
 * Registry of supported next-generation output formats (ordered by preference: AVIF first, then WebP).
 */
class FormatFactory {

	/**
	 * @return array<string, FormatInterface>
	 */
	public function get_formats(): array {
		return [
			AvifFormat::EXTENSION => new AvifFormat(),
			WebpFormat::EXTENSION => new WebpFormat(),
		];
	}

	/**
	 * @param string[] $selected_formats
	 *
	 * @return array<string, string> Map of extension => MIME type.
	 */
	public function get_mime_types( array $selected_formats ): array {
		$result = [];
		foreach ( $this->get_formats() as $ext => $format ) {
			if ( in_array( $ext, $selected_formats, true ) ) {
				$result[ $ext ] = $format->get_mime_type();
			}
		}
		return $result;
	}
}
