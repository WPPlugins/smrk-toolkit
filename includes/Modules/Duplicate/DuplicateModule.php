<?php

namespace Smrk\Modules\Duplicate;

use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;
use Smrk\Support\Vite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Duplikace příspěvků/CPT — row action, sidebar tlačítko na detailu a per-CPT nastavení.
 */
class DuplicateModule extends AbstractModule {

	/**
	 * Prefixy slugů CPT, které jsou defaultně VYPNUTÉ (dokud si je uživatel sám nezapne).
	 * Typicky interní úložiště formulářových odeslání apod. — duplikace tam nedává smysl.
	 */
	private const DEFAULT_DISABLED_PREFIXES = array( 'forms_' );

	/**
	 * CPT, které jsou zablokované NAPEVNO (nejde je zapnout ani v nastavení), pokud je
	 * aktivní WooCommerce — ten už má vlastní duplikaci produktů a objednávky duplikovat
	 * nedává smysl vůbec.
	 */
	private const WOOCOMMERCE_BLOCKED_POST_TYPES = array( 'product', 'shop_order', 'shop_order_refund' );

	public function slug(): string {
		return 'duplicate';
	}

	public function label(): string {
		return __( 'Duplikace', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Rychlé duplikování příspěvků a vlastních CPT vč. taxonomií a meta polí.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Duplikace', 'smrk-toolkit' );
	}

	public function register(): void {
		add_filter( 'post_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		add_action( 'admin_action_smrk_duplicate_post', array( $this, 'handle_duplicate' ) );
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
		add_action( 'post_submitbox_misc_actions', array( $this, 'render_publish_box_button' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		// admin_init — musí proběhnout před jakýmkoliv HTML výstupem, viz maybe_handle_save().
		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );
	}

	/**
	 * @param array<string,string> $actions
	 */
	public function add_row_action( array $actions, \WP_Post $post ): array {
		if ( ! $this->can_duplicate( $post->post_type ) ) {
			return $actions;
		}

		$actions['smrk_duplicate'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $this->duplicate_url( $post->ID ) ),
			esc_html__( 'Duplikovat', 'smrk-toolkit' )
		);

		return $actions;
	}

	/**
	 * Fallback pro Classic Editor — tlačítko přímo v boxu Publikovat (mezi Stav/Viditelnost
	 * a Aktualizovat/Odstranit), ne ve vlastním odděleném boxu. V blokovém editoru se
	 * tlačítko renderuje nativně přes enqueue_editor_assets() (viz níže).
	 */
	public function render_publish_box_button( \WP_Post $post ): void {
		if ( ! $this->is_detail_button_enabled() || use_block_editor_for_post_type( $post->post_type ) || ! $this->can_duplicate( $post->post_type ) ) {
			return;
		}

		if ( 'auto-draft' === $post->post_status ) {
			return;
		}

		printf(
			'<div class="misc-pub-section smrk-duplicate-pub-section"><a href="%s">%s</a></div>',
			esc_url( $this->duplicate_url( $post->ID ) ),
			esc_html__( 'Duplikovat', 'smrk-toolkit' )
		);
	}

	/**
	 * Nativní tlačítko v panelu "Souhrn" blokového editoru (vedle Stav/Autor/Odstranit).
	 */
	public function enqueue_editor_assets(): void {
		if ( ! $this->is_detail_button_enabled() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || 'post' !== $screen->base || ! $this->can_duplicate( $screen->post_type ) ) {
			return;
		}

		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $post_id ) {
			return; // "Přidat nový" — ještě není co duplikovat.
		}

		Vite::enqueue(
			'resources/js/duplicate-editor.js',
			'smrk-duplicate-editor',
			array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-i18n' )
		);

		wp_add_inline_script(
			'smrk-duplicate-editor',
			'window.smrkDuplicate = ' . wp_json_encode(
				array(
					'url'   => $this->duplicate_url( $post_id ),
					'label' => __( 'Duplikovat', 'smrk-toolkit' ),
				)
			) . ';',
			'before'
		);
	}

	public function handle_duplicate(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $post_id ) {
			wp_die( esc_html__( 'Chybí ID obsahu k duplikaci.', 'smrk-toolkit' ) );
		}

		check_admin_referer( 'smrk_duplicate_post_' . $post_id );

		$post = get_post( $post_id );

		if ( ! $post ) {
			wp_die( esc_html__( 'Obsah nebyl nalezen.', 'smrk-toolkit' ) );
		}

		if ( ! $this->can_duplicate( $post->post_type ) ) {
			wp_die( esc_html__( 'Duplikace pro tenhle CPT není povolená nebo na ni nemáte oprávnění.', 'smrk-toolkit' ) );
		}

		$new_id = PostDuplicator::duplicate( $post );

		if ( ! $new_id ) {
			wp_die( esc_html__( 'Duplikace se nezdařila.', 'smrk-toolkit' ) );
		}

		$redirect = add_query_arg(
			'smrk_duplicated',
			$new_id,
			admin_url( 'edit.php?post_type=' . $post->post_type )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	public function render_notice(): void {
		if ( ! isset( $_GET['smrk_duplicated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$new_id = absint( $_GET['smrk_duplicated'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $new_id ) {
			return;
		}

		$edit_link = get_edit_post_link( $new_id, '' );

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			wp_kses(
				sprintf(
					/* translators: %s: odkaz na úpravu nové kopie */
					__( 'Obsah byl zduplikován. %s', 'smrk-toolkit' ),
					$edit_link ? '<a href="' . esc_url( $edit_link ) . '">' . esc_html__( 'Upravit kopii', 'smrk-toolkit' ) . '</a>' : ''
				),
				array( 'a' => array( 'href' => array() ) )
			)
		);
	}

	/**
	 * Hooknuto na admin_init (viz register() výše) — musí proběhnout PŘED jakýmkoliv
	 * HTML výstupem, jinak by redirect po uložení přišel pozdě (hlavičky už odeslané).
	 */
	public function maybe_handle_save(): void {
		if ( ! isset( $_POST['smrk_duplicate_nonce'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_duplicate_save', 'smrk_duplicate_nonce' );

		$this->handle_save();
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$post_types = $this->eligible_post_types();
		$module     = $this;
		$saved      = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		include SMRK_PLUGIN_DIR . 'includes/Modules/Duplicate/views/submenu.php';
	}

	private function handle_save(): void {
		check_admin_referer( 'smrk_duplicate_save', 'smrk_duplicate_nonce' );

		$submitted = array();
		if ( isset( $_POST['smrk_duplicate_post_types'] ) && is_array( $_POST['smrk_duplicate_post_types'] ) ) {
			$submitted = array_map( 'sanitize_key', wp_unslash( $_POST['smrk_duplicate_post_types'] ) );
		}

		$map = array();
		foreach ( $this->eligible_post_types() as $post_type => $post_type_object ) {
			$map[ $post_type ] = in_array( $post_type, $submitted, true );
		}

		$this->settings()->set_module_config(
			$this->slug(),
			array(
				'post_types'         => $map,
				'show_detail_button' => isset( $_POST['smrk_duplicate_show_detail_button'] ),
			)
		);

		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-duplicate' ) ) );
		exit;
	}

	/**
	 * Public post typy, u kterých vůbec dává smysl duplikaci nabízet
	 * (musí být veřejné a aktuální uživatel v nich smí vytvářet obsah).
	 *
	 * @return array<string,\WP_Post_Type>
	 */
	private function eligible_post_types(): array {
		$post_types = array();

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $post_type => $post_type_object ) {
			// Média mají vlastní admin UI (media_row_actions, ne post/page_row_actions)
			// a duplikace by kopírovala jen post řádek, ne soubor — mimo scope tohoto modulu.
			if ( 'attachment' === $post_type || $this->is_blocked_by_woocommerce( $post_type ) ) {
				continue;
			}

			if ( current_user_can( $post_type_object->cap->create_posts ) ) {
				$post_types[ $post_type ] = $post_type_object;
			}
		}

		return $post_types;
	}

	private function can_duplicate( string $post_type ): bool {
		if ( 'attachment' === $post_type || $this->is_blocked_by_woocommerce( $post_type ) ) {
			return false;
		}

		$post_type_object = get_post_type_object( $post_type );

		if ( ! $post_type_object || ! $post_type_object->public || ! current_user_can( $post_type_object->cap->create_posts ) ) {
			return false;
		}

		return $this->is_post_type_enabled( $post_type );
	}

	public function is_post_type_enabled( string $post_type ): bool {
		if ( $this->is_blocked_by_woocommerce( $post_type ) ) {
			return false;
		}

		$map = $this->settings()->module_config( $this->slug(), array( 'post_types' => array() ) )['post_types'];

		if ( array_key_exists( $post_type, $map ) ) {
			return (bool) $map[ $post_type ];
		}

		return self::default_enabled_for_post_type( $post_type );
	}

	/**
	 * WooCommerce má vlastní duplikaci produktů a objednávky duplikovat nemá smysl —
	 * pokud je WooCommerce aktivní, tyhle CPT jde natvrdo zablokovat (nejde je zapnout).
	 */
	private function is_blocked_by_woocommerce( string $post_type ): bool {
		if ( ! in_array( $post_type, self::WOOCOMMERCE_BLOCKED_POST_TYPES, true ) ) {
			return false;
		}

		return class_exists( 'WooCommerce' );
	}

	public function is_detail_button_enabled(): bool {
		$config = $this->settings()->module_config( $this->slug(), array( 'show_detail_button' => true ) );

		return (bool) $config['show_detail_button'];
	}

	/**
	 * Jiné pluginy řešící totéž (duplikace příspěvků/stránek) — pokud by běžely
	 * spolu s tímhle modulem, u stejného obsahu by se zobrazovaly dvě "Duplikovat" akce.
	 */
	public function conflicts(): array {
		return array(
			array(
				'label'  => 'Duplicate Page',
				'active' => Conflicts::plugin_active( 'duplicate-page/duplicatepage.php' ),
			),
			array(
				'label'  => 'Yoast Duplicate Post',
				'active' => Conflicts::plugin_active( 'duplicate-post/duplicate-post.php' ),
			),
			array(
				'label'  => 'Duplicate Post (copy-delete-posts)',
				'active' => Conflicts::plugin_active( 'copy-delete-posts/copy-delete-posts.php' ),
			),
		);
	}

	private static function default_enabled_for_post_type( string $post_type ): bool {
		foreach ( self::DEFAULT_DISABLED_PREFIXES as $prefix ) {
			if ( 0 === strpos( $post_type, $prefix ) ) {
				return false;
			}
		}

		return true;
	}

	private function duplicate_url( int $post_id ): string {
		return wp_nonce_url(
			admin_url( 'admin.php?action=smrk_duplicate_post&post=' . $post_id ),
			'smrk_duplicate_post_' . $post_id
		);
	}
}
