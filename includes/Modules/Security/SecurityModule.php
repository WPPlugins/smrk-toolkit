<?php

namespace Smrk\Modules\Security;

use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zabezpečení webu ve stylu Wordfence, ale bez externích služeb: aplikační firewall
 * (Firewall), ochrana přihlášení proti hádání hesel (LoginGuard), zpevnění WordPressu
 * (Hardening), blokace a povolení IP adres, log událostí a rychlý audit nastavení.
 *
 * Přihlášený administrátor se nikdy nezablokuje (firewall ani blokace IP se na něj
 * nevztahují) a vlastní IP nejde přidat do blokovaných.
 * Záchranná brzda: `define( 'SMRK_SECURITY_DISABLE', true );` ve wp-config.php.
 */
class SecurityModule extends AbstractModule {

	public const CRON_HOOK = 'smrk_security_prune';

	private const PAGE = 'smrk-security';

	/**
	 * Okno pro automatickou blokaci po opakovaných zásazích firewallu.
	 */
	private const AUTOBAN_WINDOW = 10 * MINUTE_IN_SECONDS;

	/**
	 * @var array<string,mixed>|null
	 */
	private ?array $config = null;

	public function slug(): string {
		return 'security';
	}

	public function label(): string {
		return __( 'Zabezpečení', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Firewall proti běžným útokům, ochrana přihlášení proti hádání hesel, blokace IP adres, zpevnění WordPressu a log událostí.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Zabezpečení', 'smrk-toolkit' );
	}

	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );
		add_action( self::CRON_HOOK, array( SecurityLog::class, 'prune' ) );

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}

		if ( $this->is_disabled_by_constant() ) {
			return;
		}

		$config = $this->config();

		( new Hardening( $config ) )->register();

		if ( $config['login_enabled'] ) {
			( new LoginGuard( $this ) )->register();
		}

		$this->guard_request();
	}

	public function activate(): void {
		SecurityLog::create_table();

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		Lockouts::clear();
	}

	public function conflicts(): array {
		return array(
			array(
				'label'  => 'Wordfence',
				'active' => Conflicts::plugin_active( 'wordfence/wordfence.php' ),
			),
			array(
				'label'  => 'Solid Security',
				'active' => Conflicts::plugin_active( 'better-wp-security/better-wp-security.php' ),
			),
			array(
				'label'  => 'All-In-One Security',
				'active' => Conflicts::plugin_active( 'all-in-one-wp-security-and-firewall/wp-security.php' ),
			),
			array(
				'label'  => 'NinjaFirewall',
				'active' => Conflicts::plugin_active( 'ninjafirewall/ninjafirewall.php' ),
			),
			array(
				'label'  => 'Limit Login Attempts Reloaded',
				'active' => Conflicts::plugin_active( 'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php' ),
			),
		);
	}

	public function warnings(): array {
		$config = $this->config();

		return array(
			array(
				'message' => __( 'Web je za Cloudflare, ale Zabezpečení bere IP adresu z REMOTE_ADDR, tedy adresu serveru Cloudflare. V záložce IP adresy nastav zdroj IP na CF-Connecting-IP.', 'smrk-toolkit' ),
				'active'  => 'REMOTE_ADDR' === $config['ip_source'] && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ),
			),
			array(
				'message' => __( 'XML-RPC je vypnuté, ale Jetpack ho potřebuje ke spojení s WordPress.com.', 'smrk-toolkit' ),
				'active'  => $config['disable_xmlrpc'] && Conflicts::plugin_active( 'jetpack/jetpack.php' ),
			),
		);
	}

	public function is_disabled_by_constant(): bool {
		return defined( 'SMRK_SECURITY_DISABLE' ) && SMRK_SECURITY_DISABLE;
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'firewall_enabled'      => true,
			'firewall_mode'         => 'block',
			'firewall_rules'        => array_keys( Firewall::rule_labels() ),
			'firewall_agents'       => Firewall::DEFAULT_AGENTS,
			'firewall_skip_editors' => true,
			'autoban_hits'          => 5,
			'autoban_minutes'       => 60,
			'login_enabled'         => true,
			'login_max_attempts'    => 5,
			'login_window'          => 15,
			'login_lockout'         => 60,
			'login_ban_invalid'     => false,
			'login_generic_errors'  => true,
			'disable_xmlrpc'        => false,
			'block_user_enum'       => true,
			'hide_version'          => true,
			'disable_file_edit'     => false,
			'security_headers'      => true,
			'ip_source'             => 'REMOTE_ADDR',
			'blocklist'             => array(),
			'allowlist'             => array(),
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public function config(): array {
		if ( null !== $this->config ) {
			return $this->config;
		}

		$defaults = self::defaults();
		$config   = $this->settings()->module_config( $this->slug(), $defaults );

		foreach ( $defaults as $key => $default ) {
			if ( is_bool( $default ) ) {
				$config[ $key ] = (bool) $config[ $key ];
			} elseif ( is_int( $default ) ) {
				$config[ $key ] = max( 0, (int) $config[ $key ] );
			} elseif ( is_array( $default ) ) {
				$config[ $key ] = array_values( array_map( 'strval', (array) $config[ $key ] ) );
			} else {
				$config[ $key ] = (string) $config[ $key ];
			}
		}

		$config['firewall_mode']      = 'log' === $config['firewall_mode'] ? 'log' : 'block';
		$config['ip_source']          = in_array( $config['ip_source'], ClientIp::SOURCES, true ) ? $config['ip_source'] : 'REMOTE_ADDR';
		$config['login_max_attempts'] = max( 1, $config['login_max_attempts'] );
		$config['login_window']       = max( 1, $config['login_window'] );
		$config['login_lockout']      = max( 1, $config['login_lockout'] );
		$config['autoban_minutes']    = max( 1, $config['autoban_minutes'] );

		$this->config = $config;

		return $config;
	}

	public function client_ip(): string {
		return ClientIp::current( $this->config()['ip_source'] );
	}

	public function is_allowed_ip( string $ip ): bool {
		return ClientIp::matches_any( $ip, $this->config()['allowlist'] );
	}

	/**
	 * Kontrola requestu: trvale blokované IP, IP zablokované firewallem, pravidla firewallu.
	 */
	private function guard_request(): void {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() || current_user_can( 'manage_options' ) ) {
			return;
		}

		$config = $this->config();
		$ip     = $this->client_ip();

		if ( '' === $ip || $this->is_allowed_ip( $ip ) ) {
			return;
		}

		if ( ClientIp::matches_any( $ip, $config['blocklist'] ) ) {
			$this->log_throttled( 'blocked_ip', $ip );
			$this->deny();
		}

		$lockouts = Lockouts::all();

		if ( isset( $lockouts[ $ip ] ) && 'firewall' === $lockouts[ $ip ]['reason'] ) {
			$this->log_throttled( 'blocked_ip', $ip, 'lockout' );
			$this->deny();
		}

		if ( ! $config['firewall_enabled'] ) {
			return;
		}

		$hit = ( new Firewall( $config ) )->inspect();

		if ( null === $hit ) {
			return;
		}

		if ( 'log' === $config['firewall_mode'] ) {
			SecurityLog::add( 'firewall_logged', $ip, $hit['rule'], $hit['detail'] );
			return;
		}

		SecurityLog::add( 'firewall', $ip, $hit['rule'], $hit['detail'] );

		if ( $config['autoban_hits'] > 0 && SecurityLog::count_recent( $ip, 'firewall', self::AUTOBAN_WINDOW ) >= $config['autoban_hits'] ) {
			Lockouts::lock( $ip, $config['autoban_minutes'] * MINUTE_IN_SECONDS, 'firewall' );
			/* translators: %d: počet minut */
			SecurityLog::add( 'lockout', $ip, 'firewall', sprintf( __( 'Opakované útoky, blokace na %d min.', 'smrk-toolkit' ), $config['autoban_minutes'] ) );
		}

		$this->deny();
	}

	/**
	 * Zablokovaná IP může posílat stovky requestů — do logu stačí jeden záznam za minutu.
	 */
	private function log_throttled( string $event, string $ip, string $rule = 'blocklist' ): void {
		$key = 'smrk_sec_log_' . md5( $event . $ip );

		if ( get_transient( $key ) ) {
			return;
		}

		set_transient( $key, 1, MINUTE_IN_SECONDS );
		SecurityLog::add( $event, $ip, $rule );
	}

	private function deny(): void {
		nocache_headers();

		wp_die(
			esc_html__( 'Požadavek byl zablokován bezpečnostním firewallem webu. Pokud jde o omyl, kontaktuj správce webu.', 'smrk-toolkit' ),
			esc_html__( 'Přístup zablokován', 'smrk-toolkit' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * @return array<string,string>
	 */
	public static function event_labels(): array {
		return array(
			'firewall'        => __( 'Firewall – zablokováno', 'smrk-toolkit' ),
			'firewall_logged' => __( 'Firewall – jen zaznamenáno', 'smrk-toolkit' ),
			'blocked_ip'      => __( 'Blokovaná IP', 'smrk-toolkit' ),
			'login_failed'    => __( 'Neúspěšné přihlášení', 'smrk-toolkit' ),
			'lockout'         => __( 'Dočasná blokace IP', 'smrk-toolkit' ),
		);
	}

	public function action_url( string $action, string $ip ): string {
		return wp_nonce_url( add_query_arg( 'smrk_sec_' . $action, rawurlencode( $ip ), admin_url( 'admin.php?page=' . self::PAGE ) ), 'smrk_sec_' . $action );
	}

	public function maybe_handle_save(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce se ověřuje v handle_action().
		foreach ( array( 'unlock', 'block' ) as $action ) {
			if ( isset( $_GET[ 'smrk_sec_' . $action ] ) ) {
				$this->handle_action( $action, ClientIp::normalize( sanitize_text_field( wp_unslash( $_GET[ 'smrk_sec_' . $action ] ) ) ) );
			}
		}
		// phpcs:enable

		if ( isset( $_POST['smrk_sec_clear_nonce'] ) ) {
			if ( ! $this->current_user_can_manage() ) {
				wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
			}

			check_admin_referer( 'smrk_sec_clear', 'smrk_sec_clear_nonce' );
			SecurityLog::clear();
			$this->redirect_back( 'cleared' );
		}

		if ( isset( $_POST['smrk_security_nonce'] ) ) {
			$this->save_settings();
		}
	}

	private function handle_action( string $action, string $ip ): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		check_admin_referer( 'smrk_sec_' . $action );

		if ( '' === $ip ) {
			$this->redirect_back( 'invalid' );
		}

		if ( 'unlock' === $action ) {
			Lockouts::unlock( $ip );
			$this->redirect_back( 'unlocked' );
		}

		if ( $ip === $this->client_ip() ) {
			$this->redirect_back( 'own_ip' );
		}

		$config              = $this->config();
		$config['blocklist'] = array_values( array_unique( array_merge( $config['blocklist'], array( $ip ) ) ) );
		$config['allowlist'] = array_values( array_diff( $config['allowlist'], array( $ip ) ) );

		$this->settings()->set_module_config( $this->slug(), $config );
		$this->redirect_back( 'blocked' );
	}

	private function save_settings(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		check_admin_referer( 'smrk_security_save', 'smrk_security_nonce' );

		$post   = wp_unslash( $_POST );
		$config = array();

		foreach ( self::defaults() as $key => $default ) {
			if ( is_bool( $default ) ) {
				$config[ $key ] = ! empty( $post[ 'smrk_sec_' . $key ] );
			} elseif ( is_int( $default ) ) {
				$config[ $key ] = isset( $post[ 'smrk_sec_' . $key ] ) ? absint( $post[ 'smrk_sec_' . $key ] ) : $default;
			}
		}

		$config['firewall_mode']   = isset( $post['smrk_sec_firewall_mode'] ) && 'log' === $post['smrk_sec_firewall_mode'] ? 'log' : 'block';
		$config['firewall_rules']  = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $post['smrk_sec_firewall_rules'] ?? array() ) ), array_keys( Firewall::rule_labels() ) ) );
		$config['firewall_agents'] = array_values( array_unique( array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', sanitize_textarea_field( (string) ( $post['smrk_sec_firewall_agents'] ?? '' ) ) ) ) ) ) );
		$source                    = sanitize_text_field( (string) ( $post['smrk_sec_ip_source'] ?? '' ) );
		$config['ip_source']       = in_array( $source, ClientIp::SOURCES, true ) ? $source : 'REMOTE_ADDR';

		list( $allowlist, $invalid_allow ) = ClientIp::parse_list( sanitize_textarea_field( (string) ( $post['smrk_sec_allowlist'] ?? '' ) ) );
		list( $blocklist, $invalid_block ) = ClientIp::parse_list( sanitize_textarea_field( (string) ( $post['smrk_sec_blocklist'] ?? '' ) ) );

		// Vlastní IP (podle nově zvoleného zdroje) nejde zablokovat — správce by se odřízl.
		$own_ip      = ClientIp::normalize( $this->ip_from_source( $config['ip_source'] ) );
		$own_blocked = '' !== $own_ip && ClientIp::matches_any( $own_ip, $blocklist );

		if ( $own_blocked ) {
			$blocklist = array_values(
				array_filter(
					$blocklist,
					static function ( $rule ) use ( $own_ip ) {
						return ! ClientIp::matches( $own_ip, $rule );
					}
				)
			);
		}

		$config['allowlist'] = $allowlist;
		$config['blocklist'] = $blocklist;

		$this->settings()->set_module_config( $this->slug(), $config );

		$args = array( 'smrk_saved' => '1' );

		if ( $invalid_allow || $invalid_block ) {
			$args['smrk_sec_invalid'] = rawurlencode( implode( ', ', array_slice( array_merge( $invalid_allow, $invalid_block ), 0, 10 ) ) );
		}

		if ( $own_blocked ) {
			$args['smrk_sec_notice'] = 'own_ip';
		}

		$tab = isset( $post['smrk_sec_tab'] ) ? sanitize_key( (string) $post['smrk_sec_tab'] ) : '';

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) ) . ( '' !== $tab ? '#' . $tab : '' ) );
		exit;
	}

	/**
	 * IP z konkrétního zdroje bez cache v ClientIp (při ukládání se zdroj může měnit).
	 */
	private function ip_from_source( string $source ): string {
		if ( 'REMOTE_ADDR' !== $source && ! empty( $_SERVER[ $source ] ) ) {
			$parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $source ] ) ) );

			if ( '' !== ClientIp::normalize( $parts[0] ) ) {
				return $parts[0];
			}
		}

		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * IP adresy, které server vidí v jednotlivých hlavičkách (nápověda k volbě zdroje).
	 *
	 * @return array<string,string>
	 */
	public function detected_ips(): array {
		$ips = array();

		foreach ( ClientIp::SOURCES as $source ) {
			if ( ! empty( $_SERVER[ $source ] ) ) {
				$ips[ $source ] = sanitize_text_field( wp_unslash( $_SERVER[ $source ] ) );
			}
		}

		return $ips;
	}

	private function redirect_back( string $notice ): void {
		wp_safe_redirect( add_query_arg( 'smrk_sec_notice', $notice, admin_url( 'admin.php?page=' . self::PAGE ) ) );
		exit;
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- jen zobrazení a filtr výpisu.
		$module       = $this;
		$saved        = isset( $_GET['smrk_saved'] );
		$notice       = isset( $_GET['smrk_sec_notice'] ) ? sanitize_key( wp_unslash( $_GET['smrk_sec_notice'] ) ) : '';
		$invalid      = isset( $_GET['smrk_sec_invalid'] ) ? sanitize_text_field( wp_unslash( $_GET['smrk_sec_invalid'] ) ) : '';
		$filter_event = isset( $_GET['smrk_sec_event'] ) ? sanitize_key( wp_unslash( $_GET['smrk_sec_event'] ) ) : '';
		$filter_ip    = isset( $_GET['smrk_sec_ip'] ) ? ClientIp::normalize( sanitize_text_field( wp_unslash( $_GET['smrk_sec_ip'] ) ) ) : '';
		// phpcs:enable

		if ( ! isset( self::event_labels()[ $filter_event ] ) ) {
			$filter_event = '';
		}

		$config     = $this->config();
		$counts     = SecurityLog::counts( 7 );
		$lockouts   = Lockouts::all();
		$entries    = SecurityLog::latest( $filter_event, $filter_ip, 200 );
		$checks     = SecurityAudit::checks( $config );
		$current_ip = $this->client_ip();

		include SMRK_PLUGIN_DIR . 'includes/Modules/Security/views/submenu.php';
	}
}
