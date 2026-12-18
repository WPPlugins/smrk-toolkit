<?php
/**
 * Plugin Name:       SMRK Toolkit
 * Plugin URI:        https://toolkit.smrkstudio.cz
 * Description:       A free modular WordPress toolkit — content duplication, manual ordering, search & replace, SEO, admin notice cleanup, redirects, two-factor login, a security firewall with login protection, import from other plugins, Czech typography and more, each module switched on individually.
 * Version:           1.4.0
 * Requires at least: 6.9
 * Requires PHP:      8.0
 * Author:            SMRK studio
 * Author URI:        https://smrkstudio.cz
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smrk-toolkit
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SMRK_VERSION', '1.4.0' );
define( 'SMRK_PLUGIN_FILE', __FILE__ );
define( 'SMRK_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SMRK_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once SMRK_PLUGIN_DIR . 'includes/autoload.php';

add_action( 'plugins_loaded', array( \Smrk\Plugin::instance(), 'boot' ) );

if ( ! function_exists( 'smrk_nbsp' ) ) {
	/**
	 * Vloží nedělitelné mezery za jednopísmenné předložky/spojky. Funguje nezávisle na
	 * tom, jestli je modul "Čeština: zalomení" zapnutý — pro ruční použití
	 * v šabloně (např. u polí, která neprochází the_content/the_title filtry).
	 */
	function smrk_nbsp( string $html ): string {
		return \Smrk\Modules\CzechTypography\NbspFilter::process( $html );
	}
}

if ( ! function_exists( 'smrk_breadcrumbs' ) ) {
	/**
	 * Vrátí pole breadcrumb položek pro aktuální request — [ ['label'=>string,
	 * 'url'=>?string,'is_home'=>bool,'is_current'=>bool,'is_html'=>bool], ... ] —
	 * nezávisle na tom, jestli je modul Breadcrumbs zapnutý (config se čte přímo
	 * z uloženého nastavení, bez nastavení jsou rozumné výchozí hodnoty). Pokud
	 * běží Timber, je funkce navíc dostupná přímo v Twig (viz BreadcrumbsModule::add_twig_function()).
	 *
	 * is_html=true (jen u položky Domů ve "Vlastní HTML" režimu) znamená, že label
	 * je hotové důvěryhodné HTML (admin-authored, sanitizované přes svg_allowed_html())
	 * a má se vypsat BEZ escapování — v Twig přes filtr |raw, viz tab Dokumentace.
	 *
	 * @return array<int,array{label:string,url:?string,is_home:bool,is_current:bool,is_html:bool}>
	 */
	function smrk_breadcrumbs(): array {
		return ( new \Smrk\Modules\Breadcrumbs\BreadcrumbsModule() )->build_trail();
	}
}

if ( ! function_exists( 'smrk_breadcrumbs_separator' ) ) {
	/**
	 * Nakonfigurovaný oddělovač (Breadcrumbs → tab Oddělovač) jako hotové HTML —
	 * v šabloně vypsat mezi jednotlivými položkami smrk_breadcrumbs() (v Twig přes
	 * filtr |raw, ať se HTML nezaescapuje — text mode je uvnitř funkce už escapovaný).
	 */
	function smrk_breadcrumbs_separator(): string {
		return ( new \Smrk\Modules\Breadcrumbs\BreadcrumbsModule() )->separator();
	}
}

if ( ! class_exists( 'SMRK_Cache' ) ) {
	/**
	 * Veřejné API pro ostatní SMRK pluginy/moduly (Cookies lišta, SEO...),
	 * ať mohou vyvolat invalidaci cache BEZ tvrdé závislosti na
	 * modulu Cache Lite — SMRK_Cache::purge_all()/purge_url() fungují bezpečně
	 * i když je modul vypnutý nebo cache prázdná (no-op). Alternativa bez
	 * jakékoliv závislosti vůbec: do_action( 'smrk_cache_purge' ).
	 */
	class SMRK_Cache {
		public static function purge_all(): void {
			( new \Smrk\Modules\Cache\CacheModule() )->purge_all();
		}

		public static function purge_url( string $url ): void {
			( new \Smrk\Modules\Cache\CacheModule() )->purge_url( $url );
		}
	}
}

register_activation_hook( SMRK_PLUGIN_FILE, array( \Smrk\Plugin::class, 'activate' ) );
register_deactivation_hook( SMRK_PLUGIN_FILE, array( \Smrk\Plugin::class, 'deactivate' ) );
