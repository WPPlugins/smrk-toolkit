<?php

namespace Smrk\Modules\TwoFactor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Šifrování tajných TOTP klíčů v databázi (libsodium secretbox, XSalsa20-Poly1305).
 *
 * Klíč se odvozuje ze solí ve wp-config.php (SECURE_AUTH_KEY/SALT), v DB tedy
 * leží jen šifrovaný text — samotný výpis databáze k vygenerování kódů nestačí.
 * Kdo chce klíč nezávislý na solích (soli se při úniku mění), nadefinuje
 * `define( 'SMRK_2FA_KEY', '…dlouhý náhodný řetězec…' );` ve wp-config.php.
 * Po změně klíče nebo solí uložené klíče nejdou dešifrovat — přihlásit se pak
 * jde záložním kódem (ty jsou hashované, na solích nezávisí).
 */
class SecretBox {

	private const PREFIX = 'v1:';

	public static function encrypt( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binární šifrovaný text do textové meta hodnoty.
		return self::PREFIX . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) );
	}

	public static function decrypt( string $stored ): ?string {
		if ( 0 !== strpos( $stored, self::PREFIX ) ) {
			return null;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- viz encrypt().
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true );

		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}

		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			self::key()
		);

		return false === $plain ? null : $plain;
	}

	private static function key(): string {
		$material = defined( 'SMRK_2FA_KEY' ) && '' !== (string) SMRK_2FA_KEY ? (string) SMRK_2FA_KEY : wp_salt( 'secure_auth' );

		return hash_hmac( 'sha256', 'smrk-toolkit-2fa', $material, true );
	}
}
