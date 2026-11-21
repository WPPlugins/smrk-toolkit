<?php

namespace Smrk\Modules\Import\Importers;

use Smrk\Modules\Import\ImportResult;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SEO z Rank Math — postmeta rank_math_*, oddělovač z option rank-math-options-titles.
 */
class RankMathSeoImporter extends AbstractSeoImporter {

	public function id(): string {
		return 'rank-math-seo';
	}

	public function label(): string {
		return 'Rank Math SEO';
	}

	public function source_plugins(): array {
		return array(
			'seo-by-rank-math/rank-math.php',
		);
	}

	public function description(): string {
		return __( 'Meta title, popis, noindex a OG (Facebook) title/popis příspěvků a stránek, oddělovač titulku. Vyplněná pole Toolkitu se nepřepisují.', 'smrk-toolkit' );
	}

	protected function field_map(): array {
		return array(
			'rank_math_title'                => 'title',
			'rank_math_description'          => 'description',
			'rank_math_facebook_title'       => 'og_title',
			'rank_math_facebook_description' => 'og_description',
		);
	}

	protected function robots_key(): string {
		return 'rank_math_robots';
	}

	/**
	 * Rank Math ukládá robots jako (serializované) pole, např. ['noindex', 'nofollow'].
	 */
	protected function robots_flags( $robots_value ): array {
		$robots = is_array( $robots_value ) ? array_map( 'strval', $robots_value ) : array();

		return array(
			'noindex'  => in_array( 'noindex', $robots, true ),
			'nofollow' => in_array( 'nofollow', $robots, true ),
		);
	}

	protected function unsupported_keys(): array {
		return array(
			'rank_math_canonical_url'        => __( 'Canonical URL', 'smrk-toolkit' ),
			'rank_math_focus_keyword'        => __( 'Focus keyword', 'smrk-toolkit' ),
			'rank_math_facebook_image'       => __( 'OG obrázek', 'smrk-toolkit' ),
			'rank_math_twitter_title'        => __( 'Twitter title', 'smrk-toolkit' ),
			'rank_math_twitter_description'  => __( 'Twitter popis', 'smrk-toolkit' ),
		);
	}

	protected function variable_map(): array {
		return array(
			'title'        => '{{title}}',
			'sitename'     => '{{site.title}}',
			'sitedesc'     => '{{site.description}}',
			'sep'          => '{{sep}}',
			'page'         => '',
			'excerpt'      => '',
			'excerpt_only' => '',
		);
	}

	/**
	 * Proměnné ve tvaru %title% nebo s argumentem %customfield(nazev)%.
	 */
	protected function variable_pattern(): string {
		return '/%([a-z0-9_\-]+)(?:\([^)%]*\))?%/i';
	}

	protected function source_separator(): string {
		$titles = get_option( 'rank-math-options-titles' );

		return is_array( $titles ) ? html_entity_decode( (string) ( $titles['title_separator'] ?? '' ), ENT_QUOTES, 'UTF-8' ) : '';
	}

	/**
	 * SEO termínů (termmeta rank_math_*) Toolkit neumí — jen se spočítá do souhrnu.
	 */
	protected function note_unsupported_globals( ImportResult $result ): void {
		global $wpdb;

		$terms = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT term_id) FROM {$wpdb->termmeta} WHERE meta_key IN ('rank_math_title','rank_math_description') AND meta_value <> ''" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		if ( $terms > 0 ) {
			$result->unsupported( __( 'SEO u termínů (rubriky, štítky)', 'smrk-toolkit' ), $terms );
		}
	}
}
