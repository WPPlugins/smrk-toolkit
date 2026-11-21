<?php

namespace Smrk\Modules\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Import dat z jiných pluginů z příkazové řádky (stejné importéry jako administrace).
 */
class ImportCli {

	private ImportModule $module;

	public function __construct( ImportModule $module ) {
		$this->module = $module;
	}

	/**
	 * Vypíše dostupné zdroje a počet jejich položek v databázi.
	 *
	 * ## EXAMPLES
	 *
	 *     wp smrk-import list
	 *
	 * @subcommand list
	 */
	public function list_( array $args, array $assoc_args ): void {
		$rows = array();

		foreach ( $this->module->importers() as $importer ) {
			$rows[] = array(
				'id'     => $importer->id(),
				'zdroj'  => $importer->label(),
				'polozek' => $importer->count(),
				'cil'    => $this->module->target_label( $importer ) . ( $this->module->target_enabled( $importer ) ? '' : ' (vypnuto)' ),
			);
		}

		\WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'zdroj', 'polozek', 'cil' ) );
	}

	/**
	 * Spustí import z jednoho zdroje.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : ID zdroje (viz wp smrk-import list).
	 *
	 * [--dry-run]
	 * : Jen spočítá, co by se stalo, nic nezapíše.
	 *
	 * ## EXAMPLES
	 *
	 *     wp smrk-import run yoast-seo --dry-run
	 */
	public function run( array $args, array $assoc_args ): void {
		$importer = $this->module->importer( (string) $args[0] );

		if ( ! $importer ) {
			\WP_CLI::error( 'Neznámý zdroj. Seznam: wp smrk-import list' );
		}

		if ( ! $this->module->target_enabled( $importer ) ) {
			\WP_CLI::error( sprintf( 'Cílový modul „%s“ je vypnutý — zapni ho v SMRK → Nastavení.', $this->module->target_label( $importer ) ) );
		}

		$result = $this->module->run( $importer, ! empty( $assoc_args['dry-run'] ), false, 0 );

		foreach ( $result->skip_reasons as $reason => $count ) {
			\WP_CLI::log( sprintf( 'Přeskočeno (%s): %d', $reason, $count ) );
		}

		foreach ( $result->unsupported as $what => $count ) {
			\WP_CLI::log( sprintf( 'Nepodporováno (%s): %d', $what, $count ) );
		}

		foreach ( $result->messages as $message ) {
			\WP_CLI::log( '- ' . $message );
		}

		\WP_CLI::success(
			sprintf(
				'%sNaimportováno %d, přeskočeno %d, chyby %d.',
				$result->dry_run ? '[náhled] ' : '',
				$result->imported,
				$result->skipped,
				$result->errors
			)
		);
	}
}
