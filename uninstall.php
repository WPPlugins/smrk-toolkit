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
delete_option( 'smrk_cache_probe_token' );
delete_option( 'smrk_import_results' );

// 2FA přihlášení — klíče, záložní kódy a stav u všech uživatelů.
require_once __DIR__ . '/includes/Modules/TwoFactor/UserTwoFactor.php';

foreach ( \Smrk\Modules\TwoFactor\UserTwoFactor::META_KEYS as $smrk_2fa_meta_key ) {
	delete_metadata( 'user', 0, $smrk_2fa_meta_key, '', true );
}

// Zabezpečení — log událostí a dočasné blokace IP.
global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'smrk_security_log' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
delete_option( 'smrk_security_lockouts' );
wp_clear_scheduled_hook( 'smrk_security_prune' );

// Drop-in včasné cache a jeho konfigurace (deaktivace je už měla smazat) — advanced-cache.php
// jen se značkou SMRK, cizí soubor jiného cache pluginu zůstává.
$smrk_dropin = WP_CONTENT_DIR . '/advanced-cache.php';

if ( is_file( $smrk_dropin ) && false !== strpos( (string) file_get_contents( $smrk_dropin, false, null, 0, 16384 ), 'SMRK-TOOLKIT-ADVANCED-CACHE' ) ) {
	wp_delete_file( $smrk_dropin );
}

// Vlastní řádek WP_CACHE (wp-config.php / .env v Bedrocku) se značkou SMRK; cizí definice zůstává.
require_once __DIR__ . '/includes/Modules/Cache/WpCacheSwitch.php';
( new \Smrk\Modules\Cache\WpCacheSwitch() )->disable();

$smrk_upload_dir = wp_upload_dir( null, false );
wp_delete_file( trailingslashit( $smrk_upload_dir['basedir'] ) . 'smrk-cache/config.php' );
