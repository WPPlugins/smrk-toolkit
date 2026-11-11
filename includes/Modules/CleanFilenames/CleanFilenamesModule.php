<?php

namespace Smrk\Modules\CleanFilenames;

use Smrk\Support\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Automatický převod diakritiky/mezer v názvech nahrávaných souborů — náhrada
 * mu-pluginu "Clean Image Filenames" (Upperdog). Vlastní implementace na
 * WP core remove_accents() místo přebírání cizí velké znakové mapy.
 */
class CleanFilenamesModule extends AbstractModule {

	private const IMAGE_MIME_TYPES = array(
		'image/gif',
		'image/jpeg',
		'image/pjpeg',
		'image/png',
		'image/tiff',
		'image/webp',
		'image/avif',
	);

	public function slug(): string {
		return 'clean-filenames';
	}

	public function label(): string {
		return __( 'Bezpečné názvy souborů', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Automatický převod diakritiky a mezer v názvech nahrávaných souborů.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Bezpečné názvy souborů', 'smrk-toolkit' );
	}

	public function register(): void {
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'clean_upload_filename' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'clean_upload_filename' ) );
		add_action( 'add_attachment', array( $this, 'restore_original_filename_as_title' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );
	}

	/**
	 * @param array<string,string> $file
	 * @return array<string,string>
	 */
	public function clean_upload_filename( array $file ): array {
		if ( empty( $file['name'] ) || ! $this->should_clean( $file ) ) {
			return $file;
		}

		$path_info = pathinfo( $file['name'] );
		$extension = isset( $path_info['extension'] ) ? strtolower( $path_info['extension'] ) : '';

		set_transient( $this->transient_key(), $path_info['filename'], MINUTE_IN_SECONDS );

		$name = str_replace( array( ' ', '_' ), '-', $path_info['filename'] );
		$name = remove_accents( $name );
		$name = strtolower( $name );
		$name = preg_replace( '/[^a-z0-9-]/', '', $name );
		$name = preg_replace( '/-+/', '-', $name );
		$name = trim( $name, '-' );

		if ( '' === $name ) {
			$name = 'soubor';
		}

		$file['name'] = $extension ? $name . '.' . $extension : $name;

		return $file;
	}

	/**
	 * Původní (nevyčištěný) název souboru zachováme jako titulek přílohy,
	 * ať zůstane čitelný i po přejmenování samotného souboru.
	 */
	public function restore_original_filename_as_title( int $attachment_id ): void {
		$original_filename = get_transient( $this->transient_key() );

		if ( ! $original_filename ) {
			return;
		}

		delete_transient( $this->transient_key() );

		wp_update_post(
			array(
				'ID'         => $attachment_id,
				'post_title' => $original_filename,
			)
		);
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module = $this;
		$saved  = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		include SMRK_PLUGIN_DIR . 'includes/Modules/CleanFilenames/views/submenu.php';
	}

	/**
	 * Jiné pluginy řešící totéž (čištění názvů nahrávaných souborů) — pokud by běžely
	 * spolu s tímhle modulem, přejmenovávaly by soubor dvakrát po sobě.
	 */
	public function conflicts(): array {
		return array(
			array(
				'label'  => 'Clean Image Filenames',
				'active' => class_exists( 'CleanImageFilenames' ),
			),
		);
	}

	/**
	 * Hooknuto na admin_init (viz register()) — musí proběhnout před jakýmkoliv
	 * HTML výstupem, jinak redirect po uložení přijde pozdě.
	 */
	public function maybe_handle_save(): void {
		if ( ! isset( $_POST['smrk_clean_filenames_nonce'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_clean_filenames_save', 'smrk_clean_filenames_nonce' );

		$scope = isset( $_POST['smrk_clean_filenames_scope'] ) ? sanitize_key( wp_unslash( $_POST['smrk_clean_filenames_scope'] ) ) : 'all';
		$scope = in_array( $scope, array( 'images', 'all' ), true ) ? $scope : 'all';

		$this->settings()->set_module_config( $this->slug(), array( 'mime_scope' => $scope ) );

		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-clean-filenames' ) ) );
		exit;
	}

	public function mime_scope(): string {
		$config = $this->settings()->module_config( $this->slug(), array( 'mime_scope' => 'all' ) );

		return in_array( $config['mime_scope'], array( 'images', 'all' ), true ) ? $config['mime_scope'] : 'all';
	}

	/**
	 * @param array<string,string> $file
	 */
	private function should_clean( array $file ): bool {
		if ( 'all' === $this->mime_scope() ) {
			return true;
		}

		return in_array( $file['type'] ?? '', self::IMAGE_MIME_TYPES, true );
	}

	private function transient_key(): string {
		return '_smrk_clean_filenames_original_' . get_current_user_id();
	}
}
