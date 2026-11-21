<?php

namespace Smrk\Modules\Import\Importers;

use Smrk\Modules\Import\ImporterInterface;
use Smrk\Modules\Import\ImportResult;
use Smrk\Modules\MediaFolders\FolderRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Složky médií z FileBird do modulu Média adresáře.
 *
 * FileBird 4+ má vlastní tabulky {prefix}fbv (složky) a {prefix}fbv_attachment_folder
 * (přiřazení), starší verze taxonomii nt_wmc_folder — čte se přímo SQL, taxonomie
 * bez aktivního pluginu není zaregistrovaná. Složky Toolkitu jsou ploché, proto se
 * strom převede na názvy s cestou („Rodič / Dítě“). Mapování ID složek FileBird →
 * Toolkit se ukládá do option, opakovaný import tak složky nezdvojí. Příloha, která
 * už v nějaké složce Toolkitu je, se nepřesouvá.
 *
 * Položky = nejdřív všechny složky (zpracují se v první dávce), pak přiřazení příloh.
 */
class FileBirdImporter implements ImporterInterface {

	private const MAP_OPTION = 'smrk_import_filebird_map';

	private const PATH_SEPARATOR = ' / ';

	private FolderRepository $repository;

	private ?bool $has_tables = null;

	/**
	 * @var array<int,array{id:int,name:string,parent:int,ord:int}>|null
	 */
	private ?array $folders = null;

	/**
	 * ID složky FileBird => ID složky Toolkitu (-1 = při náhledu by se založila).
	 *
	 * @var array<int,int>
	 */
	private array $resolved = array();

	public function __construct() {
		$this->repository = new FolderRepository();
	}

	public function id(): string {
		return 'filebird';
	}

	public function label(): string {
		return 'FileBird';
	}

	public function source_plugins(): array {
		return array(
			'filebird/filebird.php',
			'filebird-pro/filebird.php',
		);
	}

	public function group(): string {
		return __( 'Složky médií', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Složky a přiřazení souborů. Vnořené složky se převedou na názvy s cestou (Rodič / Dítě), soubory už zařazené v Toolkitu se nepřesouvají.', 'smrk-toolkit' );
	}

	public function target_module(): string {
		return 'media-folders';
	}

	public function count(): int {
		$folders = count( $this->source_folders() );

		return $folders > 0 ? $folders + $this->assignment_count() : 0;
	}

	public function import_batch( int $offset, int $limit, ImportResult $result, bool $dry_run ): int {
		$folders   = $this->source_folders();
		$processed = 0;

		if ( 0 === $offset ) {
			foreach ( $folders as $folder ) {
				$this->import_folder( $folder['id'], $result, $dry_run );
			}

			$processed = count( $folders );
		}

		$assignment_offset = max( 0, $offset - count( $folders ) );
		$assignments       = $this->assignments( $assignment_offset, $limit );

		foreach ( $assignments as $assignment ) {
			$this->import_assignment( $assignment['folder_id'], $assignment['attachment_id'], $result, $dry_run );
		}

		return $processed + count( $assignments );
	}

	private function import_folder( int $source_id, ImportResult $result, bool $dry_run ): void {
		$map     = $this->map();
		$path    = $this->path( $source_id );
		$existed = isset( $map[ $source_id ] ) && $this->repository->find( $map[ $source_id ] );

		if ( $existed ) {
			$result->skip( __( 'Složka už byla naimportovaná', 'smrk-toolkit' ) );
			$this->resolved[ $source_id ] = $map[ $source_id ];
			return;
		}

		$same_name = $this->find_by_name( $path );

		if ( $same_name ) {
			$result->skip( __( 'Složka se stejným názvem už v Toolkitu je (použita)', 'smrk-toolkit' ), $path );
			$this->resolved[ $source_id ] = $same_name;

			if ( ! $dry_run ) {
				$this->remember( $source_id, $same_name );
			}

			return;
		}

		if ( $dry_run ) {
			$this->resolved[ $source_id ] = -1;
			$result->imported();
			return;
		}

		$new_id = $this->repository->create( $path );

		if ( ! $new_id ) {
			/* translators: %s: název složky */
			$result->error( sprintf( __( 'Složku „%s“ se nepodařilo založit', 'smrk-toolkit' ), $path ) );
			return;
		}

		$this->resolved[ $source_id ] = $new_id;
		$this->remember( $source_id, $new_id );
		$result->imported();
	}

	private function import_assignment( int $source_folder, int $attachment_id, ImportResult $result, bool $dry_run ): void {
		$target = $this->resolve( $source_folder );

		if ( 0 === $target ) {
			$result->skip( __( 'Přiřazení do neexistující složky FileBird', 'smrk-toolkit' ) );
			return;
		}

		if ( 'attachment' !== get_post_type( $attachment_id ) ) {
			$result->skip( __( 'Soubor už v knihovně médií není', 'smrk-toolkit' ) );
			return;
		}

		$current = $this->repository->folder_id_for_attachment( $attachment_id );

		if ( $current && $current === $target ) {
			$result->skip( __( 'Soubor už ve složce je', 'smrk-toolkit' ) );
			return;
		}

		if ( $current ) {
			$result->skip( __( 'Soubor je v Toolkitu už v jiné složce (nepřesunut)', 'smrk-toolkit' ), '#' . $attachment_id );
			return;
		}

		if ( ! $dry_run ) {
			$this->repository->assign( array( $attachment_id ), $target );
		}

		$result->imported();
	}

	/**
	 * ID cílové složky Toolkitu pro složku FileBird (0 = neznámá složka, -1 = jen náhled).
	 */
	private function resolve( int $source_id ): int {
		if ( isset( $this->resolved[ $source_id ] ) ) {
			return $this->resolved[ $source_id ];
		}

		$folders = $this->source_folders();

		if ( ! isset( $folders[ $source_id ] ) ) {
			return $this->resolved[ $source_id ] = 0;
		}

		$map = $this->map();

		if ( isset( $map[ $source_id ] ) && $this->repository->find( $map[ $source_id ] ) ) {
			return $this->resolved[ $source_id ] = $map[ $source_id ];
		}

		// Pokračování náhledu v dalším requestu: složka se zatím nezaložila.
		return $this->resolved[ $source_id ] = $this->find_by_name( $this->path( $source_id ) ) ?: -1;
	}

	/**
	 * Název s cestou přes rodiče, např. „Produkty / Fotky“. Hlídá zacyklení rodičů.
	 */
	private function path( int $source_id ): string {
		$folders = $this->source_folders();
		$names   = array();
		$seen    = array();
		$id      = $source_id;

		while ( $id && isset( $folders[ $id ] ) && ! isset( $seen[ $id ] ) ) {
			$seen[ $id ] = true;
			array_unshift( $names, $folders[ $id ]['name'] );
			$id = $folders[ $id ]['parent'];
		}

		return implode( self::PATH_SEPARATOR, $names );
	}

	private function find_by_name( string $name ): int {
		foreach ( $this->repository->all() as $folder ) {
			if ( $folder['name'] === $name ) {
				return $folder['id'];
			}
		}

		return 0;
	}

	/**
	 * @return array<int,int>
	 */
	private function map(): array {
		$map = get_option( $this->map_option(), array() );

		return is_array( $map ) ? array_map( 'intval', $map ) : array();
	}

	private function remember( int $source_id, int $target_id ): void {
		$map               = $this->map();
		$map[ $source_id ] = $target_id;

		update_option( $this->map_option(), $map, false );
	}

	/**
	 * ID složek FileBird 4+ (tabulka) a starších verzí (termíny) se můžou překrývat — mapování zvlášť.
	 */
	private function map_option(): string {
		return $this->has_tables() ? self::MAP_OPTION : self::MAP_OPTION . '_legacy';
	}

	private function has_tables(): bool {
		if ( null === $this->has_tables ) {
			global $wpdb;

			$table            = $wpdb->prefix . 'fbv';
			$this->has_tables = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		return $this->has_tables;
	}

	/**
	 * Složky zdroje seřazené podle rodiče a pořadí, klíč = ID.
	 *
	 * @return array<int,array{id:int,name:string,parent:int,ord:int}>
	 */
	private function source_folders(): array {
		if ( null !== $this->folders ) {
			return $this->folders;
		}

		global $wpdb;

		if ( $this->has_tables() ) {
			// FileBird 4+. SELECT * kvůli rozdílům ve sloupcích mezi verzemi (ord, type).
			$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}fbv ORDER BY parent ASC, id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			// FileBird 1–3: taxonomie nt_wmc_folder.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id AS id, t.name, tt.parent, 0 AS ord FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s ORDER BY tt.parent ASC, t.term_id ASC", 'nt_wmc_folder' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		$this->folders = array();

		foreach ( $rows ?: array() as $row ) {
			$name = trim( wp_strip_all_tags( (string) ( $row['name'] ?? '' ) ) );

			if ( '' === $name ) {
				continue;
			}

			$this->folders[ (int) $row['id'] ] = array(
				'id'     => (int) $row['id'],
				'name'   => $name,
				'parent' => (int) ( $row['parent'] ?? 0 ),
				'ord'    => (int) ( $row['ord'] ?? 0 ),
			);
		}

		uasort(
			$this->folders,
			static function ( array $a, array $b ): int {
				return array( $a['parent'], $a['ord'], $a['id'] ) <=> array( $b['parent'], $b['ord'], $b['id'] );
			}
		);

		return $this->folders;
	}

	private function assignment_count(): int {
		global $wpdb;

		if ( $this->has_tables() ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}fbv_attachment_folder" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s", 'nt_wmc_folder' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * @return array<int,array{folder_id:int,attachment_id:int}>
	 */
	private function assignments( int $offset, int $limit ): array {
		global $wpdb;

		if ( $this->has_tables() ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT folder_id, attachment_id FROM {$wpdb->prefix}fbv_attachment_folder ORDER BY attachment_id ASC, folder_id ASC LIMIT %d, %d", $offset, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT tt.term_id AS folder_id, tr.object_id AS attachment_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s ORDER BY tr.object_id ASC, tt.term_id ASC LIMIT %d, %d", 'nt_wmc_folder', $offset, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		return array_map(
			static function ( array $row ): array {
				return array(
					'folder_id'     => (int) $row['folder_id'],
					'attachment_id' => (int) $row['attachment_id'],
				);
			},
			$rows ?: array()
		);
	}
}
