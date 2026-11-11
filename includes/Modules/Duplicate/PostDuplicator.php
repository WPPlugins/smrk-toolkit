<?php

namespace Smrk\Modules\Duplicate;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Samotné klonování postu — fields, taxonomie, meta.
 */
class PostDuplicator {

	/**
	 * Meta klíče, které se na duplikát nekopírují (patří jen originálu).
	 */
	private const EXCLUDED_META = array(
		'_edit_lock',
		'_edit_last',
		'_wp_old_slug',
		'_wp_old_date',
	);

	/**
	 * Vytvoří kopii postu (vč. taxonomií a meta) jako draft a vrátí její ID.
	 */
	public static function duplicate( \WP_Post $post ): int {
		// wp_insert_post() interně volá wp_unslash() (očekává data "slashovaná" jako z $_POST) —
		// bez wp_slash() by se syrový obsah z get_post() o jednu úroveň zpětných lomítek ochudil
		// a rozbil by escapované sekvence uvnitř JSON atributů Gutenberg/ACF bloků (např. <, \r\n).
		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_title'            => sprintf(
						/* translators: %s: původní název obsahu */
						__( '%s (kopie)', 'smrk-toolkit' ),
						$post->post_title
					),
					'post_content'          => $post->post_content,
					'post_content_filtered' => $post->post_content_filtered,
					'post_excerpt'          => $post->post_excerpt,
					'post_status'           => 'draft',
					'post_type'             => $post->post_type,
					'post_author'           => get_current_user_id(),
					'post_parent'           => $post->post_parent,
					'menu_order'            => $post->menu_order,
					'comment_status'        => $post->comment_status,
					'ping_status'           => $post->ping_status,
				)
			),
			true
		);

		if ( is_wp_error( $new_id ) || ! $new_id ) {
			return 0;
		}

		self::copy_taxonomies( $post, $new_id );
		self::copy_meta( $post, $new_id );

		return $new_id;
	}

	private static function copy_taxonomies( \WP_Post $post, int $new_id ): void {
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$term_ids = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );

			if ( is_wp_error( $term_ids ) || empty( $term_ids ) ) {
				continue;
			}

			wp_set_object_terms( $new_id, $term_ids, $taxonomy );
		}
	}

	private static function copy_meta( \WP_Post $post, int $new_id ): void {
		$meta = get_post_meta( $post->ID );

		foreach ( $meta as $key => $values ) {
			if ( in_array( $key, self::EXCLUDED_META, true ) ) {
				continue;
			}

			foreach ( $values as $value ) {
				// add_post_meta() taky interně unslashuje — stejný důvod jako u wp_insert_post() výše.
				add_post_meta( $new_id, $key, wp_slash( $value ) );
			}
		}
	}
}
