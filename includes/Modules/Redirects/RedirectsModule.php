<?php

namespace Smrk\Modules\Redirects;

use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Vlastní přesměrování adres — vlastní DB tabulka (indexovaný lookup, kontroluje se
 * na (skoro) každém requestu, options pole by na víc pravidel neškálovalo).
 */
class RedirectsModule extends AbstractModule {

	public const STATUS_CODES = array( 301, 302, 303, 307, 308, 410, 451 );

	/**
	 * Kódy bez cíle — adresa se nepřesměruje, jen vrátí stránku 404 s tímhle kódem.
	 */
	public const GONE_CODES = array( 410, 451 );

	public function slug(): string {
		return 'redirects';
	}

	public function label(): string {
		return __( 'Přesměrování', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Vlastní přesměrování adres (301/302/307, 410 a další).', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Přesměrování', 'smrk-toolkit' );
	}

	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );
		add_filter( 'allowed_redirect_hosts', array( $this, 'allow_configured_hosts' ) );
	}

	/**
	 * wp_safe_redirect() (viz maybe_redirect()) přesměruje jen na hosty z tohohle
	 * seznamu — jinak TIŠE spadne na admin_url() (bezpečnostní pojistka proti
	 * open-redirectu, viz wp_validate_redirect()). Bez tohohle filtru by tak
	 * jakékoliv pravidlo s cílem na jinou doménu (běžné např. při stěhování webu)
	 * nikdy nefungovalo a návštěvník by skončil v adminu. Cílové domény z pravidel
	 * jsou důvěryhodné — pravidla smí ukládat jen manage_options.
	 *
	 * @param array<int,string> $hosts
	 * @return array<int,string>
	 */
	public function allow_configured_hosts( array $hosts ): array {
		if ( ! $this->table_exists() ) {
			return $hosts;
		}

		global $wpdb;
		$targets = $wpdb->get_col( 'SELECT target FROM ' . $this->table_name() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table_name() je pevný interní název ($wpdb->prefix . 'smrk_redirects'), ne uživatelský vstup.

		foreach ( $targets as $target ) {
			$host = wp_parse_url( $target, PHP_URL_HOST );

			if ( $host ) {
				$hosts[] = $host;
			}
		}

		return array_values( array_unique( $hosts ) );
	}

	/**
	 * Doplní sloupec case_sensitive do tabulky vytvořené starší verzí (dbDelta je idempotentní).
	 */
	public function upgrade_schema(): void {
		if ( $this->table_exists() ) {
			$this->activate();
		}
	}

	public function activate(): void {
		global $wpdb;

		$table           = $this->table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			source VARCHAR(255) NOT NULL,
			target TEXT NOT NULL,
			status_code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
			is_regex TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			case_sensitive TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY source (source(191))
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Jiné pluginy řešící totéž — pokud běží spolu s tímhle modulem, mohly by se
	 * pravidla přebíjet nebo zdvojovat.
	 */
	public function conflicts(): array {
		return array(
			array(
				'label'  => 'Redirection',
				'active' => Conflicts::plugin_active( 'redirection/redirection.php' ),
			),
			array(
				'label'  => 'Safe Redirect Manager',
				'active' => Conflicts::plugin_active( 'safe-redirect-manager/safe-redirect-manager.php' ),
			),
		);
	}

	public function maybe_redirect(): void {
		if ( is_admin() ) {
			return;
		}

		$path = $this->current_path();

		if ( '' === $path || ! $this->table_exists() ) {
			return;
		}

		global $wpdb;
		$table = $this->table_name();

		// Porovnání v DB je podle kolace (typicky bez rozlišení velikosti písmen), proto se
		// kandidáti dofiltrují: pravidlo s case_sensitive musí sedět na znak přesně.
		$row        = null;
		$exact_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE source = %s AND is_regex = 0 ORDER BY id ASC", $path ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		foreach ( $exact_rows as $candidate ) {
			if ( empty( $candidate->case_sensitive ) || $candidate->source === $path ) {
				$row = $candidate;
				break;
			}
		}

		if ( ! $row ) {
			$regex_rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE is_regex = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			foreach ( $regex_rows as $candidate ) {
				$pattern = '#' . $candidate->source . '#';

				if ( @preg_match( $pattern, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
					// Cíl smí obsahovat zpětné reference ($1, $2...) na zachycené skupiny —
					// preg_replace() je vyřeší přímo v rámci nahrazení, žádná ruční substituce.
					$candidate->target = preg_replace( $pattern, $candidate->target, $path );
					$row                = $candidate;
					break;
				}
			}
		}

		if ( ! $row ) {
			return;
		}

		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits + 1 WHERE id = %d", $row->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( in_array( (int) $row->status_code, self::GONE_CODES, true ) ) {
			// 410/451: žádný cíl — šablona 404 s příslušným kódem.
			global $wp_query;
			$wp_query->set_404();
			status_header( (int) $row->status_code );
			nocache_headers();
			return;
		}

		wp_safe_redirect( $row->target, (int) $row->status_code );
		exit;
	}

	public function maybe_handle_save(): void {
		if ( ! $this->current_user_can_manage() ) {
			return;
		}

		if ( isset( $_POST['smrk_redirects_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_redirects_nonce'] ) ), 'smrk_redirects_add' )
		) {
			$this->handle_add();
		}

		if ( isset( $_GET['smrk_redirects_delete'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'smrk_redirects_delete' )
		) {
			$this->handle_delete( absint( $_GET['smrk_redirects_delete'] ) );
		}
	}

	private function handle_add(): void {
		check_admin_referer( 'smrk_redirects_add', 'smrk_redirects_nonce' );

		$source = isset( $_POST['smrk_redirects_source'] ) ? $this->normalize_source( sanitize_text_field( wp_unslash( $_POST['smrk_redirects_source'] ) ) ) : '';
		$target = isset( $_POST['smrk_redirects_target'] ) ? esc_url_raw( wp_unslash( $_POST['smrk_redirects_target'] ) ) : '';

		$status_code = isset( $_POST['smrk_redirects_status'] ) ? absint( $_POST['smrk_redirects_status'] ) : 301;
		$status_code = in_array( $status_code, self::STATUS_CODES, true ) ? $status_code : 301;
		$is_regex    = isset( $_POST['smrk_redirects_is_regex'] ) ? 1 : 0;
		$case_sens   = isset( $_POST['smrk_redirects_case_sensitive'] ) ? 1 : 0;

		if ( '' === $source || ( '' === $target && ! in_array( $status_code, self::GONE_CODES, true ) ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=smrk-redirects&smrk_error=1' ) );
			exit;
		}

		$this->insert_rule( $source, $target, $status_code, (bool) $is_regex, (bool) $case_sens );

		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-redirects' ) ) );
		exit;
	}

	private function handle_delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( $this->table_name(), array( 'id' => $id ), array( '%d' ) );

		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-redirects' ) ) );
		exit;
	}

	/**
	 * Uloží pravidlo (vstupy už musí být sanitizované, zdroj normalizovaný) — používá
	 * formulář i modul Import.
	 */
	public function insert_rule( string $source, string $target, int $status_code, bool $is_regex, bool $case_sensitive ): bool {
		global $wpdb;

		return false !== $wpdb->insert(
			$this->table_name(),
			array(
				'source'         => $source,
				'target'         => in_array( $status_code, self::GONE_CODES, true ) ? '' : $target,
				'status_code'    => $status_code,
				'is_regex'       => $is_regex ? 1 : 0,
				'case_sensitive' => $case_sensitive ? 1 : 0,
				'hits'           => 0,
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%d', '%d', '%d', '%s' )
		);
	}

	/**
	 * Existuje už pravidlo se stejným zdrojem (porovnání podle kolace DB)?
	 */
	public function rule_exists( string $source, bool $is_regex ): bool {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . $this->table_name() . ' WHERE source = %s AND is_regex = %d LIMIT 1', $source, $is_regex ? 1 : 0 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table_name() je pevný interní název.
	}

	public function normalize_source( string $source ): string {
		$source = trim( $source );
		$path   = wp_parse_url( $source, PHP_URL_PATH );

		if ( $path ) {
			$source = $path;
		}

		if ( '' === $source ) {
			return '';
		}

		if ( '/' !== $source[0] ) {
			$source = '/' . $source;
		}

		return '/' === $source ? $source : untrailingslashit( $source );
	}

	private function current_path(): string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = wp_parse_url( $request_uri, PHP_URL_PATH );

		if ( ! $path ) {
			return '';
		}

		return '/' === $path ? $path : untrailingslashit( $path );
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		global $wpdb;
		$rules = $wpdb->get_results( 'SELECT * FROM ' . $this->table_name() . ' ORDER BY id DESC' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table_name() je pevný interní název ($wpdb->prefix . 'smrk_redirects'), ne uživatelský vstup.

		$module = $this;
		$saved  = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$error  = isset( $_GET['smrk_error'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		include SMRK_PLUGIN_DIR . 'includes/Modules/Redirects/views/submenu.php';
	}

	/**
	 * "Vyzkoušet" má smysl jen pro pravidlo se skutečnou literální cestou —
	 * u regexu (is_regex) ale i u pravidla, které SICE má is_regex=0, ale zdroj
	 * i tak obsahuje regex metaznaky (typicky omylem uložené bez zaškrtnutí
	 * "chápat jako regulární výraz"), by odkaz vedl na nesmyslnou URL.
	 */
	public function can_test_source( \stdClass $rule ): bool {
		if ( ! empty( $rule->is_regex ) ) {
			return false;
		}

		return ! preg_match( '/[\^\$\(\)\[\]\{\}\|]/', $rule->source );
	}

	public function delete_url( int $id ): string {
		return wp_nonce_url(
			admin_url( 'admin.php?page=smrk-redirects&smrk_redirects_delete=' . $id ),
			'smrk_redirects_delete'
		);
	}

	private function table_name(): string {
		global $wpdb;

		return $wpdb->prefix . 'smrk_redirects';
	}

	/**
	 * Obrana proti fatálu na (skoro) každém front-end requestu, kdyby tabulka
	 * z nějakého důvodu neexistovala (např. activate() nikdy neproběhlo).
	 */
	private function table_exists(): bool {
		static $exists = null;

		if ( null === $exists ) {
			global $wpdb;
			$table  = $this->table_name();
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return $exists;
	}
}
