<?php

namespace Smrk\Modules\Import\Importers;

use Smrk\Modules\Import\ImportResult;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Přesměrování ze Simple 301 Redirects — option 301_redirects (zdroj => cíl, vždy 301).
 * Se zapnutými zástupnými znaky (301_redirects_wildcard) se „*“ ve zdroji převede
 * na regex a „*“ v cíli na $1. Plugin porovnává s ohledem na velikost písmen
 * (ověřeno na verzi 2.1.2), zdroj s parametry (?…) nikdy nezachytí.
 */
class Simple301Importer extends AbstractRedirectImporter {

	public function id(): string {
		return 'simple-301-redirects';
	}

	public function label(): string {
		return 'Simple 301 Redirects';
	}

	public function source_plugins(): array {
		return array(
			'simple-301-redirects/wp-simple-301-redirects.php',
		);
	}

	public function description(): string {
		return __( 'Přesměrování 301 včetně zástupného znaku *.', 'smrk-toolkit' );
	}

	/**
	 * @return array<string,string>
	 */
	private function items(): array {
		$redirects = get_option( '301_redirects' );

		return is_array( $redirects ) ? array_map( 'strval', $redirects ) : array();
	}

	public function count(): int {
		return count( $this->items() );
	}

	public function import_batch( int $offset, int $limit, ImportResult $result, bool $dry_run ): int {
		$items    = array_slice( $this->items(), $offset, $limit, true );
		$wildcard = 'true' === get_option( '301_redirects_wildcard' );

		foreach ( $items as $source => $target ) {
			$source = (string) $source;

			if ( $wildcard && false !== strpos( $source, '*' ) ) {
				$path  = (string) ( wp_parse_url( $source, PHP_URL_PATH ) ?: $source );
				$parts = array_map(
					static function ( string $part ): string {
						return preg_quote( $part, '#' );
					},
					explode( '*', untrailingslashit( $path ) )
				);
				$regex = '^' . implode( '(.*)', $parts ) . '$';

				$this->add_rule( $result, $dry_run, $regex, str_replace( '*', '$1', $target ), 301, true, true );
				continue;
			}

			$this->add_rule( $result, $dry_run, $source, $target, 301, false, true );
		}

		return count( $items );
	}
}
