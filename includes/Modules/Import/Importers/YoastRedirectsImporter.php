<?php

namespace Smrk\Modules\Import\Importers;

use Smrk\Modules\Import\ImportResult;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Přesměrování z Yoast SEO Premium — option wpseo-premium-redirects-base, u starších
 * verzí wpseo-premium-redirects-export-plain / -export-regex. Yoast porovnává
 * bez ohledu na velikost písmen a zdroj ukládá bez úvodního lomítka.
 */
class YoastRedirectsImporter extends AbstractRedirectImporter {

	/**
	 * @var array<int,array{origin:string,url:string,type:int,format:string}>|null
	 */
	private ?array $items = null;

	public function id(): string {
		return 'yoast-redirects';
	}

	public function label(): string {
		return 'Yoast SEO Premium';
	}

	public function source_plugins(): array {
		return array(
			'wordpress-seo-premium/wp-seo-premium.php',
		);
	}

	public function description(): string {
		return __( 'Přesměrování (prostá i regex) včetně 410 a 451.', 'smrk-toolkit' );
	}

	public function count(): int {
		return count( $this->items() );
	}

	public function import_batch( int $offset, int $limit, ImportResult $result, bool $dry_run ): int {
		$items = array_slice( $this->items(), $offset, $limit );

		foreach ( $items as $item ) {
			$is_regex = 'regex' === $item['format'];
			$source   = $is_regex ? $this->anchor_without_slash( $item['origin'] ) : $item['origin'];

			$this->add_rule( $result, $dry_run, $source, $item['url'], $item['type'], $is_regex, false );
		}

		return count( $items );
	}

	/**
	 * @return array<int,array{origin:string,url:string,type:int,format:string}>
	 */
	private function items(): array {
		if ( null !== $this->items ) {
			return $this->items;
		}

		$this->items = array();
		$base        = get_option( 'wpseo-premium-redirects-base' );

		if ( is_array( $base ) && $base ) {
			foreach ( $base as $redirect ) {
				if ( is_array( $redirect ) && isset( $redirect['origin'] ) ) {
					$this->items[] = array(
						'origin' => (string) $redirect['origin'],
						'url'    => (string) ( $redirect['url'] ?? '' ),
						'type'   => (int) ( $redirect['type'] ?? 301 ),
						'format' => (string) ( $redirect['format'] ?? 'plain' ),
					);
				}
			}

			return $this->items;
		}

		foreach ( array( 'plain', 'regex' ) as $format ) {
			$export = get_option( 'wpseo-premium-redirects-export-' . $format );

			foreach ( is_array( $export ) ? $export : array() as $origin => $redirect ) {
				$this->items[] = array(
					'origin' => (string) $origin,
					'url'    => (string) ( $redirect['url'] ?? '' ),
					'type'   => (int) ( $redirect['type'] ?? 301 ),
					'format' => $format,
				);
			}
		}

		return $this->items;
	}
}
