<?php

namespace Smrk\Modules\Backup;

use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;
use Smrk\Support\DatabaseExporter;
use Smrk\Support\DatabaseImporter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zálohování databáze — .sql dumpy (viz Support\DatabaseExporter) v
 * uploads/smrk_backup/ pod náhodným, neuhodnutelným názvem souboru (metadata
 * v vlastní DB tabulce, viz BackupRepository). Složka je navíc chráněná
 * .htaccess + index.php, ale hlavní obrana je právě ten náhodný název —
 * stažení i obnova jdou VŽDY přes autentizované admin_init handlery tady,
 * nikdy přes přímý veřejný odkaz na soubor.
 *
 * Automatické zálohy jedou přes nativní WP-Cron (`daily`) — spouští se tedy
 * jen při první návštěvě webu po termínu, ne přesně na čas, ale bez nutnosti
 * cokoliv nastavovat na serveru. Ruční záloha i obnova z UI + volitelné
 * napojení na Search & Replace (checkbox "Vytvořit zálohu", viz
 * SearchReplaceModule::backup_available()).
 */
class BackupModule extends AbstractModule {

	private const CRON_HOOK = 'smrk_backup_auto_cron';

	private BackupRepository $repo;

	public function __construct() {
		$this->repo = new BackupRepository();
	}

	public function slug(): string {
		return 'backup';
	}

	public function label(): string {
		return __( 'Zálohování', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Zálohy databáze na klik i automaticky, s jednoduchou obnovou.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Zálohování', 'smrk-toolkit' );
	}

	public function register(): void {
		add_action( self::CRON_HOOK, array( $this, 'run_auto_backup' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_actions' ) );
	}

	public function activate(): void {
		$this->repo->create_table();
		$this->ensure_storage_dir();
		$this->sync_cron_schedule( $this->config() );
	}

	public function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public function conflicts(): array {
		return array(
			array( 'label' => 'UpdraftPlus', 'active' => Conflicts::plugin_active( 'updraftplus/updraftplus.php' ) ),
			array( 'label' => 'BackWPup', 'active' => Conflicts::plugin_active( 'backwpup/backwpup.php' ) ),
			array( 'label' => 'Duplicator', 'active' => Conflicts::plugin_active( 'duplicator/duplicator.php' ) ),
			array( 'label' => 'All-in-One WP Migration', 'active' => Conflicts::plugin_active( 'all-in-one-wp-migration/all-in-one-wp-migration.php' ) ),
		);
	}

	public function warnings(): array {
		return array(
			array(
				'message' => __( 'WP-Cron je na tomhle webu vypnutý (DISABLE_WP_CRON) — automatické zálohy se nespustí, dokud je nebude spouštět skutečný systémový cron s parametrem wp-cron.php.', 'smrk-toolkit' ),
				'active'  => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON && ! empty( $this->config()['auto_enabled'] ),
			),
		);
	}

	/**
	 * @return array{auto_enabled:bool, keep_auto:int}
	 */
	public function config(): array {
		return $this->settings()->module_config(
			$this->slug(),
			array(
				'auto_enabled' => true,
				'keep_auto'    => 2,
			)
		);
	}

	// ------------------------------------------------------------------
	// Vytváření / mazání / obnova
	// ------------------------------------------------------------------

	/**
	 * Vytvoří novou zálohu (dump + řádek v DB). U typu 'auto' rovnou ořízne
	 * staré automatické zálohy nad limit keep_auto — u 'manual' se nic
	 * automaticky nemaže, ruční zálohy si spravuje admin sám.
	 */
	public function create_backup( string $type = 'manual', string $note = '' ): ?int {
		$this->ensure_storage_dir();

		$filename = wp_generate_password( 32, false ) . '.sql';
		$path     = $this->storage_dir() . $filename;

		if ( ! DatabaseExporter::export_to_file( $path ) ) {
			return null;
		}

		$id = $this->repo->insert( $filename, $type, (int) filesize( $path ), $note );

		if ( 'auto' === $type ) {
			$this->prune_auto_backups();
		}

		return $id;
	}

	public function delete_backup( int $id ): bool {
		$backup = $this->repo->find( $id );

		if ( ! $backup ) {
			return false;
		}

		$path = $this->storage_dir() . $backup->filename;

		if ( file_exists( $path ) ) {
			wp_delete_file( $path );
		}

		return $this->repo->delete( $id );
	}

	/**
	 * @return true|\WP_Error
	 */
	public function restore_backup( int $id ) {
		$backup = $this->repo->find( $id );

		if ( ! $backup ) {
			return new \WP_Error( 'smrk_backup_missing', __( 'Záloha nenalezena.', 'smrk-toolkit' ) );
		}

		$path = $this->storage_dir() . $backup->filename;

		if ( ! file_exists( $path ) ) {
			return new \WP_Error( 'smrk_backup_missing_file', __( 'Soubor zálohy chybí na disku.', 'smrk-toolkit' ) );
		}

		// Bezpečnostní síť — než přepíšeme aktuální DB, ulož ještě zálohu
		// aktuálního stavu, ať jde omylem spuštěná obnova vzít zpátky.
		$this->create_backup( 'manual', __( 'Automatická záloha před obnovou', 'smrk-toolkit' ) );

		return DatabaseImporter::import_from_file( $path );
	}

	public function run_auto_backup(): void {
		if ( empty( $this->config()['auto_enabled'] ) ) {
			return;
		}

		$this->create_backup( 'auto', __( 'Automatická záloha', 'smrk-toolkit' ) );
	}

	private function prune_auto_backups(): void {
		$keep  = max( 1, (int) $this->config()['keep_auto'] );
		$autos = $this->repo->find_by_type( 'auto' );

		foreach ( array_slice( $autos, $keep ) as $old ) {
			$this->delete_backup( (int) $old->id );
		}
	}

	private function sync_cron_schedule( array $config ): void {
		$scheduled = wp_next_scheduled( self::CRON_HOOK );

		if ( ! empty( $config['auto_enabled'] ) ) {
			if ( ! $scheduled ) {
				wp_schedule_event( time(), 'daily', self::CRON_HOOK );
			}
		} elseif ( $scheduled ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	// ------------------------------------------------------------------
	// Úložiště
	// ------------------------------------------------------------------

	public function storage_dir(): string {
		$upload_dir = wp_upload_dir();

		return trailingslashit( $upload_dir['basedir'] ) . 'smrk_backup/';
	}

	private function ensure_storage_dir(): void {
		$dir = $this->storage_dir();

		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		if ( ! file_exists( $dir . 'index.php' ) ) {
			file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		if ( ! file_exists( $dir . '.htaccess' ) ) {
			file_put_contents( $dir . '.htaccess', "# Zálohy databáze — přímý přístup zvenčí je vždy nežádoucí.\nRequire all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	// ------------------------------------------------------------------
	// admin_init — formuláře a odkazy s akcemi
	// ------------------------------------------------------------------

	public function maybe_handle_actions(): void {
		if ( ! $this->current_user_can_manage() ) {
			return;
		}

		if ( isset( $_POST['smrk_backup_create_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_backup_create_nonce'] ) ), 'smrk_backup_create' )
		) {
			$this->create_backup( 'manual', __( 'Ruční záloha', 'smrk-toolkit' ) );
			$this->redirect_back( array( 'smrk_backup_done' => '1' ) );
		}

		if ( isset( $_POST['smrk_backup_settings_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_backup_settings_nonce'] ) ), 'smrk_backup_settings' )
		) {
			$config = array(
				'auto_enabled' => isset( $_POST['smrk_backup_auto_enabled'] ),
				'keep_auto'    => isset( $_POST['smrk_backup_keep_auto'] ) ? max( 1, absint( $_POST['smrk_backup_keep_auto'] ) ) : 2,
			);

			$this->settings()->set_module_config( $this->slug(), $config );
			$this->sync_cron_schedule( $config );
			$this->redirect_back( array( 'smrk_saved' => '1' ) );
		}

		if ( isset( $_GET['smrk_backup_download'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'smrk_backup_download' )
		) {
			$this->handle_download( absint( $_GET['smrk_backup_download'] ) );
		}

		if ( isset( $_GET['smrk_backup_delete'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'smrk_backup_delete' )
		) {
			$this->delete_backup( absint( $_GET['smrk_backup_delete'] ) );
			$this->redirect_back( array( 'smrk_backup_deleted' => '1' ) );
		}

		if ( isset( $_GET['smrk_backup_restore'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'smrk_backup_restore' )
		) {
			$result = $this->restore_backup( absint( $_GET['smrk_backup_restore'] ) );

			$this->redirect_back(
				is_wp_error( $result )
					? array( 'smrk_backup_restore_error' => rawurlencode( $result->get_error_message() ) )
					: array( 'smrk_backup_restored' => '1' )
			);
		}
	}

	private function handle_download( int $id ): void {
		$backup = $this->repo->find( $id );

		if ( ! $backup ) {
			wp_die( esc_html__( 'Záloha nenalezena.', 'smrk-toolkit' ) );
		}

		$path = $this->storage_dir() . $backup->filename;

		if ( ! file_exists( $path ) ) {
			wp_die( esc_html__( 'Soubor zálohy chybí na disku.', 'smrk-toolkit' ) );
		}

		$host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$filename = sanitize_file_name( $host . '-' . gmdate( 'Y-m-d-His', strtotime( $backup->created_at ) ) . '.sql' );

		nocache_headers();
		header( 'Content-Type: application/sql; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . filesize( $path ) );

		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- přímý stream velkého .sql souboru k HTTP stažení, WP_Filesystem::get_contents() by ho musel celý načíst do paměti.
		exit;
	}

	private function redirect_back( array $args ): void {
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=smrk-backup' ) ) );
		exit;
	}

	// ------------------------------------------------------------------
	// Odkazy pro view
	// ------------------------------------------------------------------

	public function download_url( int $id ): string {
		return wp_nonce_url( admin_url( 'admin.php?page=smrk-backup&smrk_backup_download=' . $id ), 'smrk_backup_download' );
	}

	public function delete_url( int $id ): string {
		return wp_nonce_url( admin_url( 'admin.php?page=smrk-backup&smrk_backup_delete=' . $id ), 'smrk_backup_delete' );
	}

	public function restore_url( int $id ): string {
		return wp_nonce_url( admin_url( 'admin.php?page=smrk-backup&smrk_backup_restore=' . $id ), 'smrk_backup_restore' );
	}

	// ------------------------------------------------------------------
	// Render
	// ------------------------------------------------------------------

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module  = $this;
		$backups = $this->repo->all();
		$config  = $this->config();

		include SMRK_PLUGIN_DIR . 'includes/Modules/Backup/views/submenu.php';
	}
}
