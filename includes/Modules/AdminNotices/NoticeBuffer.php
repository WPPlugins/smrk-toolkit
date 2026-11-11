<?php

namespace Smrk\Modules\AdminNotices;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rozpozná jednotlivé `<div class="notice ...">` bloky uvnitř vyrenderovaného
 * admin_notices/all_admin_notices výstupu — ruční počítání <div>/</div> párů
 * (ne regex s .*?), ať to nekorumpuje bloky s vnořenými divy uvnitř.
 */
class NoticeBuffer {

	/**
	 * @return array<int, array{html:string, text:string, signature:string}>
	 */
	public static function extract_blocks( string $html ): array {
		$blocks = array();
		$offset = 0;

		while ( preg_match( '/<div[^>]*\bclass="[^"]*\bnotice\b[^"]*"[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE, $offset ) ) {
			$start   = $m[0][1];
			$pos     = $start + strlen( $m[0][0] );
			$depth   = 1;

			while ( $depth > 0 && preg_match( '/<(\/?)div\b[^>]*>/i', $html, $tm, PREG_OFFSET_CAPTURE, $pos ) ) {
				$pos    = $tm[0][1] + strlen( $tm[0][0] );
				$depth += ( '/' === $tm[1][0] ) ? -1 : 1;
			}

			if ( $depth > 0 ) {
				break; // neuzavřený div — dál to nezkoušíme parsovat.
			}

			$block_html = substr( $html, $start, $pos - $start );
			$text       = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $block_html ) ) );

			if ( '' !== $text ) {
				$blocks[] = array(
					'html'      => $block_html,
					'text'      => $text,
					'signature' => self::signature( $text ),
				);
			}

			$offset = $pos;
		}

		return $blocks;
	}

	/**
	 * Hash normalizovaného textu — čísla (verze, počty) se sjednotí na '#', ať
	 * malá změna (aktualizace pluginu, jiný počet) zbytečně neodemkne potlačenou hlášku.
	 */
	public static function signature( string $text ): string {
		$normalized = preg_replace( '/\d+(\.\d+)*/', '#', $text );

		return md5( (string) $normalized );
	}
}
