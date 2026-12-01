<?php

namespace NextGenImages\Admin;

use NextGenImages\Conversion\PathResolver;
use NextGenImages\Endpoint\RestController;
use NextGenImages\Service\AttachmentUsageFinder;

/**
 * Adds a modern Next-Gen conversion card and Optimize/Reconvert action to Media Library List View and Attachment Details modal.
 */
class MediaLibraryHooks {

	private PathResolver $path_resolver;

	public function __construct( PathResolver $path_resolver ) {
		$this->path_resolver = $path_resolver;
	}

	public function init_hooks(): void {
		add_filter( 'manage_media_columns', [ $this, 'add_column' ] );
		add_action( 'manage_media_custom_column', [ $this, 'render_column' ], 10, 2 );
		add_filter( 'attachment_fields_to_edit', [ $this, 'add_attachment_details_field' ], 10, 2 );
		add_action( 'admin_head', [ $this, 'render_inline_styles' ] );
		add_action( 'admin_footer', [ $this, 'render_inline_script' ] );
	}

	/**
	 * @param array<string, string> $columns
	 *
	 * @return array<string, string>
	 */
	public function add_column( array $columns ): array {
		$columns['ngi_status'] = __( 'Next-Gen', 'next-generation-images' );
		return $columns;
	}

	public function render_column( string $column_name, int $attachment_id ): void {
		if ( $column_name !== 'ngi_status' ) {
			return;
		}

		if ( ! self::is_eligible_attachment( $attachment_id ) ) {
			echo '<span style="color:#64748b;">—</span>';
			return;
		}

		echo self::build_status_html( $this->path_resolver, $attachment_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Adds Next-Gen status & Optimize button inside the Media Library Attachment Details modal and Edit Media screen.
	 *
	 * @param array<string, array<string, mixed>> $form_fields
	 * @param \WP_Post                            $post
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function add_attachment_details_field( array $form_fields, \WP_Post $post ): array {
		if ( ! self::is_eligible_attachment( $post->ID ) ) {
			return $form_fields;
		}

		$form_fields['ngi_status'] = [
			'label' => __( 'Next-Gen Images', 'next-generation-images' ),
			'input' => 'html',
			'html'  => self::build_status_html( $this->path_resolver, $post->ID, true ),
		];

		return $form_fields;
	}

	private static function is_eligible_attachment( int $attachment_id ): bool {
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return false;
		}
		$file = get_attached_file( $attachment_id );
		if ( ! $file ) {
			return false;
		}
		$ext      = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		$settings = get_option( 'ngi_settings', [] );
		$method   = is_array( $settings ) ? (string) ( $settings['conversion_method'] ?? 'gd' ) : 'gd';
		if ( $ext === 'gif' && $method === 'gd' ) {
			return false;
		}
		return true;
	}

	public static function build_status_html( PathResolver $path_resolver, int $attachment_id, bool $show_usage = false ): string {
		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! is_file( $file ) ) {
			return '<span class="ngi-media-missing">Source file not found</span>';
		}

		$orig_size = (int) filesize( $file );
		$avif_path = $path_resolver->get_output_path( $file, 'avif' );
		$webp_path = $path_resolver->get_output_path( $file, 'webp' );
		$has_avif  = $avif_path && is_file( $avif_path );
		$has_webp  = $webp_path && is_file( $webp_path );
		$any_ready = $has_avif || $has_webp;

		$render_row = static function ( string $label, string $fmt_key, bool $exists, ?string $path ) use ( $orig_size ): string {
			if ( ! $exists || ! $path ) {
				$is_deleted = $path && is_file( $path . PathResolver::DELETED_SUFFIX );
				$reason     = $is_deleted ? 'Skipped (larger)' : 'Not converted';
				return sprintf(
					'<div class="ngi-media-row is-pending is-%s">'
					. '<span class="ngi-media-fmt">%s</span>'
					. '<span class="ngi-media-meta">%s</span>'
					. '</div>',
					esc_attr( $fmt_key ),
					esc_html( $label ),
					esc_html( $reason )
				);
			}
			$out_size = (int) filesize( $path );
			$pct      = $orig_size > 0 ? max( 0, (int) round( ( ( $orig_size - $out_size ) / $orig_size ) * 100 ) ) : 0;
			return sprintf(
				'<div class="ngi-media-row is-ready is-%s">'
				. '<span class="ngi-media-fmt">%s</span>'
				. '<span class="ngi-media-meta">%s <span class="ngi-media-save">-%d%%</span></span>'
				. '</div>',
				esc_attr( $fmt_key ),
				esc_html( $label ),
				esc_html( (string) size_format( $out_size ) ),
				$pct
			);
		};

		$ext           = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		$is_anim_gif   = ( $ext === 'gif' ) && PathResolver::is_animated_gif( $file );
		$has_imagick   = extension_loaded( 'imagick' ) && class_exists( '\Imagick' );
		$gif_note_html = ( $is_anim_gif && ! $has_imagick && ! $any_ready )
			? '<div style="font-size:11px;color:#92400e;background:#fffbeb;padding:4px 7px;border-radius:6px;margin-bottom:8px;">Animated GIF skipped (GD cannot animate WebP/AVIF; requires Imagick).</div>'
			: '';

		$status_pill = $any_ready
			? '<span class="ngi-media-pill is-ok">Optimized</span>'
			: '<span class="ngi-media-pill is-wait">Pending</span>';

		$btn_class  = $any_ready ? 'ngi-media-btn is-secondary' : 'ngi-media-btn is-primary';
		$btn_label  = $any_ready ? __( 'Reconvert', 'next-generation-images' ) : __( 'Optimize Now', 'next-generation-images' );
		$usage_html = $show_usage ? self::build_usage_html( $attachment_id ) : '';

		return sprintf(
			'<div class="ngi-media-cell" data-id="%1$d" data-usage="%9$s">'
			. '<div class="ngi-media-head"><span>Original: <strong>%2$s</strong></span>%3$s</div>'
			. '<div class="ngi-media-body">'
			. '<div class="ngi-media-rows">%4$s%5$s</div>'
			. '%8$s'
			. '%10$s'
			. '<button type="button" class="%6$s ngi-convert-single" data-id="%1$d">%7$s</button>'
			. '</div>'
			. '</div>',
			$attachment_id,
			esc_html( (string) size_format( $orig_size ) ),
			$status_pill,
			$render_row( 'AVIF', 'avif', $has_avif, $avif_path ),
			$render_row( 'WebP', 'webp', $has_webp, $webp_path ),
			esc_attr( $btn_class ),
			esc_html( $btn_label ),
			$gif_note_html,
			$show_usage ? '1' : '0',
			$usage_html
		);
	}

	private static function build_usage_html( int $attachment_id ): string {
		$usage     = AttachmentUsageFinder::find_usage( $attachment_id );
		$items     = $usage['items'];
		$site_uses = $usage['site_uses'];
		$total     = count( $items ) + count( $site_uses );

		$count_badge = $total > 0
			? sprintf( '<span class="ngi-usage-count is-used">%d %s</span>', $total, $total === 1 ? 'place' : 'places' )
			: '<span class="ngi-usage-count is-unused">Unused</span>';

		if ( $total === 0 ) {
			return '<div class="ngi-usage-box"><div class="ngi-usage-head"><span>Used In</span>' . $count_badge . '</div><p class="ngi-usage-empty">Not detected in any posts, pages, or galleries.</p></div>';
		}

		$rows = '';
		foreach ( $site_uses as $label ) {
			$rows .= sprintf(
				'<div class="ngi-usage-item"><span class="ngi-usage-title">%s</span><span class="ngi-usage-role">Theme</span></div>',
				esc_html( $label )
			);
		}
		foreach ( $items as $item ) {
			$roles = implode( ', ', $item['roles'] );
			$title = sprintf( '%s #%d: %s', ucfirst( (string) $item['type'] ), (int) $item['id'], (string) $item['title'] );
			if ( ! empty( $item['edit_url'] ) ) {
				$rows .= sprintf(
					'<a class="ngi-usage-item is-link" href="%s" target="_blank" rel="noopener noreferrer"><span class="ngi-usage-title">%s</span><span class="ngi-usage-role">%s</span></a>',
					esc_url( (string) $item['edit_url'] ),
					esc_html( $title ),
					esc_html( $roles )
				);
			} else {
				$rows .= sprintf(
					'<div class="ngi-usage-item"><span class="ngi-usage-title">%s</span><span class="ngi-usage-role">%s</span></div>',
					esc_html( $title ),
					esc_html( $roles )
				);
			}
		}

		return '<div class="ngi-usage-box"><div class="ngi-usage-head"><span>Used In</span>' . $count_badge . '</div><div class="ngi-usage-list">' . $rows . '</div></div>';
	}

	public function render_inline_styles(): void {
		if ( ! $this->is_media_screen() ) {
			return;
		}
		?>
		<style>
		.ngi-media-cell,
		.ngi-media-cell *,
		.ngi-media-cell *::before,
		.ngi-media-cell *::after {
			box-sizing: border-box;
		}
		.ngi-media-cell {
			background: #ffffff;
			border: 1px solid #e2e8f0;
			border-radius: 12px;
			width: 100%;
			max-width: 300px;
			overflow: hidden;
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
			box-shadow: 0 2px 6px rgba(15, 23, 42, 0.06);
		}
		.ngi-media-head {
			display: flex;
			justify-content: space-between;
			align-items: center;
			padding: 9px 12px;
			background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 100%);
			font-size: 12px;
			color: #cbd5e1;
		}
		.ngi-media-head strong {
			color: #ffffff;
		}
		.ngi-media-body {
			padding: 10px 12px 12px;
		}
		.ngi-media-pill {
			padding: 2px 8px;
			border-radius: 999px;
			font-size: 10px;
			font-weight: 700;
			letter-spacing: 0.02em;
		}
		.ngi-media-pill.is-ok {
			background: rgba(16, 185, 129, 0.2);
			color: #6ee7b7;
			border: 1px solid rgba(16, 185, 129, 0.35);
		}
		.ngi-media-pill.is-wait {
			background: rgba(245, 158, 11, 0.2);
			color: #fcd34d;
			border: 1px solid rgba(245, 158, 11, 0.35);
		}
		.ngi-media-rows {
			display: flex;
			flex-direction: column;
			gap: 6px;
			margin-bottom: 10px;
		}
		.ngi-media-row {
			display: flex;
			justify-content: space-between;
			align-items: center;
			padding: 6px 9px;
			border-radius: 8px;
			font-size: 12px;
			background: #f8fafc;
			border: 1px solid #e2e8f0;
		}
		.ngi-media-row.is-ready.is-avif {
			border-color: #c7d2fe;
			background: linear-gradient(135deg, #eef2ff 0%, #ede9fe 100%);
		}
		.ngi-media-row.is-ready.is-webp {
			border-color: #a7f3d0;
			background: linear-gradient(135deg, #ecfdf5 0%, #ccfbf1 100%);
		}
		.ngi-media-fmt {
			font-weight: 700;
			color: #0f172a;
		}
		.ngi-media-meta {
			color: #475569;
			font-size: 11px;
		}
		.ngi-media-row.is-pending .ngi-media-meta {
			color: #94a3b8;
		}
		.ngi-media-save {
			display: inline-block;
			margin-left: 4px;
			padding: 1px 6px;
			border-radius: 999px;
			font-weight: 700;
			font-size: 10px;
		}
		.ngi-media-row.is-avif .ngi-media-save {
			background: #4f46e5;
			color: #ffffff;
		}
		.ngi-media-row.is-webp .ngi-media-save {
			background: #059669;
			color: #ffffff;
		}
		.ngi-media-btn {
			display: block;
			width: 100%;
			max-width: 100%;
			border: none;
			border-radius: 8px;
			padding: 8px 12px;
			font-size: 12px;
			font-weight: 600;
			cursor: pointer;
			text-align: center;
			transition: opacity 0.15s ease;
		}
		.ngi-media-btn.is-primary {
			background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
			color: #ffffff;
		}
		.ngi-media-btn.is-secondary {
			background: #f1f5f9;
			color: #0f172a;
			border: 1px solid #cbd5e1;
		}
		.ngi-media-btn.is-secondary:hover {
			background: #e2e8f0;
		}
		.ngi-media-btn:disabled {
			opacity: 0.6;
			cursor: not-allowed;
		}
		.ngi-usage-box {
			background: #f8fafc;
			border: 1px solid #e2e8f0;
			border-radius: 8px;
			padding: 8px;
			margin-bottom: 10px;
		}
		.ngi-usage-head {
			display: flex;
			justify-content: space-between;
			align-items: center;
			font-size: 11px;
			font-weight: 700;
			color: #334155;
			margin-bottom: 6px;
		}
		.ngi-usage-count {
			padding: 1px 7px;
			border-radius: 999px;
			font-size: 10px;
			font-weight: 700;
		}
		.ngi-usage-count.is-used {
			background: #eef2ff;
			color: #4f46e5;
		}
		.ngi-usage-count.is-unused {
			background: #f1f5f9;
			color: #64748b;
		}
		.ngi-usage-empty {
			margin: 0;
			font-size: 11px;
			color: #64748b;
		}
		.ngi-usage-list {
			display: flex;
			flex-direction: column;
			gap: 5px;
			max-height: 180px;
			overflow-y: auto;
		}
		.ngi-usage-item {
			display: flex;
			flex-direction: column;
			align-items: flex-start;
			gap: 4px;
			padding: 6px 8px;
			border-radius: 6px;
			background: #ffffff;
			border: 1px solid #e2e8f0;
			font-size: 11px;
			color: #0f172a;
			text-decoration: none;
		}
		.ngi-usage-item.is-link:hover {
			border-color: #6366f1;
			color: #4f46e5;
		}
		.ngi-usage-title {
			white-space: normal;
			word-break: break-word;
			line-height: 1.35;
			font-weight: 500;
		}
		.ngi-usage-role {
			flex-shrink: 0;
			padding: 1px 5px;
			border-radius: 4px;
			background: #eef2ff;
			color: #4338ca;
			font-size: 10px;
			font-weight: 600;
		}
		</style>
		<?php
	}

	public function render_inline_script(): void {
		if ( ! $this->is_media_screen() ) {
			return;
		}
		$rest_url = esc_url_raw( rest_url( RestController::NAMESPACE . '/regenerate-attachment' ) );
		$nonce    = wp_create_nonce( 'wp_rest' );
		?>
		<script>
		document.addEventListener('click', async function (e) {
			const btn = e.target.closest('.ngi-convert-single');
			if (!btn) return;
			e.preventDefault();
			const cell = btn.closest('.ngi-media-cell');
			btn.disabled = true;
			const orig = btn.textContent;
			btn.textContent = 'Optimizing...';
			try {
				const res = await fetch(<?php echo wp_json_encode( $rest_url ); ?>, {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': <?php echo wp_json_encode( $nonce ); ?>
					},
					body: JSON.stringify({
						attachment_id: Number(btn.dataset.id),
						show_usage: cell ? cell.dataset.usage === '1' : false
					})
				});
				const data = await res.json();
				if (res.ok && cell && data.status_html) {
					cell.outerHTML = data.status_html;
					return;
				}
			} catch (_) {}
			btn.textContent = orig;
			btn.disabled = false;
		});
		</script>
		<?php
	}

	private function is_media_screen(): bool {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		global $pagenow;
		return in_array( $pagenow, [ 'upload.php', 'post.php', 'post-new.php' ], true );
	}
}
