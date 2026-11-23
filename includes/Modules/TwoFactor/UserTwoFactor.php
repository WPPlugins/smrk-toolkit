<?php

namespace Smrk\Modules\TwoFactor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 2FA data jednoho uživatele v user meta — šifrovaný TOTP klíč, hashované
 * záložní kódy, poslední použitý časový krok, počítadlo neúspěšných pokusů
 * a rozpracované přihlášení (token mezi heslem a kódem).
 */
class UserTwoFactor {

	public const META_SECRET = 'smrk_2fa_secret';

	public const META_PENDING = 'smrk_2fa_pending';

	public const META_ENABLED_AT = 'smrk_2fa_enabled_at';

	public const META_RECOVERY = 'smrk_2fa_recovery';

	public const META_LAST_STEP = 'smrk_2fa_last_step';

	public const META_FAILS = 'smrk_2fa_fails';

	public const META_LOGIN = 'smrk_2fa_login';

	public const META_SHOW_CODES = 'smrk_2fa_show_codes';

	public const META_SKIP = 'smrk_2fa_skip';

	/** Všechny meta klíče modulu (úklid při vypnutí 2FA a odinstalaci). */
	public const META_KEYS = array(
		self::META_SECRET,
		self::META_PENDING,
		self::META_ENABLED_AT,
		self::META_RECOVERY,
		self::META_LAST_STEP,
		self::META_FAILS,
		self::META_LOGIN,
		self::META_SHOW_CODES,
		self::META_SKIP,
	);

	public const RECOVERY_COUNT = 10;

	/** Neúspěšné pokusy, po kterých se zadávání kódu na čas zablokuje. */
	public const MAX_FAILS = 5;

	public const LOCK_SECONDS = 15 * MINUTE_IN_SECONDS;

	/** Kolik pokusů má jedno rozpracované přihlášení, než je třeba znovu zadat heslo. */
	public const TOKEN_ATTEMPTS = 3;

	public const TOKEN_TTL = 10 * MINUTE_IN_SECONDS;

	private int $user_id;

	public function __construct( int $user_id ) {
		$this->user_id = $user_id;
	}

	public function user_id(): int {
		return $this->user_id;
	}

	public function is_enabled(): bool {
		return '' !== (string) get_user_meta( $this->user_id, self::META_SECRET, true );
	}

	public function enabled_at(): int {
		return (int) get_user_meta( $this->user_id, self::META_ENABLED_AT, true );
	}

	public function secret(): ?string {
		$stored = (string) get_user_meta( $this->user_id, self::META_SECRET, true );

		return '' === $stored ? null : SecretBox::decrypt( $stored );
	}

	/**
	 * Klíč čekající na potvrzení kódem (párování nebo výměna klíče).
	 */
	public function pending_secret(): ?string {
		$stored = (string) get_user_meta( $this->user_id, self::META_PENDING, true );

		return '' === $stored ? null : SecretBox::decrypt( $stored );
	}

	public function create_pending_secret(): string {
		$secret = Totp::generate_secret();
		update_user_meta( $this->user_id, self::META_PENDING, SecretBox::encrypt( $secret ) );

		return $secret;
	}

	public function discard_pending_secret(): void {
		delete_user_meta( $this->user_id, self::META_PENDING );
	}

	/**
	 * Potvrdí čekající klíč kódem z aplikace. Při úspěchu se klíč stane aktivním.
	 */
	public function confirm_pending( string $code, int $window ): bool {
		$secret = $this->pending_secret();

		if ( null === $secret ) {
			return false;
		}

		$step = Totp::verify( $secret, $code, $window );

		if ( null === $step ) {
			return false;
		}

		update_user_meta( $this->user_id, self::META_SECRET, SecretBox::encrypt( $secret ) );
		update_user_meta( $this->user_id, self::META_LAST_STEP, $step );

		if ( ! $this->enabled_at() ) {
			update_user_meta( $this->user_id, self::META_ENABLED_AT, time() );
		}

		$this->discard_pending_secret();

		return true;
	}

	/**
	 * Odklad vynuceného nastavení — platí jen pro aktuální přihlášení (session),
	 * po dalším přihlášení se výzva ukáže znovu.
	 */
	public function skip_for_session(): void {
		update_user_meta( $this->user_id, self::META_SKIP, wp_hash( wp_get_session_token() ) );
	}

	public function skipped_this_session(): bool {
		$stored = (string) get_user_meta( $this->user_id, self::META_SKIP, true );

		return '' !== $stored && hash_equals( $stored, wp_hash( wp_get_session_token() ) );
	}

	/**
	 * Úplné vypnutí 2FA — smaže klíč, záložní kódy i rozpracované přihlášení.
	 */
	public function disable(): void {
		foreach ( self::META_KEYS as $key ) {
			delete_user_meta( $this->user_id, $key );
		}
	}

	/**
	 * Ověří kód z aplikace nebo záložní kód (ten se tím spotřebuje).
	 */
	public function verify( string $code, int $window ): bool {
		$code   = trim( $code );
		$secret = $this->secret();

		if ( null !== $secret && preg_match( '/^\d{3}[\s-]?\d{3}$/', $code ) ) {
			$step = Totp::verify( $secret, $code, $window, (int) get_user_meta( $this->user_id, self::META_LAST_STEP, true ) );

			if ( null !== $step ) {
				update_user_meta( $this->user_id, self::META_LAST_STEP, $step );

				return true;
			}

			return false;
		}

		return $this->use_recovery_code( $code );
	}

	/**
	 * Vygeneruje novou sadu záložních kódů (staré tím přestanou platit).
	 *
	 * @return array<int,string> kódy v čitelné podobě — ukázat jen jednou, uloží se jen hash.
	 */
	public function generate_recovery_codes(): array {
		$codes  = array();
		$hashes = array();

		for ( $i = 0; $i < self::RECOVERY_COUNT; $i++ ) {
			$raw      = strtolower( Totp::base32_encode( random_bytes( 5 ) ) ); // 8 znaků, 40 bitů.
			$codes[]  = substr( $raw, 0, 4 ) . '-' . substr( $raw, 4 );
			$hashes[] = wp_hash_password( $raw );
		}

		update_user_meta( $this->user_id, self::META_RECOVERY, $hashes );

		return $codes;
	}

	public function recovery_codes_left(): int {
		$hashes = get_user_meta( $this->user_id, self::META_RECOVERY, true );

		return is_array( $hashes ) ? count( $hashes ) : 0;
	}

	private function use_recovery_code( string $code ): bool {
		$code   = strtolower( Totp::normalize_code( $code ) );
		$hashes = get_user_meta( $this->user_id, self::META_RECOVERY, true );

		if ( ! is_array( $hashes ) || ! preg_match( '/^[a-z2-7]{8}$/', $code ) ) {
			return false;
		}

		foreach ( $hashes as $index => $hash ) {
			// Bez user_id — wp_check_password() by u starého MD5 hashe přepsalo heslo uživatele.
			if ( wp_check_password( $code, (string) $hash ) ) {
				unset( $hashes[ $index ] );
				update_user_meta( $this->user_id, self::META_RECOVERY, array_values( $hashes ) );

				return true;
			}
		}

		return false;
	}

	/**
	 * Záložní kódy k jednorázovému zobrazení v profilu po vygenerování (šifrovaně, na 10 minut).
	 *
	 * @param array<int,string> $codes
	 */
	public function flash_codes( array $codes ): void {
		update_user_meta(
			$this->user_id,
			self::META_SHOW_CODES,
			array(
				'codes'   => SecretBox::encrypt( implode( ',', $codes ) ),
				'expires' => time() + 10 * MINUTE_IN_SECONDS,
			)
		);
	}

	/**
	 * @return array<int,string>
	 */
	public function take_flashed_codes(): array {
		$data = get_user_meta( $this->user_id, self::META_SHOW_CODES, true );
		delete_user_meta( $this->user_id, self::META_SHOW_CODES );

		if ( ! is_array( $data ) || empty( $data['codes'] ) || (int) ( $data['expires'] ?? 0 ) < time() ) {
			return array();
		}

		$plain = SecretBox::decrypt( (string) $data['codes'] );

		return null === $plain ? array() : explode( ',', $plain );
	}

	/**
	 * Kolik sekund ještě trvá blokace zadávání kódu (0 = neblokováno).
	 */
	public function locked_for(): int {
		$fails = $this->fails();

		if ( $fails['count'] < self::MAX_FAILS ) {
			return 0;
		}

		return max( 0, $fails['last'] + self::LOCK_SECONDS - time() );
	}

	public function register_failure(): void {
		$fails = $this->fails();

		// Po vypršení blokace se počítá znovu od nuly.
		if ( $fails['count'] >= self::MAX_FAILS && 0 === $this->locked_for() ) {
			$fails['count'] = 0;
		}

		update_user_meta(
			$this->user_id,
			self::META_FAILS,
			array(
				'count' => $fails['count'] + 1,
				'last'  => time(),
			)
		);
	}

	public function reset_failures(): void {
		delete_user_meta( $this->user_id, self::META_FAILS );
	}

	/**
	 * @return array{count:int,last:int}
	 */
	private function fails(): array {
		$data = get_user_meta( $this->user_id, self::META_FAILS, true );

		return array(
			'count' => is_array( $data ) ? (int) ( $data['count'] ?? 0 ) : 0,
			'last'  => is_array( $data ) ? (int) ( $data['last'] ?? 0 ) : 0,
		);
	}

	/**
	 * Token rozpracovaného přihlášení (heslo ověřeno, čeká se na kód). V DB jen hash.
	 */
	public function create_login_token( string $redirect_to, bool $remember ): string {
		$token = bin2hex( random_bytes( 32 ) );

		update_user_meta(
			$this->user_id,
			self::META_LOGIN,
			array(
				'hash'     => hash( 'sha256', $token ),
				'expires'  => time() + self::TOKEN_TTL,
				'attempts' => 0,
				'redirect' => $redirect_to,
				'remember' => $remember,
			)
		);

		return $token;
	}

	/**
	 * @return array{redirect:string,remember:bool}
	 */
	public function login_data(): array {
		$data = get_user_meta( $this->user_id, self::META_LOGIN, true );

		return array(
			'redirect' => is_array( $data ) ? (string) ( $data['redirect'] ?? '' ) : '',
			'remember' => is_array( $data ) && ! empty( $data['remember'] ),
		);
	}

	public function login_token_valid( string $token ): bool {
		$data = get_user_meta( $this->user_id, self::META_LOGIN, true );

		return is_array( $data )
			&& '' !== $token
			&& (int) ( $data['expires'] ?? 0 ) >= time()
			&& (int) ( $data['attempts'] ?? 0 ) < self::TOKEN_ATTEMPTS
			&& hash_equals( (string) ( $data['hash'] ?? '' ), hash( 'sha256', $token ) );
	}

	/**
	 * Započítá neúspěšný pokus k tokenu. Vrátí true, pokud token ještě platí.
	 */
	public function spend_login_attempt(): bool {
		$data = get_user_meta( $this->user_id, self::META_LOGIN, true );

		if ( ! is_array( $data ) ) {
			return false;
		}

		$data['attempts'] = (int) ( $data['attempts'] ?? 0 ) + 1;

		if ( $data['attempts'] >= self::TOKEN_ATTEMPTS ) {
			$this->clear_login_token();

			return false;
		}

		update_user_meta( $this->user_id, self::META_LOGIN, $data );

		return true;
	}

	public function clear_login_token(): void {
		delete_user_meta( $this->user_id, self::META_LOGIN );
	}
}
