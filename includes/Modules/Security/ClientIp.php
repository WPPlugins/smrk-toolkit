<?php

namespace Smrk\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * IP adresa návštěvníka a porovnání s pravidly (jednotlivá IP nebo rozsah CIDR, IPv4 i IPv6).
 *
 * Hlavičky od proxy (Cloudflare, X-Forwarded-For) jde podvrhnout, proto se berou jen
 * když je správce výslovně zvolí — výchozí je REMOTE_ADDR.
 */
class ClientIp {

	public const SOURCES = array( 'REMOTE_ADDR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' );

	private static ?string $resolved = null;

	public static function current( string $source = 'REMOTE_ADDR' ): string {
		if ( null !== self::$resolved ) {
			return self::$resolved;
		}

		$ip = '';

		if ( 'REMOTE_ADDR' !== $source && in_array( $source, self::SOURCES, true ) && ! empty( $_SERVER[ $source ] ) ) {
			// X-Forwarded-For: „klient, proxy1, proxy2“ — klient je první.
			$parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $source ] ) ) );
			$ip    = self::normalize( $parts[0] );
		}

		if ( '' === $ip && isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = self::normalize( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) );
		}

		self::$resolved = $ip;

		return $ip;
	}

	/**
	 * Platná IP adresa v kanonickém tvaru, jinak ''.
	 */
	public static function normalize( string $ip ): string {
		$ip     = trim( $ip );
		$packed = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;

		return false === $packed ? '' : (string) inet_ntop( $packed );
	}

	/**
	 * Platné pravidlo (IP nebo CIDR) v kanonickém tvaru, jinak ''.
	 */
	public static function normalize_rule( string $rule ): string {
		$rule = trim( $rule );

		if ( false === strpos( $rule, '/' ) ) {
			return self::normalize( $rule );
		}

		list( $ip, $bits ) = explode( '/', $rule, 2 );
		$ip                = self::normalize( $ip );

		if ( '' === $ip || ! ctype_digit( $bits ) ) {
			return '';
		}

		$max = false !== strpos( $ip, ':' ) ? 128 : 32;

		return (int) $bits <= $max ? $ip . '/' . (int) $bits : '';
	}

	/**
	 * @param array<int,string> $rules
	 */
	public static function matches_any( string $ip, array $rules ): bool {
		foreach ( $rules as $rule ) {
			if ( self::matches( $ip, $rule ) ) {
				return true;
			}
		}

		return false;
	}

	public static function matches( string $ip, string $rule ): bool {
		if ( '' === $ip || '' === $rule ) {
			return false;
		}

		if ( false === strpos( $rule, '/' ) ) {
			return $ip === $rule;
		}

		list( $subnet, $bits ) = explode( '/', $rule, 2 );
		$ip_bin                = inet_pton( $ip );
		$subnet_bin            = inet_pton( $subnet );

		if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}

		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );

		if ( 0 !== strncmp( $ip_bin, $subnet_bin, $bytes ) ) {
			return false;
		}

		$rest = $bits % 8;

		if ( 0 === $rest ) {
			return true;
		}

		$mask = 0xff << ( 8 - $rest ) & 0xff;

		return ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $subnet_bin[ $bytes ] ) & $mask );
	}

	/**
	 * Textarea (jedno pravidlo na řádek, za # komentář) → seznam platných pravidel a neplatné řádky.
	 *
	 * @return array{0:array<int,string>,1:array<int,string>}
	 */
	public static function parse_list( string $text ): array {
		$valid   = array();
		$invalid = array();

		foreach ( preg_split( '/[\r\n,]+/', $text ) as $line ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );

			if ( '' === $line ) {
				continue;
			}

			$rule = self::normalize_rule( $line );

			if ( '' === $rule ) {
				$invalid[] = $line;
			} else {
				$valid[] = $rule;
			}
		}

		return array( array_values( array_unique( $valid ) ), $invalid );
	}
}
