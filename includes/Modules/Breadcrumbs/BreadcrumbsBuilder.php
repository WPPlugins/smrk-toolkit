<?php

namespace Smrk\Modules\Breadcrumbs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sestavení výsledné trasy (pole položek) pro aktuální request — čistě na WP
 * podmínkách (is_singular/is_post_type_archive/...), žádný stav, žádné hooky.
 * Oddělené od BreadcrumbsModule stejně jako NbspFilter od CzechTypographyModule.
 */
class BreadcrumbsBuilder {

	/**
	 * @param array<string,mixed> $config plná module_config() struktura (viz BreadcrumbsModule::default_config())
	 * @return array<int,array{label:string,url:?string,is_home:bool,is_current:bool,is_html:bool}>
	 */
	public static function build( array $config ): array {
		if ( is_front_page() ) {
			return array();
		}

		$items = array();

		if ( ! empty( $config['home']['enabled'] ) ) {
			$is_html = 'html' === $config['home']['mode'];

			$items[] = array(
				// V HTML režimu jde RAW HTML (uložené přes svg_allowed_html(), viz
				// BreadcrumbsModule::maybe_handle_save()) — na rozdíl od dřívějška se
				// tu nic neořezává (wp_strip_all_tags), jinak by se ikona domečku v
				// šabloně (Twig i shortcode) ztratila. Konzument pozná režim přes is_html
				// a HTML vypíše bez escapování (v Twig přes filtr |raw).
				'label'      => $is_html ? $config['home']['html'] : $config['home']['text'],
				'url'        => home_url( '/' ),
				'is_home'    => true,
				'is_current' => false,
				'is_html'    => $is_html,
			);
		}

		if ( is_singular() ) {
			return array_merge( $items, self::singular_trail( $config ) );
		}

		if ( is_post_type_archive() ) {
			$items[] = self::current_item( post_type_archive_title( '', false ) );

			return $items;
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$items[] = self::current_item( single_term_title( '', false ) );

			return $items;
		}

		if ( is_search() ) {
			/* translators: %s: hledaný výraz */
			$items[] = self::current_item( sprintf( __( 'Výsledky hledání: %s', 'smrk-toolkit' ), get_search_query() ) );

			return $items;
		}

		// is_404() a cokoliv nepokryté výše — jen Home (pokud je zapnutý), nic víc.
		return $items;
	}

	/**
	 * @return array{label:string,url:?string,is_home:bool,is_current:bool,is_html:bool}
	 */
	private static function current_item( string $label ): array {
		return array(
			'label'      => $label,
			'url'        => null,
			'is_home'    => false,
			'is_current' => true,
			'is_html'    => false,
		);
	}

	/**
	 * @param array<string,mixed> $config
	 * @return array<int,array{label:string,url:?string,is_home:bool,is_current:bool,is_html:bool}>
	 */
	private static function singular_trail( array $config ): array {
		$post = get_queried_object();

		if ( ! $post instanceof \WP_Post ) {
			return array();
		}

		$items      = array();
		$post_type  = $post->post_type;
		$pt_config  = $config['post_types'][ $post_type ] ?? array(
			'taxonomy'         => '',
			'archive_page'     => 0,
			'taxonomy_no_link' => false,
		);

		// Hierarchický obsah (Page, hierarchické CPT) s vyplněným rodičem — řetěz
		// rodičů má přednost před archivní stránkou/taxonomií (ty dávají smysl hlavně
		// u nehierarchického obsahu jako jsou standardní posty/CPT bez stromové struktury).
		$ancestors = array_reverse( get_post_ancestors( $post ) );

		if ( ! empty( $ancestors ) ) {
			foreach ( $ancestors as $ancestor_id ) {
				$items[] = array(
					'label'      => get_the_title( $ancestor_id ),
					'url'        => get_permalink( $ancestor_id ),
					'is_home'    => false,
					'is_current' => false,
					'is_html'    => false,
				);
			}
		} else {
			$archive_item = self::archive_item( $post_type, $pt_config );

			if ( null !== $archive_item ) {
				$items[] = $archive_item;
			}

			if ( ! empty( $pt_config['taxonomy'] ) ) {
				$term = self::primary_term( $post->ID, $pt_config['taxonomy'] );

				if ( null !== $term ) {
					$items[] = array(
						'label'      => $term->name,
						'url'        => empty( $pt_config['taxonomy_no_link'] ) ? get_term_link( $term ) : null,
						'is_home'    => false,
						'is_current' => false,
						'is_html'    => false,
					);
				}
			}
		}

		$items[] = self::current_item( get_the_title( $post ) );

		return $items;
	}

	/**
	 * Ručně vybraná "stránka se všemi příspěvky" má přednost, -1 znamená, že ji
	 * admin explicitně nechce žádnou (bez fallbacku na archiv CPT), jinak fallback
	 * na skutečný archiv CPT (get_post_type_archive_link), pokud existuje.
	 *
	 * @param array{taxonomy:string,archive_page:int} $pt_config
	 * @return array{label:string,url:?string,is_home:bool,is_current:bool,is_html:bool}|null
	 */
	private static function archive_item( string $post_type, array $pt_config ): ?array {
		$page_id = (int) ( $pt_config['archive_page'] ?? 0 );

		if ( -1 === $page_id ) {
			return null;
		}

		if ( $page_id ) {
			$page = get_post( $page_id );

			if ( $page && 'publish' === $page->post_status ) {
				return array(
					'label'      => get_the_title( $page ),
					'url'        => get_permalink( $page ),
					'is_home'    => false,
					'is_current' => false,
					'is_html'    => false,
				);
			}
		}

		$archive_link = get_post_type_archive_link( $post_type );

		if ( ! $archive_link ) {
			return null;
		}

		$post_type_object = get_post_type_object( $post_type );

		return array(
			'label'      => $post_type_object->labels->name ?? $post_type,
			'url'        => $archive_link,
			'is_home'    => false,
			'is_current' => false,
			'is_html'    => false,
		);
	}

	/**
	 * První přiřazený termín dané taxonomie — WP nemá koncept "primárního" termínu
	 * mimo Yoast/RankMath vlastní meta, takže první z pole je nejjednodušší rozumná volba.
	 */
	private static function primary_term( int $post_id, string $taxonomy ): ?\WP_Term {
		$terms = get_the_terms( $post_id, $taxonomy );

		if ( ! $terms || is_wp_error( $terms ) ) {
			return null;
		}

		return $terms[0];
	}
}
