<?php

namespace Smrk\Modules\Import;

use Smrk\ModuleRegistry;
use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Jednorázový import dat z jiných pluginů (SEO, složky médií, přesměrování),
 * aby šel web přepnout na Toolkit bez ručního přepisování. Každý zdroj je
 * samostatný importér (ImporterInterface) — seznam rozšiřuje filtr smrk/importers.
 * Nabízí se jen importéry, jejichž zdrojový plugin je aktivní; bez žádného
 * takového modul nejde zapnout (ModuleRegistry, klíč unavailable).
 */
class ImportModule extends AbstractModule {

	private const RESULTS_OPTION = 'smrk_import_results';

	/**
	 * @var array<string,ImporterInterface>|null
	 */
	private ?array $importers = null;

	public function slug(): string {
		return 'import';
	}

	public function label(): string {
		return __( 'Import', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Převzetí dat z jiných pluginů — SEO z Yoast a Rank Math, složky médií z FileBird, přesměrování.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Import', 'smrk-toolkit' );
	}

	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_handle_run' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'smrk-import', new ImportCli( $this ) );
		}
	}

	/**
	 * Importéry s aktivním zdrojovým pluginem.
	 *
	 * @return array<string,ImporterInterface>
	 */
	public function importers(): array {
		if ( null !== $this->importers ) {
			return $this->importers;
		}

		$classes = array(
			Importers\YoastSeoImporter::class,
			Importers\RankMathSeoImporter::class,
			Importers\FileBirdImporter::class,
			Importers\RedirectionImporter::class,
			Importers\RankMathRedirectsImporter::class,
			Importers\YoastRedirectsImporter::class,
			Importers\Simple301Importer::class,
			Importers\SafeRedirectManagerImporter::class,
		);

		/**
		 * Seznam tříd importérů (implementují ImporterInterface) — další zdroje jde doplnit zvenčí.
		 *
		 * @param array<int,class-string> $classes
		 */
		$classes = apply_filters( 'smrk/importers', $classes );

		$this->importers = array();

		foreach ( $classes as $class ) {
			if ( ! is_string( $class ) || ! class_exists( $class ) ) {
				continue;
			}

			$importer = new $class();

			if ( $importer instanceof ImporterInterface && self::source_active( $importer ) ) {
				$this->importers[ $importer->id() ] = $importer;
			}
		}

		return $this->importers;
	}

	public static function source_active( ImporterInterface $importer ): bool {
		foreach ( $importer->source_plugins() as $plugin_file ) {
			if ( Conflicts::plugin_active( $plugin_file ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Bez aktivního pluginu, ze kterého jde importovat, modul nejde zapnout.
	 */
	public static function unavailable_reason(): string {
		if ( array() !== ( new self() )->importers() ) {
			return '';
		}

		return __( 'Není aktivní žádný plugin, ze kterého jde importovat (Yoast SEO, Rank Math, FileBird, Redirection, Simple 301 Redirects, Safe Redirect Manager).', 'smrk-toolkit' );
	}

	public function importer( string $id ): ?ImporterInterface {
		return $this->importers()[ $id ] ?? null;
	}

	public function target_enabled( ImporterInterface $importer ): bool {
		return $this->settings()->is_enabled( $importer->target_module() );
	}

	public function target_label( ImporterInterface $importer ): string {
		$definitions = ModuleRegistry::definitions();

		return (string) ( $definitions[ $importer->target_module() ]['label'] ?? $importer->target_module() );
	}

	/**
	 * Spustí (nebo naváže na rozpracovaný) import a uloží jeho výsledek.
	 */
	public function run( ImporterInterface $importer, bool $dry_run, bool $resume, float $time_budget ): ImportResult {
		$previous = $resume ? $this->last_result( $importer->id() ) : null;
		$result   = ( new ImportRunner() )->run( $importer, $dry_run, $previous, $time_budget );

		$this->store_result( $importer->id(), $result );

		return $result;
	}

	public function last_result( string $id ): ?ImportResult {
		$results = get_option( self::RESULTS_OPTION, array() );

		if ( ! is_array( $results ) || empty( $results[ $id ] ) || ! is_array( $results[ $id ] ) ) {
			return null;
		}

		return ImportResult::from_array( $results[ $id ] );
	}

	private function store_result( string $id, ImportResult $result ): void {
		$results = get_option( self::RESULTS_OPTION, array() );
		$results = is_array( $results ) ? $results : array();

		$results[ $id ] = $result->to_array();

		update_option( self::RESULTS_OPTION, $results, false );
	}

	public function maybe_handle_run(): void {
		if ( ! isset( $_POST['smrk_import_nonce'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		check_admin_referer( 'smrk_import_run', 'smrk_import_nonce' );

		$id       = isset( $_POST['smrk_import_id'] ) ? sanitize_key( wp_unslash( $_POST['smrk_import_id'] ) ) : '';
		$mode     = isset( $_POST['smrk_import_mode'] ) ? sanitize_key( wp_unslash( $_POST['smrk_import_mode'] ) ) : '';
		$importer = $this->importer( $id );
		$page_url = admin_url( 'admin.php?page=smrk-import' );

		if ( ! $importer || ! in_array( $mode, array( 'preview', 'import', 'continue' ), true ) || ! $this->target_enabled( $importer ) ) {
			wp_safe_redirect( add_query_arg( 'smrk_error', '1', $page_url ) );
			exit;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 60 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- dávkový import, časový rozpočet hlídá ImportRunner.
		}

		$previous = $this->last_result( $id );
		$dry_run  = 'continue' === $mode ? ( $previous && $previous->dry_run ) : 'preview' === $mode;

		$this->run( $importer, $dry_run, 'continue' === $mode, 20.0 );

		wp_safe_redirect( add_query_arg( 'smrk_import_done', $id, $page_url ) . '#smrk-import-' . $id );
		exit;
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module    = $this;
		$groups    = array();
		$error     = isset( $_GET['smrk_error'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$done_id   = isset( $_GET['smrk_import_done'] ) ? sanitize_key( wp_unslash( $_GET['smrk_import_done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		foreach ( $this->importers() as $importer ) {
			$groups[ $importer->group() ][] = $importer;
		}

		include SMRK_PLUGIN_DIR . 'includes/Modules/Import/views/submenu.php';
	}
}
