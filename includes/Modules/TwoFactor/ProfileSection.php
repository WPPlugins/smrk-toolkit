<?php

namespace Smrk\Modules\TwoFactor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sekce "Dvoufázové přihlášení" v profilu uživatele.
 *
 * Vlastní profil: spárování aplikace (QR + textový klíč + ověřovací kód), výměna
 * klíče, nové záložní kódy, vypnutí. Cizí profil (administrátor): stav, nouzové
 * vypnutí a zrušení blokace po neplatných kódech.
 *
 * Profil je jeden velký formulář WordPressu, takže akce jsou zaškrtávací pole
 * a provedou se tlačítkem "Aktualizovat profil" — žádné vlastní submit tlačítko,
 * které by se odeslalo Enterem z libovolného pole profilu.
 */
class ProfileSection {

	private TwoFactorModule $module;

	public function __construct( TwoFactorModule $module ) {
		$this->module = $module;
	}

	public function register(): void {
		add_action( 'show_user_profile', array( $this, 'render' ) );
		add_action( 'edit_user_profile', array( $this, 'render' ) );
		add_action( 'user_profile_update_errors', array( $this, 'handle_save' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'enforced_notice' ) );
	}

	public function render( \WP_User $user ): void {
		$tfa     = new UserTwoFactor( $user->ID );
		$is_self = get_current_user_id() === $user->ID;
		$module  = $this->module;
		$setup   = null;

		if ( $is_self ) {
			$secret = $tfa->pending_secret();

			// Nespárovaný uživatel vidí rovnou QR kód; spárovaný jen po zaškrtnutí "Nový klíč".
			if ( null === $secret && ! $tfa->is_enabled() ) {
				$secret = $tfa->create_pending_secret();
			}

			if ( null !== $secret ) {
				$setup = array(
					'secret' => $secret,
					'uri'    => Totp::otpauth_uri( $secret, $module->issuer(), $user->user_login ),
				);
			}
		}

		$codes = $is_self ? $tfa->take_flashed_codes() : array();

		include SMRK_PLUGIN_DIR . 'includes/Modules/TwoFactor/views/profile.php';
	}

	/**
	 * Zpracování akcí při uložení profilu. Chyba v $errors uložení profilu zastaví.
	 *
	 * @param \WP_Error $errors
	 * @param bool      $update
	 * @param \stdClass $user
	 */
	public function handle_save( $errors, $update, $user ): void {
		if ( ! $update || empty( $user->ID ) || ! isset( $_POST['smrk_2fa_nonce'] ) ) {
			return;
		}

		$user_id = (int) $user->ID;

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_2fa_nonce'] ) ), 'smrk_2fa_profile_' . $user_id ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}

		$tfa     = new UserTwoFactor( $user_id );
		$is_self = get_current_user_id() === $user_id;
		$wp_user = get_userdata( $user_id );

		if ( ! empty( $_POST['smrk_2fa_disable'] ) ) {
			if ( $is_self && $wp_user && $this->module->is_enforced_for( $wp_user ) ) {
				$errors->add( 'smrk_2fa_enforced', __( 'Dvoufázové přihlášení je pro tvoji roli povinné, vypnout ho nejde. Můžeš ale spárovat nový klíč.', 'smrk-toolkit' ) );

				return;
			}

			$tfa->disable();

			return;
		}

		if ( ! $is_self ) {
			if ( ! empty( $_POST['smrk_2fa_unlock'] ) ) {
				$tfa->reset_failures();
			}

			return; // párování a záložní kódy jsou jen pro vlastní účet.
		}

		if ( ! empty( $_POST['smrk_2fa_cancel_rekey'] ) && $tfa->is_enabled() ) {
			$tfa->discard_pending_secret();

			return;
		}

		$code = isset( $_POST['smrk_2fa_setup_code'] ) ? sanitize_text_field( wp_unslash( $_POST['smrk_2fa_setup_code'] ) ) : '';

		if ( '' !== $code ) {
			$was_enabled = $tfa->is_enabled();

			if ( ! $tfa->confirm_pending( $code, $this->module->window() ) ) {
				$errors->add( 'smrk_2fa_code', __( 'Ověřovací kód z aplikace nesedí. Zkontroluj, že máš v telefonu správný čas, a zadej aktuální kód.', 'smrk-toolkit' ) );

				return;
			}

			if ( ! $was_enabled ) {
				$tfa->flash_codes( $tfa->generate_recovery_codes() );
			}

			return;
		}

		if ( ! empty( $_POST['smrk_2fa_new_secret'] ) && $tfa->is_enabled() ) {
			$tfa->create_pending_secret();
		}

		if ( ! empty( $_POST['smrk_2fa_regenerate'] ) && $tfa->is_enabled() ) {
			$tfa->flash_codes( $tfa->generate_recovery_codes() );
		}
	}

	/**
	 * Upozornění pro uživatele, kterému role 2FA vynucuje a ještě ho nemá: v profilu
	 * výzva (během odkladu s tlačítkem „Přeskočit“), po přeskočení připomínka na nástěnce.
	 */
	public function enforced_notice(): void {
		global $pagenow;

		if ( 'profile.php' !== $pagenow && 'index.php' !== $pagenow ) {
			return;
		}

		$user = wp_get_current_user();

		if ( ! $user->exists() || ! $this->module->is_enforced_for( $user ) || ( new UserTwoFactor( $user->ID ) )->is_enabled() ) {
			return;
		}

		if ( $this->module->in_grace() ) {
			$date = $this->module->grace_date_label();

			if ( 'index.php' === $pagenow ) {
				printf(
					'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
					/* translators: %s: datum konce odkladu */
					esc_html( sprintf( __( 'Nastav si dvoufázové přihlášení do %s, potom bude pro tvůj účet povinné.', 'smrk-toolkit' ), $date ) ),
					esc_url( admin_url( 'profile.php#smrk-2fa' ) ),
					esc_html__( 'Nastavit teď', 'smrk-toolkit' )
				);
				return;
			}

			printf(
				'<div class="notice notice-warning"><p>%s</p><p><a class="button button-primary" href="#smrk-2fa">%s</a> <a class="button" href="%s">%s</a></p></div>',
				/* translators: %s: datum konce odkladu */
				esc_html( sprintf( __( 'Pro tvůj účet je potřeba nastavit dvoufázové přihlášení. Do %s ho můžeš přeskočit, potom už bez něj do administrace nepůjde.', 'smrk-toolkit' ), $date ) ),
				esc_html__( 'Nastavit teď', 'smrk-toolkit' ),
				esc_url( $this->module->skip_url() ),
				esc_html__( 'Přeskočit, nastavím později', 'smrk-toolkit' )
			);
			return;
		}

		if ( 'profile.php' !== $pagenow ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s <a href="#smrk-2fa">%s</a></p></div>',
			esc_html__( 'Pro tvůj účet je povinné dvoufázové přihlášení. Než budeš pokračovat do administrace, spáruj aplikaci pro ověřování.', 'smrk-toolkit' ),
			esc_html__( 'Nastavit teď', 'smrk-toolkit' )
		);
	}
}
