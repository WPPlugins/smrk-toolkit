<?php

namespace Smrk\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Načte Vite manifest.json a zaregistruje hashované built assety.
 * Žádný Composer/Node požadavek za běhu — jen čte statický JSON.
 */
class Vite {

	private static ?array $manifest = null;

	private static function manifest(): array {
		if ( null === self::$manifest ) {
			$path = SMRK_PLUGIN_DIR . 'assets/dist/.vite/manifest.json';

			self::$manifest = file_exists( $path )
				? (array) json_decode( (string) file_get_contents( $path ), true )
				: array();
		}

		return self::$manifest;
	}

	/**
	 * Zaregistruje JS/CSS pro daný zdrojový entry (klíč v manifest.json), např. 'resources/js/admin.js'.
	 *
	 * @param array<int,string> $deps WP script handly, na kterých entry závisí (např. 'wp-plugins', 'wp-element').
	 */
	public static function enqueue( string $entry, string $handle, array $deps = array() ): void {
		$manifest = self::manifest();

		if ( empty( $manifest[ $entry ] ) ) {
			return;
		}

		$item = $manifest[ $entry ];

		if ( ! empty( $item['file'] ) ) {
			wp_enqueue_script( $handle, SMRK_PLUGIN_URL . 'assets/dist/' . $item['file'], $deps, SMRK_VERSION, true );
		}

		if ( ! empty( $item['css'] ) && is_array( $item['css'] ) ) {
			foreach ( $item['css'] as $index => $css_file ) {
				$css_handle = 0 === $index ? $handle : $handle . '-' . $index;
				wp_enqueue_style( $css_handle, SMRK_PLUGIN_URL . 'assets/dist/' . $css_file, array(), SMRK_VERSION );
			}
		}
	}
}
