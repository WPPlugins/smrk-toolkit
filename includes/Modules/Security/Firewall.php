<?php

namespace Smrk\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aplikační firewall — kontroluje adresu, parametry GET/POST a User-Agent requestu
 * proti sadě pravidel na běžné útoky. Běží uvnitř WordPressu (init), tedy před
 * zpracováním formulářů, REST API, AJAXu i šablony; stránky servírované z Cache Lite
 * (advanced-cache.php) jde blokovat jen na úrovni IP adres.
 *
 * Pravidla jsou záměrně konzervativní (raději propustit než blokovat běžné texty
 * z formulářů); přihlášení uživatelé s právem upravovat obsah se ve výchozím stavu
 * nekontrolují, protože legitimně ukládají HTML a skripty.
 */
class Firewall {

	/**
	 * Delší hodnoty se kontrolují jen v prvních N znacích (výkon, regex backtracking).
	 */
	private const MAX_VALUE_LENGTH = 8192;

	/**
	 * Parametry s hesly se nekontrolují — mohou obsahovat cokoliv.
	 */
	private const SKIPPED_KEYS = array( 'pwd', 'pass', 'password', 'pass1', 'pass2', 'post_password', 'user_pass' );

	public const DEFAULT_AGENTS = array(
		'sqlmap',
		'nikto',
		'wpscan',
		'acunetix',
		'netsparker',
		'nmap',
		'masscan',
		'zgrab',
		'nuclei',
		'dirbuster',
		'gobuster',
		'ffuf',
		'wfuzz',
		'havij',
		'w3af',
		'fimap',
		'jaeles',
		'whatweb',
		'openvas',
		'nessus',
	);

	/**
	 * @return array<string,string> id pravidla => název
	 */
	public static function rule_labels(): array {
		return array(
			'sqli'      => __( 'SQL injection', 'smrk-toolkit' ),
			'xss'       => __( 'XSS (vložení skriptu)', 'smrk-toolkit' ),
			'traversal' => __( 'Čtení souborů mimo web (path traversal)', 'smrk-toolkit' ),
			'php'       => __( 'Vložení PHP kódu', 'smrk-toolkit' ),
			'wrappers'  => __( 'Vložení souboru přes php://, phar:// a podobné', 'smrk-toolkit' ),
			'sensitive' => __( 'Hledání citlivých souborů (.env, .git, zálohy, debug.log)', 'smrk-toolkit' ),
			'scanner'   => __( 'Známé skenery zranitelností (User-Agent)', 'smrk-toolkit' ),
		);
	}

	/**
	 * Regulární výrazy pravidel kontrolujících parametry requestu.
	 *
	 * @return array<string,array<int,string>>
	 */
	private static function patterns(): array {
		return array(
			'sqli'      => array(
				'/\bunion\b(?:\s|\/\*.*?\*\/|\+|\()+(?:all\s+|distinct\s+)?select\b/is',
				'/(?:[\'")]|\b(?:and|or|select|where)\b)\s*(?:sleep|benchmark|pg_sleep)\s*\(\s*\d/i',
				'/\binformation_schema\b/i',
				'/\bload_file\s*\(/i',
				'/\binto\s+(?:out|dump)file\b/i',
				'/\'\s*(?:or|and|\|\||&&)\s*(?:\'[^\']*\'|\d+)\s*(?:=|like\b|<|>)\s*(?:\'|\d)/i',
				'/;\s*(?:drop|truncate|alter)\s+table\b/i',
				'/\bwaitfor\s+delay\s+\'/i',
			),
			'xss'       => array(
				'/<\s*script\b/i',
				'/<[^>]*\bon(?:error|load|mouseover|focus|click|toggle|animationstart|begin|pageshow)\s*=/i',
				'/\bjavascript\s*:/i',
				'/<\s*(?:iframe|object|embed|svg|math|base|meta)\b/i',
				'/\bdocument\s*\.\s*(?:cookie|domain|write)\b/i',
				'/\bString\s*\.\s*fromCharCode\s*\(/i',
			),
			'traversal' => array(
				'/(?:\.\.[\/\\\\]){2,}/',
				'/(?:^|[\/\\\\=])(?:etc[\/\\\\](?:passwd|shadow|hosts)|proc[\/\\\\]self[\/\\\\]environ|wp-config\.php|win\.ini|boot\.ini)\b/i',
			),
			'php'       => array(
				'/<\?php\b/i',
				'/\b(?:eval|assert|base64_decode|gzinflate|str_rot13|shell_exec|passthru|proc_open|popen|create_function)\s*\(/i',
				'/(?<![\w\s])(?:system|exec)\(/i',
				'/\$_(?:GET|POST|REQUEST|COOKIE|SERVER|FILES)\s*\[/',
			),
			'wrappers'  => array(
				'/\b(?:php|phar|zip|expect|glob|input|data):\/\//i',
			),
		);
	}

	private const SENSITIVE_PATH = '~(?:^|/)(?:wp-config\.php[^/]+|\.env(?:\.[\w-]+)?|\.git/|\.svn/|\.hg/|\.htaccess|\.htpasswd|\.ds_store|debug\.log|error_log|phpinfo\.php|[^/]+\.(?:sql|sql\.gz|sql\.zip|bak|old|orig|swp))$~i';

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

	/**
	 * Prvni pravidlo, které request porušuje, jinak null.
	 *
	 * @return array{rule:string,detail:string}|null
	 */
	public function inspect(): ?array {
		$rules = array_flip( (array) $this->config['firewall_rules'] );

		if ( isset( $rules['scanner'] ) ) {
			$hit = $this->inspect_agent();

			if ( null !== $hit ) {
				return $hit;
			}
		}

		$path = $this->request_path();

		if ( isset( $rules['sensitive'] ) && '' !== $path && preg_match( self::SENSITIVE_PATH, rtrim( $path, '/' ) ) ) {
			return array(
				'rule'   => 'sensitive',
				'detail' => $path,
			);
		}

		if ( ! empty( $this->config['firewall_skip_editors'] ) && current_user_can( 'edit_posts' ) ) {
			return null;
		}

		$patterns = array_intersect_key( self::patterns(), $rules );

		if ( empty( $patterns ) ) {
			return null;
		}

		// phpcs:disable WordPress.Security.NonceVerification -- firewall jen čte vstup, nic neukládá.
		$values = array( 'URI' => rawurldecode( $path ) );
		$this->flatten( 'GET', wp_unslash( $_GET ), $values );
		$this->flatten( 'POST', wp_unslash( $_POST ), $values );
		// phpcs:enable

		foreach ( $values as $key => $value ) {
			$normalized = self::normalize( (string) $value );

			if ( '' === $normalized ) {
				continue;
			}

			foreach ( $patterns as $rule => $list ) {
				foreach ( $list as $pattern ) {
					if ( preg_match( $pattern, $normalized, $match ) ) {
						return array(
							'rule'   => $rule,
							'detail' => $key . ': ' . mb_substr( $match[0], 0, 120 ),
						);
					}
				}
			}
		}

		return null;
	}

	/**
	 * @return array{rule:string,detail:string}|null
	 */
	private function inspect_agent(): ?array {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';

		if ( '' === $agent ) {
			return null;
		}

		foreach ( (array) $this->config['firewall_agents'] as $needle ) {
			$needle = strtolower( trim( (string) $needle ) );

			if ( '' !== $needle && false !== strpos( $agent, $needle ) ) {
				return array(
					'rule'   => 'scanner',
					'detail' => $needle,
				);
			}
		}

		return null;
	}

	private function request_path(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- jen se porovnává s pravidly, nikam se nevypisuje.
		$path = wp_parse_url( $uri, PHP_URL_PATH );

		return is_string( $path ) ? $path : '';
	}

	/**
	 * Pole parametrů (i vnořená) → plochý seznam „klíč => hodnota“; kontrolují se i názvy klíčů.
	 *
	 * @param mixed               $data
	 * @param array<string,mixed> $values
	 */
	private function flatten( string $prefix, $data, array &$values, int $depth = 0 ): void {
		if ( ! is_array( $data ) || $depth > 5 ) {
			return;
		}

		foreach ( $data as $key => $value ) {
			$key = (string) $key;

			if ( in_array( strtolower( $key ), self::SKIPPED_KEYS, true ) ) {
				continue;
			}

			$name = $prefix . '[' . $key . ']';

			$values[ $name . '#key' ] = $key;

			if ( is_array( $value ) ) {
				$this->flatten( $name, $value, $values, $depth + 1 );
			} elseif ( is_scalar( $value ) ) {
				$values[ $name ] = (string) $value;
			}
		}
	}

	/**
	 * Odstraní nejčastější maskování útoku: dvojité URL kódování, HTML entity, nulové bajty
	 * a SQL komentáře místo mezer.
	 */
	public static function normalize( string $value ): string {
		$value = substr( $value, 0, self::MAX_VALUE_LENGTH );

		if ( preg_match( '/%[0-9a-f]{2}/i', $value ) ) {
			$value = rawurldecode( $value );
		}

		$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$value = str_replace( "\0", '', $value );

		return (string) preg_replace( '~/\*.*?\*/~s', ' ', $value );
	}
}
