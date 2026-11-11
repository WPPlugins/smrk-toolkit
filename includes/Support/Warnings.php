<?php

namespace Smrk\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sdílené vykreslení informativních upozornění na stav webu/WP nastavení — viz
 * ModuleInterface::warnings(). Na rozdíl od Conflicts nejde o jiný plugin, jen
 * o konfigurační stav (např. "vyhledávače jsou nastavené jako nežádoucí").
 */
class Warnings {

	/**
	 * @param array<int, array{message:string, active:bool}> $warnings
	 * @return array<int, array{message:string, active:bool}>
	 */
	public static function active( array $warnings ): array {
		return array_values(
			array_filter(
				$warnings,
				static function ( $warning ) {
					return ! empty( $warning['active'] );
				}
			)
		);
	}

	/**
	 * @param array<int, array{message:string, active:bool}> $warnings
	 */
	public static function has_active( array $warnings ): bool {
		return ! empty( self::active( $warnings ) );
	}

	/**
	 * @param array<int, array{message:string, active:bool}> $warnings
	 */
	public static function render_notice( array $warnings ): void {
		foreach ( self::active( $warnings ) as $warning ) {
			printf(
				'<div class="notice notice-warning inline"><p><span class="dashicons dashicons-warning" aria-hidden="true"></span> %s</p></div>',
				esc_html( $warning['message'] )
			);
		}
	}
}
