<?php

namespace Smrk\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sdílené vykreslení varování před aktivními konfliktními pluginy — viz
 * ModuleInterface::conflicts(). SMRK je jediný plugin, který používáme; tenhle
 * mechanismus jen upozorní, když by na webu náhodou běžel i jiný nástroj řešící
 * totéž (duplicitní zpracování), ne že by ho sám vypínal.
 */
class Conflicts {

	/**
	 * @param array<int, array{label:string, active:bool}> $conflicts
	 * @return array<int, array{label:string, active:bool}>
	 */
	public static function active( array $conflicts ): array {
		return array_values(
			array_filter(
				$conflicts,
				static function ( $conflict ) {
					return ! empty( $conflict['active'] );
				}
			)
		);
	}

	/**
	 * @param array<int, array{label:string, active:bool}> $conflicts
	 */
	public static function render_notice( array $conflicts ): void {
		$active = self::active( $conflicts );

		if ( empty( $active ) ) {
			return;
		}

		$labels = wp_list_pluck( $active, 'label' );

		printf(
			'<div class="notice notice-warning inline"><p><span class="dashicons dashicons-warning" aria-hidden="true"></span> %s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: seznam názvů kolidujících pluginů oddělených čárkou */
					_n(
						'Detekován aktivní plugin %s, který může s tímto modulem kolidovat (duplicitní zpracování). Doporučujeme ho deaktivovat.',
						'Detekovány aktivní pluginy %s, které mohou s tímto modulem kolidovat (duplicitní zpracování). Doporučujeme je deaktivovat.',
						count( $labels ),
						'smrk-toolkit'
					),
					implode( ', ', $labels )
				)
			)
		);
	}

	/**
	 * @param array<int, array{label:string, active:bool}> $conflicts
	 */
	public static function has_active( array $conflicts ): bool {
		return ! empty( self::active( $conflicts ) );
	}

	/**
	 * Zjistí, jestli je daný plugin aktivní podle jeho souboru (např.
	 * 'duplicate-post/duplicate-post.php') — bezpečné volat i mimo wp-admin.
	 */
	public static function plugin_active( string $plugin_file ): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( $plugin_file );
	}
}
