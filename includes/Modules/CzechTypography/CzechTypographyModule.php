<?php

namespace Smrk\Modules\CzechTypography;

use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Česká typografie — nedělitelné mezery za jednopísmennými předložkami/spojkami.
 *
 * Vlastní samostatný algoritmus (NbspFilter), napojený na the_content/the_title/
 * the_excerpt (konfigurovatelné). ACF pole (text/textarea/wysiwyg) se ošetří
 * automaticky přes acf/format_value — tedy stejně spolehlivě jako get_field()/
 * the_field() funguje všude, bez ohledu na to, jestli šablona používá Twig, čisté
 * PHP nebo cokoliv jiného, a bez nutnosti cokoliv ručně volat v šabloně.
 *
 * Twig filtr `nbsp` se navíc zaregistruje jen když je aktivní Timber — pro
 * příležitostné použití na textu, který neprochází ani WP content filtry, ani ACF
 * (např. řetězec definovaný přímo v šabloně). Přímá závislost na Twig/Timber by
 * jinak nebyla standardní věc pro obecný plugin.
 */
class CzechTypographyModule extends AbstractModule {

	private const AVAILABLE_TARGETS = array( 'content', 'title', 'excerpt', 'acf' );

	private const ACF_FIELD_TYPES = array( 'text', 'textarea', 'wysiwyg' );

	public function slug(): string {
		return 'czech-typography';
	}

	public function label(): string {
		return __( 'Čeština: zalomení', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Nedělitelné mezery za jednopísmennými předložkami a spojkami.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Čeština: zalomení', 'smrk-toolkit' );
	}

	public function register(): void {
		$targets = $this->enabled_targets();

		if ( in_array( 'content', $targets, true ) ) {
			add_filter( 'the_content', array( $this, 'process_content' ), 20 );
		}

		if ( in_array( 'title', $targets, true ) ) {
			add_filter( 'the_title', array( $this, 'process_short_text' ), 20 );
		}

		if ( in_array( 'excerpt', $targets, true ) ) {
			add_filter( 'the_excerpt', array( $this, 'process_short_text' ), 20 );
		}

		if ( in_array( 'acf', $targets, true ) ) {
			foreach ( self::ACF_FIELD_TYPES as $type ) {
				add_filter( "acf/format_value/type={$type}", array( $this, 'process_acf_value' ), 20, 1 );
			}
		}

		if ( $this->timber_active() ) {
			add_filter( 'timber/twig', array( $this, 'add_twig_filter' ) );
		}

		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );
	}

	/**
	 * acf/format_value/type=text|textarea|wysiwyg — proběhne automaticky při každém
	 * get_field()/the_field() (i uvnitř Timber\Post, i v Gutenberg náhledu bloku).
	 */
	public function process_acf_value( $value ) {
		return is_string( $value ) ? NbspFilter::process( $value ) : $value;
	}

	/**
	 * the_content — NbspFilter mění jen textové uzly a každý vrací escapovaný
	 * (esc_html bez dvojího kódování entit), tagy nechává tak, jak je poslalo
	 * jádro. Celý obsah přes wp_kses_post() záměrně nejde: na prioritě 20 už
	 * obsahuje výstup shortcodů a oEmbed (iframe), které by kses odstranil.
	 *
	 * @param string $content
	 */
	public function process_content( $content ) {
		return is_string( $content ) ? NbspFilter::process( $content ) : $content;
	}

	/**
	 * the_title / the_excerpt — krátký text, vrací se navíc přes wp_kses_post().
	 *
	 * @param string $text
	 */
	public function process_short_text( $text ) {
		return is_string( $text ) ? wp_kses_post( NbspFilter::process( $text ) ) : $text;
	}

	public function timber_active(): bool {
		return class_exists( 'Timber\Timber' );
	}

	/**
	 * Doplňkový Twig filtr `nbsp` pro text mimo ACF pole a WP content filtry
	 * (např. řetězec napsaný přímo v šabloně).
	 */
	public function add_twig_filter( \Twig\Environment $twig ): \Twig\Environment {
		$twig->addFilter( new \Twig\TwigFilter( 'nbsp', 'smrk_nbsp' ) );

		return $twig;
	}

	/**
	 * Jiné pluginy řešící totéž (nedělitelné mezery za jednopísmennými slovy) —
	 * pokud by běžely spolu s tímhle modulem, zpracovávaly by obsah dvakrát.
	 */
	public function conflicts(): array {
		return array(
			array(
				'label'  => 'Zalomení',
				'active' => class_exists( 'Zalomeni' ),
			),
			array(
				'label'  => 'Čeština: zalomení řádků',
				'active' => Conflicts::plugin_active( 'cestina-zalomeni-radku/bozimediazalomeni.php' ),
			),
			array(
				'label'  => 'Zalomení řádků v češtině a slovenčině',
				'active' => Conflicts::plugin_active( 'zalomeni-radku-czsk/zalomeni-radku-czsk.php' ),
			),
			array(
				'label'  => 'Sirotci (sierotki)',
				'active' => Conflicts::plugin_active( 'sierotki/sierotki.php' ),
			),
		);
	}

	public function maybe_handle_save(): void {
		if ( ! isset( $_POST['smrk_czech_typography_nonce'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_czech_typography_save', 'smrk_czech_typography_nonce' );

		$submitted = array();
		if ( isset( $_POST['smrk_czech_typography_targets'] ) && is_array( $_POST['smrk_czech_typography_targets'] ) ) {
			$submitted = array_map( 'sanitize_key', wp_unslash( $_POST['smrk_czech_typography_targets'] ) );
		}

		$targets = array_values( array_intersect( self::AVAILABLE_TARGETS, $submitted ) );

		$this->settings()->set_module_config( $this->slug(), array( 'targets' => $targets ) );

		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-czech-typography' ) ) );
		exit;
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module = $this;
		$saved  = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		include SMRK_PLUGIN_DIR . 'includes/Modules/CzechTypography/views/submenu.php';
	}

	/**
	 * @return array<int,string>
	 */
	public function enabled_targets(): array {
		$config = $this->settings()->module_config( $this->slug(), array( 'targets' => self::AVAILABLE_TARGETS ) );

		return array_values( array_intersect( self::AVAILABLE_TARGETS, (array) $config['targets'] ) );
	}

	public function is_target_enabled( string $target ): bool {
		return in_array( $target, $this->enabled_targets(), true );
	}
}
