<?php

namespace Smrk\Modules\SearchReplace;

use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;
use Smrk\Support\DatabaseExporter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hromadné vyhledání a nahrazení textu napříč databází. Nejrizikovější modul SMRK —
 * viz SerializeSafeReplacer pro klíčovou bezpečnostní logiku. Povinný dry-run: spustit
 * lze jen s tokenem z předchozího náhledu, execute používá VÝHRADNĚ kritéria uložená
 * v tom náhledu (ne znovu odeslaná POST data), ať nemůže dojít k rozjetí mezi tím,
 * co si admin prohlédl, a tím, co se skutečně provede.
 */
class SearchReplaceModule extends AbstractModule {

	private const AVAILABLE_TABLES = array( 'options', 'postmeta', 'usermeta', 'termmeta', 'post_content', 'comments' );

	/**
	 * wp_options klíče, které se NIKDY neskenují ani nemění, i při zapnutém scope 'options' —
	 * změna by mohla web nevratně rozbít.
	 */
	private const OPTIONS_BLACKLIST = array(
		'siteurl',
		'home',
		'admin_email',
		'template',
		'stylesheet',
		'active_plugins',
		'db_version',
		'cron',
		'rewrite_rules',
		'secret',
		'auth_key',
		'auth_salt',
		'logged_in_key',
		'logged_in_salt',
		'nonce_key',
		'nonce_salt',
	);

	/**
	 * Bez chunkovaného AJAX zpracování (na doladění příště) — pevný strop na tabulku,
	 * ať jeden request nevyprší. Web s víc shodami bude potřebovat víc průchodů.
	 */
	private const MAX_ROWS_PER_TABLE = 500;

	private const TRANSIENT_EXPIRATION = 15 * MINUTE_IN_SECONDS;

	public function slug(): string {
		return 'search-replace';
	}

	public function label(): string {
		return __( 'Search & Replace', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Hromadné vyhledání a nahrazení textu napříč databází, bezpečné pro serializovaná data.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Search & Replace', 'smrk-toolkit' );
	}

	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_handle_dry_run' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_execute' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_export' ) );
	}

	public function conflicts(): array {
		return array(
			array(
				'label'  => 'Better Search Replace',
				'active' => Conflicts::plugin_active( 'better-search-replace/better-search-replace.php' ),
			),
		);
	}

	public function maybe_handle_dry_run(): void {
		if ( ! isset( $_POST['smrk_sr_nonce'], $_POST['smrk_sr_action'] ) || 'dry_run' !== sanitize_key( wp_unslash( $_POST['smrk_sr_action'] ) ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_sr_dry_run', 'smrk_sr_nonce' );

		// Hledaný/nahrazovaný text se záměrně nesanitizuje: musí přesně odpovídat obsahu DB
		// (HTML, uvozovky…). Do SQL jde jen přes $wpdb->prepare(), na výstup přes esc_*().
		$search  = isset( $_POST['smrk_sr_search'] ) ? wp_unslash( $_POST['smrk_sr_search'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$replace = isset( $_POST['smrk_sr_replace'] ) ? wp_unslash( $_POST['smrk_sr_replace'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$tables = array();
		if ( isset( $_POST['smrk_sr_tables'] ) && is_array( $_POST['smrk_sr_tables'] ) ) {
			$tables = array_values( array_intersect( self::AVAILABLE_TABLES, array_map( 'sanitize_key', wp_unslash( $_POST['smrk_sr_tables'] ) ) ) );
		}

		if ( '' === trim( (string) $search ) || empty( $tables ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=smrk-search-replace&smrk_error=1' ) );
			exit;
		}

		$matches = $this->scan( $search, $tables );

		$token = wp_generate_password( 20, false );
		set_transient(
			$this->transient_key( $token ),
			array(
				'search'  => $search,
				'replace' => $replace,
				'tables'  => $tables,
				'matches' => $matches,
				'user_id' => get_current_user_id(),
			),
			self::TRANSIENT_EXPIRATION
		);

		wp_safe_redirect( admin_url( 'admin.php?page=smrk-search-replace&token=' . rawurlencode( $token ) ) );
		exit;
	}

	public function maybe_handle_execute(): void {
		if ( ! isset( $_POST['smrk_sr_execute_nonce'], $_POST['smrk_sr_token'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_sr_execute', 'smrk_sr_execute_nonce' );

		$token = sanitize_text_field( wp_unslash( $_POST['smrk_sr_token'] ) );
		$data  = get_transient( $this->transient_key( $token ) );

		if ( ! is_array( $data ) || (int) $data['user_id'] !== get_current_user_id() ) {
			// Bez platného dry-run tokenu se execute neprovede — to je celý smysl.
			wp_safe_redirect( admin_url( 'admin.php?page=smrk-search-replace&smrk_error=2' ) );
			exit;
		}

		delete_transient( $this->transient_key( $token ) );

		if ( $this->backup_available() && ! empty( $_POST['smrk_sr_create_backup'] ) ) {
			( new \Smrk\Modules\Backup\BackupModule() )->create_backup( 'manual', __( 'Před Search & Replace', 'smrk-toolkit' ) );
		}

		$replaced = $this->execute( $data['search'], $data['replace'], $data['tables'] );

		set_transient( $this->transient_key( 'result_' . $token ), $replaced, MINUTE_IN_SECONDS );

		wp_safe_redirect( admin_url( 'admin.php?page=smrk-search-replace&executed=' . rawurlencode( $token ) ) );
		exit;
	}

	/**
	 * Rychlá záloha DB ke stažení — hlavně jako bezpečnostní síť před spuštěním
	 * samotného nahrazení. Rovnou stream downloadu, žádný redirect.
	 */
	public function maybe_handle_export(): void {
		if ( ! isset( $_POST['smrk_sr_export_nonce'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_sr_export', 'smrk_sr_export_nonce' );

		DatabaseExporter::download();
		exit;
	}

	/**
	 * @param array<int,string> $tables
	 * @return array<int, array{table:string, id:int, label:string, count:int}>
	 */
	private function scan( string $search, array $tables ): array {
		global $wpdb;

		$results = array();

		foreach ( $tables as $table_key ) {
			$spec = $this->table_spec( $table_key );

			if ( ! $spec ) {
				continue;
			}

			$like = '%' . $wpdb->esc_like( $search ) . '%';

			if ( 'options' === $table_key ) {
				$placeholders = implode( ', ', array_fill( 0, count( self::OPTIONS_BLACKLIST ), '%s' ) );
				$sql          = $wpdb->prepare(
					"SELECT {$spec['id']} AS id, {$spec['label']} AS label, {$spec['value']} AS value FROM {$spec['table']} WHERE {$spec['value']} LIKE %s AND option_name NOT IN ({$placeholders}) LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					array_merge( array( $like ), self::OPTIONS_BLACKLIST, array( self::MAX_ROWS_PER_TABLE ) )
				);
			} else {
				$sql = $wpdb->prepare(
					"SELECT {$spec['id']} AS id, {$spec['label']} AS label, {$spec['value']} AS value FROM {$spec['table']} WHERE {$spec['value']} LIKE %s LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$like,
					self::MAX_ROWS_PER_TABLE
				);
			}

			$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

			foreach ( $rows as $row ) {
				$count = SerializeSafeReplacer::count_matches( $row->value, $search );

				if ( $count > 0 ) {
					$results[] = array(
						'table' => $table_key,
						'id'    => (int) $row->id,
						'label' => (string) $row->label,
						'count' => $count,
					);
				}
			}
		}

		return $results;
	}

	/**
	 * @param array<int,string> $tables
	 */
	private function execute( string $search, string $replace, array $tables ): int {
		global $wpdb;

		$total_replaced   = 0;
		$touched_options  = false;

		foreach ( $tables as $table_key ) {
			$spec = $this->table_spec( $table_key );

			if ( ! $spec ) {
				continue;
			}

			$like = '%' . $wpdb->esc_like( $search ) . '%';

			if ( 'options' === $table_key ) {
				$placeholders = implode( ', ', array_fill( 0, count( self::OPTIONS_BLACKLIST ), '%s' ) );
				$sql          = $wpdb->prepare(
					"SELECT {$spec['id']} AS id, {$spec['value']} AS value FROM {$spec['table']} WHERE {$spec['value']} LIKE %s AND option_name NOT IN ({$placeholders}) LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					array_merge( array( $like ), self::OPTIONS_BLACKLIST, array( self::MAX_ROWS_PER_TABLE ) )
				);
				$touched_options = true;
			} else {
				$sql = $wpdb->prepare(
					"SELECT {$spec['id']} AS id, {$spec['value']} AS value FROM {$spec['table']} WHERE {$spec['value']} LIKE %s LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$like,
					self::MAX_ROWS_PER_TABLE
				);
			}

			$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

			foreach ( $rows as $row ) {
				$count    = 0;
				$new_value = SerializeSafeReplacer::replace( $row->value, $search, $replace, $count );

				if ( $count > 0 ) {
					$wpdb->update( $spec['table'], array( $spec['value'] => $new_value ), array( $spec['id'] => $row->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$total_replaced += $count;
				}
			}
		}

		if ( $touched_options ) {
			wp_cache_flush();
		}

		return $total_replaced;
	}

	/**
	 * @return array{table:string,id:string,label:string,value:string}|null
	 */
	private function table_spec( string $key ): ?array {
		global $wpdb;

		$specs = array(
			'options'      => array(
				'table' => $wpdb->options,
				'id'    => 'option_id',
				'label' => 'option_name',
				'value' => 'option_value',
			),
			'postmeta'     => array(
				'table' => $wpdb->postmeta,
				'id'    => 'meta_id',
				'label' => 'meta_key',
				'value' => 'meta_value',
			),
			'usermeta'     => array(
				'table' => $wpdb->usermeta,
				'id'    => 'umeta_id',
				'label' => 'meta_key',
				'value' => 'meta_value',
			),
			'termmeta'     => array(
				'table' => $wpdb->termmeta,
				'id'    => 'meta_id',
				'label' => 'meta_key',
				'value' => 'meta_value',
			),
			'post_content' => array(
				'table' => $wpdb->posts,
				'id'    => 'ID',
				'label' => 'post_title',
				'value' => 'post_content',
			),
			'comments'     => array(
				'table' => $wpdb->comments,
				'id'    => 'comment_ID',
				'label' => 'comment_author',
				'value' => 'comment_content',
			),
		);

		return $specs[ $key ] ?? null;
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module          = $this;
		$tables          = self::AVAILABLE_TABLES;
		$error           = isset( $_GET['smrk_error'] ) ? absint( $_GET['smrk_error'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$preview         = null;
		$preview_token   = '';
		$executed_count  = null;

		if ( isset( $_GET['token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$preview_token = sanitize_text_field( wp_unslash( $_GET['token'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$data          = get_transient( $this->transient_key( $preview_token ) );

			if ( is_array( $data ) && (int) $data['user_id'] === get_current_user_id() ) {
				$preview = $data;
			}
		}

		if ( isset( $_GET['executed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$executed_token = sanitize_text_field( wp_unslash( $_GET['executed'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$result_key     = $this->transient_key( 'result_' . $executed_token );
			$executed_count = get_transient( $result_key );
			delete_transient( $result_key );
		}

		include SMRK_PLUGIN_DIR . 'includes/Modules/SearchReplace/views/submenu.php';
	}

	public function table_label( string $key ): string {
		$labels = array(
			'options'      => __( 'Nastavení webu', 'smrk-toolkit' ),
			'postmeta'     => __( 'Meta pole příspěvků (vč. ACF)', 'smrk-toolkit' ),
			'usermeta'     => __( 'Meta pole uživatelů', 'smrk-toolkit' ),
			'termmeta'     => __( 'Meta pole termů', 'smrk-toolkit' ),
			'post_content' => __( 'Obsah příspěvků/stránek', 'smrk-toolkit' ),
			'comments'     => __( 'Komentáře', 'smrk-toolkit' ),
		);

		$label = $labels[ $key ] ?? $key;
		$spec  = $this->table_spec( $key );

		return $spec ? $label . ' (' . $spec['table'] . ')' : $label;
	}

	private function transient_key( string $token ): string {
		return 'smrk_sr_' . $token;
	}

	/**
	 * Zapnutý modul Zálohování umožní nabídnout checkbox "Vytvořit zálohu"
	 * přímo u spuštění nahrazení (viz maybe_handle_execute()).
	 */
	public function backup_available(): bool {
		return class_exists( '\Smrk\Modules\Backup\BackupModule' ) && $this->settings()->is_enabled( 'backup' );
	}
}
