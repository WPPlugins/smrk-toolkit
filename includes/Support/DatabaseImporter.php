<?php

namespace Smrk\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Přehraje .sql soubor vytvořený DatabaseExporter zpátky do DB, příkaz po
 * příkazu. Soubor se čte po blocích (ne najednou do paměti) a příkazy se
 * dělí na středníku MIMO řetězcový literál — naivní explode(";\n", ...) by
 * uřízlo statement uprostřed, kdyby uložený text (např. post_content)
 * náhodou obsahoval sekvenci ";\n" jako běžný text.
 */
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- WP_Filesystem::get_contents() by musel načíst celý (potenciálně velký) .sql soubor do paměti najednou, což tenhle chunkovaný parser záměrně obchází (viz docblock výše).
class DatabaseImporter {

	private const READ_CHUNK = 65536;

	/**
	 * @return true|\WP_Error
	 */
	public static function import_from_file( string $path ) {
		global $wpdb;

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions
		}

		$handle = fopen( $path, 'r' );

		if ( ! $handle ) {
			return new \WP_Error( 'smrk_backup_read', __( 'Soubor zálohy se nepodařilo otevřít.', 'smrk-toolkit' ) );
		}

		$buffer     = '';
		$in_string  = false;
		$quote_char = '';
		$escaped    = false;

		while ( ! feof( $handle ) ) {
			$chunk = fread( $handle, self::READ_CHUNK );

			if ( false === $chunk || '' === $chunk ) {
				break;
			}

			$len = strlen( $chunk );

			for ( $i = 0; $i < $len; $i++ ) {
				$char    = $chunk[ $i ];
				$buffer .= $char;

				if ( $in_string ) {
					if ( $escaped ) {
						$escaped = false;
					} elseif ( '\\' === $char ) {
						$escaped = true;
					} elseif ( $char === $quote_char ) {
						$in_string = false;
					}

					continue;
				}

				if ( "'" === $char || '"' === $char ) {
					$in_string  = true;
					$quote_char = $char;
					continue;
				}

				if ( ';' === $char ) {
					$statement = trim( $buffer );
					$buffer    = '';

					if ( '' === $statement ) {
						continue;
					}

					$result = $wpdb->query( $statement ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

					if ( false === $result ) {
						fclose( $handle );

						return new \WP_Error(
							'smrk_backup_query',
							sprintf(
								/* translators: %s: chybová hláška z databáze */
								__( 'Obnova se zastavila na chybě databáze: %s', 'smrk-toolkit' ),
								$wpdb->last_error
							)
						);
					}
				}
			}
		}

		fclose( $handle );

		wp_cache_flush();

		return true;
	}
}
// phpcs:enable
