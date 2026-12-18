<?php

namespace Smrk\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ochrana přihlášení proti hádání hesel — počítá neúspěšné pokusy na IP adresu
 * (wp-login.php, WooCommerce, XML-RPC, REST s heslem: vše, co jde přes wp_authenticate())
 * a po překročení limitu IP na čas zablokuje. Blokované IP se ani se správným
 * heslem nepřihlásí; zbytek webu jí zůstává přístupný.
 */
class LoginGuard {

	private const LOCKED_CODE = 'smrk_security_locked';

	private const GENERIC_CODE = 'smrk_invalid_login';

	/**
	 * Chyby, které znamenají špatné jméno nebo heslo (počítají se jako pokus).
	 */
	private const FAILED_CODES = array( 'invalid_username', 'invalid_email', 'incorrect_password' );

	private SecurityModule $module;

	public function __construct( SecurityModule $module ) {
		$this->module = $module;
	}

	public function register(): void {
		// Až po ověření hesla jádrem (20), ale před 2FA (99) — zablokovaná IP neprojde ani se správným heslem.
		add_filter( 'authenticate', array( $this, 'block_locked' ), 98, 1 );
		add_filter( 'authenticate', array( $this, 'generic_error' ), 100, 1 );
		add_action( 'wp_login_failed', array( $this, 'record_failure' ), 10, 2 );
		add_action( 'wp_login', array( $this, 'reset_failures' ) );
	}

	/**
	 * @param mixed $user
	 * @return mixed
	 */
	public function block_locked( $user ) {
		$ip    = $this->module->client_ip();
		$until = Lockouts::until( $ip );

		if ( ! $until || $this->module->is_allowed_ip( $ip ) ) {
			return $user;
		}

		return new \WP_Error(
			self::LOCKED_CODE,
			sprintf(
				/* translators: %s: doba do konce blokace, např. „15 minut“ */
				__( 'Příliš mnoho neúspěšných pokusů o přihlášení. Zkus to znovu za %s.', 'smrk-toolkit' ),
				human_time_diff( time(), $until )
			)
		);
	}

	/**
	 * Hláška neprozradí, jestli existuje uživatelské jméno (enumerace účtů). Původní
	 * důvod zůstává v datech chyby pro record_failure().
	 *
	 * @param mixed $user
	 * @return mixed
	 */
	public function generic_error( $user ) {
		if ( ! is_wp_error( $user ) || ! $this->module->config()['login_generic_errors'] ) {
			return $user;
		}

		$code = $user->get_error_code();

		if ( ! in_array( $code, self::FAILED_CODES, true ) ) {
			return $user;
		}

		return new \WP_Error(
			self::GENERIC_CODE,
			__( '<strong>Chyba:</strong> Nesprávné uživatelské jméno, e-mail nebo heslo.', 'smrk-toolkit' ),
			array( 'reason' => $code )
		);
	}

	/**
	 * @param string         $username
	 * @param \WP_Error|null $error
	 */
	public function record_failure( $username, $error = null ): void {
		if ( ! $error instanceof \WP_Error ) {
			return;
		}

		$code = $error->get_error_code();

		if ( self::GENERIC_CODE === $code ) {
			$data = $error->get_error_data();
			$code = is_array( $data ) && isset( $data['reason'] ) ? (string) $data['reason'] : $code;
		}

		if ( ! in_array( $code, self::FAILED_CODES, true ) ) {
			return; // prázdné pole, zablokovaná IP, 2FA… se nepočítají.
		}

		$ip = $this->module->client_ip();

		if ( '' === $ip || $this->module->is_allowed_ip( $ip ) ) {
			return;
		}

		$config   = $this->module->config();
		$username = sanitize_user( (string) $username );
		$key      = $this->counter_key( $ip );
		$count    = (int) get_transient( $key ) + 1;

		set_transient( $key, $count, $config['login_window'] * MINUTE_IN_SECONDS );

		SecurityLog::add( 'login_failed', $ip, $code, $username );

		$invalid_user = 'incorrect_password' !== $code;

		if ( $invalid_user && $config['login_ban_invalid'] ) {
			$this->lock( $ip, 'invalid_username', $username );
		} elseif ( $count >= $config['login_max_attempts'] ) {
			$this->lock( $ip, 'too_many_attempts', $username );
		}
	}

	/**
	 * @param string $username
	 */
	public function reset_failures( $username ): void {
		delete_transient( $this->counter_key( $this->module->client_ip() ) );
	}

	private function lock( string $ip, string $reason, string $username ): void {
		$minutes = $this->module->config()['login_lockout'];

		Lockouts::lock( $ip, $minutes * MINUTE_IN_SECONDS, 'login' );
		delete_transient( $this->counter_key( $ip ) );

		/* translators: 1: uživatelské jméno, 2: počet minut */
		SecurityLog::add( 'lockout', $ip, $reason, sprintf( __( 'Jméno „%1$s“, blokace na %2$d min.', 'smrk-toolkit' ), $username, $minutes ) );
	}

	private function counter_key( string $ip ): string {
		return 'smrk_sec_fail_' . md5( $ip );
	}
}
