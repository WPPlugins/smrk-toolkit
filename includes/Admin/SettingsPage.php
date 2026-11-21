<?php

namespace Smrk\Admin;

use Smrk\ModuleRegistry;
use Smrk\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rozcestník SMRK — grid všech modulů s togglem jen pro moduly s hotovou třídou.
 */
class SettingsPage {

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hooknuto na admin_init (viz Plugin::boot()) — musí proběhnout PŘED jakýmkoliv
	 * HTML výstupem. Kdyby se o uložení+redirect pokoušel až page callback (render níže),
	 * WP admin-header.php už by mezitím poslal hlavičky a redirect by přišel pozdě.
	 */
	public function maybe_handle_save(): void {
		if ( ! isset( $_POST['smrk_settings_nonce'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_save_settings', 'smrk_settings_nonce' );

		$this->handle_save();
	}

	public function render(): void {
		if ( ! current_user_can( 'smrk_view_toolkit' ) ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$settings = $this->plugin->settings();

		// Plný Rozcestník (zapínání modulů, Oprávnění, bílý štítek...) je
		// vždy jen pro manage_options — Editor s povoleným přístupem k
		// vybraným modulům dostane zjednodušený seznam jen TĚCH modulů,
		// na které má smrk_manage_{slug} (viz MenuController::grant_dynamic_caps()).
		if ( ! current_user_can( 'manage_options' ) ) {
			$this->render_editor_index( $settings );
			return;
		}

		$definitions = $this->sorted_definitions( ModuleRegistry::definitions(), $settings );
		$saved       = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$branding    = $settings->branding();

		include SMRK_PLUGIN_DIR . 'includes/Admin/views/settings-page.php';
	}

	private function render_editor_index( \Smrk\Settings $settings ): void {
		$accessible = array();

		foreach ( ModuleRegistry::definitions() as $slug => $definition ) {
			if ( empty( $definition['class'] ) || ! $settings->is_enabled( $slug ) ) {
				continue;
			}

			if ( current_user_can( 'smrk_manage_' . $slug ) ) {
				$accessible[ $slug ] = $definition;
			}
		}

		uasort(
			$accessible,
			static function ( array $a, array $b ): int {
				return strnatcasecmp( $a['label'], $b['label'] );
			}
		);

		$title = $settings->dashboard_title();

		include SMRK_PLUGIN_DIR . 'includes/Admin/views/settings-page-editor.php';
	}

	/**
	 * Zapnuté moduly první (abecedně podle názvu), vypnuté/nedostavěné za nimi
	 * (taky abecedně) — ať uživatel hned vidí, co reálně používá.
	 *
	 * @param array<string, array{label:string, description:string, class:?string}> $definitions
	 * @return array<string, array{label:string, description:string, class:?string}>
	 */
	private function sorted_definitions( array $definitions, \Smrk\Settings $settings ): array {
		$enabled  = array();
		$disabled = array();

		foreach ( $definitions as $slug => $definition ) {
			if ( ! empty( $definition['class'] ) && $settings->is_enabled( $slug ) ) {
				$enabled[ $slug ] = $definition;
			} else {
				$disabled[ $slug ] = $definition;
			}
		}

		$by_label = static function ( array $a, array $b ): int {
			return strnatcasecmp( $a['label'], $b['label'] );
		};

		uasort( $enabled, $by_label );
		uasort( $disabled, $by_label );

		return $enabled + $disabled;
	}

	private function handle_save(): void {
		check_admin_referer( 'smrk_save_settings', 'smrk_settings_nonce' );

		$definitions = ModuleRegistry::definitions();

		// Zachyceno PŘED set_enabled_modules() — potřeba níž pro poznání
		// nově aktivovaných modulů (jejich checkbox "Viditelnost v menu" na
		// tabu Oprávnění se v TOMHLE requestu vůbec nevykreslil, protože při
		// načtení stránky ještě byly vypnuté).
		$previously_enabled = $this->plugin->settings()->all()['modules_enabled'];

		$submitted = array();
		if ( isset( $_POST['smrk_modules'] ) && is_array( $_POST['smrk_modules'] ) ) {
			$submitted = array_map( 'sanitize_key', wp_unslash( $_POST['smrk_modules'] ) );
		}

		$new_enabled = array();
		foreach ( $definitions as $slug => $definition ) {
			if ( empty( $definition['class'] ) ) {
				continue; // modul bez hotové třídy nejde zapnout
			}

			$new_enabled[ $slug ] = in_array( $slug, $submitted, true );

			if ( $new_enabled[ $slug ] && empty( $previously_enabled[ $slug ] ) && '' !== ModuleRegistry::unavailable_reason( $slug ) ) {
				$new_enabled[ $slug ] = false; // nedostupný modul (např. Import bez zdrojového pluginu) nejde zapnout
			}
		}

		$diff = $this->plugin->settings()->set_enabled_modules( $new_enabled );

		foreach ( $diff as $slug => $is_enabled ) {
			$module = ModuleRegistry::instantiate( $slug );

			if ( ! $module ) {
				continue;
			}

			$is_enabled ? $module->activate() : $module->deactivate();
		}

		$this->plugin->settings()->set_branding(
			array(
				'custom_name' => isset( $_POST['smrk_custom_name'] ) ? sanitize_text_field( wp_unslash( $_POST['smrk_custom_name'] ) ) : '',
				'hide_credit' => isset( $_POST['smrk_hide_credit'] ),
			)
		);

		$menu_visible_submitted = isset( $_POST['smrk_menu_visible'] ) && is_array( $_POST['smrk_menu_visible'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['smrk_menu_visible'] ) )
			: array();

		$editor_access_submitted = isset( $_POST['smrk_editor_access'] ) && is_array( $_POST['smrk_editor_access'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['smrk_editor_access'] ) )
			: array();

		$menu_hidden    = array();
		$editor_access  = array();

		foreach ( $definitions as $slug => $definition ) {
			if ( empty( $definition['class'] ) ) {
				continue;
			}

			$just_activated = empty( $previously_enabled[ $slug ] ) && ! empty( $new_enabled[ $slug ] );

			if ( $just_activated ) {
				// Čerstvě zapnutý modul — jeho checkbox na tabu Oprávnění se
				// v tomhle requestu vůbec nevykreslil (byl při načtení stránky
				// pořád vypnutý), takže se nemohl ani zaškrtnout. Default:
				// rovnou viditelný v menu, ne tiše schovaný.
				$menu_hidden[ $slug ] = false;
			} else {
				// Checkbox odeslaný = "zobrazit v menu" (výchozí stav) — v uložení
				// se proto drží opačný příznak "hidden", ať se nová položka bez
				// explicitního odškrtnutí nikdy nezačne tiše schovávat.
				$menu_hidden[ $slug ] = ! in_array( $slug, $menu_visible_submitted, true );
			}

			$editor_access[ $slug ] = in_array( $slug, $editor_access_submitted, true );
		}

		$this->plugin->settings()->set_menu_hidden_modules( $menu_hidden );
		$this->plugin->settings()->set_editor_access_modules( $editor_access );

		// Post/Redirect/Get — bez tohohle by admin_menu (proběhne dřív než tahle metoda
		// v rámci stejného requestu) ukazovalo submenu podle starého stavu až do refreshe.
		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk' ) ) );
		exit;
	}
}
