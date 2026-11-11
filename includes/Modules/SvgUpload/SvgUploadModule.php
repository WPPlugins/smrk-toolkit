<?php

namespace Smrk\Modules\SvgUpload;

use enshrined\svgSanitize\Sanitizer;
use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Povolí nahrávání SVG do médiatéky a každý soubor projde sanitizací přes
 * enshrined/svg-sanitize (stejná knihovna jako plugin Safe SVG) — bez toho by
 * SVG byl reálný XSS vektor (prvky script, on* handlery, vzdálené reference...).
 *
 * Vlastní whitelist tagů/atributů nepíšeme, knihovna má rozumné bezpečné
 * výchozí hodnoty (AllowedTags/AllowedAttributes) používané širokou řadou
 * WP pluginů beze změny.
 */
class SvgUploadModule extends AbstractModule {

	private const ALLOWED_EXTENSIONS = array( 'svg', 'svgz' );

	private ?Sanitizer $sanitizer = null;

	public function slug(): string {
		return 'svg-upload';
	}

	public function label(): string {
		return __( 'SVG upload', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Bezpečné nahrávání SVG souborů do médiatéky se sanitizací proti XSS.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'SVG upload', 'smrk-toolkit' );
	}

	public function register(): void {
		if ( ! class_exists( Sanitizer::class ) ) {
			require_once SMRK_PLUGIN_DIR . 'vendor/autoload.php';
		}

		add_filter( 'upload_mimes', array( $this, 'allow_svg_mime' ) );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'fix_mime_type' ), 75, 4 );
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'sanitize_on_upload' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'sanitize_on_upload' ) );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'generate_svg_metadata' ), 10, 2 );
		add_filter( 'wp_get_attachment_metadata', array( $this, 'fix_missing_metadata' ), 10, 2 );
		add_filter( 'wp_calculate_image_srcset_meta', array( $this, 'disable_srcset' ), 10, 4 );
		add_filter( 'wp_prepare_attachment_for_js', array( $this, 'fix_admin_preview' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_preview_css' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );
	}

	/**
	 * Jiné pluginy se stejným cílem — souběh by mohl vést k dvojité sanitizaci
	 * nebo ke konfliktu v tom, kdo přesně SVG upload povoluje.
	 */
	public function conflicts(): array {
		return array(
			array(
				'label'  => 'Safe SVG',
				'active' => Conflicts::plugin_active( 'safe-svg/safe-svg.php' ),
			),
			array(
				'label'  => 'SVG Support',
				'active' => Conflicts::plugin_active( 'svg-support/svg-support.php' ),
			),
		);
	}

	// ------------------------------------------------------------------
	// Povolení uploadu
	// ------------------------------------------------------------------

	/**
	 * @param array<string,string> $mimes
	 * @return array<string,string>
	 */
	public function allow_svg_mime( array $mimes ): array {
		if ( $this->current_user_can_upload_svg() ) {
			$mimes['svg']  = 'image/svg+xml';
			$mimes['svgz'] = 'image/svg+xml';
		}

		return $mimes;
	}

	/**
	 * WP core si u .svg/.svgz historicky neporadí se správnou detekcí typu —
	 * stejná oprava jako v Safe SVG.
	 *
	 * @param array<string,mixed> $data
	 * @param string              $file
	 * @param string              $filename
	 * @param array<int,string>   $mimes
	 * @return array<string,mixed>
	 */
	public function fix_mime_type( $data, $file, $filename, $mimes ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		$ext = ! empty( $data['ext'] ) ? $data['ext'] : strtolower( (string) pathinfo( (string) $filename, PATHINFO_EXTENSION ) );

		if ( 'svg' === $ext || 'svgz' === $ext ) {
			$data['ext']  = $ext;
			$data['type'] = 'image/svg+xml';
		}

		return $data;
	}

	/**
	 * @param array<string,mixed> $file
	 * @return array<string,mixed>
	 */
	public function sanitize_on_upload( array $file ): array {
		if ( empty( $file['tmp_name'] ) || empty( $file['name'] ) ) {
			return $file;
		}

		$ext = strtolower( (string) pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );

		if ( ! in_array( $ext, self::ALLOWED_EXTENSIONS, true ) ) {
			return $file;
		}

		if ( ! $this->current_user_can_upload_svg() ) {
			$file['error'] = __( 'Nemáš oprávnění nahrávat SVG soubory.', 'smrk-toolkit' );
			return $file;
		}

		if ( ! $this->sanitize_file( $file['tmp_name'] ) ) {
			$file['error'] = __( 'SVG se nepodařilo bezpečně vyčistit, nahrání bylo zamítnuto.', 'smrk-toolkit' );
		}

		return $file;
	}

	private function sanitize_file( string $path ): bool {
		$dirty = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( false === $dirty ) {
			return false;
		}

		$is_gzipped = 0 === strpos( $dirty, "\x1f\x8b\x08" );

		if ( $is_gzipped ) {
			$dirty = gzdecode( $dirty );

			if ( false === $dirty ) {
				return false;
			}
		}

		$sanitizer = $this->sanitizer();
		$sanitizer->setAllowHugeFiles( $this->allow_large_files() );

		$clean = $sanitizer->sanitize( $dirty );

		if ( false === $clean || '' === trim( $clean ) ) {
			return false;
		}

		if ( $is_gzipped ) {
			$clean = gzencode( $clean );
		}

		return false !== file_put_contents( $path, $clean ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	private function sanitizer(): Sanitizer {
		if ( null === $this->sanitizer ) {
			$this->sanitizer = new Sanitizer();
			$this->sanitizer->minify( true );
		}

		return $this->sanitizer;
	}

	// ------------------------------------------------------------------
	// Zobrazení v médiatéce (SVG nemá rastrové rozměry ani miniatury)
	// ------------------------------------------------------------------

	/**
	 * @param array<string,mixed>|null $metadata
	 * @param int                      $attachment_id
	 * @return array<string,mixed>|null
	 */
	public function generate_svg_metadata( $metadata, $attachment_id ) {
		if ( 'image/svg+xml' !== get_post_mime_type( $attachment_id ) ) {
			return $metadata;
		}

		$dimensions = $this->svg_dimensions( $attachment_id );

		if ( ! $dimensions ) {
			return $metadata;
		}

		$file = get_attached_file( $attachment_id );
		$upload_dir = wp_upload_dir();
		$relative   = str_replace( trailingslashit( $upload_dir['basedir'] ), '', (string) $file );

		return array(
			'width'  => (int) $dimensions['width'],
			'height' => (int) $dimensions['height'],
			'file'   => $relative,
			'sizes'  => array(),
		);
	}

	/**
	 * `wp_generate_attachment_metadata` může u SVG vrátit WP_Error (core čeká
	 * rastrový obrázek) — takový stav opravíme přepočítáním při čtení.
	 *
	 * @param array<string,mixed>|bool $data
	 * @param int                      $post_id
	 * @return array<string,mixed>|bool
	 */
	public function fix_missing_metadata( $data, $post_id ) {
		if ( is_wp_error( $data ) && 'image/svg+xml' === get_post_mime_type( $post_id ) ) {
			$data = wp_generate_attachment_metadata( $post_id, (string) get_attached_file( $post_id ) );
			wp_update_attachment_metadata( $post_id, $data );
		}

		return $data;
	}

	/**
	 * srcset dává smysl jen u rastrových obrázků různých velikostí — u vektoru
	 * by jen zbytečně nafukoval markup.
	 *
	 * @param array<string,mixed> $image_meta
	 * @param array<int,int>      $size_array
	 * @param string              $image_src
	 * @param int                 $attachment_id
	 * @return array<string,mixed>
	 */
	public function disable_srcset( $image_meta, $size_array, $image_src, $attachment_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( is_array( $image_meta ) && 'image/svg+xml' === get_post_mime_type( $attachment_id ) ) {
			$image_meta['sizes'] = array();
		}

		return $image_meta;
	}

	/**
	 * Náhled v médiatéce/editoru by bez tohohle byl prázdný — doplní rozměry
	 * a jako "icon" pro grid použije rovnou samotný SVG soubor.
	 *
	 * @param array<string,mixed> $response
	 * @param \WP_Post             $attachment
	 * @return array<string,mixed>
	 */
	public function fix_admin_preview( $response, $attachment ) {
		if ( 'image/svg+xml' !== ( $response['mime'] ?? '' ) ) {
			return $response;
		}

		$dimensions = $this->svg_dimensions( $attachment->ID );

		if ( $dimensions ) {
			$response['width']  = (int) $dimensions['width'];
			$response['height'] = (int) $dimensions['height'];
		}

		$response['icon'] = $response['url'];

		foreach ( array( 'full', 'thumbnail', 'medium', 'large' ) as $size ) {
			$response['sizes'][ $size ] = array(
				'height'      => $dimensions['height'] ?? 200,
				'width'       => $dimensions['width'] ?? 200,
				'url'         => $response['url'],
				'orientation' => 'portrait',
			);
		}

		return $response;
	}

	public function enqueue_preview_css(): void {
		$css = '.attachment-266x266 img[src$=".svg"], .media-icon img[src$=".svg"] { width: 100%; height: 100%; object-fit: contain; }';
		wp_add_inline_style( 'wp-admin', $css );
	}

	/**
	 * @return array{width:float,height:float}|null
	 */
	private function svg_dimensions( int $attachment_id ): ?array {
		$file = get_attached_file( $attachment_id );

		if ( ! $file || ! is_readable( $file ) || ! function_exists( 'simplexml_load_file' ) ) {
			return null;
		}

		$xml = @simplexml_load_file( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

		if ( ! $xml ) {
			return null;
		}

		$attributes = $xml->attributes();
		$width      = 0.0;
		$height     = 0.0;

		if ( isset( $attributes->viewBox ) ) {
			$parts = preg_split( '/[\s,]+/', trim( (string) $attributes->viewBox ) );

			if ( isset( $parts[2], $parts[3] ) ) {
				$width  = (float) $parts[2];
				$height = (float) $parts[3];
			}
		}

		if ( ( ! $width || ! $height ) && isset( $attributes->width, $attributes->height )
			&& ! str_ends_with( (string) $attributes->width, '%' ) && ! str_ends_with( (string) $attributes->height, '%' )
		) {
			$width  = (float) $attributes->width;
			$height = (float) $attributes->height;
		}

		if ( ! $width || ! $height ) {
			return null;
		}

		return array( 'width' => $width, 'height' => $height );
	}

	// ------------------------------------------------------------------
	// Nastavení
	// ------------------------------------------------------------------

	public function maybe_handle_save(): void {
		if ( ! isset( $_POST['smrk_svg_upload_nonce'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_svg_upload_save', 'smrk_svg_upload_nonce' );

		$submitted_roles = array();
		if ( isset( $_POST['smrk_svg_upload_roles'] ) && is_array( $_POST['smrk_svg_upload_roles'] ) ) {
			$submitted_roles = array_map( 'sanitize_key', wp_unslash( $_POST['smrk_svg_upload_roles'] ) );
		}

		$roles_map = array();
		foreach ( array_keys( wp_roles()->roles ) as $role ) {
			$roles_map[ $role ] = in_array( $role, $submitted_roles, true );
		}

		$this->settings()->set_module_config(
			$this->slug(),
			array(
				'allowed_roles'     => $roles_map,
				'allow_large_files' => isset( $_POST['smrk_svg_upload_large'] ),
			)
		);

		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-svg-upload' ) ) );
		exit;
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module = $this;
		$saved  = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$roles  = wp_roles()->roles;

		include SMRK_PLUGIN_DIR . 'includes/Modules/SvgUpload/views/submenu.php';
	}

	public function is_role_allowed( string $role ): bool {
		$map = $this->allowed_roles();

		if ( empty( $map ) ) {
			// Nikdy nenastaveno — zachovej se jako WP core: kdokoliv s upload_files.
			return false;
		}

		return ! empty( $map[ $role ] );
	}

	public function allow_large_files(): bool {
		$config = $this->settings()->module_config( $this->slug(), array( 'allow_large_files' => false ) );

		return ! empty( $config['allow_large_files'] );
	}

	/**
	 * @return array<string,bool>
	 */
	private function allowed_roles(): array {
		$config = $this->settings()->module_config( $this->slug(), array( 'allowed_roles' => array() ) );

		return array_filter( (array) $config['allowed_roles'] );
	}

	private function current_user_can_upload_svg(): bool {
		$allowed_roles = $this->allowed_roles();

		if ( empty( $allowed_roles ) ) {
			// Dokud si role nikdo výslovně nenastaví, chová se to jako WP core
			// upload — kdokoliv, kdo smí nahrávat soubory obecně.
			return current_user_can( 'upload_files' );
		}

		$user = wp_get_current_user();

		return (bool) array_intersect( array_keys( $allowed_roles ), (array) $user->roles );
	}
}
