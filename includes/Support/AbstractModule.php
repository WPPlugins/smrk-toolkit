<?php

namespace Smrk\Support;

use Smrk\Contracts\ModuleInterface;
use Smrk\Plugin;
use Smrk\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Základ pro moduly — výchozí bezsubmenu chování + pohodlný přístup k nastavení.
 */
abstract class AbstractModule implements ModuleInterface {

	public function has_submenu(): bool {
		return false;
	}

	public function submenu_title(): string {
		return $this->label();
	}

	/**
	 * Dynamická capability "smrk_manage_{slug}" — admin ji má vždy (mapuje se
	 * na manage_options, viz MenuController::user_has_cap()), Editor jen když
	 * mu ji admin výslovně povolí v tabu Oprávnění. Modul samotný uvnitř
	 * (render_page, uložení nastavení, AJAX) používá current_user_can_manage(),
	 * ne natvrdo 'manage_options' — jinak by Editor viděl položku v menu, ale
	 * narazil na "nemáte oprávnění" při každé akci.
	 */
	public function submenu_capability(): string {
		return 'smrk_manage_' . $this->slug();
	}

	/**
	 * Zkratka pro current_user_can( $this->submenu_capability() ) — použij
	 * místo current_user_can('manage_options') všude uvnitř modulu (render_page,
	 * ukládání nastavení, AJAX handlery), ať zapnuté oprávnění pro Editora
	 * skutečně funguje na celé šířce modulu, ne jen na zobrazení stránky.
	 */
	protected function current_user_can_manage(): bool {
		return current_user_can( $this->submenu_capability() );
	}

	public function render_page(): void {
	}

	public function activate(): void {
	}

	public function deactivate(): void {
	}

	public function conflicts(): array {
		return array();
	}

	public function warnings(): array {
		return array();
	}

	protected function settings(): Settings {
		return Plugin::instance()->settings();
	}

	/**
	 * Nadpis modulové stránky ve tvaru "{prefix} — {$suffix}" — prefix je buď
	 * výchozí "SMRK", nebo vlastní název nastavený v Nastavení → bílý štítek.
	 */
	public function heading( string $suffix ): string {
		return $this->settings()->module_heading_prefix() . ' — ' . $suffix;
	}
}
