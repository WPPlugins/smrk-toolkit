<?php

namespace Smrk\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SQL záloha databáze — buď rovnou stream do stažení (Search & Replace), nebo
 * zápis do souboru (modul Zálohování). Exportují se jen tabulky s prefixem
 * tohoto webu ($wpdb->prefix), ne celá (případně sdílená) DB.
 *
 * Streamuje se po dávkách řádků do cílového resource handlu, ne do jedné velké
 * proměnné v paměti — u větších tabulek by to jinak mohlo narazit na memory_limit.
 */
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- WP_Filesystem neumí ani stream do php://output (přímé HTTP stažení), ani chunkovaný zápis bez načtení celého exportu do paměti (viz docblock výše) — obojí je tu záměrné kvůli velkým databázím.
class DatabaseExporter {

	private const CHUNK_ROWS = 500;

	/**
	 * Nastaví hlavičky pro stažení a rovnou vypíše .sql soubor. Volající je
	 * zodpovědný za capability/nonce kontrolu a `exit` hned po zavolání.
	 */
	public static function download(): void {
		$host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$filename = sanitize_file_name( $host . '-' . gmdate( 'Y-m-d-His' ) . '.sql' );

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions
		}

		nocache_headers();
		header( 'Content-Type: application/sql; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$handle = fopen( 'php://output', 'w' );

		if ( ! $handle ) {
			return;
		}

		self::stream( $handle, self::tables(), true );
		fclose( $handle );
	}

	/**
	 * Zapíše export do souboru na disku (modul Zálohování) — bez HTTP hlaviček,
	 * bez outputu do prohlížeče.
	 */
	public static function export_to_file( string $path ): bool {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions
		}

		$handle = fopen( $path, 'w' );

		if ( ! $handle ) {
			return false;
		}

		self::stream( $handle, self::tables(), false );
		fclose( $handle );

		return true;
	}

	/**
	 * Tabulka se seznamem záloh je záměrně mimo export/import — jinak by
	 * obnova starší zálohy zpětně "zapomněla" o zálohách vzniklých mezitím
	 * (vč. bezpečnostní zálohy těsně před samotnou obnovou, viz
	 * BackupModule::restore_backup()), i když jejich .sql soubory na disku
	 * zůstanou. Zbytek SMRK tabulek (redirecty, 404 log, media adresáře...)
	 * je běžný obsah webu a v exportu/importu zůstává.
	 *
	 * @return array<int,string>
	 */
	private static function tables(): array {
		global $wpdb;

		$tables = $wpdb->get_col(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);

		return array_values( array_diff( $tables, array( $wpdb->prefix . 'smrk_backups' ) ) );
	}

	/**
	 * @param resource           $handle
	 * @param array<int,string>  $tables
	 */
	private static function stream( $handle, array $tables, bool $flush_to_browser ): void {
		fwrite( $handle, "-- SMRK Toolkit — export databáze\n" );
		fwrite( $handle, '-- Web: ' . esc_url_raw( home_url() ) . "\n" );
		fwrite( $handle, '-- Vygenerováno: ' . gmdate( 'Y-m-d H:i:s' ) . " UTC\n\n" );
		fwrite( $handle, "SET NAMES utf8mb4;\n" );
		fwrite( $handle, "SET FOREIGN_KEY_CHECKS=0;\n" );

		foreach ( $tables as $table ) {
			self::dump_table( $handle, $table, $flush_to_browser );
		}
	}

	/**
	 * @param resource $handle
	 */
	private static function dump_table( $handle, string $table, bool $flush_to_browser ): void {
		global $wpdb;

		$create = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		if ( ! $create || empty( $create[1] ) ) {
			return;
		}

		fwrite( $handle, "\n-- --------------------------------------------------------\n" );
		fwrite( $handle, "-- Tabulka {$table}\n" );
		fwrite( $handle, "-- --------------------------------------------------------\n\n" );
		fwrite( $handle, "DROP TABLE IF EXISTS `{$table}`;\n" );
		fwrite( $handle, $create[1] . ";\n\n" );

		self::maybe_flush( $flush_to_browser );

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		if ( 0 === $total ) {
			return;
		}

		$columns = null;

		for ( $offset = 0; $offset < $total; $offset += self::CHUNK_ROWS ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM `{$table}` LIMIT %d OFFSET %d", self::CHUNK_ROWS, $offset ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ARRAY_A
			);

			if ( ! $rows ) {
				break;
			}

			if ( null === $columns ) {
				$columns = array_keys( $rows[0] );
			}

			fwrite( $handle, self::insert_statement( $table, $columns, $rows ) );
			self::maybe_flush( $flush_to_browser );
		}
	}

	/**
	 * @param array<int,string>                $columns
	 * @param array<int,array<string,mixed>>    $rows
	 */
	private static function insert_statement( string $table, array $columns, array $rows ): string {
		$column_list = '`' . implode( '`, `', $columns ) . '`';
		$value_rows  = array();

		foreach ( $rows as $row ) {
			$values = array();

			foreach ( $columns as $column ) {
				$values[] = self::sql_literal( $row[ $column ] );
			}

			$value_rows[] = '(' . implode( ', ', $values ) . ')';
		}

		return "INSERT INTO `{$table}` ({$column_list}) VALUES\n" . implode( ",\n", $value_rows ) . ";\n";
	}

	/**
	 * BINARY/VARBINARY/BLOB sloupce (např. hash u WP All Import) chodí přes
	 * $wpdb spojení s textovým charsetem (utf8mb4) — běžné esc_sql() na
	 * takových datech může bajty poškodit (viz reálně narazeno: BINARY(16)
	 * sloupec po exportu/importu přeteklo kvůli chybné charset konverzi).
	 * Cokoliv, co není platné UTF-8, proto pošleme jako UNHEX(hex) — bajt
	 * po bajtu přesné bez ohledu na deklarovaný typ sloupce.
	 */
	private static function sql_literal( $value ): string {
		if ( null === $value ) {
			return 'NULL';
		}

		$value = (string) $value;

		if ( '' !== $value && ! mb_check_encoding( $value, 'UTF-8' ) ) {
			return "UNHEX('" . bin2hex( $value ) . "')";
		}

		return "'" . esc_sql( $value ) . "'";
	}

	private static function maybe_flush( bool $flush_to_browser ): void {
		if ( ! $flush_to_browser ) {
			return;
		}

		if ( ob_get_level() > 0 ) {
			@ob_flush(); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		flush();
	}
}
// phpcs:enable
