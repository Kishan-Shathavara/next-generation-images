<?php

namespace NextGenImages\Conversion\Method;

/**
 * Thrown when an image is intentionally skipped (e.g. animated GIF on GD) rather than failing.
 */
class SkippedException extends \RuntimeException {
}
