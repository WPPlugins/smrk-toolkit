<?php
/**
 * Spustí se jen při úplném smazání pluginu z pluginů (ne při pouhé deaktivaci).
 * Postupně se doplňuje s přibývajícími moduly — zatím maže jen hlavní nastavení.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'smrk_settings' );
delete_option( 'smrk_version' );
