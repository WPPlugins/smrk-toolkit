<?php

namespace Smrk\Modules\AdminNotices;

use Smrk\Support\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trvalé potlačení vybraných admin hlášek. WP nemá API pro čisté odstranění
 * konkrétního admin_notices callbacku (často anonymní funkce jiných pluginů),
 * takže output buffering: callbacky hooku spustíme uvnitř vlastního bufferu,
 * výstup rozparsujeme na jednotlivé <div class="notice"> bloky (NoticeBuffer)
 * a potlačené vynecháme.
 *
 * Katalog viděných hlášek (`smrk_admin_notices_seen`) a seznam potlačených
 * (`smrk_admin_notices_suppressed`) jsou samostatné NEautoloadované options —
 * nemá smysl je tahat s hlavním smrk_settings při každém page loadu.
 */
class AdminNoticesModule extends AbstractModule {

	private const SEEN_OPTION       = 'smrk_admin_notices_seen';
	private const SUPPRESSED_OPTION = 'smrk_admin_notices_suppressed';
	private const MAX_CATALOG_SIZE  = 200;

	private const NOTICE_HOOKS      = array( 'admin_notices', 'all_admin_notices' );

	/**
	 * Původní WP_Hook objekty notice hooků (hook => WP_Hook), viz wrap_notice_hooks().
	 *
	 * @var array<string,\WP_Hook>
	 */
	private array $notice_callbacks = array();

	public function slug(): string {
		return 'admin-notices';
	}

	public function label(): string {
		return __( 'Admin notices', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Trvalé potlačení vybraných hlášek v administraci.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Admin notices', 'smrk-toolkit' );
	}

	public function register(): void {
		// Těsně před výpisem hlášek (in_admin_header běží v admin-header.php
		// před admin_notices i all_admin_notices).
		add_action( 'in_admin_header', array( $this, 'wrap_notice_hooks' ), PHP_INT_MAX );

		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );
	}

	/**
	 * Callbacky jiných pluginů z admin_notices/all_admin_notices přesune stranou
	 * a na hook pověsí jen render_notices(), který je spustí uvnitř vlastního
	 * bufferu — ob_start() i ob_get_clean() jsou ve stejné funkci.
	 */
	public function wrap_notice_hooks(): void {
		global $wp_filter;

		foreach ( self::NOTICE_HOOKS as $hook ) {
			if ( empty( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof \WP_Hook ) {
				continue;
			}

			$this->notice_callbacks[ $hook ] = $wp_filter[ $hook ];
			$wp_filter[ $hook ]              = new \WP_Hook(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

			add_action( $hook, array( $this, 'render_notices' ) );
		}
	}

	public function render_notices(): void {
		$hook = current_action();

		if ( ! isset( $this->notice_callbacks[ $hook ] ) ) {
			return;
		}

		$callbacks = $this->notice_callbacks[ $hook ];
		unset( $this->notice_callbacks[ $hook ] );

		ob_start();
		$level = ob_get_level();

		try {
			$callbacks->do_action( array( '' ) );
		} finally {
			// Buffer, který nechal otevřený některý callback, se slije do našeho.
			while ( ob_get_level() > $level ) {
				ob_end_flush();
			}

			$html = ob_get_level() === $level ? (string) ob_get_clean() : '';
		}

		if ( '' === trim( (string) $html ) ) {
			return;
		}

		$blocks     = NoticeBuffer::extract_blocks( $html );
		$suppressed = $this->suppressed_signatures();
		$seen       = get_option( self::SEEN_OPTION, array() );
		$seen_changed = false;
		$output     = $html;

		foreach ( $blocks as $block ) {
			if ( ! isset( $seen[ $block['signature'] ] ) ) {
				$seen[ $block['signature'] ] = array(
					'text'       => mb_substr( $block['text'], 0, 300 ),
					'first_seen' => time(),
				);
				$seen_changed = true;
			}

			if ( in_array( $block['signature'], $suppressed, true ) ) {
				$output = str_replace( $block['html'], '', $output );
			}
		}

		if ( $seen_changed ) {
			if ( count( $seen ) > self::MAX_CATALOG_SIZE ) {
				$seen = array_slice( $seen, -1 * self::MAX_CATALOG_SIZE, null, true );
			}

			update_option( self::SEEN_OPTION, $seen, false );
		}

		// wp_kses() zahodí jen tagy <script>/<style>, jejich obsah by zůstal vidět jako text.
		$output = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $output );

		echo wp_kses( $output, $this->notice_allowed_html() );
	}

	/**
	 * Povolené HTML pro výpis hlášek: obsahové tagy jako v příspěvku a navíc
	 * formulářové prvky, které hlášky pluginů běžně obsahují (tlačítka „Zavřít“,
	 * „Aktualizovat databázi“ apod.). Skripty a styly se nepropouští.
	 *
	 * @return array<string,array<string,bool>>
	 */
	private function notice_allowed_html(): array {
		$global = array(
			'class'  => true,
			'id'     => true,
			'style'  => true,
			'title'  => true,
			'role'   => true,
			'aria-*' => true,
			'data-*' => true,
		);

		return array_merge(
			wp_kses_allowed_html( 'post' ),
			array(
				'form'     => $global + array(
					'action'  => true,
					'method'  => true,
					'enctype' => true,
					'target'  => true,
				),
				'input'    => $global + array(
					'type'        => true,
					'name'        => true,
					'value'       => true,
					'checked'     => true,
					'disabled'    => true,
					'readonly'    => true,
					'placeholder' => true,
					'min'         => true,
					'max'         => true,
					'step'        => true,
				),
				'button'   => $global + array(
					'type'     => true,
					'name'     => true,
					'value'    => true,
					'disabled' => true,
				),
				'select'   => $global + array(
					'name'     => true,
					'multiple' => true,
					'disabled' => true,
				),
				'option'   => $global + array(
					'value'    => true,
					'selected' => true,
					'disabled' => true,
				),
				'textarea' => $global + array(
					'name'     => true,
					'rows'     => true,
					'cols'     => true,
					'disabled' => true,
					'readonly' => true,
				),
			)
		);
	}

	public function maybe_handle_save(): void {
		if ( ! $this->current_user_can_manage() ) {
			return;
		}

		if ( isset( $_POST['smrk_admin_notices_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_admin_notices_nonce'] ) ), 'smrk_admin_notices_save' )
		) {
			$submitted = array();
			if ( isset( $_POST['smrk_admin_notices_suppress'] ) && is_array( $_POST['smrk_admin_notices_suppress'] ) ) {
				$submitted = array_map( 'sanitize_text_field', wp_unslash( $_POST['smrk_admin_notices_suppress'] ) );
			}

			update_option( self::SUPPRESSED_OPTION, array_values( $submitted ), false );

			wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-admin-notices' ) ) );
			exit;
		}

		if ( isset( $_POST['smrk_admin_notices_clear_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_admin_notices_clear_nonce'] ) ), 'smrk_admin_notices_clear' )
		) {
			delete_option( self::SEEN_OPTION );
			delete_option( self::SUPPRESSED_OPTION );

			wp_safe_redirect( add_query_arg( 'smrk_cleared', '1', admin_url( 'admin.php?page=smrk-admin-notices' ) ) );
			exit;
		}
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module     = $this;
		$saved      = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cleared    = isset( $_GET['smrk_cleared'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$catalog    = get_option( self::SEEN_OPTION, array() );
		$suppressed = $this->suppressed_signatures();

		// Nejnovější nahoře.
		$catalog = array_reverse( $catalog, true );

		include SMRK_PLUGIN_DIR . 'includes/Modules/AdminNotices/views/submenu.php';
	}

	public function is_suppressed( string $signature ): bool {
		return in_array( $signature, $this->suppressed_signatures(), true );
	}

	/**
	 * @return array<int,string>
	 */
	private function suppressed_signatures(): array {
		return (array) get_option( self::SUPPRESSED_OPTION, array() );
	}
}
