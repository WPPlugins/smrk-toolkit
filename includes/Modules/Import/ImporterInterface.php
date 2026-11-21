<?php

namespace Smrk\Modules\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kontrakt importéru dat z jiného pluginu (modul Import).
 *
 * Importér čte data PŘÍMO z databáze (tabulky, options, meta). V přehledu
 * se ale nabízí jen importér, jehož zdrojový plugin je právě aktivní
 * (source_plugins()). Zdroj nikdy nemění ani nemaže. Import
 * musí být idempotentní: opakovaný běh nad stejnými daty nic nezdvojí, jen
 * položky přeskočí (ImportResult::skip()).
 *
 * Zpracování je po dávkách: ImportRunner volá import_batch() s rostoucím
 * $offset (počet už zpracovaných zdrojových položek), dokud importér nevrátí
 * méně položek než $limit. Pořadí položek musí být stabilní (typicky ORDER BY ID).
 */
interface ImporterInterface {

	/**
	 * Stabilní klíč importéru (např. "yoast-seo") — v URL, uloženém výsledku a WP-CLI.
	 */
	public function id(): string;

	/**
	 * Název zdroje (např. "Yoast SEO").
	 */
	public function label(): string;

	/**
	 * Soubory zdrojového pluginu (např. "wordpress-seo/wp-seo.php") — importér
	 * se nabízí, jen když je aspoň jeden z nich aktivní.
	 *
	 * @return array<int,string>
	 */
	public function source_plugins(): array;

	/**
	 * Skupina pro zobrazení v přehledu (např. "SEO", "Přesměrování").
	 */
	public function group(): string;

	/**
	 * Jednou větou, co se importuje a kam.
	 */
	public function description(): string;

	/**
	 * Slug modulu Toolkitu, do kterého importér zapisuje — import jde spustit,
	 * jen když je ten modul zapnutý (jinak by data ležela bez užitku).
	 */
	public function target_module(): string;

	/**
	 * Počet zdrojových položek v DB (0 = data zdroje nenalezena).
	 */
	public function count(): int;

	/**
	 * Zpracuje jednu dávku zdrojových položek a výsledek zapíše do $result.
	 * Při $dry_run nic nezapisuje, jen spočítá, co by se stalo.
	 *
	 * @return int Počet zpracovaných zdrojových položek (méně než $limit = konec).
	 */
	public function import_batch( int $offset, int $limit, ImportResult $result, bool $dry_run ): int;
}
