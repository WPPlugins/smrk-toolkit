<?php

namespace Smrk\Contracts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kontrakt, který musí splňovat každý SMRK modul.
 */
interface ModuleInterface {

	/**
	 * Stabilní klíč modulu — používá se jako klíč v nastavení a součást menu slugu.
	 */
	public function slug(): string;

	/**
	 * Lidský název modulu (přeložený) pro toggle na Settings stránce a submenu.
	 */
	public function label(): string;

	/**
	 * Jednořádkový popis modulu na Settings stránce.
	 */
	public function description(): string;

	/**
	 * Zda modul přidává vlastní submenu stránku pod "SMRK", když je zapnutý.
	 */
	public function has_submenu(): bool;

	/**
	 * Titulek submenu položky (relevantní jen když has_submenu() === true).
	 */
	public function submenu_title(): string;

	/**
	 * WP capability potřebná k zobrazení submenu stránky modulu.
	 */
	public function submenu_capability(): string;

	/**
	 * Zaregistruje WP hooky modulu. Volá se JEN pokud je modul zapnutý.
	 */
	public function register(): void;

	/**
	 * Vykreslí tělo submenu stránky modulu (jen když has_submenu() === true).
	 */
	public function render_page(): void;

	/**
	 * Jednorázově se zavolá při přepnutí modulu z vypnuto -> zapnuto.
	 */
	public function activate(): void;

	/**
	 * Jednorázově se zavolá při přepnutí modulu ze zapnuto -> vypnuto.
	 */
	public function deactivate(): void;

	/**
	 * Seznam pluginů/funkcí, se kterými může tenhle modul kolidovat (duplicitní
	 * zpracování stejné věci dvěma pluginy najednou) — SMRK sám takový plugin
	 * nevypíná, jen na aktivní konflikt upozorní.
	 *
	 * @return array<int, array{label:string, active:bool}>
	 */
	public function conflicts(): array;

	/**
	 * Informativní upozornění na stav webu/WP nastavení relevantní pro tenhle modul
	 * (např. "vyhledávače jsou nastavené jako nežádoucí") — na rozdíl od conflicts()
	 * nejde o jiný plugin, jen o konfigurační stav, který stojí za zmínku.
	 *
	 * @return array<int, array{message:string, active:bool}>
	 */
	public function warnings(): array;
}
