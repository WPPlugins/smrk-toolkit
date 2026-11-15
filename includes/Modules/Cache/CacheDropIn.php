<?php

namespace Smrk\Modules\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Drop-in WP_CONTENT_DIR/advanced-cache.php pro včasné vracení cache (EarlyCache)
 * a export nastavení, které drop-in potřebuje (uploads/smrk-cache/config.php —
 * drop-in nemá get_option).
 *
 * Drop-in je jen krátký stub se značkou SMRK a verzí: načte EarlyCache.php
 * z pluginu, jen když plugin i konfigurace existují (smazaný plugin = nic se
 * nevrací). Cizí advanced-cache.php (WP Rocket, WP Super Cache, W3TC...) se
 * nikdy nepřepíše ani nesmaže. WP_CACHE zapíná WpCacheSwitch (vlastní řádek ve
 * wp-config.php / .env v Bedrocku), co nejde zapsat, ukáže admin jako ruční postup.
 *
 * Zápis jde přes WP_Filesystem a jen metodou "direct" (stejně jako jinde
 * v jádru při zápisu bez FTP údajů) — když nejde, admin ukáže ruční instalaci.
 */
class CacheDropIn {

	public const MARKER = 'SMRK-TOOLKIT-ADVANCED-CACHE';

	private const PROBE_OPTION = 'smrk_cache_probe_token';

	private CacheStorage $storage;

	private WpCacheSwitch $wp_cache;

	public function __construct( CacheStorage $storage ) {
		$this->storage  = $storage;
		$this->wp_cache = new WpCacheSwitch();
	}

	public function wp_cache_switch(): WpCacheSwitch {
		return $this->wp_cache;
	}

	public function path(): string {
		return WP_CONTENT_DIR . '/advanced-cache.php';
	}

	public function config_path(): string {
		return $this->storage->dir() . 'config.php';
	}

	public static function supported(): bool {
		return ! is_multisite();
	}

	public static function wp_cache_enabled(): bool {
		return defined( 'WP_CACHE' ) && WP_CACHE;
	}

	/**
	 * Drop-in v tomhle requestu opravdu proběhl (WordPress ho načetl).
	 */
	public static function loaded(): bool {
		return defined( 'SMRK_EARLY_CACHE_LOADED' );
	}

	/**
	 * Očekávaný obsah drop-inu pro tenhle web. Cesty jsou relativní k WP_CONTENT_DIR,
	 * kde to jde (deploy do nové složky release je nerozbije).
	 */
	public function contents(): string {
		$early_file = $this->php_path_expression( trailingslashit( WP_PLUGIN_DIR ) . dirname( plugin_basename( SMRK_PLUGIN_FILE ) ) . '/includes/Modules/Cache/EarlyCache.php' );
		$config     = $this->php_path_expression( $this->config_path() );

		return '<?php' . "\n"
			. "/**\n"
			. ' * ' . self::MARKER . ' ' . SMRK_VERSION . "\n"
			. " *\n"
			. " * SMRK Toolkit — Cache Lite: včasné vracení stránek z cache (před startem WordPressu).\n"
			. " * Soubor vygeneroval plugin SMRK Toolkit, neupravuj ho ručně. Vypnutí: smaž tenhle soubor,\n"
			. " * nebo vypni modul Cache Lite (plugin ho smaže sám). Bez pluginu nebo jeho konfigurace nic nedělá.\n"
			. " */\n\n"
			. "defined( 'ABSPATH' ) || exit;\n\n"
			. '$smrk_early_cache_file   = ' . $early_file . ";\n"
			. '$smrk_early_cache_config = ' . $config . ";\n\n"
			. "if ( is_file( \$smrk_early_cache_file ) && is_file( \$smrk_early_cache_config ) ) {\n"
			. "\ttry {\n"
			. "\t\trequire_once \$smrk_early_cache_file;\n"
			. "\t\t\\Smrk\\Modules\\Cache\\EarlyCache::run( \$smrk_early_cache_config );\n"
			. "\t} catch ( \\Throwable \$smrk_early_cache_error ) {\n"
			. "\t\t// Chyba včasné cache nesmí shodit web — WordPress pokračuje normálně.\n"
			. "\t\tunset( \$smrk_early_cache_error );\n"
			. "\t}\n"
			. "}\n\n"
			. "unset( \$smrk_early_cache_file, \$smrk_early_cache_config );\n";
	}

	/**
	 * Cesta relativně k WP_CONTENT_DIR (null, když leží mimo) — drop-in ji skládá
	 * z WP_CONTENT_DIR, takže přežije deploy do nové složky release.
	 */
	private function relative_to_content_dir( string $path ): ?string {
		$path    = wp_normalize_path( $path );
		$content = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );

		return 0 === strpos( $path, $content ) ? substr( $path, strlen( $content ) ) : null;
	}

	private function php_path_expression( string $path ): string {
		$relative = $this->relative_to_content_dir( $path );

		if ( null !== $relative ) {
			return "WP_CONTENT_DIR . '/" . addcslashes( $relative, "'\\" ) . "'";
		}

		return var_export( wp_normalize_path( $path ), true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- bezpečný PHP literál cesty do drop-inu.
	}

	/**
	 * @return array{state:string, version:?string, foreign_label:?string}
	 */
	public function dropin_state(): array {
		$path = $this->path();

		if ( ! file_exists( $path ) ) {
			return array(
				'state'         => 'missing',
				'version'       => null,
				'foreign_label' => null,
			);
		}

		$current = (string) file_get_contents( $path, false, null, 0, 16384 );

		if ( false === strpos( $current, self::MARKER ) ) {
			return array(
				'state'         => 'foreign',
				'version'       => null,
				'foreign_label' => $this->foreign_label( $current ),
			);
		}

		$version = preg_match( '/' . self::MARKER . ' ([0-9A-Za-z.\-]+)/', $current, $m ) ? $m[1] : null;

		return array(
			'state'         => $current === $this->contents() ? 'installed' : 'outdated',
			'version'       => $version,
			'foreign_label' => null,
		);
	}

	private function foreign_label( string $contents ): string {
		$known = array(
			'WP Rocket'        => 'WP Rocket',
			'WP Super Cache'   => 'WP Super Cache',
			'W3 Total Cache'   => 'W3 Total Cache',
			'W3TC'             => 'W3 Total Cache',
			'LiteSpeed'        => 'LiteSpeed Cache',
			'WP Fastest Cache' => 'WP Fastest Cache',
			'WP-Optimize'      => 'WP-Optimize',
			'Cache Enabler'    => 'Cache Enabler',
			'Breeze'           => 'Breeze',
			'Hummingbird'      => 'Hummingbird',
		);

		foreach ( $known as $needle => $label ) {
			if ( false !== stripos( $contents, $needle ) ) {
				return $label;
			}
		}

		return __( 'neznámý plugin', 'smrk-toolkit' );
	}

	/**
	 * Celkový stav pro administraci.
	 *
	 * @return array{supported:bool, dropin:string, version:?string, foreign_label:?string, wp_cache:bool, wp_cache_owned:bool, wp_cache_check:string, wp_cache_target:string, bedrock:bool, loaded:bool, config:bool, cache_dir_writable:bool, dropin_writable:bool, path:string, config_path:string}
	 */
	public function status(): array {
		$dropin = $this->dropin_state();

		return array(
			'supported'          => self::supported(),
			'dropin'             => $dropin['state'],
			'version'            => $dropin['version'],
			'foreign_label'      => $dropin['foreign_label'],
			'wp_cache'           => self::wp_cache_enabled(),
			'wp_cache_owned'     => $this->wp_cache->owned(),
			'wp_cache_check'     => $this->wp_cache->check(),
			'wp_cache_target'    => $this->wp_cache->target_path(),
			'bedrock'            => WpCacheSwitch::bedrock(),
			'loaded'             => self::loaded(),
			'config'             => file_exists( $this->config_path() ),
			'cache_dir_writable' => wp_is_writable( $this->storage->dir() ),
			'dropin_writable'    => null !== $this->filesystem( dirname( $this->path() ) ),
			'path'               => $this->path(),
			'config_path'        => $this->config_path(),
		);
	}

	/**
	 * Zapíše drop-in, když chybí nebo je vlastní zastaralý. Cizí nepřepíše.
	 *
	 * @return string 'ok' | 'foreign' | 'unsupported' | 'not-writable'
	 */
	public function install(): string {
		if ( ! self::supported() ) {
			return 'unsupported';
		}

		$state = $this->dropin_state()['state'];

		if ( 'foreign' === $state ) {
			return 'foreign';
		}

		if ( 'installed' === $state ) {
			return 'ok';
		}

		$filesystem = $this->filesystem( dirname( $this->path() ) );

		if ( null === $filesystem || ! $filesystem->put_contents( $this->path(), $this->contents(), FS_CHMOD_FILE ) ) {
			return 'not-writable';
		}

		$this->invalidate_opcache( $this->path() );

		return 'ok';
	}

	/**
	 * Smaže drop-in, jen když nese značku SMRK.
	 */
	public function remove(): bool {
		$state = $this->dropin_state()['state'];

		if ( 'installed' !== $state && 'outdated' !== $state ) {
			return 'missing' === $state;
		}

		$filesystem = $this->filesystem( dirname( $this->path() ) );
		$removed    = null !== $filesystem ? $filesystem->delete( $this->path() ) : wp_delete_file_from_directory( $this->path(), WP_CONTENT_DIR );

		$this->invalidate_opcache( $this->path() );

		return (bool) $removed && ! file_exists( $this->path() );
	}

	/**
	 * Exportuje nastavení pro drop-in. Hodnoty jdou přes var_export() — soubor
	 * neobsahuje nic jiného než návrat pole.
	 *
	 * @param array<string,mixed> $config Konfigurace modulu (CacheModule::config()).
	 */
	public function export_config( array $config ): bool {
		if ( ! self::supported() ) {
			return false;
		}

		$this->storage->ensure_dir();

		$home = (string) get_option( 'home' );

		$data = array(
			'format'                  => EarlyCache::CONFIG_FORMAT,
			'version'                 => SMRK_VERSION,
			'enabled'                 => ! empty( $config['enabled'] ),
			'home'                    => $home,
			'cache_dir'               => wp_normalize_path( $this->storage->dir() ),
			'cache_dir_relative'      => $this->relative_to_content_dir( $this->storage->dir() ),
			'debug_headers'           => ! empty( $config['debug_headers'] ),
			'bypass_cookies'          => array_values( array_map( 'strval', (array) ( $config['bypass_cookies'] ?? array() ) ) ),
			'url_exclusions'          => array_values( array_map( 'strval', (array) ( $config['url_exclusions'] ?? array() ) ) ),
			'woocommerce_bypass_cart' => class_exists( 'WooCommerce' ) && ! empty( $config['woocommerce_bypass_cart'] ),
			'bypass_home'             => $this->polylang_detects_browser_language(),
			'probe_token'             => $this->probe_token(),
		);

		$contents = "<?php\n"
			. '// ' . self::MARKER . ' — nastavení Cache Lite pro drop-in advanced-cache.php. Generuje plugin, neupravuj.' . "\n"
			. "defined( 'ABSPATH' ) || exit;\n\n"
			. 'return ' . var_export( $data, true ) . ";\n"; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- bezpečný PHP literál exportované konfigurace.

		$path       = $this->config_path();
		$filesystem = $this->filesystem( dirname( $path ) );

		if ( null === $filesystem ) {
			return false;
		}

		// Atomicky přes dočasný soubor — drop-in nikdy nenačte napůl zapsanou konfiguraci.
		$tmp = $path . '.tmp-' . wp_generate_password( 8, false, false );

		if ( ! $filesystem->put_contents( $tmp, $contents, FS_CHMOD_FILE ) ) {
			return false;
		}

		if ( ! $filesystem->move( $tmp, $path, true ) ) {
			$filesystem->delete( $tmp );
			return false;
		}

		$this->invalidate_opcache( $path );

		return true;
	}

	public function remove_config(): void {
		$path = $this->config_path();

		if ( file_exists( $path ) ) {
			wp_delete_file( $path );
			$this->invalidate_opcache( $path );
		}
	}

	/**
	 * Vypnutí modulu / deaktivace pluginu — jen vlastní soubory a vlastní řádek WP_CACHE.
	 */
	public function uninstall(): void {
		$this->remove();
		$this->wp_cache->disable();
		$this->remove_config();
		delete_option( self::PROBE_OPTION );
	}

	/**
	 * Polylang s volbou „Zjistit jazyk prohlížeče“ přesměrovává úvodní stránku podle
	 * jazyka návštěvníka — tu drop-in neobslouží, rozhodne Polylang ve WordPressu.
	 */
	private function polylang_detects_browser_language(): bool {
		if ( ! defined( 'POLYLANG_VERSION' ) ) {
			return false;
		}

		$options = get_option( 'polylang' );

		return is_array( $options ) && ! empty( $options['browser'] );
	}

	private function probe_token(): string {
		$token = (string) get_option( self::PROBE_OPTION, '' );

		if ( '' === $token ) {
			$token = wp_generate_password( 32, false, false );
			update_option( self::PROBE_OPTION, $token, false );
		}

		return $token;
	}

	/**
	 * Testovací požadavek na úvodní stránku (dvakrát — první může cache teprve naplnit).
	 *
	 * @return array{result:string, header:string, checked_at:int}
	 */
	public function probe(): array {
		$url    = home_url( '/' );
		$header = '';

		for ( $i = 0; $i < 2; $i++ ) {
			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => 10,
					'redirection' => 0,
					'cookies'     => array(),
					'sslverify'   => false, // loopback na vlastní web (lokálně/za proxy často s vlastním certifikátem).
					'headers'     => array(
						'X-SMRK-Cache-Probe' => $this->probe_token(),
						'Cache-Control'      => 'no-cache',
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return array(
					'result'     => 'error',
					'header'     => $response->get_error_message(),
					'checked_at' => time(),
				);
			}

			$header = (string) wp_remote_retrieve_header( $response, 'x-smrk-cache-early' );
			$reason = (string) wp_remote_retrieve_header( $response, 'x-smrk-cache-early-reason' );

			if ( 'HIT' === $header ) {
				break;
			}

			if ( '' !== $reason ) {
				$header .= ' (' . $reason . ')';
			}
		}

		return array(
			'result'     => 'HIT' === $header ? 'hit' : ( '' === $header ? 'not-running' : 'miss' ),
			'header'     => $header,
			'checked_at' => time(),
		);
	}

	/**
	 * WP_Filesystem jen metodou "direct" (bez FTP údajů); jinak null = ruční instalace.
	 */
	private function filesystem( string $context ): ?\WP_Filesystem_Base {
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! is_dir( $context ) || ! wp_is_writable( $context ) || 'direct' !== get_filesystem_method( array(), $context ) ) {
			return null;
		}

		if ( ! WP_Filesystem( false, $context ) ) {
			return null;
		}

		global $wp_filesystem;

		return $wp_filesystem instanceof \WP_Filesystem_Base ? $wp_filesystem : null;
	}

	private function invalidate_opcache( string $path ): void {
		if ( function_exists( 'opcache_invalidate' ) && '' === (string) ini_get( 'opcache.restrict_api' ) ) {
			opcache_invalidate( $path, true );
		}
	}
}
