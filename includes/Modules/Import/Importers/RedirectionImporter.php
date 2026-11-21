<?php

namespace Smrk\Modules\Import\Importers;

use Smrk\Modules\Import\ImportResult;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Přesměrování z pluginu Redirection — tabulka {prefix}redirection_items
 * (+ stav skupiny z {prefix}redirection_groups).
 */
class RedirectionImporter extends AbstractRedirectImporter {

	private ?bool $default_ignore_case = null;

	public function id(): string {
		return 'redirection';
	}

	public function label(): string {
		return 'Redirection';
	}

	public function source_plugins(): array {
		return array(
			'redirection/redirection.php',
		);
	}

	public function description(): string {
		return __( 'Zapnutá pravidla typu „URL“ (přesměrování i 410). Podmínky (přihlášení, referrer, cookie…) a pass-through Toolkit neumí — vypíšou se v souhrnu.', 'smrk-toolkit' );
	}

	private function items_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'redirection_items';
	}

	public function count(): int {
		global $wpdb;

		if ( ! $this->table_exists( $this->items_table() ) ) {
			return 0;
		}

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}redirection_items" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function import_batch( int $offset, int $limit, ImportResult $result, bool $dry_run ): int {
		global $wpdb;

		if ( ! $this->table_exists( $this->items_table() ) ) {
			return 0;
		}

		if ( $this->table_exists( $wpdb->prefix . 'redirection_groups' ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT i.*, g.status AS group_status FROM {$wpdb->prefix}redirection_items i LEFT JOIN {$wpdb->prefix}redirection_groups g ON g.id = i.group_id ORDER BY i.id ASC LIMIT %d, %d", $offset, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT i.*, '' AS group_status FROM {$wpdb->prefix}redirection_items i ORDER BY i.id ASC LIMIT %d, %d", $offset, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		foreach ( $rows as $row ) {
			$this->import_row( $row, $result, $dry_run );
		}

		return count( $rows );
	}

	private function import_row( \stdClass $row, ImportResult $result, bool $dry_run ): void {
		$source = (string) $row->url;

		if ( 'enabled' !== $row->status || ( $row->group_status && 'enabled' !== $row->group_status ) ) {
			$result->skip( __( 'Vypnuté pravidlo nebo skupina', 'smrk-toolkit' ) );
			return;
		}

		if ( 'url' !== $row->match_type ) {
			/* translators: %s: typ podmínky v pluginu Redirection */
			$result->unsupported( sprintf( __( 'Podmínka „%s“', 'smrk-toolkit' ), $row->match_type ) );
			$result->skip( __( 'Pravidlo s podmínkou', 'smrk-toolkit' ), $source );
			return;
		}

		$match_data  = json_decode( (string) ( $row->match_data ?? '' ), true );
		$ignore_case = $match_data['source']['flag_case'] ?? $this->default_ignore_case();
		$code        = (int) $row->action_code;

		if ( 'error' === $row->action_type ) {
			$target = '';
		} elseif ( 'url' === $row->action_type ) {
			$target = (string) $row->action_data;
		} else {
			/* translators: %s: typ akce v pluginu Redirection */
			$result->unsupported( sprintf( __( 'Akce „%s“', 'smrk-toolkit' ), $row->action_type ) );
			$result->skip( __( 'Nepodporovaná akce', 'smrk-toolkit' ), $source );
			return;
		}

		$this->add_rule( $result, $dry_run, $source, $target, $code, ! empty( $row->regex ), ! $ignore_case );
	}

	/**
	 * Redirection u pravidla ukládá jen příznaky odlišné od globálního nastavení
	 * (option redirection_options). flag_case = IGNOROVAT velikost písmen; bez
	 * uloženého nastavení platí výchozí hodnota nové instalace (ignorovat).
	 */
	private function default_ignore_case(): bool {
		if ( null === $this->default_ignore_case ) {
			$options = get_option( 'redirection_options' );

			$this->default_ignore_case = is_array( $options ) ? ! empty( $options['flag_case'] ) : true;
		}

		return $this->default_ignore_case;
	}
}
