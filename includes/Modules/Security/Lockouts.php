<?php

namespace Smrk\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dočasně zablokované IP adresy (po neúspěšných přihlášeních nebo útocích na firewall).
 *
 * Jedna autoload option — kontroluje se na každém requestu, takže bez dalšího dotazu do DB.
 * Při každém zápisu se vyhodí prošlé záznamy a drží se nejvýš MAX_ENTRIES nejnovějších.
 */
class Lockouts {

	public const OPTION = 'smrk_security_lockouts';

	private const MAX_ENTRIES = 1000;

	/**
	 * @return array<string,array{until:int,reason:string,created:int}>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$now    = time();

		return array_filter(
			is_array( $stored ) ? $stored : array(),
			static function ( $entry ) use ( $now ) {
				return is_array( $entry ) && (int) ( $entry['until'] ?? 0 ) > $now;
			}
		);
	}

	/**
	 * Konec blokace IP (timestamp), 0 = není zablokovaná.
	 */
	public static function until( string $ip ): int {
		$all = self::all();

		return isset( $all[ $ip ] ) ? (int) $all[ $ip ]['until'] : 0;
	}

	public static function lock( string $ip, int $seconds, string $reason ): void {
		$all        = self::all();
		$all[ $ip ] = array(
			'until'   => time() + $seconds,
			'reason'  => $reason,
			'created' => time(),
		);

		if ( count( $all ) > self::MAX_ENTRIES ) {
			uasort(
				$all,
				static function ( $a, $b ) {
					return $b['created'] <=> $a['created'];
				}
			);
			$all = array_slice( $all, 0, self::MAX_ENTRIES, true );
		}

		update_option( self::OPTION, $all, true );
	}

	public static function unlock( string $ip ): void {
		$all = self::all();

		unset( $all[ $ip ] );

		update_option( self::OPTION, $all, true );
	}

	public static function clear(): void {
		delete_option( self::OPTION );
	}
}
