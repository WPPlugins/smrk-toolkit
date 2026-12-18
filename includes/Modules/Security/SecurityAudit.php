<?php

namespace Smrk\Modules\Security;

use Smrk\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rychlá kontrola nastavení webu na Přehledu — jen čte stav, nic nemění ani neodesílá.
 */
class SecurityAudit {

	/**
	 * @param array<string,mixed> $config
	 * @return array<int,array{icon:string,label:string,ok:bool,hint:string}>
	 */
	public static function checks( array $config ): array {
		$settings = Plugin::instance()->settings();
		$updates  = function_exists( 'wp_get_update_data' ) ? (int) wp_get_update_data()['counts']['total'] : 0;
		$debug    = defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY );

		return array(
			array(
				'icon'  => 'dashicons-lock',
				'label' => __( 'Web běží na HTTPS', 'smrk-toolkit' ),
				'ok'    => 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ),
				'hint'  => __( 'Adresa webu v Nastavení → Obecné začíná http://. Přihlašovací údaje pak jdou sítí nešifrovaně.', 'smrk-toolkit' ),
			),
			array(
				'icon'  => 'dashicons-admin-users',
				'label' => __( 'Žádný účet s uživatelským jménem „admin“', 'smrk-toolkit' ),
				'ok'    => ! username_exists( 'admin' ),
				'hint'  => __( 'Jméno „admin“ zkouší roboti jako první. Založ nového administrátora a starý účet smaž (obsah převeď na nový).', 'smrk-toolkit' ),
			),
			array(
				'icon'  => 'dashicons-editor-code',
				'label' => __( 'PHP chyby se nevypisují návštěvníkům', 'smrk-toolkit' ),
				'ok'    => ! $debug,
				'hint'  => __( 'WP_DEBUG je zapnutý a chyby se vypisují do stránky (WP_DEBUG_DISPLAY). Na produkci prozrazují cesty a verze.', 'smrk-toolkit' ),
			),
			array(
				'icon'  => 'dashicons-edit',
				'label' => __( 'Editor souborů v administraci je vypnutý', 'smrk-toolkit' ),
				'ok'    => ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) || ! empty( $config['disable_file_edit'] ),
				'hint'  => __( 'Kdo získá účet administrátora, může přes editor rovnou vložit PHP kód. Zapni volbu v záložce Zpevnění.', 'smrk-toolkit' ),
			),
			array(
				'icon'  => 'dashicons-update',
				'label' => __( 'WordPress, pluginy a šablony jsou aktuální', 'smrk-toolkit' ),
				'ok'    => 0 === $updates,
				/* translators: %d: počet dostupných aktualizací */
				'hint'  => sprintf( _n( 'Čeká %d aktualizace (Nástěnka → Aktualizace).', 'Čeká %d aktualizací (Nástěnka → Aktualizace).', $updates, 'smrk-toolkit' ), $updates ),
			),
			array(
				'icon'  => 'dashicons-smartphone',
				'label' => __( 'Dvoufázové přihlášení (modul 2FA přihlášení)', 'smrk-toolkit' ),
				'ok'    => $settings->is_enabled( 'two-factor' ),
				'hint'  => __( 'Zapni modul 2FA přihlášení a vynuť ho aspoň pro administrátory.', 'smrk-toolkit' ),
			),
			array(
				'icon'  => 'dashicons-backup',
				'label' => __( 'Pravidelné zálohy (modul Zálohování)', 'smrk-toolkit' ),
				'ok'    => $settings->is_enabled( 'backup' ),
				'hint'  => __( 'Bez zálohy se po napadení není kam vrátit. Zapni modul Zálohování, nebo zálohuj na hostingu.', 'smrk-toolkit' ),
			),
			array(
				'icon'  => 'dashicons-performance',
				'label' => __( 'PHP 8.2 nebo novější', 'smrk-toolkit' ),
				'ok'    => version_compare( PHP_VERSION, '8.2', '>=' ),
				/* translators: %s: verze PHP */
				'hint'  => sprintf( __( 'Server běží na PHP %s, které už nedostává bezpečnostní opravy. Požádej hosting o novější verzi.', 'smrk-toolkit' ), PHP_VERSION ),
			),
		);
	}
}
