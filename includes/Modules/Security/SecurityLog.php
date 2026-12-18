<?php

namespace Smrk\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Log bezpečnostních událostí ve vlastní DB tabulce (stejný důvod jako Monitor 404 —
 * zapisuje se z front-endu a objem by v options neškáloval). Čas v GMT.
 * Denní cron maže záznamy starší než RETENTION_DAYS a drží nejvýš MAX_ROWS řádků.
 */
class SecurityLog {

	public const RETENTION_DAYS = 30;

	private const MAX_ROWS = 20000;

	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'smrk_security_log';
	}

	public static function create_table(): void {
		global $wpdb;

		$table           = self::table();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			created DATETIME NOT NULL,
			ip VARCHAR(45) NOT NULL DEFAULT '',
			event VARCHAR(32) NOT NULL DEFAULT '',
			rule VARCHAR(64) NOT NULL DEFAULT '',
			detail VARCHAR(255) NOT NULL DEFAULT '',
			uri VARCHAR(255) NOT NULL DEFAULT '',
			user_agent VARCHAR(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created (created),
			KEY ip (ip),
			KEY event (event)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	public static function table_exists(): bool {
		static $exists = null;

		if ( null === $exists ) {
			global $wpdb;
			$table  = self::table();
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		return $exists;
	}

	public static function add( string $event, string $ip, string $rule = '', string $detail = '' ): void {
		if ( ! self::table_exists() ) {
			return;
		}

		global $wpdb;

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- čistí self::clean(), při výpisu se escapuje.
		$uri        = isset( $_SERVER['REQUEST_URI'] ) ? self::clean( (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'created'    => current_time( 'mysql', true ),
				'ip'         => mb_substr( $ip, 0, 45 ),
				'event'      => mb_substr( $event, 0, 32 ),
				'rule'       => mb_substr( $rule, 0, 64 ),
				'detail'     => mb_substr( self::clean( $detail ), 0, 250 ),
				'uri'        => mb_substr( $uri, 0, 250 ),
				'user_agent' => mb_substr( $user_agent, 0, 250 ),
			)
		);
	}

	/**
	 * Útok se do logu zapisuje tak, jak přišel (sanitize_text_field by z něj vyhodil
	 * %20 a značky) — jen bez řídicích znaků a neplatného UTF-8. Výpis vždy escapuje.
	 */
	private static function clean( string $value ): string {
		return (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', wp_check_invalid_utf8( $value, true ) );
	}

	/**
	 * Počet událostí daného typu od IP za posledních $seconds sekund (automatická blokace).
	 */
	public static function count_recent( string $ip, string $event, int $seconds ): int {
		if ( ! self::table_exists() ) {
			return 0;
		}

		global $wpdb;
		$table = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - $seconds );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE ip = %s AND event = %s AND created >= %s", $ip, $event, $since ) );
	}

	/**
	 * @return array<int,object>
	 */
	public static function latest( string $event = '', string $ip = '', int $limit = 200 ): array {
		if ( ! self::table_exists() ) {
			return array();
		}

		global $wpdb;
		$table = self::table();
		$where = array( '1=1' );
		$args  = array();

		if ( '' !== $event ) {
			$where[] = 'event = %s';
			$args[]  = $event;
		}

		if ( '' !== $ip ) {
			$where[] = 'ip = %s';
			$args[]  = $ip;
		}

		$args[] = $limit;
		$sql    = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d';

		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Počty událostí podle typu za posledních $days dní (karty na Přehledu).
	 *
	 * @return array<string,int>
	 */
	public static function counts( int $days ): array {
		if ( ! self::table_exists() ) {
			return array();
		}

		global $wpdb;
		$table = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT event, COUNT(*) AS total FROM {$table} WHERE created >= %s GROUP BY event", $since ) );
		$counts = array();

		foreach ( (array) $rows as $row ) {
			$counts[ (string) $row->event ] = (int) $row->total;
		}

		return $counts;
	}

	public static function prune(): void {
		if ( ! self::table_exists() ) {
			return;
		}

		global $wpdb;
		$table = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - self::RETENTION_DAYS * DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created < %s", $since ) );

		$threshold = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d", self::MAX_ROWS ) );

		if ( $threshold ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", (int) $threshold ) );
		}
		// phpcs:enable
	}

	public static function clear(): void {
		global $wpdb;

		$wpdb->query( 'TRUNCATE TABLE ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}
}
