<?php

namespace Smrk\Modules\TwoFactor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * TOTP podle RFC 6238 (HMAC-SHA1, krok 30 s, 6 číslic) — parametry, se kterými
 * počítá Google Authenticator i ostatní běžné aplikace (Authy, Microsoft
 * Authenticator, 1Password…), proto nejsou konfigurovatelné.
 */
class Totp {

	public const PERIOD = 30;

	public const DIGITS = 6;

	private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

	/**
	 * Nový tajný klíč — 160 bitů (doporučená délka pro HMAC-SHA1) v Base32.
	 */
	public static function generate_secret(): string {
		return self::base32_encode( random_bytes( 20 ) );
	}

	/**
	 * Klíč rozdělený do skupin po čtyřech znacích pro ruční přepis do aplikace.
	 */
	public static function format_secret( string $secret ): string {
		return trim( chunk_split( $secret, 4, ' ' ) );
	}

	/**
	 * Adresa otpauth:// pro QR kód (formát Google Authenticator Key Uri).
	 */
	public static function otpauth_uri( string $secret, string $issuer, string $account ): string {
		$label = rawurlencode( $issuer ) . ':' . rawurlencode( $account );

		return 'otpauth://totp/' . $label . '?' . http_build_query(
			array(
				'secret'    => $secret,
				'issuer'    => $issuer,
				'algorithm' => 'SHA1',
				'digits'    => self::DIGITS,
				'period'    => self::PERIOD,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	public static function time_step( ?int $timestamp = null ): int {
		return intdiv( null === $timestamp ? time() : $timestamp, self::PERIOD );
	}

	public static function code_at( string $secret, int $step ): string {
		$key = self::base32_decode( $secret );

		if ( '' === $key ) {
			return '';
		}

		$hmac   = hash_hmac( 'sha1', pack( 'J', $step ), $key, true );
		$offset = ord( $hmac[19] ) & 0x0f;
		$value  = ( ( ord( $hmac[ $offset ] ) & 0x7f ) << 24 )
			| ( ord( $hmac[ $offset + 1 ] ) << 16 )
			| ( ord( $hmac[ $offset + 2 ] ) << 8 )
			| ord( $hmac[ $offset + 3 ] );

		return str_pad( (string) ( $value % ( 10 ** self::DIGITS ) ), self::DIGITS, '0', STR_PAD_LEFT );
	}

	/**
	 * Ověří kód v okně ±$window kroků kolem aktuálního času. Vrátí časový krok,
	 * kterému kód odpovídá (pro ochranu proti opakovanému použití), nebo null.
	 * Kroky do $last_used_step včetně se odmítají — jeden kód nejde použít dvakrát.
	 */
	public static function verify( string $secret, string $code, int $window, int $last_used_step = 0, ?int $timestamp = null ): ?int {
		$code = self::normalize_code( $code );

		if ( strlen( $code ) !== self::DIGITS ) {
			return null;
		}

		$current = self::time_step( $timestamp );
		$matched = null;

		// Projde celé okno bez předčasného konce, ať doba ověření neprozrazuje, který krok sedí.
		for ( $offset = -$window; $offset <= $window; $offset++ ) {
			$step = $current + $offset;

			if ( hash_equals( self::code_at( $secret, $step ), $code ) && $step > $last_used_step && null === $matched ) {
				$matched = $step;
			}
		}

		return $matched;
	}

	/**
	 * Kód bez mezer a pomlček (aplikace ho často zobrazují jako "123 456").
	 */
	public static function normalize_code( string $code ): string {
		return (string) preg_replace( '/[\s-]+/', '', $code );
	}

	public static function base32_encode( string $data ): string {
		$bits = '';

		foreach ( str_split( $data ) as $char ) {
			$bits .= str_pad( decbin( ord( $char ) ), 8, '0', STR_PAD_LEFT );
		}

		$out = '';

		foreach ( str_split( $bits, 5 ) as $chunk ) {
			$out .= self::BASE32_ALPHABET[ bindec( str_pad( $chunk, 5, '0' ) ) ];
		}

		return $out;
	}

	public static function base32_decode( string $data ): string {
		$data = strtoupper( (string) preg_replace( '/[\s=-]+/', '', $data ) );
		$bits = '';

		foreach ( str_split( $data ) as $char ) {
			$pos = strpos( self::BASE32_ALPHABET, $char );

			if ( false === $pos ) {
				return '';
			}

			$bits .= str_pad( decbin( $pos ), 5, '0', STR_PAD_LEFT );
		}

		$out = '';

		foreach ( str_split( $bits, 8 ) as $byte ) {
			if ( strlen( $byte ) === 8 ) {
				$out .= chr( (int) bindec( $byte ) );
			}
		}

		return $out;
	}
}
