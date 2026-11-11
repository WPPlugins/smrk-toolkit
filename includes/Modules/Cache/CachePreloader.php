<?php

namespace Smrk\Modules\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Preload URL po dávkách přes WP-Cron — jeden dlouhý HTTP request by
 * neúnosně blokoval, a "všechno najednou" by zbytečně zatížilo server.
 * Každá dávka pošle pár neblokujících requestů na vlastní web (viz
 * process_batch()) — samotné doručení stránky pak normálně projde přes
 * CacheModule::maybe_serve_or_start_buffer() a zapíše cache úplně stejně,
 * jako by tam přišel reálný návštěvník.
 *
 * Seznam URL se hledá postupně: nativní WP sitemapa, pak nejběžnější SEO
 * pluginy (Yoast, RankMath/AIOSEO/mnoho dalších používá /sitemap.xml) — ty
 * nativní sitemapu typicky VYPÍNAJÍ ve prospěch vlastní, takže spoléhat jen
 * na /wp-sitemap.xml by na většině reálných webů preload potichu vrátilo 0
 * URL. Když selže i tohle, poslední záchrana je přímý výpis veřejného
 * obsahu přes WP_Query — preload tak funguje i bez jakékoliv sitemapy.
 */
class CachePreloader {

	private const QUEUE_OPTION = 'smrk_cache_preload_queue';
	private const CRON_HOOK    = 'smrk_cache_preload_batch';
	private const BATCH_SIZE   = 10;
	private const BATCH_DELAY  = 5; // sekund mezi dávkami

	private const SITEMAP_CANDIDATES = array(
		'/wp-sitemap.xml',    // nativní WP (5.5+)
		'/sitemap_index.xml', // Yoast SEO
		'/sitemap.xml',       // RankMath, AIOSEO a řada dalších
	);

	private const CONTENT_FALLBACK_LIMIT = 500;

	public function register(): void {
		add_action( self::CRON_HOOK, array( $this, 'process_batch' ) );
	}

	/**
	 * @return int Počet URL zařazených do fronty.
	 */
	public function start(): int {
		$urls = $this->collect_sitemap_urls();

		update_option( self::QUEUE_OPTION, $urls, false );

		if ( ! empty( $urls ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 1, self::CRON_HOOK );
		}

		return count( $urls );
	}

	public function process_batch(): void {
		$queue = get_option( self::QUEUE_OPTION, array() );

		if ( empty( $queue ) || ! is_array( $queue ) ) {
			return;
		}

		$batch = array_splice( $queue, 0, self::BATCH_SIZE );

		foreach ( $batch as $url ) {
			wp_remote_get(
				(string) $url,
				array(
					'timeout'   => 10,
					'blocking'  => false,
					'sslverify' => false,
				)
			);
		}

		update_option( self::QUEUE_OPTION, $queue, false );

		if ( ! empty( $queue ) ) {
			wp_schedule_single_event( time() + self::BATCH_DELAY, self::CRON_HOOK );
		}
	}

	public function queue_remaining(): int {
		$queue = get_option( self::QUEUE_OPTION, array() );

		return is_array( $queue ) ? count( $queue ) : 0;
	}

	public function is_running(): bool {
		return $this->queue_remaining() > 0;
	}

	/**
	 * @return array<int,string>
	 */
	private function collect_sitemap_urls(): array {
		foreach ( self::SITEMAP_CANDIDATES as $path ) {
			$urls = $this->collect_from_sitemap_index( home_url( $path ) );

			if ( ! empty( $urls ) ) {
				return $urls;
			}
		}

		return $this->collect_from_content();
	}

	/**
	 * @return array<int,string>
	 */
	private function collect_from_sitemap_index( string $index_url ): array {
		$response = wp_remote_get( $index_url, array( 'timeout' => 15 ) );

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		$parsed = $this->extract_locs( wp_remote_retrieve_body( $response ) );

		// Malý web může mít rovnou "listovou" sitemapu (jen <url><loc>, žádný
		// index) — v tom případě použij nalezené adresy přímo.
		if ( ! empty( $parsed['urls'] ) ) {
			return array_values( array_unique( $parsed['urls'] ) );
		}

		if ( empty( $parsed['sitemaps'] ) ) {
			return array();
		}

		$urls = array();

		foreach ( $parsed['sitemaps'] as $sub_url ) {
			$sub_response = wp_remote_get( $sub_url, array( 'timeout' => 15 ) );

			if ( is_wp_error( $sub_response ) || 200 !== (int) wp_remote_retrieve_response_code( $sub_response ) ) {
				continue;
			}

			$sub_parsed = $this->extract_locs( wp_remote_retrieve_body( $sub_response ) );
			$urls       = array_merge( $urls, $sub_parsed['urls'] );
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * Poslední záchrana, když žádná sitemapa nikde neodpovídá (nebo je
	 * prázdná) — přímý výpis veřejného obsahu přes WP_Query, ať preload
	 * funguje i bez SEO pluginu/nativní sitemapy. Omezeno na
	 * CONTENT_FALLBACK_LIMIT nejnověji upravených záznamů (ty jsou k
	 * prohřátí nejcennější), ne celý web najednou.
	 *
	 * @return array<int,string>
	 */
	private function collect_from_content(): array {
		$urls = array( home_url( '/' ) );

		$post_types = array_values( get_post_types( array( 'public' => true, 'exclude_from_search' => false ) ) );

		if ( empty( $post_types ) ) {
			return $urls;
		}

		$post_ids = get_posts(
			array(
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => self::CONTENT_FALLBACK_LIMIT,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		foreach ( $post_ids as $post_id ) {
			$permalink = get_permalink( $post_id );

			if ( $permalink ) {
				$urls[] = $permalink;
			}
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * @return array{urls:array<int,string>, sitemaps:array<int,string>}
	 */
	private function extract_locs( string $xml ): array {
		$empty = array( 'urls' => array(), 'sitemaps' => array() );

		if ( '' === trim( $xml ) ) {
			return $empty;
		}

		$previous_setting = libxml_use_internal_errors( true );
		$doc               = simplexml_load_string( $xml );
		libxml_use_internal_errors( $previous_setting );

		if ( ! $doc ) {
			return $empty;
		}

		$urls = array();

		foreach ( $doc->url ?? array() as $entry ) {
			$urls[] = (string) $entry->loc;
		}

		$sitemaps = array();

		foreach ( $doc->sitemap ?? array() as $entry ) {
			$sitemaps[] = (string) $entry->loc;
		}

		return array( 'urls' => $urls, 'sitemaps' => $sitemaps );
	}
}
