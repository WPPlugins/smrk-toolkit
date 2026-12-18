<?php

namespace Smrk\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zpevnění WordPressu — jednotlivé volby, každá se zapíná zvlášť v záložce Zpevnění.
 */
class Hardening {

	/**
	 * @var array<string,mixed>
	 */
	private array $config;

	/**
	 * @param array<string,mixed> $config
	 */
	public function __construct( array $config ) {
		$this->config = $config;
	}

	public function register(): void {
		if ( $this->config['disable_xmlrpc'] ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', '__return_empty_array' );
			add_filter( 'wp_headers', array( $this, 'remove_pingback_header' ) );
			add_filter( 'pings_open', '__return_false' );
			remove_action( 'wp_head', 'rsd_link' );
		}

		if ( $this->config['block_user_enum'] ) {
			add_action( 'template_redirect', array( $this, 'block_author_scan' ), 0 );
			add_filter( 'rest_endpoints', array( $this, 'restrict_user_endpoints' ) );
			add_filter( 'wp_sitemaps_add_provider', array( $this, 'remove_users_sitemap' ), 10, 2 );
			add_filter( 'oembed_response_data', array( $this, 'remove_oembed_author' ) );
		}

		if ( $this->config['hide_version'] ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
		}

		if ( $this->config['disable_file_edit'] ) {
			add_filter( 'map_meta_cap', array( $this, 'disallow_file_edit' ), 10, 2 );
		}

		if ( $this->config['security_headers'] ) {
			add_action( 'send_headers', array( $this, 'send_security_headers' ) );
			add_action( 'login_init', array( $this, 'send_security_headers' ) );
			add_action( 'admin_init', array( $this, 'send_security_headers' ) );
		}
	}

	/**
	 * @param array<string,string> $headers
	 * @return array<string,string>
	 */
	public function remove_pingback_header( array $headers ): array {
		unset( $headers['X-Pingback'] );

		return $headers;
	}

	/**
	 * ?author=1 na front-endu přesměruje na archiv /author/login/ — prozradí přihlašovací jméno.
	 */
	public function block_author_scan(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- jen se zjišťuje přítomnost parametru.
		if ( is_admin() || is_user_logged_in() || ! isset( $_GET['author'] ) ) {
			return;
		}

		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}

	/**
	 * /wp-json/wp/v2/users vypisuje přihlašovací jména (slug) — jen pro uživatele, kteří smí seznam uživatelů vidět.
	 *
	 * @param array<string,mixed> $endpoints
	 * @return array<string,mixed>
	 */
	public function restrict_user_endpoints( array $endpoints ): array {
		if ( current_user_can( 'list_users' ) ) {
			return $endpoints;
		}

		foreach ( array_keys( $endpoints ) as $route ) {
			if ( preg_match( '#^/wp/v2/users(?:/\(\?P<id>[^/]+\))?$#', $route ) ) {
				unset( $endpoints[ $route ] );
			}
		}

		return $endpoints;
	}

	/**
	 * @param mixed  $provider
	 * @param string $name
	 * @return mixed
	 */
	public function remove_users_sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * @param array<string,mixed> $data
	 * @return array<string,mixed>
	 */
	public function remove_oembed_author( $data ) {
		unset( $data['author_name'], $data['author_url'] );

		return $data;
	}

	/**
	 * Stejný účinek jako DISALLOW_FILE_EDIT — editor šablon a pluginů v administraci zmizí.
	 *
	 * @param array<int,string> $caps
	 * @param string            $cap
	 * @return array<int,string>
	 */
	public function disallow_file_edit( $caps, $cap ) {
		if ( in_array( $cap, array( 'edit_themes', 'edit_plugins', 'edit_files' ), true ) ) {
			return array( 'do_not_allow' );
		}

		return $caps;
	}

	public function send_security_headers(): void {
		if ( headers_sent() ) {
			return;
		}

		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	}
}
