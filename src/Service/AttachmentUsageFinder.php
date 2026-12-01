<?php

namespace NextGenImages\Service;

/**
 * Finds posts, pages, galleries, page builders, and theme options where an attachment image is used.
 */
class AttachmentUsageFinder {

	private const MAX_RESULTS = 15;

	/**
	 * @return array{items: array<int, array<string, mixed>>, site_uses: string[]}
	 */
	public static function find_usage( int $attachment_id ): array {
		global $wpdb;

		if ( $attachment_id <= 0 || ! isset( $wpdb ) ) {
			return [ 'items' => [], 'site_uses' => [] ];
		}

		$found = [];
		$add   = static function ( int $post_id, string $role ) use ( &$found ): void {
			if ( $post_id <= 0 || count( $found ) >= self::MAX_RESULTS ) {
				return;
			}
			$post = get_post( $post_id );
			if ( ! $post || in_array( $post->post_type, [ 'revision', 'attachment', 'nav_menu_item' ], true ) || $post->post_status === 'trash' ) {
				return;
			}
			if ( isset( $found[ $post_id ] ) ) {
				if ( ! in_array( $role, $found[ $post_id ]['roles'], true ) ) {
					$found[ $post_id ]['roles'][] = $role;
				}
				return;
			}
			$found[ $post_id ] = [
				'id'       => $post_id,
				'title'    => $post->post_title !== '' ? $post->post_title : sprintf( '#%d', $post_id ),
				'type'     => $post->post_type,
				'roles'    => [ $role ],
				'edit_url' => (string) get_edit_post_link( $post_id, 'raw' ),
			];
		};

		// 1. Featured images (_thumbnail_id).
		$thumb_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s LIMIT 15",
				(string) $attachment_id
			)
		);
		foreach ( (array) $thumb_ids as $pid ) {
			$add( (int) $pid, 'Featured' );
		}

		// 2. Post/Page/CPT content (Gutenberg wp-image-{id}, JSON "id":{id}, or filename).
		$file      = get_attached_file( $attachment_id );
		$base_name = $file ? pathinfo( $file, PATHINFO_FILENAME ) : '';
		$wp_img    = '%wp-image-' . $attachment_id . '%';
		$json_id   = '%"id":' . $attachment_id . '%';
		$file_like = $base_name !== '' ? '%' . $wpdb->esc_like( $base_name ) . '%' : '';

		if ( $file_like !== '' ) {
			$content_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts}
					WHERE post_status NOT IN ('trash', 'auto-draft', 'inherit')
					AND post_type NOT IN ('revision', 'attachment', 'nav_menu_item')
					AND (post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s)
					LIMIT 15",
					$wp_img,
					$json_id,
					$file_like
				)
			);
		} else {
			$content_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts}
					WHERE post_status NOT IN ('trash', 'auto-draft', 'inherit')
					AND post_type NOT IN ('revision', 'attachment', 'nav_menu_item')
					AND (post_content LIKE %s OR post_content LIKE %s)
					LIMIT 15",
					$wp_img,
					$json_id
				)
			);
		}
		foreach ( (array) $content_ids as $pid ) {
			$add( (int) $pid, 'Content' );
		}

		// 3. WooCommerce product galleries (_product_image_gallery).
		$gallery_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta}
				WHERE meta_key = '_product_image_gallery'
				AND FIND_IN_SET(%s, meta_value) > 0
				LIMIT 10",
				(string) $attachment_id
			)
		);
		foreach ( (array) $gallery_ids as $pid ) {
			$add( (int) $pid, 'Gallery' );
		}

		// 4. Elementor JSON data (_elementor_data).
		if ( $file_like !== '' ) {
			$elementor_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT post_id FROM {$wpdb->postmeta}
					WHERE meta_key = '_elementor_data'
					AND (meta_value LIKE %s OR meta_value LIKE %s)
					LIMIT 10",
					$json_id,
					$file_like
				)
			);
			foreach ( (array) $elementor_ids as $pid ) {
				$add( (int) $pid, 'Elementor' );
			}
		}

		// 5. ACF fields (single image ID or serialized gallery array in wp_postmeta).
		$acf_str_id = '%"' . $attachment_id . '"%';
		$acf_int_id = '%i:' . $attachment_id . ';%';
		$acf_ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta}
				WHERE meta_key NOT LIKE %s
				AND (meta_value = %s OR meta_value LIKE %s OR meta_value LIKE %s)
				LIMIT 15",
				'\_%',
				(string) $attachment_id,
				$acf_str_id,
				$acf_int_id
			)
		);
		foreach ( (array) $acf_ids as $pid ) {
			$add( (int) $pid, 'ACF / Meta' );
		}

		// 6. Uploaded parent post_parent.
		$parent_id = (int) wp_get_post_parent_id( $attachment_id );
		if ( $parent_id > 0 ) {
			$add( $parent_id, 'Uploaded to' );
		}

		// 7. Site-wide options (Site Icon / Custom Logo / ACF Options Pages).
		$site_uses = [];
		if ( (int) get_option( 'site_icon' ) === $attachment_id ) {
			$site_uses[] = 'Site Icon';
		}
		if ( (int) get_theme_mod( 'custom_logo' ) === $attachment_id ) {
			$site_uses[] = 'Site Logo';
		}
		$acf_option = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options}
				WHERE option_name LIKE %s
				AND (option_value = %s OR option_value LIKE %s OR option_value LIKE %s)
				LIMIT 1",
				'options\_%',
				(string) $attachment_id,
				$acf_str_id,
				$acf_int_id
			)
		);
		if ( $acf_option ) {
			$site_uses[] = 'ACF Options';
		}

		return [
			'items'     => array_values( $found ),
			'site_uses' => $site_uses,
		];
	}
}
