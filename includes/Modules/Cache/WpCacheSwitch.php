<?php

namespace Smrk\Modules\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zapnutí konstanty WP_CACHE pro drop-in advanced-cache.php — stejně jako to dělají
 * jiné cache pluginy (WP Rocket, WP Super Cache): vlastní řádek se značkou SMRK.
 *
 * - Klasický WordPress: `defined( 'WP_CACHE' ) || define( 'WP_CACHE', true );` ve wp-config.php
 *   nad řádek „That's all, stop editing“ (bez něj hned za `<?php`).
 * - Bedrock: `WP_CACHE=true` do .env, jen když config/application.php konstantu čte
 *   z env (`Config::define( 'WP_CACHE', env( 'WP_CACHE' ) ... )`). Samotný
 *   application.php je kód v gitu — ten se nemění, admin ukáže ruční postup.
 *
 * Cizí definici WP_CACHE v souboru nikdy nepřepíše. Definici jinde (dřív načtený
 * config) nepřebije — řádek je podmíněný, takže nehlásí warning a admin ukáže ruční krok.
 * Odebírá jen vlastní řádek se značkou. Zápis přes WP_Filesystem metodou "direct".
 */
class WpCacheSwitch {

	public const MARKER = 'SMRK-TOOLKIT-WP-CACHE';

	public static function bedrock(): bool {
		return class_exists( 'Roots\\WPConfig\\Config' );
	}

	/**
	 * wp-config.php tak, jak ho hledá wp-load.php (ABSPATH, nebo o složku výš).
	 */
	public static function wp_config_path(): string {
		if ( file_exists( ABSPATH . 'wp-config.php' ) ) {
			return ABSPATH . 'wp-config.php';
		}

		return dirname( ABSPATH ) . '/wp-config.php';
	}

	public static function application_config_path(): string {
		return dirname( ABSPATH, 2 ) . '/config/application.php';
	}

	public static function env_path(): string {
		return dirname( ABSPATH, 2 ) . '/.env';
	}

	/**
	 * Soubor, do kterého se WP_CACHE zapisuje na tomhle webu.
	 */
	public function target_path(): string {
		return self::bedrock() ? self::env_path() : self::wp_config_path();
	}

	/**
	 * WP_CACHE zapnul SMRK Toolkit (v cílovém souboru je jeho řádek).
	 */
	public function owned(): bool {
		$path = $this->target_path();

		return is_file( $path ) && false !== strpos( (string) file_get_contents( $path ), self::MARKER );
	}

	/**
	 * @return string 'ok' | 'defined-elsewhere' | 'bedrock-config' | 'not-writable'
	 */
	public function enable(): string {
		$plan = $this->plan();

		if ( 'write' !== $plan['result'] ) {
			return $plan['result'];
		}

		return $this->write( $plan['path'], $plan['contents'] ) ? 'ok' : 'not-writable';
	}

	/**
	 * Co by enable() udělal, bez zápisu — pro stav v administraci.
	 *
	 * @return string 'ok' (už zapnuto) | 'auto' (zapíše se automaticky) | 'defined-elsewhere' | 'bedrock-config' | 'not-writable'
	 */
	public function check(): string {
		$plan = $this->plan();

		if ( 'write' !== $plan['result'] ) {
			return $plan['result'];
		}

		return $this->can_write( $plan['path'] ) ? 'auto' : 'not-writable';
	}

	/**
	 * @return array{result:string, path:string, contents:string}
	 */
	private function plan(): array {
		$path = $this->target_path();
		$plan = array(
			'result'   => 'ok',
			'path'     => $path,
			'contents' => '',
		);

		if ( CacheDropIn::wp_cache_enabled() || $this->owned() ) {
			return $plan;
		}

		if ( self::bedrock() ) {
			$app = self::application_config_path();

			if ( ! is_file( $app ) || ! preg_match( "/Config::define\(\s*['\"]WP_CACHE['\"]\s*,\s*env\(\s*['\"]WP_CACHE['\"]/", (string) file_get_contents( $app ) ) ) {
				$plan['result'] = 'bedrock-config';
				return $plan;
			}
		}

		$contents = is_file( $path ) ? (string) file_get_contents( $path ) : '';

		if ( '' === $contents ) {
			$plan['result'] = 'not-writable';
			return $plan;
		}

		$updated = self::bedrock() ? self::add_to_env( $contents ) : self::add_to_wp_config( $contents );

		if ( null === $updated ) {
			$plan['result'] = 'defined-elsewhere';
			return $plan;
		}

		$plan['result']   = 'write';
		$plan['contents'] = $updated;

		return $plan;
	}

	/**
	 * Odebere jen vlastní řádek (wp-config.php i .env — web mohl mezitím přejít na Bedrock).
	 */
	public function disable(): void {
		foreach ( array_unique( array( self::wp_config_path(), self::env_path() ) ) as $path ) {
			if ( ! is_file( $path ) ) {
				continue;
			}

			$contents = (string) file_get_contents( $path );
			$updated  = self::remove_marked_lines( $contents );

			if ( $updated !== $contents ) {
				$this->write( $path, $updated );
			}
		}
	}

	/**
	 * Vloží define nad řádek „That's all, stop editing“, bez něj hned za úvodní `<?php`
	 * (vždy před načtením wp-settings.php). Null = WP_CACHE už v souboru je (cizí)
	 * nebo soubor nezačíná `<?php`.
	 */
	public static function add_to_wp_config( string $contents ): ?string {
		if ( preg_match( "/define\(\s*['\"]WP_CACHE['\"]/", $contents ) || 0 !== strpos( $contents, '<?php' ) ) {
			return null;
		}

		$line  = "defined( 'WP_CACHE' ) || define( 'WP_CACHE', true ); // " . self::MARKER . ' (SMRK Toolkit — Cache Lite)';
		$count = 0;
		$out   = preg_replace( "/^([^\n]*That's all, stop editing)/m", $line . "\n" . '$1', $contents, 1, $count );

		if ( 1 !== $count ) {
			$out = preg_replace( '/^(<\?php)[ \t]*\r?\n/', '$1' . "\n" . $line . "\n", $contents, 1, $count );
		}

		return 1 === $count ? $out : null;
	}

	/**
	 * Přidá WP_CACHE=true na konec .env. Null = proměnná už v .env je (cizí).
	 */
	public static function add_to_env( string $contents ): ?string {
		if ( preg_match( '/^\s*(export\s+)?WP_CACHE\s*=/m', $contents ) ) {
			return null;
		}

		return rtrim( $contents, "\r\n" ) . "\n\n# " . self::MARKER . " (SMRK Toolkit — Cache Lite)\nWP_CACHE=true\n";
	}

	public static function remove_marked_lines( string $contents ): string {
		$marker = preg_quote( self::MARKER, '/' );

		// .env: komentář se značkou + následující WP_CACHE=true (i prázdný řádek před ním).
		$contents = (string) preg_replace( '/(\r?\n)*# ' . $marker . '[^\n]*\n\s*WP_CACHE=true[ \t]*(\r?\n|$)/', "\n", $contents );

		// wp-config.php: celý řádek s define a značkou.
		return (string) preg_replace( "/^defined\( 'WP_CACHE' \) \|\| define\( 'WP_CACHE', true \); \/\/ " . $marker . "[^\n]*\r?\n/m", '', $contents );
	}

	private function can_write( string $path ): bool {
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		return wp_is_writable( $path ) && 'direct' === get_filesystem_method( array(), dirname( $path ) );
	}

	private function write( string $path, string $contents ): bool {
		$dir = dirname( $path );

		if ( ! $this->can_write( $path ) || ! WP_Filesystem( false, $dir ) ) {
			return false;
		}

		global $wp_filesystem;

		if ( ! $wp_filesystem instanceof \WP_Filesystem_Base ) {
			return false;
		}

		// Zachovat práva souboru (wp-config bývá 0400/0440/0600).
		$mode = fileperms( $path ) & 0777;

		if ( ! $wp_filesystem->put_contents( $path, $contents, $mode ? $mode : FS_CHMOD_FILE ) ) {
			return false;
		}

		if ( function_exists( 'opcache_invalidate' ) && '' === (string) ini_get( 'opcache.restrict_api' ) ) {
			opcache_invalidate( $path, true );
		}

		return true;
	}
}
