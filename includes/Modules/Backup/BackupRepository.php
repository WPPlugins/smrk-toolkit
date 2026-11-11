<?php

namespace Smrk\Modules\Backup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Datová vrstva pro Zálohování — jeden řádek na zálohu (metadata, ne samotný
 * obsah). Fyzický .sql soubor žije v uploads/smrk_backup/ pod náhodným
 * ("tajným") názvem uloženým ve sloupci filename — repository jen eviduje,
 * mazání/čtení souboru řeší BackupModule (má na starosti i cestu ke složce).
 */
class BackupRepository {

	public function table_name(): string {
		global $wpdb;

		return $wpdb->prefix . 'smrk_backups';
	}

	public function create_table(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = $this->table_name();
		$charset_collate = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				filename VARCHAR(255) NOT NULL,
				type VARCHAR(20) NOT NULL DEFAULT 'manual',
				size BIGINT UNSIGNED NOT NULL DEFAULT 0,
				note VARCHAR(255) NOT NULL DEFAULT '',
				created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY type (type)
			) {$charset_collate};"
		);
	}

	public function drop_table(): void {
		global $wpdb;

		$wpdb->query( 'DROP TABLE IF EXISTS ' . $this->table_name() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table_name() je pevný interní název, ne uživatelský vstup.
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

	/**
	 * @return array<int,\stdClass>
	 */
	public function all(): array {
		if ( ! $this->table_exists() ) {
			return array();
		}

		global $wpdb;

		return $wpdb->get_results( 'SELECT * FROM ' . $this->table_name() . ' ORDER BY created_at DESC' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table_name() je pevný interní název, ne uživatelský vstup.
	}

	/**
	 * @return array<int,\stdClass>
	 */
	public function find_by_type( string $type ): array {
		if ( ! $this->table_exists() ) {
			return array();
		}

		global $wpdb;

		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . $this->table_name() . ' WHERE type = %s ORDER BY created_at DESC', $type ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table_name() je pevný interní název, ne uživatelský vstup.
	}

	public function find( int $id ): ?\stdClass {
		if ( ! $this->table_exists() ) {
			return null;
		}

		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $this->table_name() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table_name() je pevný interní název, ne uživatelský vstup.

		return $row ?: null;
	}

	public function insert( string $filename, string $type, int $size, string $note ): int {
		global $wpdb;

		$wpdb->insert(
			$this->table_name(),
			array(
				'filename'   => $filename,
				'type'       => $type,
				'size'       => $size,
				'note'       => $note,
				'created_by' => get_current_user_id(),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%s', '%d', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	public function delete( int $id ): bool {
		global $wpdb;

		return false !== $wpdb->delete( $this->table_name(), array( 'id' => $id ), array( '%d' ) );
	}

	public function count(): int {
		if ( ! $this->table_exists() ) {
			return 0;
		}

		global $wpdb;

		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $this->table_name() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table_name() je pevný interní název, ne uživatelský vstup.
	}
}
