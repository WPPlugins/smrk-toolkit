<?php

namespace Smrk\Modules\Import\Importers;

use Smrk\Modules\Import\ImporterInterface;
use Smrk\Modules\Import\ImportResult;
use Smrk\Modules\Redirects\RedirectsModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Společný základ importérů přesměrování — převod jednoho pravidla zdroje na
 * pravidlo modulu Přesměrování (normalizace zdroje, regex, kódy, duplicity).
 *
 * Toolkit porovnává jen cestu bez koncového lomítka (bez query stringu), regex
 * se ohraničí znaky # a je case sensitive — nerozlišování velikosti písmen se
 * u regexu převede na příznak (?i) na začátku výrazu.
 */
abstract class AbstractRedirectImporter implements ImporterInterface {

	private ?RedirectsModule $redirects = null;

	public function group(): string {
		return __( 'Přesměrování', 'smrk-toolkit' );
	}

	public function target_module(): string {
		return 'redirects';
	}

	protected function redirects(): RedirectsModule {
		if ( null === $this->redirects ) {
			$this->redirects = new RedirectsModule();
		}

		return $this->redirects;
	}

	protected function table_exists( string $table ): bool {
		global $wpdb;

		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Převede a uloží jedno pravidlo; výsledek zapíše do $result.
	 */
	protected function add_rule( ImportResult $result, bool $dry_run, string $source, string $target, int $status_code, bool $is_regex, bool $case_sensitive ): void {
		$label = $source . ' → ' . ( '' !== $target ? $target : $status_code );

		if ( ! in_array( $status_code, RedirectsModule::STATUS_CODES, true ) ) {
			/* translators: %d: HTTP kód */
			$result->unsupported( sprintf( __( 'HTTP kód %d', 'smrk-toolkit' ), $status_code ) );
			$result->skip( __( 'Nepodporovaný HTTP kód', 'smrk-toolkit' ), $label );
			return;
		}

		$gone   = in_array( $status_code, RedirectsModule::GONE_CODES, true );
		$target = $gone ? '' : $this->normalize_target( $target );

		if ( ! $gone && '' === $target ) {
			$result->skip( __( 'Chybí cílová adresa', 'smrk-toolkit' ), $label );
			return;
		}

		if ( $is_regex ) {
			$source = $this->normalize_regex( $source, $case_sensitive );

			if ( false === @preg_match( '#' . $source . '#', '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				$result->skip( __( 'Neplatný regulární výraz', 'smrk-toolkit' ), $label );
				return;
			}
		} else {
			if ( false !== strpos( $source, '?' ) ) {
				$result->unsupported( __( 'Zdroj s parametry (?…)', 'smrk-toolkit' ) );
				$result->skip( __( 'Zdroj s parametry v URL Toolkit neumí', 'smrk-toolkit' ), $label );
				return;
			}

			$source = $this->redirects()->normalize_source( sanitize_text_field( $source ) );
		}

		if ( '' === $source ) {
			$result->skip( __( 'Prázdný zdroj', 'smrk-toolkit' ), $label );
			return;
		}

		if ( $this->redirects()->rule_exists( $source, $is_regex ) ) {
			$result->skip( __( 'Pravidlo se stejným zdrojem už existuje', 'smrk-toolkit' ) );
			return;
		}

		if ( ! $dry_run && ! $this->redirects()->insert_rule( $source, $target, $status_code, $is_regex, $case_sensitive ) ) {
			/* translators: %s: pravidlo */
			$result->error( sprintf( __( 'Pravidlo se nepodařilo uložit: %s', 'smrk-toolkit' ), $label ) );
			return;
		}

		$result->imported();
	}

	/**
	 * Relativní cíl bez úvodního lomítka (Yoast, Rank Math) doplní o lomítko.
	 */
	private function normalize_target( string $target ): string {
		$target = trim( $target );

		if ( '' === $target ) {
			return '';
		}

		if ( ! preg_match( '#^(https?:)?//#i', $target ) && '/' !== $target[0] ) {
			$target = '/' . $target;
		}

		return esc_url_raw( $target );
	}

	/**
	 * Oddělovač # uvnitř výrazu escapuje, necitlivost na velikost písmen převede na (?i).
	 */
	private function normalize_regex( string $pattern, bool $case_sensitive ): string {
		$pattern = trim( $pattern );
		$pattern = (string) preg_replace( '/(?<!\\\\)#/', '\\#', $pattern );

		if ( ! $case_sensitive && 0 !== strpos( $pattern, '(?i)' ) ) {
			$pattern = '(?i)' . $pattern;
		}

		return $pattern;
	}

	/**
	 * Výraz psaný proti cestě BEZ úvodního lomítka (Rank Math, Yoast) upraví pro
	 * cestu Toolkitu, která lomítkem začíná: „^stary/(.*)“ → „^/?stary/(.*)“.
	 */
	protected function anchor_without_slash( string $pattern ): string {
		if ( 0 === strpos( $pattern, '^' ) && 0 !== strpos( $pattern, '^/' ) ) {
			return '^/?' . substr( $pattern, 1 );
		}

		return $pattern;
	}
}
