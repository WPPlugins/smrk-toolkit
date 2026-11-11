<?php

namespace Smrk\Modules\Seo;

use Smrk\Support\AbstractModule;
use Smrk\Support\Vite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lehký SEO fallback (meta title/description/noindex/OG) + konfigurace nativní
 * WP Core sitemapy (wp-sitemap.xml, tab Sitemap) pro projekty BEZ Rank Math/Yoast/
 * Slim SEO. Pokud je jeden z nich aktivní, modul se i při zapnutém togglu sám
 * nezaregistruje (žádný meta box, žádný výstup do <head>, žádné filtry sitemapy) —
 * ať nevznikají duplicitní meta tagy/sitemapy.
 */
class SeoModule extends AbstractModule {

	private const META_TITLE          = '_smrk_seo_title';
	private const META_DESCRIPTION    = '_smrk_seo_description';
	private const META_NOINDEX        = '_smrk_seo_noindex';
	private const META_OG_TITLE       = '_smrk_seo_og_title';
	private const META_OG_DESCRIPTION = '_smrk_seo_og_description';

	private const TITLE_LIMIT       = 60;
	private const DESCRIPTION_LIMIT = 160;

	private const SEPARATORS = array( '-', '|', '•', '»', '·', ':' );

	private const DEFAULT_TITLE_TEMPLATE = '{{title}} {{sep}} {{site.title}}';

	public function slug(): string {
		return 'seo';
	}

	public function label(): string {
		return __( 'SEO', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Základní SEO pole (title, popis, OG) a sitemapa pro projekty bez Rank Math/Yoast.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'SEO', 'smrk-toolkit' );
	}

	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );

		// Jiný plnohodnotný SEO plugin už toto řeší — a lépe. Nechceme duplicitní meta tagy v <head>.
		if ( $this->dormant() ) {
			return;
		}

		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_meta_box_assets' ) );
		add_filter( 'document_title_parts', array( $this, 'filter_title_parts' ) );
		add_filter( 'document_title_separator', array( $this, 'filter_title_separator' ) );
		add_action( 'wp_head', array( $this, 'render_head' ), 1 );

		add_filter( 'wp_sitemaps_post_types', array( $this, 'filter_sitemap_post_types' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'filter_sitemap_posts_query_args' ), 10, 2 );
	}

	public function dormant(): bool {
		return $this->rank_math_active() || $this->yoast_active() || $this->slim_seo_active();
	}

	public function rank_math_active(): bool {
		return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
	}

	public function yoast_active(): bool {
		return defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' );
	}

	public function slim_seo_active(): bool {
		return defined( 'SLIM_SEO_VER' );
	}

	/**
	 * Název aktivního konkurenčního SEO pluginu pro zobrazení v dormant hlášce
	 * (viz submenu.php) — první nalezený, pokud by jich (nepravděpodobně) běželo víc.
	 */
	public function active_seo_plugin_name(): string {
		if ( $this->rank_math_active() ) {
			return 'Rank Math';
		}

		if ( $this->yoast_active() ) {
			return 'Yoast SEO';
		}

		if ( $this->slim_seo_active() ) {
			return 'Slim SEO';
		}

		return '';
	}

	/**
	 * Web je nastavený, ať ho vyhledávače neindexují (Nastavení → Čtení) — časté
	 * zapomenuté nastavení po přesunu ze stagingu, stojí za nahlášení bez ohledu
	 * na to, jestli je SMRK SEO dormant, nebo ne.
	 */
	public function warnings(): array {
		return array(
			array(
				'message' => __( 'Web je nastavený jako „Nedoporučovat vyhledávačům indexování tohoto webu“ (Nastavení → Čtení) — vyhledávače jsou tak žádány, aby web neindexovaly.', 'smrk-toolkit' ),
				'active'  => '0' === get_option( 'blog_public' ),
			),
		);
	}

	public function register_meta_box(): void {
		foreach ( $this->eligible_post_types() as $post_type => $post_type_object ) {
			if ( ! $this->is_post_type_enabled( $post_type ) ) {
				continue;
			}

			add_meta_box(
				'smrk-seo',
				__( 'SEO', 'smrk-toolkit' ),
				array( $this, 'render_meta_box' ),
				$post_type,
				'side',
				'default'
			);
		}
	}

	public function enqueue_meta_box_assets( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		// Limity čte JS přímo z data-smrk-limit atributů (viz views/meta-box.php),
		// žádná další konfigurace není potřeba.
		Vite::enqueue( 'resources/js/seo-meta-box.js', 'smrk-seo-meta-box' );
	}

	public function render_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'smrk_seo_save', 'smrk_seo_nonce' );

		$title          = get_post_meta( $post->ID, self::META_TITLE, true );
		$description    = get_post_meta( $post->ID, self::META_DESCRIPTION, true );
		$noindex        = get_post_meta( $post->ID, self::META_NOINDEX, true );
		$og_title       = get_post_meta( $post->ID, self::META_OG_TITLE, true );
		$og_description = get_post_meta( $post->ID, self::META_OG_DESCRIPTION, true );
		$title_limit    = self::TITLE_LIMIT;
		$description_limit = self::DESCRIPTION_LIMIT;
		$post_type_noindex = $this->is_post_type_noindex( $post->post_type );

		wp_add_inline_script(
			'smrk-seo-meta-box',
			'window.smrkSeoTitlePreview = ' . wp_json_encode(
				array(
					'defaultTitle'    => get_the_title( $post ),
					'siteTitle'       => get_bloginfo( 'name' ),
					'siteDescription' => get_bloginfo( 'description' ),
					'sep'             => $this->title_separator(),
				)
			) . ';',
			'before'
		);

		include SMRK_PLUGIN_DIR . 'includes/Modules/Seo/views/meta-box.php';
	}

	public function save_meta( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['smrk_seo_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_seo_nonce'] ) ), 'smrk_seo_save' )
		) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$this->save_meta_field( $post_id, self::META_TITLE, isset( $_POST['smrk_seo_title'] ) ? sanitize_text_field( wp_unslash( $_POST['smrk_seo_title'] ) ) : '' );
		$this->save_meta_field( $post_id, self::META_DESCRIPTION, isset( $_POST['smrk_seo_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['smrk_seo_description'] ) ) : '' );
		$this->save_meta_field( $post_id, self::META_NOINDEX, isset( $_POST['smrk_seo_noindex'] ) ? '1' : '' );
		$this->save_meta_field( $post_id, self::META_OG_TITLE, isset( $_POST['smrk_seo_og_title'] ) ? sanitize_text_field( wp_unslash( $_POST['smrk_seo_og_title'] ) ) : '' );
		$this->save_meta_field( $post_id, self::META_OG_DESCRIPTION, isset( $_POST['smrk_seo_og_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['smrk_seo_og_description'] ) ) : '' );
	}

	private function save_meta_field( int $post_id, string $key, string $value ): void {
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
			return;
		}

		update_post_meta( $post_id, $key, $value );
	}

	/**
	 * @param array<string,string> $parts
	 * @return array<string,string>
	 */
	public function filter_title_parts( array $parts ): array {
		if ( ! is_singular() ) {
			return $parts;
		}

		$title = get_post_meta( get_queried_object_id(), self::META_TITLE, true );

		if ( $title ) {
			// Vlastní title přebírá plnou kontrolu nad výstupem (vč. site name/oddělovače
			// přes proměnné níže) — 'site'/'page' z core se dál nepřipojují.
			return array( 'title' => $this->replace_title_tokens( $title, $parts['title'] ?? '' ) );
		}

		// Na homepage necháváme výchozí formát (stránka + web) vypnutý — bez
		// vlastního meta title zůstává titulek homepage tak, jak ho sestaví
		// jádro (typicky jen název webu, ne "Domů — Název webu").
		if ( is_front_page() ) {
			return $parts;
		}

		$template = $this->default_title_template();

		if ( '' === $template ) {
			return $parts;
		}

		return array( 'title' => $this->replace_title_tokens( $template, $parts['title'] ?? '' ) );
	}

	/**
	 * Stejná pravidla jako filter_title_parts() (vlastní meta title → výchozí
	 * šablona → homepage bez šablony), ale jako obyčejný string — používá og:title
	 * fallback v render_head(), kde nejde vrátit document_title_parts pole.
	 */
	private function resolve_default_title( int $post_id, string $fallback_title ): string {
		$title = get_post_meta( $post_id, self::META_TITLE, true );

		if ( $title ) {
			return $this->replace_title_tokens( $title, $fallback_title );
		}

		if ( is_front_page() ) {
			return get_bloginfo( 'name' );
		}

		$template = $this->default_title_template();

		if ( '' === $template ) {
			return $fallback_title;
		}

		return $this->replace_title_tokens( $template, $fallback_title );
	}

	/**
	 * Proměnné dostupné v poli Meta title — {{ title }}, {{ site.title }},
	 * {{ site.description }}, {{ sep }}. Mezery uvnitř složených závorek jsou volitelné.
	 */
	private function replace_title_tokens( string $template, string $default_title ): string {
		$normalized = (string) preg_replace( '/\{\{\s*([a-z0-9_.]+)\s*\}\}/i', '{{$1}}', $template );

		$replacements = array(
			'{{title}}'             => $default_title,
			'{{site.title}}'        => get_bloginfo( 'name' ),
			'{{site.description}}'  => get_bloginfo( 'description' ),
			'{{sep}}'               => $this->title_separator(),
		);

		return trim( strtr( $normalized, $replacements ) );
	}

	public function filter_title_separator( string $sep ): string {
		$custom = $this->title_separator();

		return '' !== $custom ? $custom : $sep;
	}

	public function render_head(): void {
		if ( ! is_singular() ) {
			return;
		}

		$post_id = get_queried_object_id();

		if ( ! $post_id || ! $this->is_post_type_enabled( get_post_type( $post_id ) ) ) {
			return;
		}

		$description = get_post_meta( $post_id, self::META_DESCRIPTION, true );

		if ( ! $description && has_excerpt( $post_id ) ) {
			$description = wp_strip_all_tags( get_the_excerpt( $post_id ) );
		}

		$description = $description ?: $this->default_description();
		$noindex        = $this->is_post_noindex( $post_id, get_post_type( $post_id ) );
		$og_title       = get_post_meta( $post_id, self::META_OG_TITLE, true );
		$og_description = get_post_meta( $post_id, self::META_OG_DESCRIPTION, true ) ?: $description;

		if ( ! $og_title ) {
			$og_title = $this->resolve_default_title( $post_id, get_the_title( $post_id ) );
		}

		// Náhledový obrázek postu má přednost, globální výchozí OG obrázek je fallback.
		$og_image = '';
		$thumbnail_id = get_post_thumbnail_id( $post_id );
		if ( $thumbnail_id ) {
			$og_image = wp_get_attachment_image_url( $thumbnail_id, 'large' );
		} elseif ( $this->og_image_id() ) {
			$og_image = wp_get_attachment_image_url( $this->og_image_id(), 'large' );
		}

		if ( $description ) {
			printf( '<meta name="description" content="%s">' . "\n", esc_attr( $description ) );
		}

		if ( $noindex ) {
			echo '<meta name="robots" content="noindex,follow">' . "\n";
		}

		if ( $og_title ) {
			printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $og_title ) );
		}

		if ( $og_description ) {
			printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $og_description ) );
		}

		if ( $og_image ) {
			printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $og_image ) );
		}
	}

	public function maybe_handle_save(): void {
		if ( ! isset( $_POST['smrk_seo_settings_nonce'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_seo_settings_save', 'smrk_seo_settings_nonce' );

		$submitted = array();
		if ( isset( $_POST['smrk_seo_post_types'] ) && is_array( $_POST['smrk_seo_post_types'] ) ) {
			$submitted = array_map( 'sanitize_key', wp_unslash( $_POST['smrk_seo_post_types'] ) );
		}

		$submitted_noindex = array();
		if ( isset( $_POST['smrk_seo_noindex_post_types'] ) && is_array( $_POST['smrk_seo_noindex_post_types'] ) ) {
			$submitted_noindex = array_map( 'sanitize_key', wp_unslash( $_POST['smrk_seo_noindex_post_types'] ) );
		}

		$submitted_sitemap_exclude = array();
		if ( isset( $_POST['smrk_seo_sitemap_exclude_post_types'] ) && is_array( $_POST['smrk_seo_sitemap_exclude_post_types'] ) ) {
			$submitted_sitemap_exclude = array_map( 'sanitize_key', wp_unslash( $_POST['smrk_seo_sitemap_exclude_post_types'] ) );
		}

		$map                  = array();
		$noindex_map          = array();
		$sitemap_exclude_map  = array();
		foreach ( $this->eligible_post_types() as $post_type => $post_type_object ) {
			$map[ $post_type ]                 = in_array( $post_type, $submitted, true );
			$noindex_map[ $post_type ]         = in_array( $post_type, $submitted_noindex, true );
			$sitemap_exclude_map[ $post_type ] = in_array( $post_type, $submitted_sitemap_exclude, true );
		}

		$separator = isset( $_POST['smrk_seo_title_separator'] ) ? sanitize_text_field( wp_unslash( $_POST['smrk_seo_title_separator'] ) ) : '-';
		$separator = in_array( $separator, self::SEPARATORS, true ) ? $separator : '-';

		$default_title_template = isset( $_POST['smrk_seo_default_title_template'] )
			? sanitize_text_field( wp_unslash( $_POST['smrk_seo_default_title_template'] ) )
			: self::DEFAULT_TITLE_TEMPLATE;

		$this->settings()->set_module_config(
			$this->slug(),
			array(
				'post_types'               => $map,
				'noindex_post_types'       => $noindex_map,
				'sitemap_exclude_post_types' => $sitemap_exclude_map,
				'default_description'      => isset( $_POST['smrk_seo_default_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['smrk_seo_default_description'] ) ) : '',
				'title_separator'          => $separator,
				'default_title_template'   => $default_title_template,
				'og_image_id'              => isset( $_POST['smrk_seo_og_image_id'] ) ? absint( $_POST['smrk_seo_og_image_id'] ) : 0,
			)
		);

		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-seo' ) ) );
		exit;
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		wp_enqueue_media();
		Vite::enqueue( 'resources/js/seo-settings.js', 'smrk-seo-settings', array( 'media-editor' ) );
		Vite::enqueue( 'resources/js/seo-meta-box.js', 'smrk-seo-meta-box' );

		$module               = $this;
		$saved                = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_types           = $this->eligible_post_types();
		$separators           = self::SEPARATORS;
		$default_description  = $this->default_description();
		$title_separator       = $this->title_separator() ?: '-';
		$default_title_template = $this->default_title_template();
		$og_image_id           = $this->og_image_id();
		$description_limit     = self::DESCRIPTION_LIMIT;

		include SMRK_PLUGIN_DIR . 'includes/Modules/Seo/views/submenu.php';
	}

	public function default_description(): string {
		$config = $this->settings()->module_config( $this->slug(), array( 'default_description' => '' ) );

		return (string) $config['default_description'];
	}

	public function title_separator(): string {
		$config = $this->settings()->module_config( $this->slug(), array( 'title_separator' => '-' ) );

		return in_array( $config['title_separator'], self::SEPARATORS, true ) ? $config['title_separator'] : '-';
	}

	/**
	 * Formát <title> pro stránky BEZ vlastního meta title (viz filter_title_parts()).
	 * Prázdný řetězec = titulek necháme tak, jak ho sestaví jádro (bez zásahu).
	 */
	public function default_title_template(): string {
		$config = $this->settings()->module_config(
			$this->slug(),
			array( 'default_title_template' => self::DEFAULT_TITLE_TEMPLATE )
		);

		return (string) $config['default_title_template'];
	}

	public function og_image_id(): int {
		$config = $this->settings()->module_config( $this->slug(), array( 'og_image_id' => 0 ) );

		return (int) $config['og_image_id'];
	}

	/**
	 * Public post typy, kde dává smysl SEO pole nabízet (bez médií).
	 *
	 * @return array<string,\WP_Post_Type>
	 */
	private function eligible_post_types(): array {
		$post_types = array();

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $post_type => $post_type_object ) {
			if ( 'attachment' === $post_type ) {
				continue;
			}

			if ( current_user_can( $post_type_object->cap->edit_posts ) ) {
				$post_types[ $post_type ] = $post_type_object;
			}
		}

		return $post_types;
	}

	public function is_post_type_enabled( string $post_type ): bool {
		$map = $this->settings()->module_config( $this->slug(), array( 'post_types' => array() ) )['post_types'];

		return array_key_exists( $post_type, $map ) ? (bool) $map[ $post_type ] : true;
	}

	/**
	 * Noindex natvrdo pro celý typ obsahu (všechny detaily daného CPT) — na rozdíl
	 * od per-post checkboxu v meta boxu, který řeší jen jeden konkrétní příspěvek.
	 */
	public function is_post_type_noindex( string $post_type ): bool {
		$map = $this->settings()->module_config( $this->slug(), array( 'noindex_post_types' => array() ) )['noindex_post_types'];

		return ! empty( $map[ $post_type ] );
	}

	/**
	 * Vyloučení celého CPT ze sitemapy (modul Sitemap) — nezávisle na tom, jestli
	 * je tenhle modul (SEO) zapnutý, config se čte přímo z uloženého nastavení.
	 */
	public function is_post_type_excluded_from_sitemap( string $post_type ): bool {
		$map = $this->settings()->module_config( $this->slug(), array( 'sitemap_exclude_post_types' => array() ) )['sitemap_exclude_post_types'];

		return ! empty( $map[ $post_type ] );
	}

	/**
	 * Sdílený "je tenhle konkrétní příspěvek noindex" check — per-post příznak
	 * v meta boxu MÁ přednost, ale i CPT nastavené jako noindex natvrdo počítá.
	 * Používá wp_head() i modul Sitemap (noindex obsah nepatří do sitemapy).
	 */
	public function is_post_noindex( int $post_id, string $post_type ): bool {
		return '1' === get_post_meta( $post_id, self::META_NOINDEX, true ) || $this->is_post_type_noindex( $post_type );
	}

	/**
	 * Klíč meta pole s per-post noindex příznakem — používá filter_sitemap_posts_query_args()
	 * ve WP_Query meta_query, aniž by musel duplikovat vlastní konstantu.
	 */
	public function noindex_meta_key(): string {
		return self::META_NOINDEX;
	}

	// ------------------------------------------------------------------
	// Sitemap (tab Sitemap) — NEGENERUJE vlastní sitemapu, jen konfiguruje
	// nativní WP Core sitemapu (wp-sitemap.xml). Vlastní /sitemap.xml endpoint
	// byl zavržen — na reálných projektech tuhle přesnou adresu často spravuje
	// něco jiného (Polylang Pro ji přesměrovává na wp-sitemap.xml, jiné SEO
	// pluginy ji obsazují samy). Core sitemapa nepotřebuje žádnou cache/regeneraci
	// — je vždy živá.
	// ------------------------------------------------------------------

	public function sitemap_url(): string {
		return home_url( '/wp-sitemap.xml' );
	}

	/**
	 * @param array<string,\WP_Post_Type> $post_types
	 * @return array<string,\WP_Post_Type>
	 */
	public function filter_sitemap_post_types( array $post_types ): array {
		foreach ( $post_types as $post_type => $post_type_object ) {
			if ( $this->is_post_type_excluded_from_sitemap( $post_type ) ) {
				unset( $post_types[ $post_type ] );
			}
		}

		return $post_types;
	}

	/**
	 * Vyloučí jednotlivé noindex příspěvky (per-post i celý CPT natvrdo) z core
	 * sitemapy — na rozdíl od filter_sitemap_post_types() se týká i CPT, které
	 * "vyloučit ze sitemap" nemají zaškrtnuté, ale mají zaškrtnuté "Skrýt pro vyhledávače".
	 *
	 * @param array<string,mixed> $args
	 */
	public function filter_sitemap_posts_query_args( array $args, string $post_type ): array {
		if ( $this->is_post_type_noindex( $post_type ) ) {
			$args['post__in'] = array( 0 ); // prázdný výsledek, ale bez rozbití WP_Query.

			return $args;
		}

		$meta_query   = $args['meta_query'] ?? array();
		$meta_query[] = array(
			'key'     => self::META_NOINDEX,
			'compare' => 'NOT EXISTS',
		);

		$args['meta_query'] = $meta_query;

		return $args;
	}
}
