<?php

namespace Smrk\Modules\TwoFactor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Druhý krok přihlášení. Po správném hesle (filtr `authenticate`) se u uživatele
 * se zapnutým 2FA přihlašovací cookie NEnastaví — místo toho vznikne krátkodobý
 * token (HttpOnly cookie, v DB jen hash) a přesměruje se na
 * wp-login.php?action=smrk_2fa, kde se zadá kód. Teprve po ověření kódu
 * wp_set_auth_cookie() a akce `wp_login` jako při běžném přihlášení.
 *
 * Funguje pro všechno, co volá wp_signon() (wp-login.php, přihlášení ve WooCommerce…),
 * i s modulem Login page (adresa jde přes site_url()). Hesla aplikací (REST API,
 * XML-RPC) 2FA nepodléhají; obyčejné heslo účtu s 2FA se přes XML-RPC/REST odmítne.
 */
class LoginFlow {

	public const ACTION = 'smrk_2fa';

	private const COOKIE = 'smrk_2fa_login';

	private TwoFactorModule $module;

	public function __construct( TwoFactorModule $module ) {
		$this->module = $module;
	}

	public function register(): void {
		add_filter( 'authenticate', array( $this, 'intercept' ), 99, 1 );
		add_action( 'login_form_' . self::ACTION, array( $this, 'handle_step' ) );
		add_filter( 'wp_login_errors', array( $this, 'login_errors' ) );
	}

	/**
	 * Tlačítko „Přeskočit“ pod odesláním (submit ve wp-login.php plave vpravo).
	 */
	public function enqueue_styles(): void {
		wp_add_inline_style( 'login', '.smrk-2fa-skip{clear:both;padding-top:16px}.smrk-2fa-skip .button{margin-top:8px}' );
	}

	/**
	 * @param mixed $user WP_User|WP_Error|null z předchozích authenticate callbacků.
	 * @return mixed
	 */
	public function intercept( $user ) {
		if ( ! $user instanceof \WP_User ) {
			return $user;
		}

		// Heslo aplikace (wp_authenticate_application_password) 2FA nepodléhá.
		if ( did_action( 'application_password_did_authenticate' ) ) {
			return $user;
		}

		$tfa = new UserTwoFactor( $user->ID );

		if ( ! $tfa->is_enabled() ) {
			return $user;
		}

		if ( ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return new \WP_Error(
				'smrk_2fa_required',
				__( 'Účet má zapnuté dvoufázové přihlášení. Pro přístup přes API použij heslo aplikace (Profil → Hesla aplikací).', 'smrk-toolkit' )
			);
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- přihlašovací formulář WP nonce nemá; hodnoty se jen předávají dál.
		$redirect = '';

		if ( isset( $_REQUEST['redirect_to'] ) ) {
			$redirect = sanitize_url( wp_unslash( $_REQUEST['redirect_to'] ) );
		} elseif ( isset( $_POST['redirect'] ) ) {
			$redirect = sanitize_url( wp_unslash( $_POST['redirect'] ) ); // přihlašovací formulář WooCommerce.
		}

		$remember = ! empty( $_POST['rememberme'] );
		// phpcs:enable

		$token = $tfa->create_login_token( $redirect, $remember );
		$this->set_cookie( $user->ID . '|' . $token, time() + UserTwoFactor::TOKEN_TTL );

		wp_safe_redirect( $this->step_url() );
		exit;
	}

	public function step_url(): string {
		return add_query_arg( 'action', self::ACTION, site_url( 'wp-login.php', 'login_post' ) );
	}

	/**
	 * Obrazovka a zpracování kódu — běží uvnitř wp-login.php (login_header() je k dispozici).
	 */
	public function handle_step(): void {
		nocache_headers();

		list( $user_id, $token ) = $this->read_cookie();
		$tfa                     = new UserTwoFactor( $user_id );
		$user                    = $user_id ? get_userdata( $user_id ) : false;

		if ( ! $user || ! $tfa->is_enabled() || ! $tfa->login_token_valid( $token ) ) {
			$this->abort( 'expired' );
		}

		$errors = new \WP_Error();

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			if ( ! isset( $_POST['smrk_2fa_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_2fa_nonce'] ) ), 'smrk_2fa_login' ) ) {
				$errors->add( 'smrk_2fa_nonce', __( 'Platnost formuláře vypršela, zadej kód znovu.', 'smrk-toolkit' ) );
			} elseif ( isset( $_POST['smrk_2fa_skip'] ) && $this->module->in_grace() ) {
				// Během odkladu jde zadání kódu přeskočit (heslo už ověřené tokenem z prvního kroku).
				$this->complete( $user, $tfa );
			} else {
				$code       = isset( $_POST['smrk_2fa_code'] ) ? sanitize_text_field( wp_unslash( $_POST['smrk_2fa_code'] ) ) : '';
				$locked_for = $tfa->locked_for();

				if ( $locked_for > 0 ) {
					$errors->add( 'smrk_2fa_locked', $this->locked_message( $locked_for ) );
				} elseif ( '' !== $code && $tfa->verify( $code, $this->module->window() ) ) {
					$this->complete( $user, $tfa );
				} else {
					$tfa->register_failure();

					if ( ! $tfa->spend_login_attempt() ) {
						$this->abort( 'attempts' );
					}

					$locked_for = $tfa->locked_for();
					$errors->add( 'smrk_2fa_invalid', $locked_for > 0 ? $this->locked_message( $locked_for ) : __( 'Neplatný kód. Zkus to znovu.', 'smrk-toolkit' ) );
				}
			}
		}

		$this->render( $errors );
		exit;
	}

	private function complete( \WP_User $user, UserTwoFactor $tfa ): void {
		$data = $tfa->login_data();

		$tfa->reset_failures();
		$tfa->clear_login_token();
		$this->set_cookie( '', time() - YEAR_IN_SECONDS );

		wp_set_auth_cookie( $user->ID, $data['remember'] );

		/** Stejná akce jako po běžném přihlášení ve wp_signon(). */
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.

		$requested   = $data['redirect'];
		$redirect_to = '' !== $requested ? $requested : admin_url();
		$redirect_to = apply_filters( 'login_redirect', $redirect_to, $requested, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.

		// Stejně jako wp-login.php: uživatel bez přístupu do administrace jde do profilu / na web.
		if ( ( empty( $redirect_to ) || 'wp-admin/' === $redirect_to || admin_url() === $redirect_to ) && ! $user->has_cap( 'edit_posts' ) ) {
			$redirect_to = $user->has_cap( 'read' ) ? admin_url( 'profile.php' ) : home_url();
		}

		wp_safe_redirect( $redirect_to );
		exit;
	}

	/**
	 * Zpět na přihlášení (znovu heslo) s hláškou — viz login_errors().
	 */
	private function abort( string $reason ): void {
		$this->set_cookie( '', time() - YEAR_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'smrk_2fa', $reason, wp_login_url() ) );
		exit;
	}

	public function login_errors( \WP_Error $errors ): \WP_Error {
		$reason = isset( $_GET['smrk_2fa'] ) ? sanitize_key( wp_unslash( $_GET['smrk_2fa'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'expired' === $reason ) {
			$errors->add( 'smrk_2fa_expired', __( 'Ověření kódem vypršelo. Přihlas se znovu.', 'smrk-toolkit' ) );
		} elseif ( 'attempts' === $reason ) {
			$errors->add( 'smrk_2fa_attempts', __( 'Příliš mnoho neplatných kódů. Zadej znovu heslo a zkus to ještě jednou.', 'smrk-toolkit' ) );
		}

		return $errors;
	}

	private function locked_message( int $seconds ): string {
		$minutes = max( 1, (int) ceil( $seconds / MINUTE_IN_SECONDS ) );

		/* translators: %d: počet minut */
		return sprintf( __( 'Příliš mnoho neplatných kódů. Další pokus bude možný za %d min.', 'smrk-toolkit' ), $minutes );
	}

	private function render( \WP_Error $errors ): void {
		$action_url = $this->step_url();
		$grace_date = $this->module->in_grace() ? $this->module->grace_date_label() : '';

		$message = '<p class="message">' . esc_html__( 'Zadej 6místný kód z aplikace pro ověřování (Google Authenticator, Authy…).', 'smrk-toolkit' ) . '</p>';

		add_action( 'login_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		login_header( __( 'Dvoufázové přihlášení', 'smrk-toolkit' ), $message, $errors );
		include SMRK_PLUGIN_DIR . 'includes/Modules/TwoFactor/views/login-step.php';
		login_footer( 'smrk_2fa_code' );
	}

	/**
	 * @return array{0:int,1:string}
	 */
	private function read_cookie(): array {
		$raw = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';

		if ( ! preg_match( '/^(\d+)\|([a-f0-9]{64})$/', $raw, $m ) ) {
			return array( 0, '' );
		}

		return array( (int) $m[1], $m[2] );
	}

	private function set_cookie( string $value, int $expires ): void {
		if ( headers_sent() ) {
			return;
		}

		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
