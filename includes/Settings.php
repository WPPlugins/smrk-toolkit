<?php

namespace Smrk;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Čtení/zápis jediné option `smrk_settings` (modules_enabled + per-modul konfig).
 */
class Settings {

	const OPTION = 'smrk_settings';

	/**
	 * @var array|null
	 */
	private $cache = null;

	public function all(): array {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = wp_parse_args(
				is_array( $stored ) ? $stored : array(),
				array(
					'modules_enabled'       => array(),
					'modules'               => array(),
					'branding'              => array(),
					'modules_menu_hidden'   => array(),
					'modules_editor_access' => array(),
				)
			);
		}

		return $this->cache;
	}

	/**
	 * @return array{hide_credit:bool,custom_name:string}
	 */
	public function branding(): array {
		return wp_parse_args(
			(array) $this->all()['branding'],
			array(
				'hide_credit' => false,
				'custom_name' => '',
			)
		);
	}

	/**
	 * @param array{hide_credit:bool,custom_name:string} $branding
	 */
	public function set_branding( array $branding ): void {
		$this->cache             = $this->all();
		$this->cache['branding'] = $branding;

		update_option( self::OPTION, $this->cache );
	}

	/**
	 * Vlastní název pluginu (bílý štítek) — prázdný string = výchozí "SMRK".
	 * Použij v nadpisech modulových stránek (viz AbstractModule::heading()).
	 */
	public function brand_name(): string {
		return trim( (string) $this->branding()['custom_name'] );
	}

	/**
	 * Titulek rozcestníku a název položky v admin menu — na rozdíl od
	 * brand_name() (krátký prefix pro "X — Modul") má výchozí hodnotu delší
	 * ("SMRK Toolkit"), stejně jako doteď natvrdo v MenuController/settings-page.php.
	 */
	public function dashboard_title(): string {
		$custom = $this->brand_name();

		return '' !== $custom ? $custom : __( 'SMRK Toolkit', 'smrk-toolkit' );
	}

	/**
	 * Prefix pro nadpisy modulových stránek ("{prefix} — Modul") — výchozí "SMRK".
	 */
	public function module_heading_prefix(): string {
		$custom = $this->brand_name();

		return '' !== $custom ? $custom : 'SMRK';
	}

	public function is_enabled( string $slug ): bool {
		$all = $this->all();

		return ! empty( $all['modules_enabled'][ $slug ] );
	}

	/**
	 * Konfigurace konkrétního modulu (např. 'reorder.post_types').
	 */
	public function module_config( string $slug, array $default = array() ): array {
		$all = $this->all();

		if ( isset( $all['modules'][ $slug ] ) && is_array( $all['modules'][ $slug ] ) ) {
			return wp_parse_args( $all['modules'][ $slug ], $default );
		}

		return $default;
	}

	/**
	 * Uloží nový stav modules_enabled. Vrátí diff (slug => true|false) jen pro sluggy,
	 * které se oproti předchozímu stavu skutečně změnily — volající podle toho zavolá
	 * activate()/deactivate() na dotčených modulech.
	 */
	public function set_enabled_modules( array $new_enabled ): array {
		$previous = $this->all()['modules_enabled'];
		$diff     = array();

		foreach ( $new_enabled as $slug => $enabled ) {
			$was_enabled = ! empty( $previous[ $slug ] );
			$is_enabled  = (bool) $enabled;

			if ( $was_enabled !== $is_enabled ) {
				$diff[ $slug ] = $is_enabled;
			}
		}

		$this->cache                     = $this->all();
		$this->cache['modules_enabled'] = $new_enabled;

		update_option( self::OPTION, $this->cache );

		return $diff;
	}

	public function set_module_config( string $slug, array $config ): void {
		$this->cache                    = $this->all();
		$this->cache['modules'][ $slug ] = $config;

		update_option( self::OPTION, $this->cache );
	}

	/**
	 * Modul zůstává plně funkční (hooky/cron/frontend beze změny) — jen se
	 * jeho položka schová z viditelného submenu pod "SMRK" (viz
	 * MenuController::register_menu()). Stránka samotná zůstává dostupná na
	 * přímou URL (ať jde z dlaždice na Rozcestníku znovu zobrazit).
	 */
	public function is_menu_hidden( string $slug ): bool {
		return ! empty( $this->all()['modules_menu_hidden'][ $slug ] );
	}

	/**
	 * @param array<string,bool> $hidden
	 */
	public function set_menu_hidden_modules( array $hidden ): void {
		$this->cache                          = $this->all();
		$this->cache['modules_menu_hidden'] = $hidden;

		update_option( self::OPTION, $this->cache );
	}

	/**
	 * Jestli role Editor smí vidět a spravovat nastavení daného modulu — viz
	 * MenuController::user_has_cap() (dynamická capability
	 * "smrk_manage_{slug}", ne trvalá změna role).
	 */
	public function has_editor_access( string $slug ): bool {
		return ! empty( $this->all()['modules_editor_access'][ $slug ] );
	}

	/**
	 * @param array<string,bool> $access
	 */
	public function set_editor_access_modules( array $access ): void {
		$this->cache                            = $this->all();
		$this->cache['modules_editor_access'] = $access;

		update_option( self::OPTION, $this->cache );
	}

	/**
	 * Aspoň jeden modul má povolený přístup pro Editora — řídí, jestli se
	 * top-level menu "SMRK" vůbec Editorovi zobrazí (viz MenuController).
	 */
	public function any_editor_access(): bool {
		return ! empty( array_filter( $this->all()['modules_editor_access'] ) );
	}
}
