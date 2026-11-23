<?php

namespace Smrk\Modules\TwoFactor;

use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;
use Smrk\Support\Vite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dvoufázové přihlášení kódem TOTP (RFC 6238) — Google Authenticator, Authy,
 * Microsoft Authenticator, 1Password a další. Bez externích služeb: klíč se
 * generuje i ukládá lokálně (šifrovaně, viz SecretBox), QR kód se kreslí
 * v prohlížeči z otpauth:// adresy.
 *
 * Uživatel si 2FA zapíná sám v profilu; modul jen nabízí vynucení pro vybrané role
 * (bez nastaveného 2FA pak uživatel v administraci nedostane nic jiného než profil).
 * Vynucení jde volitelně odložit do zvoleného data — do té doby může uživatel
 * nastavení po každém přihlášení přeskočit.
 * Záchranná brzda: `define( 'SMRK_2FA_DISABLE', true );` ve wp-config.php.
 */
class TwoFactorModule extends AbstractModule {

	private const MAX_WINDOW = 2;

	public function slug(): string {
		return 'two-factor';
	}

	public function label(): string {
		return __( '2FA přihlášení', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Dvoufázové přihlášení kódem z aplikace (Google Authenticator, Authy…) se záložními kódy.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( '2FA přihlášení', 'smrk-toolkit' );
	}

	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );

		if ( $this->is_disabled_by_constant() ) {
			return; // nouzově vypnuto — přihlášení jen heslem, nastavení uživatelů zůstává uložené.
		}

		( new LoginFlow( $this ) )->register();
		( new ProfileSection( $this ) )->register();

		add_action( 'admin_init', array( $this, 'enforce_setup' ), 1 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_profile_assets' ) );
		add_filter( 'manage_users_columns', array( $this, 'users_column' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'users_column_value' ), 10, 3 );
	}

	public function conflicts(): array {
		return array(
			array(
				'label'  => 'Two Factor',
				'active' => Conflicts::plugin_active( 'two-factor/two-factor.php' ),
			),
			array(
				'label'  => 'WP 2FA',
				'active' => Conflicts::plugin_active( 'wp-2fa/wp-2fa.php' ),
			),
			array(
				'label'  => 'Wordfence Login Security',
				'active' => Conflicts::plugin_active( 'wordfence-login-security/wordfence-login-security.php' ),
			),
			array(
				'label'  => 'miniOrange 2 Factor Authentication',
				'active' => Conflicts::plugin_active( 'miniorange-2-factor-authentication/miniorange_2_factor_settings.php' ),
			),
		);
	}

	public function is_disabled_by_constant(): bool {
		return defined( 'SMRK_2FA_DISABLE' ) && SMRK_2FA_DISABLE;
	}

	/**
	 * @return array{enforced_roles:array<int,string>,window:int,grace_until:string}
	 */
	public function config(): array {
		$config = $this->settings()->module_config(
			$this->slug(),
			array(
				'enforced_roles' => array(),
				'window'         => 1,
				'grace_until'    => '',
			)
		);

		return array(
			'enforced_roles' => array_values( array_map( 'strval', (array) $config['enforced_roles'] ) ),
			'window'         => min( self::MAX_WINDOW, max( 0, (int) $config['window'] ) ),
			'grace_until'    => self::sanitize_date( (string) $config['grace_until'] ),
		);
	}

	/**
	 * Datum ve tvaru Y-m-d, jinak prázdný řetězec.
	 */
	private static function sanitize_date( string $date ): string {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return '';
		}

		return $date;
	}

	/**
	 * Konec odkladu (poslední sekunda zvoleného dne v časovém pásmu webu), 0 = bez odkladu.
	 */
	public function grace_deadline(): int {
		$date = $this->config()['grace_until'];

		if ( '' === $date ) {
			return 0;
		}

		$end = date_create_immutable( $date . ' 23:59:59', wp_timezone() );

		return $end ? $end->getTimestamp() : 0;
	}

	/**
	 * Běží odklad — vynucené nastavení jde zatím přeskočit.
	 */
	public function in_grace(): bool {
		$deadline = $this->grace_deadline();

		return $deadline > 0 && time() <= $deadline;
	}

	/**
	 * Datum konce odkladu pro texty (formát data z nastavení webu).
	 */
	public function grace_date_label(): string {
		$deadline = $this->grace_deadline();

		// Pevné mezery, ať se datum (např. „30. 11. 2026“) nerozdělí na dva řádky.
		return $deadline ? str_replace( ' ', "\u{00A0}", wp_date( (string) get_option( 'date_format' ), $deadline ) ) : '';
	}

	/**
	 * Adresa tlačítka „Přeskočit“ (nonce je vázané na uživatele a session).
	 */
	public function skip_url(): string {
		return wp_nonce_url( admin_url( 'profile.php?smrk_2fa_skip=1' ), 'smrk_2fa_skip' );
	}

	/**
	 * Tolerance časového posunu v krocích po 30 s na každou stranu.
	 */
	public function window(): int {
		return $this->config()['window'];
	}

	public function is_enforced_for( \WP_User $user ): bool {
		return (bool) array_intersect( (array) $user->roles, $this->config()['enforced_roles'] );
	}

	/**
	 * Název webu do aplikace (issuer v otpauth adrese).
	 */
	public function issuer(): string {
		$name = trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );

		return '' !== $name ? $name : (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * Uživatel s vynuceným 2FA bez nastaveného klíče smí v administraci jen do profilu.
	 * Během odkladu může výzvu pro aktuální přihlášení přeskočit.
	 */
	public function enforce_setup(): void {
		global $pagenow;

		if ( wp_doing_ajax() || ! is_user_logged_in() ) {
			return;
		}

		$user = wp_get_current_user();

		if ( ! $this->is_enforced_for( $user ) ) {
			return;
		}

		$tfa = new UserTwoFactor( $user->ID );

		if ( $tfa->is_enabled() ) {
			return;
		}

		if ( 'profile.php' === $pagenow ) {
			$this->maybe_skip( $tfa );
			return;
		}

		if ( $this->in_grace() && $tfa->skipped_this_session() ) {
			return;
		}

		wp_safe_redirect( admin_url( 'profile.php' ) . '#smrk-2fa' );
		exit;
	}

	public function enqueue_profile_assets( string $hook ): void {
		if ( 'profile.php' === $hook || 'user-edit.php' === $hook ) {
			Vite::enqueue( 'resources/js/two-factor-profile.js', 'smrk-two-factor-profile' );
		}
	}

	/**
	 * @param array<string,string> $columns
	 * @return array<string,string>
	 */
	public function users_column( array $columns ): array {
		$columns['smrk_2fa'] = __( '2FA', 'smrk-toolkit' );

		return $columns;
	}

	/**
	 * @param string $output
	 * @param string $column
	 * @param int    $user_id
	 */
	public function users_column_value( $output, $column, $user_id ): string {
		if ( 'smrk_2fa' !== $column ) {
			return (string) $output;
		}

		if ( ( new UserTwoFactor( (int) $user_id ) )->is_enabled() ) {
			return esc_html__( 'Zapnuto', 'smrk-toolkit' );
		}

		$user = get_userdata( (int) $user_id );

		return $user && $this->is_enforced_for( $user )
			? esc_html__( 'Chybí (povinné)', 'smrk-toolkit' )
			: '—';
	}

	/**
	 * Počet uživatelů se zapnutým 2FA (přehled na stránce modulu).
	 */
	public function enabled_users_count(): int {
		$query = new \WP_User_Query(
			array(
				'meta_key'    => UserTwoFactor::META_SECRET, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- jen na stránce nastavení modulu.
				'fields'      => 'ID',
				'number'      => 1,
				'count_total' => true,
			)
		);

		return (int) $query->get_total();
	}

	/**
	 * Tlačítko „Přeskočit“ v profilu — jen během odkladu, pak pokračuje do administrace.
	 */
	private function maybe_skip( UserTwoFactor $tfa ): void {
		if ( ! isset( $_GET['smrk_2fa_skip'] ) ) {
			return;
		}

		check_admin_referer( 'smrk_2fa_skip' );

		if ( ! $this->in_grace() ) {
			return; // odklad mezitím skončil — zůstává v profilu s výzvou.
		}

		$tfa->skip_for_session();

		wp_safe_redirect( admin_url() );
		exit;
	}

	public function maybe_handle_save(): void {
		if ( ! isset( $_POST['smrk_two_factor_nonce'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		check_admin_referer( 'smrk_two_factor_save', 'smrk_two_factor_nonce' );

		$all_roles = array_keys( wp_roles()->roles );
		$roles     = isset( $_POST['smrk_two_factor_roles'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['smrk_two_factor_roles'] ) ) : array();
		$window    = isset( $_POST['smrk_two_factor_window'] ) ? absint( wp_unslash( $_POST['smrk_two_factor_window'] ) ) : 1;
		$grace     = ! empty( $_POST['smrk_two_factor_grace'] ) && isset( $_POST['smrk_two_factor_grace_until'] )
			? self::sanitize_date( sanitize_text_field( wp_unslash( $_POST['smrk_two_factor_grace_until'] ) ) )
			: '';

		$this->settings()->set_module_config(
			$this->slug(),
			array(
				'enforced_roles' => array_values( array_intersect( $roles, $all_roles ) ),
				'window'         => min( self::MAX_WINDOW, $window ),
				'grace_until'    => $grace,
			)
		);

		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-two-factor' ) ) );
		exit;
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module = $this;
		$saved  = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		include SMRK_PLUGIN_DIR . 'includes/Modules/TwoFactor/views/submenu.php';
	}
}
