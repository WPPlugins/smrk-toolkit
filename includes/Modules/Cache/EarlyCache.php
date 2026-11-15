<?php

namespace Smrk\Modules\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Včasné vracení cache z drop-inu advanced-cache.php (viz CacheDropIn). Běží
 * hned po wp-config.php — před připojením k DB, pluginy i šablonou — takže
 * tady NESMÍ být žádná funkce WordPressu (get_option, home_url, sanitize_*...).
 * Nastavení čte z PHP souboru, který exportuje CacheDropIn::export_config().
 *
 * Obsluhuje jen to, co už dřív uložil CacheModule (ukládání zůstává ve WP):
 * request-level výjimky (metoda, cookies, host, parametry, vyloučené URL)
 * kontroluje sám, výjimky podle obsahu (404, vyhledávání, feed, košík...) řeší
 * to, že se takové stránky do cache vůbec neuloží. Při jakékoliv nejistotě
 * (chybí konfigurace, poškozený JSON, cizí host) nic nevrátí a WordPress
 * pokračuje normálně.
 *
 * Klíč souboru je stejný jako v CacheStorage (CacheStorage::key_for_url()
 * volá self::key_for_url()) a kanonická URL stejná jako CacheModule::current_url().
 */
final class EarlyCache {

	/**
	 * Verze formátu exportované konfigurace — při nesouladu drop-in nic nevrací.
	 */
	public const CONFIG_FORMAT = 1;

	/**
	 * Parametry, které se při hledání v cache ignorují (utm_* navíc podle prefixu).
	 */
	private const TRACKING_PARAMS = array( 'fbclid', 'gclid', 'msclkid' );

	/**
	 * Vstupní bod z drop-inu. Při HIT pošle soubor a skončí (exit), jinak se vrátí.
	 */
	public static function run( string $config_file ): void {
		if ( defined( 'SMRK_EARLY_CACHE_LOADED' ) ) {
			return;
		}

		define( 'SMRK_EARLY_CACHE_LOADED', true );

		if ( self::special_context() ) {
			return;
		}

		$config = self::load_config( $config_file );

		// Superglobály se jen porovnávají a hashují, nikam se nevypisují; decide() je validuje sám.
		$decision = self::decide( $config, $_SERVER, $_COOKIE, time() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		self::send( $decision, $config, $_SERVER ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
	}

	/**
	 * WP-CLI, cron, AJAX, XML-RPC, REST, administrace, instalace — WordPress běží normálně.
	 */
	private static function special_context(): bool {
		return 'cli' === PHP_SAPI
			|| ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX )
			|| ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| ( defined( 'WP_ADMIN' ) && WP_ADMIN ) || ( defined( 'WP_INSTALLING' ) && WP_INSTALLING );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function load_config( string $file ): ?array {
		if ( '' === $file || ! is_file( $file ) || ! is_readable( $file ) ) {
			return null;
		}

		try {
			$config = include $file;
		} catch ( \Throwable $e ) {
			return null; // poškozený soubor (např. napůl nahraný ručně) — WordPress pokračuje.
		}

		if ( ! is_array( $config ) || ( $config['format'] ?? null ) !== self::CONFIG_FORMAT ) {
			return null;
		}

		if ( ! empty( $config['cache_dir_relative'] ) && defined( 'WP_CONTENT_DIR' ) ) {
			$config['cache_dir'] = rtrim( WP_CONTENT_DIR, '/\\' ) . '/' . $config['cache_dir_relative'];
		}

		return $config;
	}

	/**
	 * Rozhodnutí bez vedlejších efektů (testovatelné).
	 *
	 * @param array<string,mixed>|null $config
	 * @param array<string,mixed>      $server
	 * @param array<string,mixed>      $cookies
	 * @return array{status:string, reason:?string, file:?string, content_type:?string}
	 */
	public static function decide( ?array $config, array $server, array $cookies, int $now ): array {
		$bypass = static function ( string $reason ): array {
			return array(
				'status'       => 'BYPASS',
				'reason'       => $reason,
				'file'         => null,
				'content_type' => null,
			);
		};

		if ( null === $config || empty( $config['home'] ) || empty( $config['cache_dir'] ) ) {
			return $bypass( 'no-config' );
		}

		if ( empty( $config['enabled'] ) ) {
			return $bypass( 'disabled' );
		}

		$method = isset( $server['REQUEST_METHOD'] ) && is_string( $server['REQUEST_METHOD'] ) ? strtoupper( $server['REQUEST_METHOD'] ) : '';

		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return $bypass( 'method' );
		}

		foreach ( array_keys( $cookies ) as $cookie_name ) {
			$cookie_name = (string) $cookie_name;

			// Vlastní název z wp-config.php (výchozí konstanty WordPress definuje až později).
			if ( 0 === strpos( $cookie_name, 'wordpress_logged_in_' ) || ( defined( 'LOGGED_IN_COOKIE' ) && LOGGED_IN_COOKIE === $cookie_name ) ) {
				return $bypass( 'logged-in' );
			}

			if ( 0 === strpos( $cookie_name, 'wp-postpass_' ) ) {
				return $bypass( 'password' );
			}

			if ( 0 === strpos( $cookie_name, 'comment_author_' ) ) {
				return $bypass( 'commenter' );
			}
		}

		$home = (string) $config['home'];

		if ( self::host_mismatch( $home, isset( $server['HTTP_HOST'] ) && is_string( $server['HTTP_HOST'] ) ? $server['HTTP_HOST'] : '' ) ) {
			return $bypass( 'host-mismatch' );
		}

		$request_uri = isset( $server['REQUEST_URI'] ) && is_string( $server['REQUEST_URI'] ) ? self::clean_request_uri( $server['REQUEST_URI'] ) : '/';
		$path        = (string) parse_url( $request_uri, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- drop-in běží bez WordPressu (wp_parse_url neexistuje).

		if ( self::is_system_path( $path ) ) {
			return $bypass( 'system-path' );
		}

		$query = (string) parse_url( $request_uri, PHP_URL_QUERY ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- viz výše.

		if ( '' !== $query && ! self::only_tracking_params( $query ) ) {
			return $bypass( 'query' );
		}

		if ( ! empty( $config['woocommerce_bypass_cart'] ) && isset( $cookies['woocommerce_items_in_cart'] ) && '0' !== $cookies['woocommerce_items_in_cart'] ) {
			return $bypass( 'woocommerce' );
		}

		if ( self::has_bypass_cookie( $cookies, (array) ( $config['bypass_cookies'] ?? array() ) ) ) {
			return $bypass( 'cookie' );
		}

		// Kanonická URL bez query (sledovací parametry se ignorují, jiné už vedly na bypass).
		$url = self::canonical_url( $home, (string) strtok( $request_uri, '?' ), self::is_ssl( $server ) );

		$url_path = (string) parse_url( $url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- viz výše.

		if ( self::path_excluded( $url_path, (array) ( $config['url_exclusions'] ?? array() ) ) ) {
			return $bypass( 'url-exclusion' );
		}

		$home_path = rtrim( (string) parse_url( $home, PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- viz výše.

		// Polylang s detekcí jazyka prohlížeče přesměrovává úvodní stránku — tu musí obsloužit WordPress.
		if ( ! empty( $config['bypass_home'] ) && in_array( rtrim( $path, '/' ), array( $home_path, $home_path . '/index.php' ), true ) ) {
			return $bypass( 'language-redirect' );
		}

		$entry = self::lookup( (string) $config['cache_dir'], $url, $now );

		if ( null === $entry ) {
			return array(
				'status'       => 'MISS',
				'reason'       => null,
				'file'         => null,
				'content_type' => null,
			);
		}

		return array(
			'status'       => 'HIT',
			'reason'       => null,
			'file'         => $entry['file'],
			'content_type' => $entry['content_type'],
		);
	}

	/**
	 * Stejná kontrola jako CacheStorage::get(): existuje .html i .json, JSON je
	 * pole, TTL z metadat nevypršelo, soubor jde číst.
	 *
	 * @return array{file:string, content_type:string}|null
	 */
	public static function lookup( string $cache_dir, string $url, int $now ): ?array {
		$key       = self::key_for_url( $url );
		$dir       = rtrim( $cache_dir, '/\\' ) . '/';
		$file      = $dir . $key . '.html';
		$meta_file = $dir . $key . '.json';

		if ( ! is_file( $file ) || ! is_file( $meta_file ) || ! is_readable( $file ) ) {
			return null;
		}

		$meta = json_decode( (string) file_get_contents( $meta_file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokální soubor, drop-in běží bez WordPressu.

		if ( ! is_array( $meta ) ) {
			return null;
		}

		$ttl = (int) ( $meta['ttl'] ?? 0 );

		if ( $ttl > 0 && ( $now - (int) ( $meta['created_at'] ?? 0 ) ) > $ttl ) {
			return null;
		}

		$content_type = (string) ( $meta['content_type'] ?? '' );

		if ( ! preg_match( '#^[a-z0-9.+-]+/[a-z0-9.+-]+(; ?charset=[a-z0-9_-]+)?$#i', $content_type ) ) {
			$content_type = 'text/html; charset=UTF-8';
		}

		return array(
			'file'         => $file,
			'content_type' => $content_type,
		);
	}

	public static function key_for_url( string $url ): string {
		return hash( 'sha256', $url );
	}

	/**
	 * Stejné skládání jako home_url( $request_uri ): schéma podle is_ssl(),
	 * jinak ze samotné adresy webu, a cesta připojená za home.
	 */
	public static function canonical_url( string $home, string $request_uri, bool $is_ssl ): string {
		$home = rtrim( $home, '/' );

		if ( $is_ssl ) {
			$home = (string) preg_replace( '#^\w+://#', 'https://', $home );
		}

		return '' === $request_uri ? $home : $home . '/' . ltrim( $request_uri, '/' );
	}

	/**
	 * Request URI jen se znaky, které propustí esc_url_raw() — bez mezer,
	 * řídicích znaků a HTML. Procentové kódování zůstává (různé URL nesmí
	 * splynout do jednoho klíče).
	 */
	public static function clean_request_uri( string $uri ): string {
		$uri = (string) preg_replace( '|[^a-z0-9\-~+_.?#=!&;,/:%@$\|*\'()\[\]\x80-\xff]|i', '', $uri );
		$uri = (string) strtok( $uri, '#' );

		return '/' . ltrim( $uri, '/' );
	}

	public static function is_ssl( array $server ): bool {
		$https = isset( $server['HTTPS'] ) && is_string( $server['HTTPS'] ) ? strtolower( $server['HTTPS'] ) : '';

		if ( 'on' === $https || '1' === $https ) {
			return true;
		}

		return isset( $server['SERVER_PORT'] ) && '443' === (string) $server['SERVER_PORT'];
	}

	public static function host_mismatch( string $home, string $incoming_host ): bool {
		$configured_host = strtolower( (string) parse_url( $home, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- viz decide().
		$incoming_host   = (string) preg_replace( '/:\d+$/', '', strtolower( trim( $incoming_host ) ) );

		return '' === $incoming_host || '' === $configured_host || $configured_host !== $incoming_host;
	}

	/**
	 * Administrace, přihlášení, REST, XML-RPC, cron a jiné PHP vstupy než index.php.
	 */
	public static function is_system_path( string $path ): bool {
		$path = strtolower( $path );

		if ( false !== strpos( $path, '/wp-admin' ) || false !== strpos( $path, '/wp-json/' ) || '/wp-json' === substr( $path, -8 ) ) {
			return true;
		}

		return '.php' === substr( $path, -4 ) && 'index.php' !== basename( $path );
	}

	public static function is_tracking_param( string $name ): bool {
		$name = strtolower( $name );

		return 0 === strpos( $name, 'utm_' ) || in_array( $name, self::TRACKING_PARAMS, true );
	}

	public static function only_tracking_params( string $query ): bool {
		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}

			$name = urldecode( (string) strtok( $pair, '=' ) );

			if ( ! self::is_tracking_param( $name ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param array<string,mixed> $cookies
	 * @param array<int,mixed>    $names
	 */
	public static function has_bypass_cookie( array $cookies, array $names ): bool {
		foreach ( $names as $cookie_name ) {
			$cookie_name = trim( (string) $cookie_name );

			if ( '' !== $cookie_name && isset( $cookies[ $cookie_name ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<int,mixed> $patterns Cesty, podporují wildcard *.
	 */
	public static function path_excluded( string $path, array $patterns ): bool {
		foreach ( $patterns as $pattern ) {
			$pattern = trim( (string) $pattern );

			if ( '' === $pattern ) {
				continue;
			}

			$regex = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#';

			if ( preg_match( $regex, $path ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Debug hlavička jen se zapnutými debug hlavičkami, nebo pro ověřovací
	 * požadavek z administrace (hlavička X-SMRK-Cache-Probe s tajným tokenem
	 * z konfigurace).
	 *
	 * @param array{status:string, reason:?string, file:?string, content_type:?string} $decision
	 * @param array<string,mixed>|null                                                $config
	 * @param array<string,mixed>                                                     $server
	 */
	private static function send( array $decision, ?array $config, array $server ): void {
		$probe = isset( $server['HTTP_X_SMRK_CACHE_PROBE'] ) && is_string( $server['HTTP_X_SMRK_CACHE_PROBE'] ) ? $server['HTTP_X_SMRK_CACHE_PROBE'] : '';
		$debug = null !== $config && ( ! empty( $config['debug_headers'] )
			|| ( '' !== $probe && ! empty( $config['probe_token'] ) && hash_equals( (string) $config['probe_token'], $probe ) ) );

		if ( $debug && ! headers_sent() ) {
			header( 'X-SMRK-Cache-Early: ' . $decision['status'] );

			if ( null !== $decision['reason'] ) {
				header( 'X-SMRK-Cache-Early-Reason: ' . $decision['reason'] );
			}
		}

		if ( 'HIT' !== $decision['status'] || null === $decision['file'] || headers_sent() ) {
			return;
		}

		if ( $debug ) {
			header( 'X-SMRK-Cache: HIT' );
		}

		header( 'Content-Type: ' . $decision['content_type'] );

		if ( 'HEAD' !== strtoupper( (string) ( $server['REQUEST_METHOD'] ?? '' ) ) ) {
			// Hotová HTML stránka uložená z výstupu šablony, posílá se beze změny přímo ze souboru.
			readfile( $decision['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- přímý stream cache souboru, drop-in běží bez WordPressu.
		}

		exit;
	}
}
