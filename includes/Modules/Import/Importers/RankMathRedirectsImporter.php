<?php

namespace Smrk\Modules\Import\Importers;

use Smrk\Modules\Import\ImportResult;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Přesměrování z Rank Math — tabulka {prefix}rank_math_redirections. Tabulka
 * rank_math_redirections_cache je jen mezipaměť zásahů, nic nového nenese.
 * Jedno pravidlo Rank Math může mít víc zdrojů — každý je v Toolkitu samostatné pravidlo.
 */
class RankMathRedirectsImporter extends AbstractRedirectImporter {

	public function id(): string {
		return 'rank-math-redirects';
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
		return __( 'Aktivní přesměrování všech typů porovnání (přesně, obsahuje, začíná, končí, regex) včetně 410 a 451.', 'smrk-toolkit' );
	}

	private function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'rank_math_redirections';
	}

	public function count(): int {
		global $wpdb;

		if ( ! $this->table_exists( $this->table() ) ) {
			return 0;
		}

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rank_math_redirections" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function import_batch( int $offset, int $limit, ImportResult $result, bool $dry_run ): int {
		global $wpdb;

		if ( ! $this->table_exists( $this->table() ) ) {
			return 0;
		}

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}rank_math_redirections ORDER BY id ASC LIMIT %d, %d", $offset, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( $rows as $row ) {
			if ( 'active' !== $row->status ) {
				$result->skip( __( 'Neaktivní pravidlo nebo v koši', 'smrk-toolkit' ) );
				continue;
			}

			$sources = maybe_unserialize( $row->sources );

			foreach ( is_array( $sources ) ? $sources : array() as $source ) {
				$this->import_source( (array) $source, (string) $row->url_to, (int) $row->header_code, $result, $dry_run );
			}
		}

		return count( $rows );
	}

	/**
	 * @param array{pattern?:string,comparison?:string,ignore?:string} $source
	 */
	private function import_source( array $source, string $target, int $code, ImportResult $result, bool $dry_run ): void {
		$pattern = trim( (string) ( $source['pattern'] ?? '' ) );
		$case    = 'case' !== ( $source['ignore'] ?? '' );
		$quoted  = preg_quote( trim( $pattern, '/' ), '#' );

		switch ( $source['comparison'] ?? 'exact' ) {
			case 'exact':
				$this->add_rule( $result, $dry_run, $pattern, $target, $code, false, $case );
				return;
			// Toolkit nahradí cílem jen zachycenou část cesty — výraz proto musí pokrýt celou cestu.
			case 'contains':
				$regex = '^.*' . $quoted . '.*$';
				break;
			case 'start':
				$regex = '^/?' . $quoted . '.*$';
				break;
			case 'end':
				$regex = '^.*' . $quoted . '$';
				break;
			// Rank Math před porovnáním volá stripslashes() (DB::get_clean_pattern), stejně se chová i import.
			case 'regex':
				$regex = $this->anchor_without_slash( stripslashes( $pattern ) );
				break;
			default:
				/* translators: %s: typ porovnání v Rank Math */
				$result->unsupported( sprintf( __( 'Porovnání „%s“', 'smrk-toolkit' ), (string) $source['comparison'] ) );
				$result->skip( __( 'Nepodporovaný typ porovnání', 'smrk-toolkit' ), $pattern );
				return;
		}

		$this->add_rule( $result, $dry_run, $regex, $target, $code, true, $case );
	}
}
