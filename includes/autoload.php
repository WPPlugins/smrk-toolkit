<?php
/**
 * Lehký PSR-4-like autoloader pro Smrk\ — bez závislosti na Composeru za běhu.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	function ( $class ) {
		$prefix = 'Smrk\\';

		if ( strncmp( $prefix, $class, strlen( $prefix ) ) !== 0 ) {
			return;
		}

		$relative_class = substr( $class, strlen( $prefix ) );
		$relative_path  = str_replace( '\\', '/', $relative_class ) . '.php';
		$file           = SMRK_PLUGIN_DIR . 'includes/' . $relative_path;

		if ( file_exists( $file ) ) {
			require $file;
		}
	}
);
