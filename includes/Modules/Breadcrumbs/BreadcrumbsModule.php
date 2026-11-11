<?php

namespace Smrk\Modules\Breadcrumbs;

use Smrk\Support\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Drobečková navigace — dvě cesty spotřeby:
 *  1) globální PHP funkce smrk_breadcrumbs() (viz smrk.php) vracející pole položek
 *     k iteraci v šabloně (Twig i čisté PHP) — cílem je nahradit ruční 2úrovňovou
 *     integraci v breadcrumbs.twig (Home dot + volitelný parent + title).
 *  2) shortcode [smrk_breadcrumbs] pro klasický obsah — kompletní <nav><ol> včetně
 *     schema.org BreadcrumbList mikrodat, používá texty Domů/Oddělovač z nastavení.
 *
 * Twig funkce (stejný princip jako CzechTypography's `nbsp` filtr) se registruje
 * jen když je modul zapnutý A běží Timber — samotná smrk_breadcrumbs() funguje
 * ale vždy, nezávisle na stavu modulu.
 */
class BreadcrumbsModule extends AbstractModule {

	private bool $style_needed = false;

	public function slug(): string {
		return 'breadcrumbs';
	}

	public function label(): string {
		return __( 'Breadcrumbs', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Drobečková navigace — PHP funkce/shortcode s vlastními odkazy na taxonomie a archivní stránky per CPT.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Breadcrumbs', 'smrk-toolkit' );
	}

	public function register(): void {
		add_shortcode( 'smrk_breadcrumbs', array( $this, 'render_shortcode' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_style' ) );
		add_action( 'wp_footer', array( $this, 'maybe_print_style' ), 5 );

		if ( $this->timber_active() ) {
			add_filter( 'timber/twig', array( $this, 'add_twig_function' ) );
		}
	}

	/**
	 * Handle bez souboru (false) — jen nosič pro pozdější wp_add_inline_style().
	 * Registrace je levná (žádný request), reálně se vytiskne jen když
	 * shortcode skutečně proběhne (viz maybe_print_style()).
	 */
	public function register_style(): void {
		wp_register_style( 'smrk-breadcrumbs', false, array(), SMRK_VERSION );
	}

	/**
	 * Shortcode se typicky vyhodnocuje až uvnitř the_content, tedy po wp_head —
	 * běžný enqueue by se do <head> už nedostal. Styl proto tiskneme explicitně
	 * v patičce, ale jen když ho render_shortcode() reálně požádal o vykreslení.
	 */
	public function maybe_print_style(): void {
		if ( ! $this->style_needed ) {
			return;
		}

		wp_add_inline_style( 'smrk-breadcrumbs', $this->breadcrumbs_css() );
		wp_enqueue_style( 'smrk-breadcrumbs' );
		wp_print_styles( array( 'smrk-breadcrumbs' ) );
	}

	public function timber_active(): bool {
		return class_exists( 'Timber\Timber' );
	}

	/**
	 * Registruje smrk_breadcrumbs()/smrk_breadcrumbs_separator() přímo jako Twig
	 * funkce — theme pak stačí {% for item in smrk_breadcrumbs() %}, žádné ruční
	 * napojení navíc.
	 */
	public function add_twig_function( \Twig\Environment $twig ): \Twig\Environment {
		$twig->addFunction( new \Twig\TwigFunction( 'smrk_breadcrumbs', 'smrk_breadcrumbs' ) );
		$twig->addFunction( new \Twig\TwigFunction( 'smrk_breadcrumbs_separator', 'smrk_breadcrumbs_separator' ) );

		return $twig;
	}

	/**
	 * @return array<int,array{label:string,url:?string,is_home:bool,is_current:bool}>
	 */
	public function build_trail(): array {
		return BreadcrumbsBuilder::build( $this->config() );
	}

	public function render_shortcode(): string {
		$items = $this->build_trail();

		if ( empty( $items ) ) {
			return '';
		}

		$config = $this->config();

		if ( empty( $config['disable_css'] ) ) {
			$this->style_needed = true;
		}

		$html = '<nav class="smrk-breadcrumbs-nav" aria-label="' . esc_attr__( 'Drobečková navigace', 'smrk-toolkit' ) . '">';
		$html .= '<ol class="smrk-breadcrumbs" itemscope itemtype="https://schema.org/BreadcrumbList">';

		$count = count( $items );

		foreach ( $items as $index => $item ) {
			$position = $index + 1;

			$html .= '<li itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">';

			$label = $this->item_label_html( $item );

			if ( $item['url'] && ! $item['is_current'] ) {
				$html .= '<a itemprop="item" href="' . esc_url( $item['url'] ) . '"><span itemprop="name">' . $label . '</span></a>';
			} else {
				$html .= '<span itemprop="name">' . $label . '</span>';
			}

			$html .= '<meta itemprop="position" content="' . esc_attr( (string) $position ) . '">';
			$html .= '</li>';

			if ( $position < $count ) {
				$html .= '<li class="smrk-breadcrumbs__sep" aria-hidden="true">' . $this->separator_html( $config ) . '</li>';
			}
		}

		$html .= '</ol></nav>';

		return $html;
	}

	/**
	 * @param array{label:string,url:?string,is_home:bool,is_current:bool,is_html:bool} $item
	 */
	private function item_label_html( array $item ): string {
		return ! empty( $item['is_html'] ) ? wp_kses( $item['label'], $this->svg_allowed_html() ) : esc_html( $item['label'] );
	}

	/**
	 * Nakonfigurovaný oddělovač jako hotové HTML — text je escapovaný, vlastní HTML
	 * projde při výstupu znovu wp_kses() se stejným whitelistem jako při uložení
	 * (viz svg_allowed_html()). Na rozdíl od trasy
	 * (build_trail()) není součástí pole položek — theme napojený přes smrk_breadcrumbs()
	 * si oddělovač vypíše zvlášť mezi položkami (viz tab Dokumentace pro ukázku).
	 */
	public function separator(): string {
		return $this->separator_html( $this->config() );
	}

	/**
	 * @param array<string,mixed> $config
	 */
	private function separator_html( array $config ): string {
		$separator = $config['separator'];

		return 'html' === $separator['mode'] ? wp_kses( $separator['html'], $this->svg_allowed_html() ) : esc_html( $separator['text'] );
	}

	/**
	 * Minimální výchozí vzhled shortcode výstupu. Jde vypnout v nastavení, když
	 * si theme vzhled řeší vlastním CSS (třídy zůstávají stejné —
	 * .smrk-breadcrumbs, .smrk-breadcrumbs__sep).
	 */
	private function breadcrumbs_css(): string {
		return '.smrk-breadcrumbs{margin:0;padding:0;list-style:none;display:flex;flex-wrap:wrap;align-items:center;font-size:.9em}'
			. '.smrk-breadcrumbs li{display:flex;align-items:center}'
			. '.smrk-breadcrumbs a{text-decoration:none}'
			. '.smrk-breadcrumbs__sep{margin:0 .5em;opacity:.6}';
	}

	/**
	 * wp_kses_post() ořízne <svg>/<use> — nejsou ve výchozím "post" whitelistu — přitom
	 * SVG ikona (typicky sprite přes <use xlink:href="#…">, přesně jako theme vlastní
	 * core/icon.twig) je pro pole Domů/Oddělovač očekávaný use-case. Vlastní rozšířený
	 * whitelist nad rámec wp_kses_post() — pole je jinak dostupné jen pro manage_options,
	 * stejná důvěryhodnostní úroveň jako "Patička — volitelné doplňkové HTML" u Cookie lišty.
	 *
	 * @return array<string,array<string,bool>>
	 */
	private function svg_allowed_html(): array {
		return array_merge(
			wp_kses_allowed_html( 'post' ),
			array(
				'svg'      => array(
					'class'       => true,
					'width'       => true,
					'height'      => true,
					'viewbox'     => true,
					'fill'        => true,
					'stroke'      => true,
					'aria-hidden' => true,
					'focusable'   => true,
					'xmlns'       => true,
					'xmlns:xlink' => true,
				),
				'use'      => array(
					'class'      => true,
					'href'       => true,
					'xlink:href' => true,
				),
				'path'     => array(
					'class'  => true,
					'd'      => true,
					'fill'   => true,
					'stroke' => true,
				),
				'g'        => array( 'class' => true, 'fill' => true, 'stroke' => true ),
				'circle'   => array( 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true ),
				'rect'     => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'fill' => true, 'stroke' => true ),
				'line'     => array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true ),
				'polyline' => array( 'points' => true, 'fill' => true, 'stroke' => true ),
				'polygon'  => array( 'points' => true, 'fill' => true, 'stroke' => true ),
			)
		);
	}

	public function maybe_handle_save(): void {
		if ( ! isset( $_POST['smrk_breadcrumbs_nonce'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_breadcrumbs_save', 'smrk_breadcrumbs_nonce' );

		$home_mode      = isset( $_POST['smrk_bc_home_mode'] ) && 'html' === sanitize_key( wp_unslash( $_POST['smrk_bc_home_mode'] ) ) ? 'html' : 'text';
		$separator_mode = isset( $_POST['smrk_bc_separator_mode'] ) && 'html' === sanitize_key( wp_unslash( $_POST['smrk_bc_separator_mode'] ) ) ? 'html' : 'text';

		$post_types_input = isset( $_POST['smrk_bc_post_types'] ) && is_array( $_POST['smrk_bc_post_types'] ) ? wp_unslash( $_POST['smrk_bc_post_types'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- vnořené pole, sanitizuje se po položkách níže

		$post_types = array();
		foreach ( $this->eligible_post_types() as $post_type => $post_type_object ) {
			$row      = is_array( $post_types_input[ $post_type ] ?? null ) ? $post_types_input[ $post_type ] : array();
			$taxonomy = sanitize_key( $row['taxonomy'] ?? '' );

			// '' = automaticky (fallback na archiv CPT), 'none' = admin explicitně nechce
			// žádnou položku (uloženo jako -1), jinak konkrétní ID vybrané stránky.
			$archive_page_raw = (string) ( $row['archive_page'] ?? '' );
			$archive_page     = 'none' === $archive_page_raw ? -1 : absint( $archive_page_raw );

			$post_types[ $post_type ] = array(
				'taxonomy'         => in_array( $taxonomy, get_object_taxonomies( $post_type ), true ) ? $taxonomy : '',
				'archive_page'     => $archive_page,
				'taxonomy_no_link' => isset( $row['taxonomy_no_link'] ),
			);
		}

		$this->settings()->set_module_config(
			$this->slug(),
			array(
				'home'       => array(
					'enabled' => isset( $_POST['smrk_bc_home_enabled'] ),
					'mode'    => $home_mode,
					'text'    => isset( $_POST['smrk_bc_home_text'] ) ? sanitize_text_field( wp_unslash( $_POST['smrk_bc_home_text'] ) ) : '',
					'html'    => isset( $_POST['smrk_bc_home_html'] ) ? wp_kses( wp_unslash( $_POST['smrk_bc_home_html'] ), $this->svg_allowed_html() ) : '',
				),
				'separator'  => array(
					'mode' => $separator_mode,
					'text' => isset( $_POST['smrk_bc_separator_text'] ) ? sanitize_text_field( wp_unslash( $_POST['smrk_bc_separator_text'] ) ) : '',
					'html' => isset( $_POST['smrk_bc_separator_html'] ) ? wp_kses( wp_unslash( $_POST['smrk_bc_separator_html'] ), $this->svg_allowed_html() ) : '',
				),
				'post_types'  => $post_types,
				'disable_css' => isset( $_POST['smrk_bc_disable_css'] ),
			)
		);

		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-breadcrumbs' ) ) );
		exit;
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		\Smrk\Support\Vite::enqueue( 'resources/js/breadcrumbs-admin.js', 'smrk-breadcrumbs-admin' );

		$module      = $this;
		$saved       = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$config      = $this->config();
		$post_types  = $this->eligible_post_types();
		$pages       = get_pages( array( 'sort_column' => 'menu_order, post_title' ) );

		include SMRK_PLUGIN_DIR . 'includes/Modules/Breadcrumbs/views/submenu.php';
	}

	/**
	 * @return array<string,mixed>
	 */
	public function config(): array {
		return $this->settings()->module_config( $this->slug(), $this->default_config() );
	}

	/**
	 * @return array<string,mixed>
	 */
	public function default_config(): array {
		return array(
			'home'       => array(
				'enabled' => true,
				'mode'    => 'text',
				'text'    => __( 'Domů', 'smrk-toolkit' ),
				'html'    => '',
			),
			'separator'  => array(
				'mode' => 'text',
				'text' => '/',
				'html' => '',
			),
			'post_types'   => array(),
			'disable_css'  => false,
		);
	}

	/**
	 * @param string $post_type
	 * @return array{taxonomy:string,archive_page:int,taxonomy_no_link:bool}
	 */
	public function post_type_config( string $post_type ): array {
		$config = $this->config();

		return $config['post_types'][ $post_type ] ?? array(
			'taxonomy'         => '',
			'archive_page'     => 0,
			'taxonomy_no_link' => false,
		);
	}

	/**
	 * Stejná definice "eligible" jako v SEO/Sitemap modulu (public post typy bez médií).
	 *
	 * @return array<string,\WP_Post_Type>
	 */
	public function eligible_post_types(): array {
		$post_types = array();

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $post_type => $post_type_object ) {
			if ( 'attachment' === $post_type ) {
				continue;
			}

			$post_types[ $post_type ] = $post_type_object;
		}

		return $post_types;
	}
}
