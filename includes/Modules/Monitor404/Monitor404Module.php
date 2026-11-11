<?php

namespace Smrk\Modules\Monitor404;

use Smrk\Support\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Přehled a sledování chyb 404 na webu — vlastní DB tabulka (stejný důvod jako
 * u Redirects: kontroluje/zapisuje se na front-end requestech, options pole
 * by na objem nezáznamů neškálovalo). Atomický upsert (ON DUPLICATE KEY UPDATE)
 * přes unikátní klíč na url, ať dva souběžné requesty na stejnou adresu
 * nevytvoří dva řádky místo navýšení počtu zásahů.
 */
class Monitor404Module extends AbstractModule {

	/**
	 * Běžný šum (favicon, well-known probes...), který se defaultně vůbec nezaznamenává.
	 */
	private const DEFAULT_IGNORE_PREFIXES = array(
		'/favicon.ico',
		'/apple-touch-icon',
		'/robots.txt',
		'/.well-known/',
	);

	/**
	 * Chybějící obrázek je skoro vždy jen chybějící soubor v uploads (např. na
	 * lokále/stagingu bez syncnutých médií, nebo smazaná příloha) — ne rozbitý
	 * odkaz na stránku, který by dávalo smysl řešit redirectem.
	 */
	private const IGNORED_EXTENSIONS = array(
		'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'ico', 'bmp',
	);

	public function slug(): string {
		return 'monitor-404';
	}

	public function label(): string {
		return __( 'Monitor 404', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Přehled a sledování chyb 404 na webu.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Monitor 404', 'smrk-toolkit' );
	}

	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_log_404' ), 20 );
		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );
	}

	public function activate(): void {
		global $wpdb;

		$table           = $this->table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			url VARCHAR(255) NOT NULL,
			referrer VARCHAR(255) NOT NULL DEFAULT '',
			user_agent VARCHAR(255) NOT NULL DEFAULT '',
			hits BIGINT UNSIGNED NOT NULL DEFAULT 1,
			ignored TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			first_seen DATETIME NOT NULL,
			last_seen DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY url (url(191))
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	public function maybe_log_404(): void {
		if ( is_admin() || ! is_404() || ! $this->table_exists() ) {
			return;
		}

		$path = $this->current_path();

		if ( '' === $path || $this->is_ignored_by_default( $path ) || $this->has_ignored_extension( $path ) ) {
			return;
		}

		global $wpdb;
		$table = $this->table_name();
		// GMT, ne site-local čas — view stránka porovnává přes human_time_diff()
		// proti time() (vždy UTC); ukládat site-local by způsobilo posun o časové
		// pásmo webu (např. "2 hodiny zpět" hned po skutečném vzniku záznamu).
		$now = current_time( 'mysql', true );

		$referrer   = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (url, referrer, user_agent, hits, ignored, first_seen, last_seen)
				VALUES (%s, %s, %s, 1, 0, %s, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referrer = VALUES(referrer), user_agent = VALUES(user_agent)",
				$path,
				$referrer,
				mb_substr( $user_agent, 0, 250 ),
				$now,
				$now
			)
		);
	}

	private function is_ignored_by_default( string $path ): bool {
		foreach ( self::DEFAULT_IGNORE_PREFIXES as $prefix ) {
			if ( 0 === strpos( $path, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	private function has_ignored_extension( string $path ): bool {
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

		return '' !== $ext && in_array( $ext, self::IGNORED_EXTENSIONS, true );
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
		if ( ! $this->current_user_can_manage() ) {
			return;
		}

		if ( isset( $_GET['smrk_404_ignore'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'smrk_404_ignore' )
		) {
			global $wpdb;
			$wpdb->update( $this->table_name(), array( 'ignored' => 1 ), array( 'id' => absint( $_GET['smrk_404_ignore'] ) ) );
			$this->redirect_back();
		}

		if ( isset( $_GET['smrk_404_restore'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'smrk_404_restore' )
		) {
			global $wpdb;
			$wpdb->update( $this->table_name(), array( 'ignored' => 0 ), array( 'id' => absint( $_GET['smrk_404_restore'] ) ) );
			$this->redirect_back();
		}

		if ( isset( $_GET['smrk_404_delete'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'smrk_404_delete' )
		) {
			global $wpdb;
			$wpdb->delete( $this->table_name(), array( 'id' => absint( $_GET['smrk_404_delete'] ) ) );
			$this->redirect_back();
		}

		if ( isset( $_POST['smrk_404_clear_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_404_clear_nonce'] ) ), 'smrk_404_clear' )
		) {
			global $wpdb;
			$wpdb->query( 'TRUNCATE TABLE ' . $this->table_name() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$this->redirect_back();
		}
	}

	private function redirect_back(): void {
		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-monitor-404' ) ) );
		exit;
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module        = $this;
		$saved         = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$show_ignored  = isset( $_GET['smrk_show_ignored'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// whitelist, ne přímo z $_GET do SQL — "ASC"/"DESC" jsou jediné povolené hodnoty.
		$order         = isset( $_GET['smrk_order'] ) && 'asc' === strtolower( sanitize_text_field( wp_unslash( $_GET['smrk_order'] ) ) ) ? 'ASC' : 'DESC'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		global $wpdb;
		$table = $this->table_name();

		if ( $this->table_exists() ) {
			if ( $show_ignored ) {
				$entries = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY hits {$order}, last_seen DESC LIMIT 200" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			} else {
				$entries = $wpdb->get_results( "SELECT * FROM {$table} WHERE ignored = 0 ORDER BY hits {$order}, last_seen DESC LIMIT 200" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		} else {
			$entries = array();
		}

		include SMRK_PLUGIN_DIR . 'includes/Modules/Monitor404/views/submenu.php';
	}

	public function ignore_url( int $id ): string {
		return wp_nonce_url( admin_url( 'admin.php?page=smrk-monitor-404&smrk_404_ignore=' . $id ), 'smrk_404_ignore' );
	}

	public function restore_url( int $id ): string {
		return wp_nonce_url( admin_url( 'admin.php?page=smrk-monitor-404&smrk_404_restore=' . $id ), 'smrk_404_restore' );
	}

	public function delete_url( int $id ): string {
		return wp_nonce_url( admin_url( 'admin.php?page=smrk-monitor-404&smrk_404_delete=' . $id ), 'smrk_404_delete' );
	}

	/**
	 * Odkaz na modul Redirects s předvyplněnou zdrojovou adresou — rychlé
	 * vytvoření pravidla přímo z 404 přehledu.
	 */
	public function create_redirect_url( string $url ): string {
		return admin_url( 'admin.php?page=smrk-redirects&smrk_prefill_source=' . rawurlencode( $url ) );
	}

	private function table_name(): string {
		global $wpdb;

		return $wpdb->prefix . 'smrk_404_log';
	}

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
