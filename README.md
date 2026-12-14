# Next Generation Images

🌐 **Live Feature Showcase**: https://kishan-shathavara.github.io/next-generation-images/

**Next Generation Images** (`next-generation-images`) is a standalone, 100% local WordPress plugin that converts images to **AVIF** and **WebP** using PHP **GD** or **Imagick** and serves them automatically to supporting browsers — with zero external APIs, zero licensing, and zero upsells.


---

## Screenshots

### Plugin Settings & Bulk Optimization Dashboard
![Next Generation Images Settings Dashboard](docs/screenshots/settings-dashboard.png)

### Media Library Attachment Details (PNG — AVIF & WebP + Used In)
![Attachment Details PNG](docs/screenshots/attachment-png.png)

### Media Library Attachment Details (Animated GIF — WebP + Used In)
![Attachment Details GIF](docs/screenshots/attachment-gif.png)

---

## Features

### Image Conversion
- **Local AVIF & WebP Encoding**: Converts `.jpg`, `.jpeg`, `.png` (and `.gif` with **Imagick**) using PHP **GD** (`imagewebp`, `imageavif`) or **Imagick** (`WEBP`, `AVIF`).
- **Format-Specific Quality**: Independent quality sliders for **AVIF** (`65%` default) and **WebP** (`80%` default).
- **Proportional Max Resize**: Optional `max_width` / `max_height` caps during conversion.
- **Only Keep Smaller Files**: Automatically discards converted files larger than the original and writes a `.deleted` marker to avoid redundant reconversion.
- **EXIF Orientation & Metadata**: Normalizes EXIF orientation before encoding, preserves alpha transparency, and optionally strips non-ICC metadata (Imagick).
- **Animated GIF Support**: Converts animated GIFs to animated WebP when using **Imagick** (`.gif` is automatically hidden/disabled when **GD** is selected).
- **Auto-Convert & Cleanup**: Automatically converts new Media Library uploads (`wp_generate_attachment_metadata`, including `-scaled` originals and all thumbnail sizes) and deletes converted outputs when attachments are permanently deleted (`delete_attachment`).

### Browser Delivery Modes
- **AVIF-First, WebP-Fallback Negotiation**: Serves **AVIF** first when supported, falls back to **WebP**, and otherwise serves the original file.
- **Cross-Browser Support**: Combines `Accept` header checks (`image/avif`, `image/webp`) with iOS (14–15 WebP, 16+ AVIF), macOS Safari, and Android `User-Agent` fallbacks plus `Vary: Accept, User-Agent`.
- **4 Delivery Strategies**:
  1. **`.htaccess` Rewrite** (`htaccess`) — Fast Apache/LiteSpeed `mod_rewrite` rules using exact `WP_CONTENT_DIR` paths.
  2. **Bypassing Nginx / CDN** (`htaccess_bypassing`) — Appends `-optimized` suffix to HTML image URLs to bypass proxy/CDN cache collisions.
  3. **Pass-Thru PHP** (`passthru`) — Standalone `wp-content/ngi-passthru.php` loader that serves AVIF/WebP without bootstrapping WordPress core.
  4. **`<picture>` Tag Rewriter** (`picture` / `enable_picture` checkbox) — Wraps `<img>` tags in `<picture><source type="image/avif"><source type="image/webp"><img></picture>`, preserving `srcset`, `sizes`, lazy-load attributes (`data-src`, `data-srcset`, `data-lazy-src`), `alt`/`title`/`caption`, and rewriting inline CSS `background-image: url(...)` to `image-set(...)`.

### Admin Dashboard, Media Library & CLI
- **Top-Level Admin Menu**: Dedicated **Next-Gen Images** menu with a custom SVG icon (`assets/img/menu-icon.svg`).
- **React + Tailwind CSS v4 UI**: Scoped inside `#ngi-react-root` (`preflight: false`) with skeleton loading, master **Enabled / Disabled** switch toggle, **Global Media Savings Dashboard**, **Preview Quality & Savings**, **Unsaved changes** indicator, and **Test Delivery** self-test.
- **High-Volume Bulk Optimizer (5,000+ Images)**: 2× concurrent batch workers, 22s soft time-budget guards, automatic retry with backoff, **Pause / Resume / Stop**, live SVG progress ring, ETA, and activity log.
- **Unattended WP-Cron Queue**: Background batch processing via `ngi_cron_convert_batch`.
- **Media Library Integration**: **Next-Gen** status card in both List View and **Attachment Details** modal with per-format savings, one-click **Optimize Now / Reconvert**, and **Used In** detection (Posts, Pages, Featured Images, Gutenberg/Classic Content, WooCommerce Galleries, Elementor, **ACF** fields/galleries/options, Site Icon, and Site Logo).
- **Cache Purging**: Automatically purges WordPress object cache, WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, and SG Optimizer on settings save or cron completion.
- **WP-CLI**: `wp ngi calculate` and `wp ngi regenerate [--force]`.
- **Safe Uninstall**: Preserves `ngi_settings` and `uploads-ngi/` on plugin deletion unless **Remove `ngi_settings` and converted files (`uploads-ngi`) when plugin is deleted** is explicitly checked.

---

## Development & Packaging

```powershell
npm install
npm run build
```

Run the standalone UAT suite:

```powershell
php tests/run-tests.php
```

*(Note: `README.md`, `tests/`, `.planning/`, `assets/src/`, `package.json`, and `node_modules/` are excluded when packaging the production `.zip`.)*
