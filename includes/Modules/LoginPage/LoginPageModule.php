<?php

namespace Smrk\Modules\LoginPage;

use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Změna adresy přihlašovací stránky (security through obscurity). Bezpečnostně
 * nejcitlivější modul SMRK — bug tu může doslova zamknout admina ven z webu, takže
 * je navržený s výchozím "dělej nic": dokud admin sám nevyplní a neuloží validní
 * slug, modul nic neblokuje ani nefiltruje.
 *
 * Záměrně BEZ rewrite rules (add_rewrite_rule) — přímé porovnání cesty na
 * plugins_loaded je spolehlivější a nezávisí na tom, kdy/jestli proběhne
 * flush_rewrite_rules (klasický zdroj "najednou to přestalo fungovat" bugů
 * u podobných pluginů).
 */
class LoginPageModule extends AbstractModule {

	/**
	 * Cesty, které si admin jako vlastní slug nemůže zvolit — kolidovaly by
	 * s existujícími WP systémovými cestami.
	 */
	private const RESERVED_SLUGS = array( 'wp-admin', 'wp-login', 'wp-content', 'wp-includes', 'xmlrpc', 'wp-cron', 'feed', 'wp-json' );

	public function slug(): string {
		return 'login-page';
	}

	public function label(): string {
		return __( 'Login page', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Změna adresy přihlašovací stránky.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Login page', 'smrk-toolkit' );
	}

	public function register(): void {
		if ( Conflicts::has_active( $this->conflicts() ) ) {
			return; // jiný plugin už přihlášení přesouvá — nehádáme se s ním.
		}

		// Moduly se bootují až na `init` (priorita 20), takže `plugins_loaded` je tu
		// dávno za námi (hook přidaný se zpětně nespustí) — a slug by se nikdy neobsloužil,
		// zatímco filtr site_url už by odkazy na přihlášení přesměroval na mrtvou adresu.
		// `wp_loaded` je první bod po `init`, kde se ještě dá bezpečně vyrenderovat wp-login.php.
		add_action( 'wp_loaded', array( $this, 'handle_request' ), 0 );
		add_filter( 'site_url', array( $this, 'filter_site_url' ), 10, 4 );
		add_filter( 'network_site_url', array( $this, 'filter_site_url' ), 10, 3 );
		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );
	}

	public function conflicts(): array {
		return array(
			array(
				'label'  => 'WPS Hide Login',
				'active' => Conflicts::plugin_active( 'wps-hide-login/wps-hide-login.php' ),
			),
		);
	}

	/**
	 * Jediné místo, kde se skutečně něco děje — a jen pokud je slug nastavený.
	 */
	public function handle_request(): void {
		$slug = $this->login_slug();

		if ( '' === $slug ) {
			return; // bezpečný výchozí stav — nic nenastaveno, nic se neděje.
		}

		global $pagenow;

		if ( $this->is_login_request( $slug ) ) {
			$pagenow = 'wp-login.php'; // ať se WP i ostatní pluginy chovají, jako by šlo o skutečný login.
			nocache_headers(); // přihlašovací stránka se nesmí cachovat (ani prohlížečem, ani proxy).
			require ABSPATH . 'wp-login.php';
			exit;
		}

		if ( 'wp-login.php' === $pagenow ) {
			$this->render_404();
		}
	}

	/**
	 * @param mixed $blog_id
	 */
	public function filter_site_url( string $url, string $path, $scheme = null, $blog_id = null ): string {
		$slug = $this->login_slug();

		if ( '' === $slug || 0 !== strpos( $path, 'wp-login.php' ) ) {
			return $url;
		}

		$query = '';
		$q_pos = strpos( $path, '?' );

		if ( false !== $q_pos ) {
			$query = substr( $path, $q_pos );
		}

		// Bez hezkých odkazů nemusí server /slug přepsat na index.php — použijeme ?slug.
		if ( ! $this->pretty_permalinks() ) {
			$url = home_url( '/', is_string( $scheme ) ? $scheme : null ) . '?' . $slug;

			return '' === $query ? $url : $url . '&' . substr( $query, 1 );
		}

		return home_url( '/' . $slug . $query, is_string( $scheme ) ? $scheme : null );
	}

	private function pretty_permalinks(): bool {
		return '' !== (string) get_option( 'permalink_structure' );
	}

	/**
	 * Je aktuální požadavek přihlašovací stránka na vlastní adrese? Porovnává se cesta
	 * relativně k home_url() (WordPress v podadresáři, Bedrock), bez ohledu na velikost
	 * písmen a koncové lomítko.
	 */
	private function is_login_request( string $slug ): bool {
		if ( ! $this->pretty_permalinks() ) {
			return $this->relative_path() === '' && $this->has_query_key( $slug );
		}

		return strtolower( $this->relative_path() ) === strtolower( $slug );
	}

	private function has_query_key( string $slug ): bool {
		$query = isset( $_SERVER['QUERY_STRING'] ) ? sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) ) : '';

		foreach ( explode( '&', $query ) as $part ) {
			$key = strtolower( urldecode( (string) strtok( $part, '=' ) ) );

			if ( $key === strtolower( $slug ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Cesta požadavku bez cesty z home_url() a bez okrajových lomítek.
	 */
	private function relative_path(): string {
		$path = trim( rawurldecode( $this->current_path() ), '/' );
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );

		if ( '' !== $home ) {
			if ( strtolower( $path ) === strtolower( $home ) ) {
				return '';
			}

			if ( 0 === stripos( $path, $home . '/' ) ) {
				$path = substr( $path, strlen( $home ) + 1 );
			}
		}

		return $path;
	}

	private function render_404(): void {
		if ( function_exists( 'status_header' ) ) {
			status_header( 404 );
		}

		nocache_headers();

		wp_die(
			esc_html__( 'Stránka nenalezena.', 'smrk-toolkit' ),
			esc_html__( 'Stránka nenalezena', 'smrk-toolkit' ),
			array( 'response' => 404 )
		);
	}

	private function current_path(): string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = wp_parse_url( $request_uri, PHP_URL_PATH );

		if ( ! $path ) {
			return '';
		}

		return '/' === $path ? $path : untrailingslashit( $path );
	}

	public function maybe_handle_save(): void {
		if ( ! isset( $_POST['smrk_login_page_nonce'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_login_page_save', 'smrk_login_page_nonce' );

		$raw_slug = isset( $_POST['smrk_login_page_slug'] ) ? sanitize_text_field( wp_unslash( $_POST['smrk_login_page_slug'] ) ) : '';
		$raw_slug = trim( $raw_slug, "/ \t\n\r\0\x0B" );

		if ( '' === $raw_slug ) {
			// Prázdné pole = vypnout přesměrování (bezpečný stav), bez validace.
			$this->settings()->set_module_config( $this->slug(), array( 'slug' => '' ) );
			wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-login-page' ) ) );
			exit;
		}

		$error = $this->validate_slug( $raw_slug );

		if ( null !== $error ) {
			wp_safe_redirect( add_query_arg( 'smrk_error', rawurlencode( $error ), admin_url( 'admin.php?page=smrk-login-page' ) ) );
			exit;
		}

		$this->settings()->set_module_config( $this->slug(), array( 'slug' => sanitize_title( $raw_slug ) ) );

		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-login-page' ) ) );
		exit;
	}

	/**
	 * Vrátí chybovou hlášku, nebo null pokud je slug v pořádku.
	 */
	private function validate_slug( string $raw_slug ): ?string {
		$slug = sanitize_title( $raw_slug );

		if ( '' === $slug ) {
			return __( 'Zadaná adresa po očištění nedává platnou cestu.', 'smrk-toolkit' );
		}

		if ( in_array( $slug, self::RESERVED_SLUGS, true ) ) {
			return __( 'Tuhle adresu použít nelze — koliduje se systémovou cestou WordPressu.', 'smrk-toolkit' );
		}

		$existing = get_posts(
			array(
				'name'           => $slug,
				'post_type'      => 'any',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);

		if ( ! empty( $existing ) ) {
			return __( 'Tuhle adresu použít nelze — koliduje s existující stránkou/příspěvkem.', 'smrk-toolkit' );
		}

		return null;
	}

	/**
	 * Záchranná brzda: `define( 'SMRK_LOGIN_PAGE_DISABLE', true );` ve wp-config.php
	 * modul úplně vypne (wp-login.php funguje jako dřív), bez mazání pluginu.
	 */
	public function is_disabled_by_constant(): bool {
		return defined( 'SMRK_LOGIN_PAGE_DISABLE' ) && SMRK_LOGIN_PAGE_DISABLE;
	}

	public function login_slug(): string {
		if ( $this->is_disabled_by_constant() ) {
			return '';
		}

		$config = $this->settings()->module_config( $this->slug(), array( 'slug' => '' ) );

		return isset( $config['slug'] ) ? (string) $config['slug'] : '';
	}

	public function login_url(): string {
		$slug = $this->login_slug();

		if ( '' === $slug ) {
			return '';
		}

		return $this->pretty_permalinks() ? home_url( '/' . $slug ) : home_url( '/' ) . '?' . $slug;
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module = $this;
		$saved  = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$error  = isset( $_GET['smrk_error'] ) ? sanitize_text_field( wp_unslash( $_GET['smrk_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		include SMRK_PLUGIN_DIR . 'includes/Modules/LoginPage/views/submenu.php';
	}
}
