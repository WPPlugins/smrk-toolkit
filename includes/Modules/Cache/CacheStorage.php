<?php

namespace Smrk\Modules\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Souborové úložiště cache v uploads/smrk-cache/ — jeden .html (vyrenderovaný
 * obsah) + jeden .json (metadata: url, cesta, content-type, TTL, čas vzniku)
 * na URL. Klíč souboru je sha256 hash celé (kanonické, viz CacheModule::current_url())
 * URL — hash výstup je vždy jen [a-f0-9], takže znemožňuje path traversal
 * i kolizi dvou různých URL na stejný soubor.
 */
class CacheStorage {

	private const STATS_TRANSIENT = 'smrk_cache_stats';

	public function dir(): string {
		$upload_dir = wp_upload_dir();

		return trailingslashit( $upload_dir['basedir'] ) . 'smrk-cache/';
	}

	public function ensure_dir(): void {
		$dir = $this->dir();

		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		if ( ! file_exists( $dir . 'index.php' ) ) {
			file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		// Apache: zabraň spuštění .php souborů i výpisu adresáře. Na Nginx
		// (kde se .htaccess neuplatní) je hlavní obranou proti listing/spuštění
		// samotný web server config — cache soubory jsou navíc jen .html/.json,
		// žádné .php se sem nikdy nezapisuje.
		if ( ! file_exists( $dir . '.htaccess' ) ) {
			file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				$dir . '.htaccess',
				"# SMRK Cache — cache soubory nesmí být spustitelné jako PHP.\n<FilesMatch \"\\.php$\">\nRequire all denied\n</FilesMatch>\nOptions -Indexes\n"
			);
		}
	}

	/**
	 * Stejný výpočet používá drop-in advanced-cache.php (EarlyCache) — neměnit jen tady.
	 */
	public function key_for_url( string $url ): string {
		return EarlyCache::key_for_url( $url );
	}

	private function file_path( string $key ): string {
		return $this->dir() . $key . '.html';
	}

	private function meta_path( string $key ): string {
		return $this->dir() . $key . '.json';
	}

	/**
	 * Platný (neexpirovaný) záznam cache. Obsah se nevrací jako řetězec —
	 * CacheModule soubor rovnou streamuje přes readfile().
	 *
	 * @return array{file:string, content_type:string, created_at:int}|null
	 */
	public function get( string $url ): ?array {
		$key       = $this->key_for_url( $url );
		$file      = $this->file_path( $key );
		$meta_file = $this->meta_path( $key );

		if ( ! file_exists( $file ) || ! file_exists( $meta_file ) ) {
			return null;
		}

		$meta = json_decode( (string) file_get_contents( $meta_file ), true );

		if ( ! is_array( $meta ) ) {
			return null;
		}

		$ttl = (int) ( $meta['ttl'] ?? 0 );

		if ( $ttl > 0 && ( time() - (int) ( $meta['created_at'] ?? 0 ) ) > $ttl ) {
			return null; // expirováno — návštěvníkovi se nikdy nesmí servírovat.
		}

		if ( ! is_readable( $file ) ) {
			return null;
		}

		return array(
			'file'         => $file,
			'content_type' => (string) ( $meta['content_type'] ?? 'text/html; charset=UTF-8' ),
			'created_at'   => (int) ( $meta['created_at'] ?? 0 ),
		);
	}

	/**
	 * Atomický zápis (dočasný soubor + rename) — souběžné requesty na stejnou
	 * URL tak nikdy neuvidí napůl zapsaný .html soubor.
	 */
	public function set( string $url, string $html, int $ttl, string $content_type ): void {
		$this->ensure_dir();

		$key      = $this->key_for_url( $url );
		$tmp_file = $this->file_path( $key ) . '.tmp-' . wp_generate_password( 8, false, false );

		if ( false === file_put_contents( $tmp_file, $html ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return;
		}

		rename( $tmp_file, $this->file_path( $key ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomický přesun tmp -> cíl v cache adresáři, ať čtenář nikdy neuvidí napůl zapsaný .html (viz docblock výše).

		file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$this->meta_path( $key ),
			(string) wp_json_encode(
				array(
					'url'          => $url,
					'path'         => (string) wp_parse_url( $url, PHP_URL_PATH ),
					'content_type' => $content_type,
					'ttl'          => $ttl,
					'created_at'   => time(),
				)
			)
		);

		delete_transient( self::STATS_TRANSIENT );
	}

	public function delete_by_key( string $key ): void {
		$key = basename( $key ); // obrana proti path traversal, i kdyby klíč nešel z key_for_url().

		foreach ( array( $this->file_path( $key ), $this->meta_path( $key ) ) as $path ) {
			if ( file_exists( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}

	public function purge_url( string $url ): void {
		$this->purge_urls( array( $url ) );
	}

	/**
	 * Smaže cache pro víc URL najednou. Přesné klíče se mažou přímo, query-string
	 * varianty (např. ?utm_source=...) mají jiný hash, ale stejnou uloženou "path"
	 * v metadatech — ty se dohledají JEDNÍM průchodem adresáře pro všechny URL
	 * (dřív se procházel celý adresář zvlášť pro každou URL, na velkém webu
	 * to přes timeout, viz #329). Soubor se dekóduje jen tehdy, když jeho
	 * surový obsah path obsahuje.
	 *
	 * @param array<int,string> $urls
	 */
	public function purge_urls( array $urls ): void {
		$needles = array();

		foreach ( array_unique( $urls ) as $url ) {
			$this->delete_by_key( $this->key_for_url( $url ) );

			$path = (string) wp_parse_url( $url, PHP_URL_PATH );

			$needles[ $path ] = '"path":' . wp_json_encode( $path ); // stejný zápis jako v set().
		}

		if ( $needles ) {
			foreach ( $this->meta_files() as $meta_file ) {
				$raw = (string) file_get_contents( $meta_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

				foreach ( $needles as $path => $needle ) {
					if ( false === strpos( $raw, $needle ) ) {
						continue;
					}

					$meta = json_decode( $raw, true );

					if ( is_array( $meta ) && ( $meta['path'] ?? null ) === (string) $path ) {
						$this->delete_by_key( basename( $meta_file, '.json' ) );
						break;
					}
				}
			}
		}

		delete_transient( self::STATS_TRANSIENT );
	}

	public function purge_all(): void {
		foreach ( glob( $this->dir() . '*.html' ) ?: array() as $file ) {
			wp_delete_file( $file );
		}

		foreach ( $this->meta_files() as $file ) {
			wp_delete_file( $file );
		}

		delete_transient( self::STATS_TRANSIENT );
	}

	/**
	 * Denní úklid expirovaných záznamů (viz CacheModule::SWEEP_CRON_HOOK) —
	 * bez tohohle by mrtvé soubory nad TTL na disku zůstávaly navždy a kazily
	 * i statistiky (počet/velikost).
	 */
	public function sweep_expired(): void {
		foreach ( $this->meta_files() as $meta_file ) {
			$meta = json_decode( (string) file_get_contents( $meta_file ), true );

			if ( ! is_array( $meta ) ) {
				continue;
			}

			$ttl = (int) ( $meta['ttl'] ?? 0 );

			if ( $ttl > 0 && ( time() - (int) ( $meta['created_at'] ?? 0 ) ) > $ttl ) {
				$this->delete_by_key( basename( $meta_file, '.json' ) );
			}
		}

		delete_transient( self::STATS_TRANSIENT );
	}

	/**
	 * @return array<int,string>
	 */
	private function meta_files(): array {
		return glob( $this->dir() . '*.json' ) ?: array();
	}

	/**
	 * @return array{count:int, size:int, oldest:?int, newest:?int}
	 */
	public function stats(): array {
		$cached = get_transient( self::STATS_TRANSIENT );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$count  = 0;
		$size   = 0;
		$oldest = null;
		$newest = null;

		foreach ( $this->meta_files() as $meta_file ) {
			$meta = json_decode( (string) file_get_contents( $meta_file ), true );

			if ( ! is_array( $meta ) ) {
				continue;
			}

			$html_file = $this->dir() . basename( $meta_file, '.json' ) . '.html';

			if ( ! file_exists( $html_file ) ) {
				continue;
			}

			++$count;
			$size       += (int) filesize( $html_file );
			$created_at  = (int) ( $meta['created_at'] ?? 0 );

			if ( null === $oldest || $created_at < $oldest ) {
				$oldest = $created_at;
			}

			if ( null === $newest || $created_at > $newest ) {
				$newest = $created_at;
			}
		}

		$stats = compact( 'count', 'size', 'oldest', 'newest' );

		set_transient( self::STATS_TRANSIENT, $stats, MINUTE_IN_SECONDS );

		return $stats;
	}

	/**
	 * Náhled pro cache browser — nejnovější N záznamů, ne celý (potenciálně
	 * obrovský) adresář najednou.
	 *
	 * @return array<int, array{url:string, path:string, size:int, created_at:int}>
	 */
	public function browse( int $limit = 200 ): array {
		$entries = array();

		foreach ( $this->meta_files() as $meta_file ) {
			$meta = json_decode( (string) file_get_contents( $meta_file ), true );

			if ( ! is_array( $meta ) ) {
				continue;
			}

			$html_file = $this->dir() . basename( $meta_file, '.json' ) . '.html';

			if ( ! file_exists( $html_file ) ) {
				continue;
			}

			$entries[] = array(
				'key'        => basename( $meta_file, '.json' ),
				'url'        => (string) ( $meta['url'] ?? '' ),
				'path'       => (string) ( $meta['path'] ?? '' ),
				'size'       => (int) filesize( $html_file ),
				'created_at' => (int) ( $meta['created_at'] ?? 0 ),
			);
		}

		usort(
			$entries,
			static function ( array $a, array $b ): int {
				return $b['created_at'] <=> $a['created_at'];
			}
		);

		return array_slice( $entries, 0, $limit );
	}
}
