<?php

namespace Smrk\Modules\Import\Importers;

use Smrk\Modules\Import\ImportResult;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Přesměrování ze Safe Redirect Manager — publikované příspěvky typu redirect_rule
 * a jejich postmeta _redirect_rule_*. Bez regexu podporuje „*“ na konci zdroje
 * (zbytek adresy se dosadí za „*“ v cíli). Plugin porovnává bez ohledu na velikost písmen.
 */
class SafeRedirectManagerImporter extends AbstractRedirectImporter {

	public function id(): string {
		return 'safe-redirect-manager';
	}

	public function label(): string {
		return 'Safe Redirect Manager';
	}

	public function source_plugins(): array {
		return array(
			'safe-redirect-manager/safe-redirect-manager.php',
		);
	}

	public function description(): string {
		return __( 'Publikovaná pravidla včetně regexu a zástupného znaku *. Kódy 403 a 404 Toolkit neumí.', 'smrk-toolkit' );
	}

	public function count(): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> %s", 'redirect_rule', 'auto-draft' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function import_batch( int $offset, int $limit, ImportResult $result, bool $dry_run ): int {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_status FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> %s ORDER BY menu_order ASC, ID ASC LIMIT %d, %d", 'redirect_rule', 'auto-draft', $offset, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( $rows as $row ) {
			if ( 'publish' !== $row->post_status ) {
				$result->skip( __( 'Nepublikované pravidlo', 'smrk-toolkit' ) );
				continue;
			}

			$id     = (int) $row->ID;
			$source = (string) get_post_meta( $id, '_redirect_rule_from', true );
			$target = (string) get_post_meta( $id, '_redirect_rule_to', true );
			$code   = (int) get_post_meta( $id, '_redirect_rule_status_code', true ) ?: 302;
			$regex  = '1' === (string) get_post_meta( $id, '_redirect_rule_from_regex', true );

			if ( ! $regex && '*' === substr( $source, -1 ) ) {
				$prefix = preg_quote( untrailingslashit( substr( $source, 0, -1 ) ), '#' );

				$this->add_rule( $result, $dry_run, '^' . $prefix . '/?(.*)$', str_replace( '*', '$1', $target ), $code, true, false );
				continue;
			}

			$this->add_rule( $result, $dry_run, $source, $target, $code, $regex, false );
		}

		return count( $rows );
	}
}
