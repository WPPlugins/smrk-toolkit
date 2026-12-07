<?php

namespace Smrk\Modules\Cache;

use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Full-page HTML cache — žádné CSS/JS/image optimalizace, jen ukládání
 * vyrenderovaného HTML na disk (viz CacheStorage) a jeho servírování při
 * další návštěvě stejné URL. Hákuje se na template_redirect (priorita 0,
 * co nejdřív) — POZDĚJI než jádro naparsuje hlavní query (potřeba pro
 * is_404()/is_search()/is_feed()), ale STÁLE PŘED renderem šablony, takže
 * cache HIT ušetří kompletní theme render i DB dotazy k obsahu.
 *
 * Priorita: správně cachovat → správně invalidovat → nikdy necachovat
 * dynamický obsah → minimální overhead. Kde si nejsme jistí bezpečností
 * (přihlášený uživatel, cizí Host hlavička, WooCommerce košík...), vždy
 * raději bypass než riskovat servírování špatného/soukromého obsahu.
 */
class CacheModule extends AbstractModule {

	private const SWEEP_CRON_HOOK = 'smrk_cache_sweep_expired';

	private const PROBE_TRANSIENT = 'smrk_cache_early_probe';

	private CacheStorage $storage;
	private CachePreloader $preloader;
	private CacheDropIn $dropin;

	public function __construct() {
		$this->storage   = new CacheStorage();
		$this->preloader = new CachePreloader();
		$this->dropin    = new CacheDropIn( $this->storage );
	}

	public function slug(): string {
		return 'cache';
	}

	public function label(): string {
		return __( 'Cache Lite', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Lehká full-page HTML cache — bezpečné cachování, automatická invalidace, žádné CSS/JS/image optimalizace.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Cache Lite', 'smrk-toolkit' );
	}

	public function activate(): void {
		$this->storage->ensure_dir();

		if ( ! wp_next_scheduled( self::SWEEP_CRON_HOOK ) ) {
			wp_schedule_event( time(), 'daily', self::SWEEP_CRON_HOOK );
		}

		$this->sync_dropin();
	}

	public function deactivate(): void {
		wp_clear_scheduled_hook( self::SWEEP_CRON_HOOK );

		$this->dropin->uninstall();
		delete_transient( self::PROBE_TRANSIENT );
	}

	/**
	 * Zapíše/aktualizuje drop-in advanced-cache.php (cizí nepřepíše), exportuje
	 * jeho konfiguraci a zapne WP_CACHE (WpCacheSwitch). Volá se při zapnutí
	 * modulu, uložení nastavení a aktualizaci pluginu.
	 *
	 * @return array{dropin:string, wp_cache:string} Výsledky CacheDropIn::install() a WpCacheSwitch::enable().
	 */
	public function sync_dropin(): array {
		$this->dropin->export_config( $this->config() );
		delete_transient( self::PROBE_TRANSIENT );

		$dropin = $this->dropin->install();

		return array(
			'dropin'   => $dropin,
			// S cizím nebo chybějícím drop-inem WP_CACHE nezapínat — nic by to nepřineslo.
			'wp_cache' => 'ok' === $dropin ? $this->dropin->wp_cache_switch()->enable() : 'skipped',
		);
	}

	/**
	 * Jen re-export konfigurace (změna adresy webu, zapnutí WooCommerce/Polylangu...).
	 */
	public function export_dropin_config(): void {
		$this->dropin->export_config( $this->config() );
	}

	public function maybe_export_after_plugin_change( string $plugin ): void {
		// Deaktivace samotného SMRK Toolkit: soubory už uklidil deactivation hook.
		if ( plugin_basename( SMRK_PLUGIN_FILE ) === $plugin ) {
			return;
		}

		$this->export_dropin_config();
	}

	public function dropin(): CacheDropIn {
		return $this->dropin;
	}

	public function conflicts(): array {
		$foreign = $this->dropin->dropin_state();

		return array(
			array( 'label' => 'WP Super Cache', 'active' => Conflicts::plugin_active( 'wp-super-cache/wp-cache.php' ) ),
			array( 'label' => 'W3 Total Cache', 'active' => Conflicts::plugin_active( 'w3-total-cache/w3-total-cache.php' ) ),
			array( 'label' => 'WP Rocket', 'active' => Conflicts::plugin_active( 'wp-rocket/wp-rocket.php' ) ),
			array( 'label' => 'LiteSpeed Cache', 'active' => Conflicts::plugin_active( 'litespeed-cache/litespeed-cache.php' ) ),
			array( 'label' => 'WP Fastest Cache', 'active' => Conflicts::plugin_active( 'wp-fastest-cache/wpFastestCache.php' ) ),
			array(
				/* translators: %s: název pluginu, kterému patří advanced-cache.php */
				'label'  => sprintf( __( 'advanced-cache.php (%s)', 'smrk-toolkit' ), (string) $foreign['foreign_label'] ),
				'active' => 'foreign' === $foreign['state'],
			),
		);
	}

	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_serve_or_start_buffer' ), 0 );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_menu' ), 90 );
		add_action( 'admin_init', array( $this, 'maybe_handle_actions' ) );
		add_action( self::SWEEP_CRON_HOOK, array( $this->storage, 'sweep_expired' ) );
		add_action( 'update_option_home', array( $this, 'export_dropin_config' ) );
		add_action( 'activated_plugin', array( $this, 'maybe_export_after_plugin_change' ) );
		add_action( 'deactivated_plugin', array( $this, 'maybe_export_after_plugin_change' ) );
		add_action( 'update_option_polylang', array( $this, 'export_dropin_config' ) );

		$this->preloader->register();
		( new CacheInvalidator( $this ) )->register();
	}

	/**
	 * @return array{enabled:bool, ttl_hours:int, debug_headers:bool, bypass_cookies:array<int,string>, url_exclusions:array<int,string>, woocommerce_bypass_cart:bool, browser_enabled:bool, auto_preload_after_purge:bool}
	 */
	public function config(): array {
		return $this->settings()->module_config(
			$this->slug(),
			array(
				'enabled'                  => true,
				'ttl_hours'                => 24,
				'debug_headers'            => false,
				'bypass_cookies'           => array(),
				'url_exclusions'           => array(),
				'woocommerce_bypass_cart'  => false,
				'browser_enabled'          => true,
				'auto_preload_after_purge' => false,
			)
		);
	}

	// ------------------------------------------------------------------
	// Servírování / ukládání
	// ------------------------------------------------------------------

	public function maybe_serve_or_start_buffer(): void {
		$reason = $this->bypass_reason();

		if ( null !== $reason ) {
			$this->maybe_send_debug_headers( 'BYPASS', $reason );
			return;
		}

		$cached = $this->storage->get( $this->current_url() );

		if ( null !== $cached ) {
			$this->maybe_send_debug_headers( 'HIT' );
			header( 'Content-Type: ' . $cached['content_type'] );
			// Hotová HTML stránka uložená z výstupu šablony (wp_template_enhancement_output_buffer),
			// posílá se beze změny přímo ze souboru — nic se neskládá z proměnných ani vstupu.
			readfile( $cached['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- přímý stream cache souboru, WP_Filesystem by ho musel načíst do paměti.
			exit;
		}

		$this->maybe_send_debug_headers( 'MISS' );

		// Standardní output buffer jádra (WP 6.9+) pro celou šablonu — jádro ho
		// otevře před načtením šablony a samo zavře, plugin jen filtruje hotové HTML.
		add_filter( 'wp_template_enhancement_output_buffer', array( $this, 'save_and_return_buffer' ), PHP_INT_MAX );
	}

	public function save_and_return_buffer( string $buffer ): string {
		if ( '' === trim( $buffer ) ) {
			return $buffer; // prázdný výstup (chyba/redirect uprostřed renderu) se neukládá.
		}

		if ( function_exists( 'http_response_code' ) && http_response_code() && http_response_code() >= 400 ) {
			return $buffer;
		}

		$config = $this->config();
		$ttl    = max( 0, (int) $config['ttl_hours'] ) * HOUR_IN_SECONDS;

		// Komentář se ukládá jako SOUČÁST cachovaného HTML (ne až při
		// servírování) — na dalších HIT jen ukáže, KDY byla tahle konkrétní
		// kopie vygenerována, beze změny na každém requestu.
		$buffer .= "\n<!-- SMRK Cache Lite: stránka cachována " . current_time( 'Y-m-d H:i:s' ) . " -->\n";

		$this->storage->set( $this->current_url(), $buffer, $ttl, 'text/html; charset=' . get_bloginfo( 'charset' ) );

		return $buffer;
	}

	/**
	 * Kanonická URL pro účely cache — VŽDY z home_url() (nastavení webu), NE
	 * z $_SERVER['HTTP_HOST'] — jinak by šlo přes podvrženou Host hlavičku
	 * "otrávit" cache pro reálnou doménu (klasický Host header cache
	 * poisoning). host_mismatch() navíc takové requesty rovnou bypassuje.
	 */
	public function current_url(): string {
		// Stejné čištění jako v drop-inu (EarlyCache) — klíč cache musí sedět. Na rozdíl
		// od sanitize_text_field() nemaže procentové kódování (/str%C3%A1nka/ ≠ /strnka/).
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? EarlyCache::clean_request_uri( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- čistí EarlyCache::clean_request_uri() (znaky jako esc_url_raw()).

		return home_url( $request_uri );
	}

	private function request_path(): string {
		return (string) wp_parse_url( $this->current_url(), PHP_URL_PATH );
	}

	private function bypass_reason(): ?string {
		if ( empty( $this->config()['enabled'] ) ) {
			return 'disabled';
		}

		if ( 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET' ) ) {
			return 'method';
		}

		if ( is_user_logged_in() ) {
			return 'logged-in';
		}

		if ( $this->host_mismatch() ) {
			return 'host-mismatch';
		}

		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || false !== strpos( $this->request_path(), '/wp-json/' ) ) {
			return 'rest-api';
		}

		if ( is_preview() ) {
			return 'preview';
		}

		if ( is_404() ) {
			return '404';
		}

		if ( is_search() ) {
			return 'search';
		}

		if ( is_feed() ) {
			return 'feed';
		}

		$wc_reason = $this->woocommerce_bypass_reason();

		if ( null !== $wc_reason ) {
			return $wc_reason;
		}

		// Stejně jako drop-in: návštěvník s heslem k příspěvku nebo komentující (předvyplněný
		// formulář s jeho jménem a e-mailem) nesmí dostat ani uložit sdílenou kopii.
		foreach ( array_keys( $_COOKIE ) as $cookie_name ) {
			if ( 0 === strpos( (string) $cookie_name, 'wp-postpass_' ) ) {
				return 'password';
			}

			if ( 0 === strpos( (string) $cookie_name, 'comment_author_' ) ) {
				return 'commenter';
			}
		}

		if ( $this->has_bypass_cookie() ) {
			return 'cookie';
		}

		if ( $this->url_excluded() ) {
			return 'url-exclusion';
		}

		return null;
	}

	private function host_mismatch(): bool {
		$configured_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$incoming_host    = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) : '';
		$incoming_host    = (string) preg_replace( '/:\d+$/', '', $incoming_host );

		return '' === $incoming_host || '' === $configured_host || $configured_host !== $incoming_host;
	}

	private function woocommerce_bypass_reason(): ?string {
		if ( isset( $_GET['add-to-cart'] ) || isset( $_GET['wc-ajax'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return 'woocommerce';
		}

		if ( ! class_exists( 'WooCommerce' ) ) {
			return null;
		}

		if ( ( function_exists( 'is_cart' ) && is_cart() )
			|| ( function_exists( 'is_checkout' ) && is_checkout() )
			|| ( function_exists( 'is_account_page' ) && is_account_page() )
		) {
			return 'woocommerce';
		}

		if ( ! empty( $this->config()['woocommerce_bypass_cart'] ) && $this->cart_has_items() ) {
			return 'woocommerce';
		}

		return null;
	}

	/**
	 * "woocommerce_items_in_cart" je oficiální WooCommerce cookie určená
	 * přesně pro tenhle účel (cache pluginy si podle ní ověří, jestli je
	 * košík neprázdný, BEZ nutnosti bootovat WC()->cart / session na každém
	 * requestu — to by cachi samo o sobě zbytečně prodražilo).
	 */
	private function cart_has_items(): bool {
		return isset( $_COOKIE['woocommerce_items_in_cart'] ) && '0' !== $_COOKIE['woocommerce_items_in_cart'];
	}

	private function has_bypass_cookie(): bool {
		return EarlyCache::has_bypass_cookie( $_COOKIE, $this->config()['bypass_cookies'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- jen se zjišťuje existence klíčů.
	}

	private function url_excluded(): bool {
		return EarlyCache::path_excluded( $this->request_path(), $this->config()['url_exclusions'] );
	}

	private function maybe_send_debug_headers( string $status, ?string $reason = null ): void {
		if ( empty( $this->config()['debug_headers'] ) || headers_sent() ) {
			return;
		}

		header( 'X-SMRK-Cache: ' . $status );

		if ( null !== $reason ) {
			header( 'X-SMRK-Cache-Reason: ' . $reason );
		}
	}

	// ------------------------------------------------------------------
	// Veřejné API (SMRK_Cache — viz smrk.php — je tenký wrapper kolem tohohle)
	// ------------------------------------------------------------------

	public function purge_all(): void {
		$this->storage->purge_all();
	}

	/**
	 * Pro DELIBERÁTNÍ, uživatelem vyžádané kompletní promazání (admin bar,
	 * tlačítko "Promazat vše") — na rozdíl od purge_all() volané automaticky
	 * z CacheInvalidator (kde by preload po každé jednotlivé invalidaci byl
	 * zbytečně nákladný) tahle varianta respektuje nastavení
	 * "auto_preload_after_purge" a rovnou znovu naplní cache.
	 */
	public function purge_all_and_maybe_preload(): void {
		$this->purge_all();

		if ( ! empty( $this->config()['auto_preload_after_purge'] ) ) {
			$this->start_preload();
		}
	}

	public function purge_url( string $url ): void {
		$this->storage->purge_url( $url );
	}

	/**
	 * @param array<int,string> $urls
	 */
	public function purge_urls( array $urls ): void {
		$this->storage->purge_urls( $urls );
	}

	public function start_preload(): int {
		return $this->preloader->start();
	}

	public function preload_remaining(): int {
		return $this->preloader->queue_remaining();
	}

	public function stats(): array {
		return $this->storage->stats();
	}

	public function browse( int $limit = 200 ): array {
		return $this->storage->browse( $limit );
	}

	public function woocommerce_active(): bool {
		return class_exists( 'WooCommerce' );
	}

	// ------------------------------------------------------------------
	// Admin bar
	// ------------------------------------------------------------------

	/**
	 * Top-level uzel je rovnou klikatelný "Promazat cache" (ne jen rozbalovací
	 * menu) — nejčastější akce na jeden klik. Rozbalení navíc nabídne odkaz
	 * do nastavení a (kde dává smysl) purge jen aktuální stránky.
	 */
	public function add_admin_bar_menu( \WP_Admin_Bar $admin_bar ): void {
		if ( ! $this->current_user_can_manage() ) {
			return;
		}

		$admin_bar->add_node(
			array(
				'id'    => 'smrk-cache',
				'title' => __( 'Promazat cache', 'smrk-toolkit' ),
				'href'  => $this->purge_all_url(),
			)
		);

		$admin_bar->add_node(
			array(
				'id'     => 'smrk-cache-settings',
				'parent' => 'smrk-cache',
				'title'  => __( 'Nastavení Cache Lite', 'smrk-toolkit' ),
				'href'   => admin_url( 'admin.php?page=smrk-cache' ),
			)
		);

		$purge_page_url = $this->contextual_purge_page_url();

		if ( null !== $purge_page_url ) {
			$admin_bar->add_node(
				array(
					'id'     => 'smrk-cache-purge-page',
					'parent' => 'smrk-cache',
					'title'  => __( 'Promazat cache této stránky', 'smrk-toolkit' ),
					'href'   => $purge_page_url,
				)
			);
		}
	}

	/**
	 * Na frontendu = aktuální URL. V adminu na detailu příspěvku/stránky/CPT
	 * (post.php?action=edit) = permalink TOHO příspěvku, ať jde promazat jeho
	 * frontend cache rovnou z editace, ne až po přechodu na web.
	 */
	private function contextual_purge_page_url(): ?string {
		if ( ! is_admin() ) {
			return $this->build_purge_page_url( $this->current_url() );
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && 'post' === $screen->base && isset( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$permalink = get_permalink( absint( $_GET['post'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( $permalink ) {
				return $this->build_purge_page_url( $permalink );
			}
		}

		return null;
	}

	private function purge_all_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=smrk_cache_purge_all&redirect_to=' . rawurlencode( $this->current_admin_return_url() ) ), 'smrk_cache_purge_all' );
	}

	private function build_purge_page_url( string $url ): string {
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=smrk_cache_purge_page&url=' . rawurlencode( $url ) . '&redirect_to=' . rawurlencode( $this->current_admin_return_url() ) ),
			'smrk_cache_purge_page'
		);
	}

	/**
	 * Kam se vrátit po akci z admin baru — na frontendu zpátky na tu samou
	 * stránku, v adminu zpátky na tu samou admin obrazovku (ne vždy na
	 * Nastavení Cache Lite), ať třeba purge z detailu příspěvku nezahodí
	 * rozdělanou editaci.
	 */
	private function current_admin_return_url(): string {
		if ( ! is_admin() ) {
			return $this->current_url();
		}

		global $pagenow;

		$query = isset( $_SERVER['QUERY_STRING'] ) ? sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) ) : '';

		return admin_url( $pagenow . ( '' !== $query ? '?' . $query : '' ) );
	}

	// ------------------------------------------------------------------
	// admin_init / admin-post — formuláře a admin bar akce
	// ------------------------------------------------------------------

	public function maybe_handle_actions(): void {
		add_action( 'admin_post_smrk_cache_purge_all', array( $this, 'handle_admin_bar_purge_all' ) );
		add_action( 'admin_post_smrk_cache_purge_page', array( $this, 'handle_admin_bar_purge_page' ) );

		if ( ! $this->current_user_can_manage() ) {
			return;
		}

		if ( isset( $_POST['smrk_cache_settings_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_cache_settings_nonce'] ) ), 'smrk_cache_settings' )
		) {
			$this->handle_save_settings();
		}

		if ( isset( $_POST['smrk_cache_purge_all_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_cache_purge_all_nonce'] ) ), 'smrk_cache_purge_all_form' )
		) {
			$this->purge_all_and_maybe_preload();
			$this->redirect_back( array( 'smrk_cache_purged' => '1' ) );
		}

		if ( isset( $_POST['smrk_cache_preload_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_cache_preload_nonce'] ) ), 'smrk_cache_preload' )
		) {
			$queued = $this->start_preload();
			$this->redirect_back( array( 'smrk_cache_preload_started' => (string) $queued ) );
		}

		if ( isset( $_POST['smrk_cache_dropin_install_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_cache_dropin_install_nonce'] ) ), 'smrk_cache_dropin_install' )
		) {
			$result = $this->sync_dropin();

			// Rovnou ověřit (testovací request už načte zapsaný wp-config i drop-in).
			if ( 'ok' === $result['dropin'] && 'ok' === $result['wp_cache'] ) {
				set_transient( self::PROBE_TRANSIENT, $this->dropin->probe(), DAY_IN_SECONDS );
			}

			$this->redirect_back(
				array(
					'smrk_cache_dropin'   => $result['dropin'],
					'smrk_cache_wp_cache' => $result['wp_cache'],
				)
			);
		}

		if ( isset( $_POST['smrk_cache_dropin_remove_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_cache_dropin_remove_nonce'] ) ), 'smrk_cache_dropin_remove' )
		) {
			$result = $this->dropin->remove() ? 'removed' : 'remove-failed';
			delete_transient( self::PROBE_TRANSIENT );
			$this->redirect_back( array( 'smrk_cache_dropin' => $result ) );
		}

		if ( isset( $_POST['smrk_cache_dropin_probe_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_cache_dropin_probe_nonce'] ) ), 'smrk_cache_dropin_probe' )
		) {
			$this->export_dropin_config();
			set_transient( self::PROBE_TRANSIENT, $this->dropin->probe(), DAY_IN_SECONDS );
			$this->redirect_back( array( 'smrk_cache_probed' => '1' ) );
		}

		if ( isset( $_GET['smrk_cache_delete_entry'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'smrk_cache_delete_entry' )
		) {
			$this->storage->delete_by_key( sanitize_text_field( wp_unslash( $_GET['smrk_cache_delete_entry'] ) ) );
			$this->redirect_back( array( 'smrk_cache_purged' => '1' ) );
		}
	}

	public function handle_admin_bar_purge_all(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_cache_purge_all' );

		$this->purge_all_and_maybe_preload();
		$this->admin_post_redirect_back();
	}

	public function handle_admin_bar_purge_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_cache_purge_page' );

		if ( isset( $_GET['url'] ) ) {
			$this->purge_url( esc_url_raw( wp_unslash( $_GET['url'] ) ) );
		}

		$this->admin_post_redirect_back();
	}

	/**
	 * @return array{result:string, header:string, checked_at:int}|null
	 */
	public function last_probe(): ?array {
		$probe = get_transient( self::PROBE_TRANSIENT );

		return is_array( $probe ) ? $probe : null;
	}

	/**
	 * Volá se jen z handle_admin_bar_purge_*() po ověření nonce a oprávnění.
	 */
	private function admin_post_redirect_back(): void {
		$redirect_to = isset( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : home_url( '/' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		wp_safe_redirect( $redirect_to );
		exit;
	}

	private function handle_save_settings(): void {
		check_admin_referer( 'smrk_cache_settings', 'smrk_cache_settings_nonce' );

		$config = array(
			'enabled'                 => isset( $_POST['smrk_cache_enabled'] ),
			'ttl_hours'                => isset( $_POST['smrk_cache_ttl_hours'] ) ? absint( $_POST['smrk_cache_ttl_hours'] ) : 24,
			'debug_headers'            => isset( $_POST['smrk_cache_debug_headers'] ),
			'bypass_cookies'           => $this->lines_to_array( isset( $_POST['smrk_cache_bypass_cookies'] ) ? sanitize_textarea_field( wp_unslash( $_POST['smrk_cache_bypass_cookies'] ) ) : '' ),
			'url_exclusions'           => $this->lines_to_array( isset( $_POST['smrk_cache_url_exclusions'] ) ? sanitize_textarea_field( wp_unslash( $_POST['smrk_cache_url_exclusions'] ) ) : '' ),
			'woocommerce_bypass_cart'  => isset( $_POST['smrk_cache_woocommerce_bypass_cart'] ),
			'browser_enabled'          => isset( $_POST['smrk_cache_browser_enabled'] ),
			'auto_preload_after_purge' => isset( $_POST['smrk_cache_auto_preload_after_purge'] ),
		);

		$this->settings()->set_module_config( $this->slug(), $config );
		$this->sync_dropin();

		$this->redirect_back( array( 'smrk_saved' => '1' ) );
	}

	/**
	 * @param string|array $raw
	 * @return array<int,string>
	 */
	private function lines_to_array( string $raw ): array {
		$lines = preg_split( '/[\r\n]+/', $raw ) ?: array();

		return array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'trim', $lines ) ) ) );
	}

	private function redirect_back( array $args ): void {
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=smrk-cache' ) ) );
		exit;
	}

	public function delete_entry_url( string $key ): string {
		return wp_nonce_url( admin_url( 'admin.php?page=smrk-cache&smrk_cache_delete_entry=' . rawurlencode( $key ) ), 'smrk_cache_delete_entry' );
	}

	// ------------------------------------------------------------------
	// Render
	// ------------------------------------------------------------------

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module   = $this;
		$config   = $this->config();
		$stats    = $this->stats();
		$entries  = ! empty( $config['browser_enabled'] ) ? $this->browse( 200 ) : array();
		$preload_remaining = $this->preload_remaining();
		$early             = $this->dropin->status();
		$early_probe       = $this->last_probe();

		// Drop-in i WP_CACHE nastavil plugin sám (zapnutí modulu, aktualizace) — ověřit hned, ať admin nemusí klikat.
		if ( null === $early_probe && 'installed' === $early['dropin'] && $early['wp_cache'] ) {
			$early_probe = $this->dropin->probe();
			set_transient( self::PROBE_TRANSIENT, $early_probe, DAY_IN_SECONDS );
		}
		$early_contents    = $this->dropin->contents();

		include SMRK_PLUGIN_DIR . 'includes/Modules/Cache/views/submenu.php';
	}
}
