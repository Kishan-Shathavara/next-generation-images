<?php
/**
 * Standalone verification suite for Next Generation Images.
 * Run with: php tests/run-tests.php
 */

declare(strict_types=1);

$tempRoot = sys_get_temp_dir() . '/ngi-suite-' . uniqid( '', true );
$uploads  = $tempRoot . '/wp-content/uploads';
mkdir( $uploads, 0777, true );

define( 'ABSPATH', $tempRoot . '/' );
define( 'WP_CONTENT_DIR', $tempRoot . '/wp-content' );
define( 'WP_PLUGIN_DIR', $tempRoot . '/wp-content/plugins' );

$GLOBALS['ngi_test_options'] = [];

function wp_normalize_path( string $path ): string {
	return str_replace( '\\', '/', $path );
}

function wp_mkdir_p( string $dir ): bool {
	return is_dir( $dir ) || mkdir( $dir, 0777, true );
}

function content_url(): string {
	return 'https://example.com/wp-content';
}

function wp_upload_dir(): array {
	return [
		'basedir' => WP_CONTENT_DIR . '/uploads',
		'baseurl' => 'https://example.com/wp-content/uploads',
	];
}

function get_theme_root(): string {
	return WP_CONTENT_DIR . '/themes';
}

function get_option( string $name, $default = false ) {
	return $GLOBALS['ngi_test_options'][ $name ] ?? $default;
}

function update_option( string $name, $value ): bool {
	$GLOBALS['ngi_test_options'][ $name ] = $value;
	return true;
}

function sanitize_textarea_field( string $str ): string {
	return trim( strip_tags( $str ) );
}

function esc_url( string $url ): string {
	return $url;
}

function esc_attr( string $attr ): string {
	return htmlspecialchars( $attr, ENT_QUOTES, 'UTF-8' );
}

function delete_option( string $name ): bool {
	unset( $GLOBALS['ngi_test_options'][ $name ] );
	return true;
}

$pluginDir = dirname( __DIR__ );
require $pluginDir . '/src/Conversion/Format/FormatInterface.php';
require $pluginDir . '/src/Conversion/Format/AvifFormat.php';
require $pluginDir . '/src/Conversion/Format/WebpFormat.php';
require $pluginDir . '/src/Conversion/Format/FormatFactory.php';
require $pluginDir . '/src/Conversion/PathResolver.php';
require $pluginDir . '/src/Conversion/Method/MethodInterface.php';
require $pluginDir . '/src/Conversion/Method/SkippedException.php';
require $pluginDir . '/src/Conversion/Method/AbstractMethod.php';
require $pluginDir . '/src/Conversion/Method/GdMethod.php';
require $pluginDir . '/src/Conversion/Method/ImagickMethod.php';
require $pluginDir . '/src/Settings/SettingsManager.php';
require $pluginDir . '/src/Loader/LoaderInterface.php';
require $pluginDir . '/src/Loader/HtaccessLoader.php';
require $pluginDir . '/src/Loader/PictureLoader.php';

function assert_true( bool $cond, string $label ): void {
	if ( ! $cond ) {
		fwrite( STDERR, "[FAIL] $label\n" );
		exit( 1 );
	}
	echo "[PASS] $label\n";
}

// 1. Test SettingsManager sanitization.
$settingsManager = new NextGenImages\Settings\SettingsManager();
$saved           = $settingsManager->save_settings(
	[
		'output_formats'    => [ 'webp', 'avif', 'invalid_fmt' ],
		'conversion_method' => 'invalid_engine',
		'quality'           => 999,
		'loader_type'       => 'bad_loader',
	]
);
assert_true( $saved['output_formats'] === [ 'webp', 'avif' ], 'SettingsManager filters invalid output formats' );
assert_true( $saved['quality'] === 100, 'SettingsManager clamps quality to 100' );
assert_true( in_array( $saved['conversion_method'], [ 'gd', 'imagick' ], true ), 'SettingsManager falls back on invalid engine' );

// 2. Test GD WebP + AVIF conversion and PathResolver containment.
$samplePng = $uploads . '/sample.png';
$im        = imagecreatetruecolor( 240, 240 );
$bg        = imagecolorallocate( $im, 99, 102, 241 );
imagefill( $im, 0, 0, $bg );
imagepng( $im, $samplePng );
imagedestroy( $im );

$resolver = new NextGenImages\Conversion\PathResolver();
assert_true( $resolver->is_allowed_source_path( $samplePng, $saved ), 'PathResolver accepts valid upload file' );
assert_true( ! $resolver->is_allowed_source_path( $tempRoot . '/../etc/passwd', $saved ), 'PathResolver blocks traversal path' );

$gd           = new NextGenImages\Conversion\Method\GdMethod( $resolver );
$hasAvif      = NextGenImages\Conversion\Method\GdMethod::supports_format( 'avif' );
$testFormats  = $hasAvif ? [ 'webp', 'avif' ] : [ 'webp' ];
$result       = $gd->convert_paths(
	[ $samplePng ],
	[
		'output_formats' => $testFormats,
		'quality'        => 80,
		'only_smaller'   => false,
	],
	true
);
assert_true( $result['converted'] === count( $testFormats ) && empty( $result['errors'] ), 'GdMethod converts sample.png to supported next-gen formats' );

$webpOut = $resolver->get_output_path( $samplePng, 'webp' );
assert_true( is_string( $webpOut ) && ! $resolver->is_allowed_source_path( $webpOut, $saved ), 'PathResolver rejects files inside uploads-ngi' );

// 3. Test HtaccessLoader AVIF-first ordering.
$htaccess = new class( $resolver, new NextGenImages\Conversion\Format\FormatFactory() ) extends NextGenImages\Loader\HtaccessLoader {
	public function rules( array $s ): string {
		return $this->build_rewrite_rules( $s );
	}
};
$rules   = $htaccess->rules( $saved );
$avifPos = strpos( $rules, 'image/avif' );
$webpPos = strpos( $rules, 'image/webp' );
assert_true( $avifPos !== false && $webpPos !== false && $avifPos < $webpPos, 'HtaccessLoader prioritizes AVIF before WebP' );
assert_true( strpos( $rules, $resolver->get_output_root_path() . '/$1.$2.avif' ) !== false, 'HtaccessLoader uses WP_CONTENT_DIR path' );
assert_true( strpos( $rules, 'Android' ) !== false && strpos( $rules, 'Safari' ) !== false, 'HtaccessLoader includes iOS/Safari/Android fallback conditions' );

// 4. Test PictureLoader <picture> rewriting (absolute, relative, srcset/sizes, script & existing picture skipping).
if ( ! $hasAvif ) {
	file_put_contents( (string) $resolver->get_output_path( $samplePng, 'avif' ), 'avif-stub' );
}
$pictureLoader = new NextGenImages\Loader\PictureLoader(
	$resolver,
	new NextGenImages\Conversion\Format\FormatFactory(),
	$settingsManager
);
$htmlIn  = '<p><img src="https://example.com/wp-content/uploads/sample.png" alt="test"></p>';
$htmlOut = $pictureLoader->rewrite_html( $htmlIn );
assert_true( strpos( $htmlOut, '<picture><source srcset="https://example.com/wp-content/uploads-ngi/uploads/sample.png.avif" type="image/avif"><source srcset="https://example.com/wp-content/uploads-ngi/uploads/sample.png.webp" type="image/webp">' ) !== false, 'PictureLoader wraps absolute img in <picture> with AVIF first and WebP fallback' );

$relIn  = '<img src="/wp-content/uploads/sample.png?ver=1" class="hero">';
$relOut = $pictureLoader->rewrite_html( $relIn );
assert_true( strpos( $relOut, '<picture><source srcset="https://example.com/wp-content/uploads-ngi/uploads/sample.png.avif" type="image/avif">' ) !== false, 'PictureLoader handles root-relative URLs with query strings' );

$srcsetIn  = '<img src="https://example.com/wp-content/uploads/sample.png" srcset="https://example.com/wp-content/uploads/sample.png 240w" sizes="(max-width: 240px) 100vw, 240px">';
$srcsetOut = $pictureLoader->rewrite_html( $srcsetIn );
assert_true( strpos( $srcsetOut, 'srcset="https://example.com/wp-content/uploads-ngi/uploads/sample.png.avif 240w" sizes="(max-width: 240px) 100vw, 240px" type="image/avif"' ) !== false, 'PictureLoader preserves responsive srcset descriptors and sizes' );

$scriptHtml = '<script>const tpl = "<img src=\"https://example.com/wp-content/uploads/sample.png\">";</script>';
assert_true( $pictureLoader->rewrite_html( $scriptHtml ) === $scriptHtml, 'PictureLoader ignores img tags inside <script> blocks' );

$externalHtml = '<img src="https://other-cdn.com/photo.jpg" alt="ext">';
assert_true( $pictureLoader->rewrite_html( $externalHtml ) === $externalHtml, 'PictureLoader leaves external img tags untouched' );

$alreadyWrapped = '<picture><img src="https://example.com/wp-content/uploads/sample.png"></picture>';
assert_true( $pictureLoader->rewrite_html( $alreadyWrapped ) === $alreadyWrapped, 'PictureLoader skips existing <picture> blocks' );

$lazyHtml = '<img data-src="https://example.com/wp-content/uploads/sample.png" data-srcset="https://example.com/wp-content/uploads/sample.png 240w" class="lazyload">';
$lazyOut  = $pictureLoader->rewrite_html( $lazyHtml );
assert_true( strpos( $lazyOut, '<source data-srcset="https://example.com/wp-content/uploads-ngi/uploads/sample.png.avif 240w" type="image/avif">' ) !== false, 'PictureLoader preserves data-srcset for lazy-loaded images' );

$bgHtml = '<div style="background-image: url(\'https://example.com/wp-content/uploads/sample.png\')"></div>';
$bgOut  = $pictureLoader->rewrite_html( $bgHtml );
assert_true( strpos( $bgOut, 'background-image: image-set(url("https://example.com/wp-content/uploads-ngi/uploads/sample.png.avif") type("image/avif")' ) !== false, 'PictureLoader rewrites inline background-image to image-set()' );

// 5. Test proportional max_width / max_height resize in GdMethod.
$resizedPng = $uploads . '/large.png';
$imLarge    = imagecreatetruecolor( 400, 200 );
imagepng( $imLarge, $resizedPng );
imagedestroy( $imLarge );

$resizeRes = $gd->convert_paths(
	[ $resizedPng ],
	[
		'output_formats' => [ 'webp' ],
		'quality_webp'   => 80,
		'max_width'      => 100,
		'max_height'     => 100,
		'only_smaller'   => false,
	],
	true
);
$resizedOut  = $resolver->get_output_path( $resizedPng, 'webp' );
$resizedInfo = is_string( $resizedOut ) && is_file( $resizedOut ) ? getimagesize( $resizedOut ) : false;
assert_true( $resizeRes['converted'] === 1 && is_array( $resizedInfo ) && $resizedInfo[0] === 100 && $resizedInfo[1] === 50, 'GdMethod resizes 400x200 proportionally to 100x50' );

// 5b. Test SettingsManager strips gif when conversion_method is gd.
$gdSettings = $settingsManager->save_settings(
	[
		'conversion_method'    => 'gd',
		'supported_extensions' => [ 'jpg', 'jpeg', 'png', 'gif' ],
	]
);
assert_true( ! in_array( 'gif', $gdSettings['supported_extensions'], true ), 'SettingsManager strips gif when conversion_method is gd' );

// 6. Test uninstall.php preserves ngi_settings when delete_on_uninstall is false, and removes when true.
define( 'WP_UNINSTALL_PLUGIN', true );
$GLOBALS['ngi_test_options']['ngi_settings']   = [ 'delete_on_uninstall' => false ];
$GLOBALS['ngi_test_options']['ngi_cron_state'] = [ 'active' => false ];
require $pluginDir . '/uninstall.php';
assert_true( isset( $GLOBALS['ngi_test_options']['ngi_settings'] ), 'uninstall.php preserves ngi_settings when delete_on_uninstall is false' );
assert_true( ! isset( $GLOBALS['ngi_test_options']['ngi_cron_state'] ), 'uninstall.php removes ngi_cron_state' );

$GLOBALS['ngi_test_options']['ngi_settings'] = [ 'delete_on_uninstall' => true ];
require $pluginDir . '/uninstall.php';
assert_true( ! isset( $GLOBALS['ngi_test_options']['ngi_settings'] ), 'uninstall.php removes ngi_settings when delete_on_uninstall is true' );
assert_true( ! is_dir( WP_CONTENT_DIR . '/uploads-ngi' ), 'uninstall.php removes uploads-ngi when delete_on_uninstall is true' );

echo "All tests passed.\n";
