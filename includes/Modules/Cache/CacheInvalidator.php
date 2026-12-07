<?php

namespace Smrk\Modules\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Automatický purge při změnách, které mohou ovlivnit frontend. Kde jde
 * spolehlivě dopočítat konkrétní ovlivněnou URL (příspěvek, komentář,
 * reorder), purgneme jen tu — jinak (taxonomie, ACF Options Page) bezpečně
 * celou cache, přesně podle zadání.
 */
class CacheInvalidator {

	/**
	 * Stejný formát jako ReorderModule::TERM_SCOPED_ORDER_META_PREFIX
	 * (soukromá konstanta tamní třídy) — zkopírováno sem záměrně, ať cache
	 * modul nemá tvrdou class-level závislost na Reorder modulu. Pokud se
	 * formát v ReorderModule změní, je potřeba změnit i tady.
	 */
	private const REORDER_TERM_META_PREFIX = '_reorder_term_';

	private CacheModule $cache;

	/**
	 * URL čekající na purge — sloučí se a smažou jednou na konci requestu
	 * (duplikace/hromadné akce jinak spouštěly sken celého cache adresáře
	 * opakovaně, viz #329).
	 *
	 * @var array<string,string>
	 */
	private array $pending_urls = array();

	private bool $shutdown_registered = false;

	public function __construct( CacheModule $cache ) {
		$this->cache = $cache;
	}

	public function register(): void {
		add_action( 'save_post', array( $this, 'on_save_post' ), 10, 2 );
		add_action( 'deleted_post', array( $this, 'on_post_id' ) );
		add_action( 'wp_trash_post', array( $this, 'on_post_id' ) );

		add_action( 'wp_insert_comment', array( $this, 'on_comment_id' ) );
		add_action( 'edit_comment', array( $this, 'on_comment_id' ) );
		add_action( 'transition_comment_status', array( $this, 'on_comment_status_change' ), 10, 3 );

		// Nová/upravená/smazaná taxonomie term ovlivní archiv i všechny
		// příspěvky, co ji mají — přesně dopočítat by bylo drahé a riskantní,
		// bezpečně purgni celou cache.
		add_action( 'created_term', array( $this, 'purge_all' ) );
		add_action( 'edited_term', array( $this, 'purge_all' ) );
		add_action( 'delete_term', array( $this, 'purge_all' ) );

		add_action( 'wp_update_nav_menu', array( $this, 'purge_all' ) );

		// ACF — jedno volání pokrývá jak běžný post-level save, tak Options Page.
		add_action( 'acf/save_post', array( $this, 'on_acf_save_post' ), 20 );

		// Reorder — viz REORDER_TERM_META_PREFIX výše.
		add_action( 'updated_post_meta', array( $this, 'on_post_meta_change' ), 10, 3 );
		add_action( 'added_post_meta', array( $this, 'on_post_meta_change' ), 10, 3 );

		// Veřejné API pro ostatní SMRK pluginy/moduly (Cookies, SEO...)
		// — viz smrk.php / SMRK_Cache.
		add_action( 'smrk_cache_purge', array( $this, 'purge_all' ) );
	}

	public function on_save_post( int $post_id, \WP_Post $post ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! in_array( $post->post_status, array( 'publish', 'trash', 'private' ), true ) ) {
			return; // draft/auto-draft/pending zatím nemá veřejnou URL k purge.
		}

		$this->purge_post( $post_id );
	}

	public function on_post_id( int $post_id ): void {
		$this->purge_post( $post_id );
	}

	public function on_comment_id( $comment_id ): void {
		$comment = get_comment( $comment_id );

		if ( $comment ) {
			$this->purge_post( (int) $comment->comment_post_ID );
		}
	}

	public function on_comment_status_change( $new_status, $old_status, $comment ): void {
		if ( $new_status !== $old_status ) {
			$this->purge_post( (int) $comment->comment_post_ID );
		}
	}

	/**
	 * @param int|string $post_id ACF Options Page nemá numerické ID
	 *                             ("option" nebo vlastní slug stránky).
	 */
	public function on_acf_save_post( $post_id ): void {
		if ( ! is_numeric( $post_id ) ) {
			$this->purge_all();
			return;
		}

		$this->purge_post( (int) $post_id );
	}

	public function on_post_meta_change( $meta_id, $post_id, $meta_key ): void {
		if ( 0 !== strpos( (string) $meta_key, self::REORDER_TERM_META_PREFIX ) ) {
			return;
		}

		$this->purge_post( (int) $post_id );
	}

	public function purge_all(): void {
		$this->cache->purge_all();
	}

	/**
	 * Purgne detail příspěvku + jeho CPT archiv + blog index + homepage —
	 * levné a bezpečnější než jen samotný detail (nový/smazaný příspěvek
	 * mohl měnit i výpisy, kde se objevuje).
	 */
	private function purge_post( int $post_id ): void {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return;
		}

		$this->purge_url_if_set( get_permalink( $post_id ) );
		$this->purge_url_if_set( get_post_type_archive_link( $post->post_type ) );
		$this->purge_url_if_set( get_permalink( (int) get_option( 'page_for_posts' ) ) );
		$this->purge_url_if_set( home_url( '/' ) );
	}

	/**
	 * @param string|false $url
	 */
	private function purge_url_if_set( $url ): void {
		if ( ! is_string( $url ) || '' === $url ) {
			return;
		}

		$this->pending_urls[ $url ] = $url;

		if ( ! $this->shutdown_registered ) {
			$this->shutdown_registered = true;
			add_action( 'shutdown', array( $this, 'flush_pending' ), 0 );
		}
	}

	public function flush_pending(): void {
		if ( ! $this->pending_urls ) {
			return;
		}

		$urls               = array_values( $this->pending_urls );
		$this->pending_urls = array();

		// Odpověď už mohla odejít; neprodlužuj ji čekáním na úklid a nenech ho spadnout na limitu.
		if ( function_exists( 'fastcgi_finish_request' ) && ! wp_doing_cron() ) {
			fastcgi_finish_request();
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged
		}

		$this->cache->purge_urls( $urls );
	}
}
