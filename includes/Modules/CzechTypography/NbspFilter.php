<?php

namespace Smrk\Modules\CzechTypography;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Vkládá nedělitelnou mezeru (&nbsp;) za jednopísmenné předložky a spojky
 * (k, s, v, z, o, u, a, i), ať nezůstávají osamocené na konci řádku.
 *
 * Pracuje jen na textových uzlech — HTML tagy, atributy a obsah
 * prvků script, style, pre, code a textarea se nechávají beze změny.
 */
class NbspFilter {

	private const SKIP_TAGS = array( 'script', 'style', 'pre', 'code', 'textarea' );

	// Hranice před slovem: začátek řetězce, mezera nebo otevírací závorka (typicky
	// "(k moci)"). Group 1 se pak jen replace-uje beze změny, sama nekonzumuje
	// hraniční znak (zero-width lookbehind), takže funguje i pro slova hned za sebou
	// ("k i k moci" — každé z nich dostane nbsp, ne jen první).
	private const PATTERN = '/(?<=^|\s|\()([ksvzaiou])(\s)+/iu';

	public static function process( string $html ): string {
		if ( '' === trim( $html ) ) {
			return $html;
		}

		$segments = preg_split( '/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );

		if ( false === $segments ) {
			return $html;
		}

		$skip_stack = array();
		$output     = '';

		foreach ( $segments as $segment ) {
			if ( '' !== $segment && '<' === $segment[0] ) {
				$tag_name = self::tag_name( $segment );

				if ( $tag_name && in_array( $tag_name, self::SKIP_TAGS, true ) ) {
					if ( '/' === $segment[1] ) {
						array_pop( $skip_stack );
					} elseif ( '/' !== substr( rtrim( $segment, '>' ), -1 ) ) { // ne self-closing <tag/>
						$skip_stack[] = $tag_name;
					}
				}

				$output .= $segment;
				continue;
			}

			$output .= empty( $skip_stack ) ? self::process_text( $segment ) : $segment;
		}

		return $output;
	}

	private static function process_text( string $text ): string {
		$result = preg_replace( self::PATTERN, '$1&nbsp;', $text );

		// esc_html() nekóduje existující entity znovu (&nbsp;, &#8211; z wptexturize…),
		// jen escapuje případné holé <, >, &, uvozovky v textovém uzlu.
		return esc_html( null === $result ? $text : $result );
	}

	private static function tag_name( string $tag ): ?string {
		if ( preg_match( '/^<\/?([a-zA-Z0-9]+)/', $tag, $matches ) ) {
			return strtolower( $matches[1] );
		}

		return null;
	}
}
