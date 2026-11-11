<?php

namespace Smrk\Modules\MediaFolders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Datová vrstva pro Média adresáře — dvě vlastní tabulky: plochý seznam složek
 * a many-to-many mapování na přílohy. Přílohy samotné (wp_posts řádky) se nikdy
 * nemažou ani nekopírují, jen se mění příslušnost ke složce — vyřazení ze
 * složky = smazání řádku v mapovací tabulce, ne přílohy. Složky jsou záměrně
 * ploché (bez zanoření) a vždy řazené podle názvu — sloupce parent/ord ve
 * schématu zůstávají jako rezerva pro případné budoucí rozšíření, aplikační
 * logika je teď nepoužívá (parent je vždy 0).
 */
class FolderRepository {

	public function folders_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'smrk_media_folders';
	}

	public function map_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'smrk_media_folder_attachments';
	}

	public function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$folders_table    = $this->folders_table();
		$map_table        = $this->map_table();

		dbDelta(
			"CREATE TABLE {$folders_table} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				name VARCHAR(250) NOT NULL,
				parent BIGINT UNSIGNED NOT NULL DEFAULT 0,
				ord INT NOT NULL DEFAULT 0,
				created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY parent (parent)
			) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$map_table} (
				folder_id BIGINT UNSIGNED NOT NULL,
				attachment_id BIGINT UNSIGNED NOT NULL,
				PRIMARY KEY  (folder_id, attachment_id),
				KEY attachment_id (attachment_id)
			) {$charset_collate};"
		);
	}

	public function drop_tables(): void {
		global $wpdb;

		$wpdb->query( 'DROP TABLE IF EXISTS ' . $this->map_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- map_table()/folders_table() jsou pevné interní názvy, ne uživatelský vstup.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $this->folders_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- map_table()/folders_table() jsou pevné interní názvy, ne uživatelský vstup.
	}

	/**
	 * Plochý seznam všech složek, vždy řazený podle názvu.
	 *
	 * @return array<int,array{id:int,name:string}>
	 */
	public function all(): array {
		global $wpdb;

		$rows = $wpdb->get_results( 'SELECT id, name FROM ' . $this->folders_table() . ' ORDER BY name ASC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- map_table()/folders_table() jsou pevné interní názvy, ne uživatelský vstup.

		return array_map(
			static function ( array $row ): array {
				return array(
					'id'   => (int) $row['id'],
					'name' => (string) $row['name'],
				);
			},
			$rows ?: array()
		);
	}

	public function find( int $id ): ?array {
		foreach ( $this->all() as $folder ) {
			if ( $folder['id'] === $id ) {
				return $folder;
			}
		}

		return null;
	}

	/**
	 * folder_id => počet přiřazených příloh. Počítá jen přílohy, které v DB
	 * opravdu existují — mapovací řádky po přílohách smazaných dřív, než
	 * existoval úklid na delete_attachment (nebo při vypnutém modulu), by
	 * jinak složce přičítaly položky, které se v ní nikdy nezobrazí.
	 *
	 * @return array<int,int>
	 */
	public function counts(): array {
		global $wpdb;

		$sql = 'SELECT m.folder_id, COUNT(*) AS cnt FROM ' . $this->map_table() . " m
			INNER JOIN {$wpdb->posts} p ON p.ID = m.attachment_id AND p.post_type = %s
			GROUP BY m.folder_id";

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, 'attachment' ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$counts = array();
		foreach ( $rows ?: array() as $row ) {
			$counts[ (int) $row['folder_id'] ] = (int) $row['cnt'];
		}

		return $counts;
	}

	/**
	 * Počet příloh, které nejsou přiřazené v žádné složce ("Nezařazené").
	 */
	public function uncategorized_count(): int {
		global $wpdb;

		$sql = "SELECT COUNT(*) FROM {$wpdb->posts} p
			LEFT JOIN " . $this->map_table() . ' m ON m.attachment_id = p.ID
			WHERE p.post_type = %s AND m.attachment_id IS NULL';

		return (int) $wpdb->get_var( $wpdb->prepare( $sql, 'attachment' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function create( string $name ): int {
		global $wpdb;

		$name = trim( $name );

		if ( '' === $name ) {
			return 0;
		}

		$wpdb->insert(
			$this->folders_table(),
			array(
				'name'       => $name,
				'parent'     => 0,
				'ord'        => 0,
				'created_by' => get_current_user_id(),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%d', '%d', '%d', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	public function rename( int $id, string $name ): bool {
		global $wpdb;

		$name = trim( $name );

		if ( '' === $name || ! $id ) {
			return false;
		}

		return false !== $wpdb->update( $this->folders_table(), array( 'name' => $name ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Smaže složku — přílohy samotné se nikdy nemažou, jen se u nich zruší
	 * příslušnost k téhle složce (přesunou se mezi "Nezařazené").
	 */
	public function delete( int $id ): bool {
		if ( ! $id ) {
			return false;
		}

		global $wpdb;

		$wpdb->delete( $this->map_table(), array( 'folder_id' => $id ), array( '%d' ) );

		return false !== $wpdb->delete( $this->folders_table(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Přiřadí přílohy do složky — jedna příloha smí být jen v jedné složce
	 * zároveň, proto se nejdřív odstraní z předchozí.
	 *
	 * @param array<int,int> $attachment_ids
	 */
	public function assign( array $attachment_ids, int $folder_id ): void {
		$attachment_ids = array_values( array_filter( array_map( 'absint', $attachment_ids ) ) );

		if ( empty( $attachment_ids ) ) {
			return;
		}

		$this->unassign( $attachment_ids );

		global $wpdb;

		foreach ( $attachment_ids as $attachment_id ) {
			$wpdb->insert(
				$this->map_table(),
				array(
					'folder_id'     => $folder_id,
					'attachment_id' => $attachment_id,
				),
				array( '%d', '%d' )
			);
		}
	}

	/**
	 * Vyřadí přílohy z jejich aktuální složky (přesun do "Nezařazené") —
	 * přílohy samotné se nemažou, jen mizí řádek v mapovací tabulce.
	 *
	 * @param array<int,int> $attachment_ids
	 */
	public function unassign( array $attachment_ids ): void {
		global $wpdb;

		$attachment_ids = array_values( array_filter( array_map( 'absint', $attachment_ids ) ) );

		if ( empty( $attachment_ids ) ) {
			return;
		}

		$placeholders = implode( ',', array_fill( 0, count( $attachment_ids ), '%d' ) );

		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $this->map_table() . " WHERE attachment_id IN ({$placeholders})", $attachment_ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- map_table()/folders_table() jsou pevné interní názvy, ne uživatelský vstup.
	}

	/**
	 * @return array<int,int> ID existujících příloh v dané složce
	 */
	public function attachment_ids_in_folder( int $folder_id ): array {
		global $wpdb;

		$sql = 'SELECT m.attachment_id FROM ' . $this->map_table() . " m
			INNER JOIN {$wpdb->posts} p ON p.ID = m.attachment_id AND p.post_type = %s
			WHERE m.folder_id = %d";

		$ids = $wpdb->get_col( $wpdb->prepare( $sql, 'attachment', $folder_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return array_map( 'intval', $ids ?: array() );
	}

	/**
	 * @return array<int,int> ID příloh, které nejsou v žádné složce
	 */
	public function uncategorized_attachment_ids(): array {
		global $wpdb;

		$sql = "SELECT p.ID FROM {$wpdb->posts} p
			LEFT JOIN " . $this->map_table() . ' m ON m.attachment_id = p.ID
			WHERE p.post_type = %s AND m.attachment_id IS NULL';

		$ids = $wpdb->get_col( $wpdb->prepare( $sql, 'attachment' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return array_map( 'intval', $ids ?: array() );
	}

	public function total_attachment_count(): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", 'attachment' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- map_table()/folders_table() jsou pevné interní názvy, ne uživatelský vstup.
	}

	public function folder_id_for_attachment( int $attachment_id ): int {
		global $wpdb;

		$folder_id = $wpdb->get_var( $wpdb->prepare( 'SELECT folder_id FROM ' . $this->map_table() . ' WHERE attachment_id = %d', $attachment_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- map_table()/folders_table() jsou pevné interní názvy, ne uživatelský vstup.

		return $folder_id ? (int) $folder_id : 0;
	}
}
