<?php

namespace Smrk\Modules\MediaFolders;

use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;
use Smrk\Support\Vite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Vlastní (ploché, bez zanoření) složky pro Media Library — vlastní DB tabulky
 * (viz FolderRepository), žádná duplikace/přesun souborů na disku, jen
 * příslušnost existující přílohy ke složce. Filtrování gridu jede přes
 * `post__in` (wp.media prop `include`) nastavené na Backbone kolekci (viz
 * wp-admin/js/media.js 'wp-media-grid-ready' event) — ne přes vlastní prop,
 * protože wp_ajax_query_attachments() v jádru pošle $_REQUEST['query'] přes
 * pevný whitelist klíčů ještě PŘED tím, než se zavolá filtr
 * ajax_query_attachments_args, takže cizí klíč jako smrk_folder by se do
 * PHP nikdy nedostal — 'post__in' na tom whitelistu naopak je.
 *
 * Pokrývá hlavní obrazovku Médií (mřížka i seznam) a select složky přímo
 * na stránce úpravy přílohy.
 */
class MediaFoldersModule extends AbstractModule {

	private FolderRepository $repo;

	public function __construct() {
		$this->repo = new FolderRepository();
	}

	public function slug(): string {
		return 'media-folders';
	}

	public function label(): string {
		return __( 'Média adresáře', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Organizace Media Library do složek s drag & drop.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Média adresáře', 'smrk-toolkit' );
	}

	public function activate(): void {
		$this->repo->create_tables();
	}

	public function register(): void {
		add_action( 'wp_enqueue_media', array( $this, 'enqueue_folder_tree' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_enqueue_for_list_mode' ) );

		add_action( 'pre_get_posts', array( $this, 'filter_list_table_query' ) );
		add_filter( 'media_meta', array( $this, 'render_media_meta_folder_field' ), 10, 2 );

		add_action( 'wp_ajax_smrk_mf_get_tree', array( $this, 'ajax_get_tree' ) );
		add_action( 'wp_ajax_smrk_mf_get_ids', array( $this, 'ajax_get_ids' ) );
		add_action( 'wp_ajax_smrk_mf_create_folder', array( $this, 'ajax_create_folder' ) );
		add_action( 'wp_ajax_smrk_mf_rename_folder', array( $this, 'ajax_rename_folder' ) );
		add_action( 'wp_ajax_smrk_mf_delete_folder', array( $this, 'ajax_delete_folder' ) );
		add_action( 'wp_ajax_smrk_mf_assign', array( $this, 'ajax_assign' ) );
		add_action( 'wp_ajax_smrk_mf_unassign', array( $this, 'ajax_unassign' ) );

		add_action( 'add_meta_boxes_attachment', array( $this, 'register_attachment_meta_box' ) );
		add_action( 'edit_attachment', array( $this, 'save_attachment_folder' ) );

		add_action( 'delete_attachment', array( $this, 'forget_deleted_attachment' ) );
	}

	/**
	 * Smazaná příloha nesmí zůstat přiřazená ve složce — jinak by ji složka
	 * dál počítala, i když už v Médiích neexistuje.
	 */
	public function forget_deleted_attachment( int $attachment_id ): void {
		$this->repo->unassign( array( $attachment_id ) );
	}

	public function conflicts(): array {
		return array(
			array( 'label' => 'FileBird', 'active' => Conflicts::plugin_active( 'filebird/filebird.php' ) ),
			array( 'label' => 'Enhanced Media Library', 'active' => Conflicts::plugin_active( 'enhanced-media-library/enhanced-media-library.php' ) ),
			array( 'label' => 'Real Media Library', 'active' => Conflicts::plugin_active( 'real-media-library-lite/index.php' ) ),
			array( 'label' => 'WP Media Folder', 'active' => Conflicts::plugin_active( 'wp-media-folder/wp-media-folder.php' ) ),
		);
	}

	/**
	 * Hlavní cesta — reaguje přímo na wp_enqueue_media() (jádro ho volá uvnitř
	 * sebe sama přes do_action('wp_enqueue_media') na konci funkce, viz
	 * wp-includes/media.php), takže pokrývá VŠECHNA místa, kde se médiový
	 * modal inicializuje — editaci příspěvků vč. ACF image/gallery polí,
	 * Média v grid módu, widgety, customizer... Nezávisí na pořadí
	 * admin_enqueue_scripts callbacků mezi pluginy — dřívější implementace
	 * na tohle narážela: pokud ACF zavolalo wp_enqueue_media() až PO našem
	 * admin_enqueue_scripts callbacku (běžné, ACF ho volá jen když má
	 * obrazovka image/gallery pole), strom složek se v modalu vůbec
	 * neobjevil, protože did_action('wp_enqueue_media') byl v tu chvíli
	 * ještě false.
	 */
	public function enqueue_folder_tree(): void {
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_upload = $screen && 'upload' === $screen->id;

		$this->enqueue_assets( $is_upload );
	}

	/**
	 * Fallback jen pro klasický "seznam" (List Table) režim Médií — tam WP
	 * wp_enqueue_media() vůbec nevolá (viz wp-admin/upload.php, volá se jen
	 * pro mode=grid), takže by strom bez tohohle v tomhle jednom konkrétním
	 * módu zůstal skrytý. Guard přes wp_script_is() brání dvojímu enqueue,
	 * když na stejném requestu proběhnou oba hooky (grid mode).
	 */
	public function maybe_enqueue_for_list_mode( string $hook ): void {
		if ( 'upload.php' !== $hook || wp_script_is( 'smrk-media-folders', 'enqueued' ) ) {
			return;
		}

		$this->enqueue_assets( true );
	}

	private function enqueue_assets( bool $is_upload ): void {
		Vite::enqueue( 'resources/js/media-folders.js', 'smrk-media-folders', array( 'jquery', 'media-views' ) );

		wp_localize_script(
			'smrk-media-folders',
			'smrkMediaFolders',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'smrk_media_folders' ),
				'folders'       => $this->repo->all(),
				'counts'        => $this->repo->counts(),
				'uncategorized' => $this->repo->uncategorized_count(),
				'allCount'      => $this->repo->total_attachment_count(),
				'isUploadScreen' => $is_upload,
				'i18n'          => array(
					'title'           => __( 'Složky', 'smrk-toolkit' ),
					'all'             => __( 'Vše', 'smrk-toolkit' ),
					'uncategorized'   => __( 'Nezařazené', 'smrk-toolkit' ),
					'newFolder'       => __( '+ Nová složka', 'smrk-toolkit' ),
					'newFolderPrompt' => __( 'Název nové složky:', 'smrk-toolkit' ),
					'renamePrompt'    => __( 'Nový název složky:', 'smrk-toolkit' ),
					'deleteConfirm'   => __( 'Smazat tuhle složku? Přílohy uvnitř zůstanou zachované, jen se přesunou mezi Nezařazené.', 'smrk-toolkit' ),
					'rename'          => __( 'Přejmenovat', 'smrk-toolkit' ),
					'delete'          => __( 'Smazat', 'smrk-toolkit' ),
				),
			)
		);
	}

	public function filter_list_table_query( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || 'attachment' !== $query->get( 'post_type' ) ) {
			return;
		}

		// Jen filtr výpisu médií (čtení), nic nezapisuje — nonce není potřeba.
		$folder = isset( $_GET['smrk_folder'] ) ? sanitize_text_field( wp_unslash( $_GET['smrk_folder'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' === $folder ) {
			return;
		}

		$ids = $this->resolve_folder_attachment_ids( $folder );

		$query->set( 'post__in', ! empty( $ids ) ? $ids : array( 0 ) );
	}

	/**
	 * @return array<int,int>
	 */
	private function resolve_folder_attachment_ids( string $folder ): array {
		if ( 'uncategorized' === $folder ) {
			return $this->repo->uncategorized_attachment_ids();
		}

		return $this->repo->attachment_ids_in_folder( absint( $folder ) );
	}

	// ------------------------------------------------------------------
	// AJAX
	// ------------------------------------------------------------------

	/**
	 * Oprávnění pro všechny AJAX akce složek; nonce ověřuje každý handler sám.
	 */
	private function verify_ajax(): void {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'Nemáte oprávnění.', 'smrk-toolkit' ) ), 403 );
		}
	}

	public function ajax_get_tree(): void {
		$this->verify_ajax();
		check_ajax_referer( 'smrk_media_folders', 'nonce' );

		wp_send_json_success(
			array(
				'folders'       => $this->repo->all(),
				'counts'        => $this->repo->counts(),
				'uncategorized' => $this->repo->uncategorized_count(),
				'allCount'      => $this->repo->total_attachment_count(),
			)
		);
	}

	/**
	 * ID příloh pro danou složku ('' = ignorováno klientem, 'uncategorized',
	 * nebo číselné ID) — klient si tenhle seznam pošle jako `include`
	 * (mapuje se na `post__in`, viz register() docblock proč to jinak nejde).
	 */
	public function ajax_get_ids(): void {
		$this->verify_ajax();
		check_ajax_referer( 'smrk_media_folders', 'nonce' );

		$folder = isset( $_POST['folder'] ) ? sanitize_text_field( wp_unslash( $_POST['folder'] ) ) : '';

		wp_send_json_success( array( 'ids' => $this->resolve_folder_attachment_ids( $folder ) ) );
	}

	public function ajax_create_folder(): void {
		$this->verify_ajax();
		check_ajax_referer( 'smrk_media_folders', 'nonce' );

		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';

		if ( '' === $name ) {
			wp_send_json_error( array( 'message' => __( 'Vyplň název složky.', 'smrk-toolkit' ) ) );
		}

		$id = $this->repo->create( $name );

		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Složku se nepodařilo vytvořit.', 'smrk-toolkit' ) ) );
		}

		wp_send_json_success( array( 'id' => $id ) );
	}

	public function ajax_rename_folder(): void {
		$this->verify_ajax();
		check_ajax_referer( 'smrk_media_folders', 'nonce' );

		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';

		if ( ! $id || '' === $name || ! $this->repo->rename( $id, $name ) ) {
			wp_send_json_error( array( 'message' => __( 'Přejmenování se nepodařilo.', 'smrk-toolkit' ) ) );
		}

		wp_send_json_success();
	}

	public function ajax_delete_folder(): void {
		$this->verify_ajax();
		check_ajax_referer( 'smrk_media_folders', 'nonce' );

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		if ( ! $id || ! $this->repo->delete( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Smazání se nepodařilo.', 'smrk-toolkit' ) ) );
		}

		wp_send_json_success();
	}

	public function ajax_assign(): void {
		$this->verify_ajax();
		check_ajax_referer( 'smrk_media_folders', 'nonce' );

		$folder_id      = isset( $_POST['folder_id'] ) ? absint( $_POST['folder_id'] ) : 0;
		$attachment_ids = isset( $_POST['attachment_ids'] ) && is_array( $_POST['attachment_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['attachment_ids'] ) ) : array();

		if ( ! $folder_id || empty( $attachment_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'Chybí složka nebo soubory.', 'smrk-toolkit' ) ) );
		}

		foreach ( $attachment_ids as $attachment_id ) {
			if ( ! current_user_can( 'edit_post', $attachment_id ) ) {
				wp_send_json_error( array( 'message' => __( 'Nemáte oprávnění upravit jeden z vybraných souborů.', 'smrk-toolkit' ) ), 403 );
			}
		}

		$this->repo->assign( $attachment_ids, $folder_id );

		wp_send_json_success( array( 'counts' => $this->repo->counts() ) );
	}

	public function ajax_unassign(): void {
		$this->verify_ajax();
		check_ajax_referer( 'smrk_media_folders', 'nonce' );

		$attachment_ids = isset( $_POST['attachment_ids'] ) && is_array( $_POST['attachment_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['attachment_ids'] ) ) : array();

		if ( empty( $attachment_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'Chybí soubory.', 'smrk-toolkit' ) ) );
		}

		foreach ( $attachment_ids as $attachment_id ) {
			if ( ! current_user_can( 'edit_post', $attachment_id ) ) {
				wp_send_json_error( array( 'message' => __( 'Nemáte oprávnění upravit jeden z vybraných souborů.', 'smrk-toolkit' ) ), 403 );
			}
		}

		$this->repo->unassign( $attachment_ids );

		wp_send_json_success( array( 'counts' => $this->repo->counts() ) );
	}

	// ------------------------------------------------------------------
	// Výběr složky v "Detailu souboru" — postranní panel v Médiích i modal
	// "Upravit více podrobností" sdílí stejnou šablonu (data.compat.meta),
	// naplněnou přes filtr media_meta. Změna se ukládá přes stejné AJAX
	// akce jako drag & drop (smrk_mf_assign/smrk_mf_unassign), viz JS.
	// ------------------------------------------------------------------

	public function render_media_meta_folder_field( string $html, \WP_Post $post ): string {
		if ( 'attachment' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $html;
		}

		$current = $this->repo->folder_id_for_attachment( $post->ID );
		$folders = $this->repo->all();

		ob_start();
		?>
		<p class="smrk-mf-detail-field">
			<label for="smrk-mf-detail-<?php echo esc_attr( $post->ID ); ?>"><?php esc_html_e( 'Složka', 'smrk-toolkit' ); ?></label>
			<select class="smrk-mf-detail-select" id="smrk-mf-detail-<?php echo esc_attr( $post->ID ); ?>" data-attachment-id="<?php echo esc_attr( $post->ID ); ?>">
				<option value="0" <?php selected( 0, $current ); ?>><?php esc_html_e( '— Nezařazené —', 'smrk-toolkit' ); ?></option>
				<?php foreach ( $folders as $folder ) : ?>
					<option value="<?php echo esc_attr( $folder['id'] ); ?>" <?php selected( $folder['id'], $current ); ?>>
						<?php echo esc_html( $folder['name'] ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
		return $html . ob_get_clean();
	}

	// ------------------------------------------------------------------
	// Výběr složky přímo na stránce úpravy přílohy (post.php?action=edit)
	// ------------------------------------------------------------------

	public function register_attachment_meta_box(): void {
		add_meta_box(
			'smrk-media-folder',
			__( 'Složka', 'smrk-toolkit' ),
			array( $this, 'render_attachment_meta_box' ),
			'attachment',
			'side',
			'default'
		);
	}

	public function render_attachment_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'smrk_mf_save_attachment', 'smrk_mf_attachment_nonce' );

		$current = $this->repo->folder_id_for_attachment( $post->ID );
		$folders = $this->repo->all();
		?>
		<select name="smrk_mf_folder" style="width:100%;">
			<option value="0" <?php selected( 0, $current ); ?>><?php esc_html_e( '— Nezařazené —', 'smrk-toolkit' ); ?></option>
			<?php foreach ( $folders as $folder ) : ?>
				<option value="<?php echo esc_attr( $folder['id'] ); ?>" <?php selected( $folder['id'], $current ); ?>>
					<?php echo esc_html( $folder['name'] ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	public function save_attachment_folder( int $post_id ): void {
		if ( ! isset( $_POST['smrk_mf_attachment_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_mf_attachment_nonce'] ) ), 'smrk_mf_save_attachment' )
		) {
			return;
		}

		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST['smrk_mf_folder'] ) ) {
			return;
		}

		$folder_id = absint( $_POST['smrk_mf_folder'] );

		if ( $folder_id ) {
			$this->repo->assign( array( $post_id ), $folder_id );
		} else {
			$this->repo->unassign( array( $post_id ) );
		}
	}

	// ------------------------------------------------------------------
	// Admin — informační stránka (hlavní UI žije přímo v Médiích)
	// ------------------------------------------------------------------

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module         = $this;
		$folder_count   = count( $this->repo->all() );
		$organized      = array_sum( $this->repo->counts() );
		$uncategorized  = $this->repo->uncategorized_count();
		$total          = $this->repo->total_attachment_count();

		include SMRK_PLUGIN_DIR . 'includes/Modules/MediaFolders/views/submenu.php';
	}
}
