<?php

namespace Smrk\Modules\Import\Importers;

use Smrk\Modules\Import\ImportResult;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SEO z Yoast SEO — postmeta _yoast_wpseo_*, oddělovač z option wpseo_titles.
 */
class YoastSeoImporter extends AbstractSeoImporter {

	private const SEPARATORS = array(
		'sc-dash'   => '-',
		'sc-ndash'  => '–',
		'sc-mdash'  => '—',
		'sc-colon'  => ':',
		'sc-middot' => '·',
		'sc-bull'   => '•',
		'sc-star'   => '*',
		'sc-smstar' => '⋆',
		'sc-pipe'   => '|',
		'sc-tilde'  => '~',
		'sc-laquo'  => '«',
		'sc-raquo'  => '»',
		'sc-lt'     => '<',
		'sc-gt'     => '>',
	);

	public function id(): string {
		return 'yoast-seo';
	}

	public function label(): string {
		return 'Yoast SEO';
	}

	public function source_plugins(): array {
		return array(
			'wordpress-seo/wp-seo.php',
			'wordpress-seo-premium/wp-seo-premium.php',
		);
	}

	public function description(): string {
		return __( 'Meta title, popis, noindex a OG title/popis příspěvků a stránek, oddělovač titulku. Vyplněná pole Toolkitu se nepřepisují.', 'smrk-toolkit' );
	}

	protected function field_map(): array {
		return array(
			'_yoast_wpseo_title'                 => 'title',
			'_yoast_wpseo_metadesc'              => 'description',
			'_yoast_wpseo_opengraph-title'       => 'og_title',
			'_yoast_wpseo_opengraph-description' => 'og_description',
		);
	}

	protected function robots_key(): string {
		return '_yoast_wpseo_meta-robots-noindex';
	}

	/**
	 * "1" = noindex, "2" = výslovně index, "0"/prázdné = výchozí podle typu obsahu.
	 */
	protected function robots_flags( $robots_value ): array {
		return array(
			'noindex'  => '1' === (string) $robots_value,
			'nofollow' => false,
		);
	}

	protected function unsupported_keys(): array {
		return array(
			'_yoast_wpseo_canonical'             => __( 'Canonical URL', 'smrk-toolkit' ),
			'_yoast_wpseo_focuskw'               => __( 'Focus keyword', 'smrk-toolkit' ),
			'_yoast_wpseo_opengraph-image'       => __( 'OG obrázek', 'smrk-toolkit' ),
			'_yoast_wpseo_twitter-title'         => __( 'Twitter title', 'smrk-toolkit' ),
			'_yoast_wpseo_twitter-description'   => __( 'Twitter popis', 'smrk-toolkit' ),
			'_yoast_wpseo_meta-robots-nofollow'  => __( 'Nofollow', 'smrk-toolkit' ),
		);
	}

	protected function variable_map(): array {
		return array(
			'title'        => '{{title}}',
			'sitename'     => '{{site.title}}',
			'sitedesc'     => '{{site.description}}',
			'sep'          => '{{sep}}',
			'page'         => '',
			'pagenumber'   => '',
			'pagetotal'    => '',
			'excerpt'      => '',
			'excerpt_only' => '',
		);
	}

	protected function variable_pattern(): string {
		return '/%%([a-z0-9_\-]+)%%/i';
	}

	protected function source_separator(): string {
		$titles = get_option( 'wpseo_titles' );
		$key    = is_array( $titles ) ? (string) ( $titles['separator'] ?? '' ) : '';

		return self::SEPARATORS[ $key ] ?? '';
	}

	/**
	 * SEO termínů (option wpseo_taxonomy_meta) Toolkit neumí — jen se spočítá do souhrnu.
	 */
	protected function note_unsupported_globals( ImportResult $result ): void {
		$taxonomy_meta = get_option( 'wpseo_taxonomy_meta' );
		$terms         = 0;

		foreach ( is_array( $taxonomy_meta ) ? $taxonomy_meta : array() as $term_metas ) {
			foreach ( is_array( $term_metas ) ? $term_metas : array() as $meta ) {
				if ( is_array( $meta ) && array_filter( array_map( 'strval', $meta ) ) ) {
					++$terms;
				}
			}
		}

		if ( $terms > 0 ) {
			$result->unsupported( __( 'SEO u termínů (rubriky, štítky)', 'smrk-toolkit' ), $terms );
		}
	}
}
