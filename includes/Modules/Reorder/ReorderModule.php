<?php

namespace Smrk\Modules\Reorder;

use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;
use Smrk\Support\Vite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ruční řazení přetažením — vlastní dedikovaná stránka "Pořadí" pro každý
 * zapnutý CPT (plochý seznam, nativní menu_order) i taxonomii (vnořený strom,
 * term meta _smrk_term_order + skutečný parent pro re-parenting).
 *
 * Mimoto se stejné pořadí promítá i do běžných edit.php/edit-tags.php seznamů
 * (viz filter_admin_post_query/filter_admin_term_query) — to je jen bonus,
 * hlavní UI pro přetahování je ale vlastní "Pořadí" stránka.
 */
class ReorderModule extends AbstractModule {

	private const TERM_ORDER_META_KEY = '_smrk_term_order';

	/**
	 * Formát `_reorder_term_{taxonomie}_{slug termu}` schválně kopíruje plugin
	 * Reorder by Term (doplněk k Metronet Reorder Posts) — weby, které z něj
	 * přecházejí, si tak zachovají existující pořadí beze změny, a stejná
	 * query funguje beze změny na obou pluginech.
	 */
	private const TERM_SCOPED_ORDER_META_PREFIX = '_reorder_term_';

	/**
	 * Interní taxonomie, které nedává smysl nabízet (nejsou to "obsahové" seznamy) —
	 * core menu/formát/odkazy a interní taxonomie blokových témat (site editor).
	 */
	private const EXCLUDED_TAXONOMIES = array(
		'post_format',
		'nav_menu',
		'link_category',
		'wp_theme',
		'wp_template_part_area',
		'wp_pattern_category',
	);

	/**
	 * Interní CPT, které nedává smysl nabízet — nejsou to "obsahové" typy k řazení,
	 * ale buď WP core/editor interní úložiště (bloková témata, site editor), nebo
	 * ACF PRO (6.1+) vlastní admin CPT pro no-code builder polí/typů obsahu/taxonomií/
	 * options stránek (to je nastavení ACF, ne obsah webu).
	 */
	private const EXCLUDED_POST_TYPES = array(
		'attachment',
		'page',
		'wp_block',
		'wp_navigation',
		'wp_template',
		'wp_template_part',
		'wp_global_styles',
		'wp_font_family',
		'wp_font_face',
		'acf-field-group',
		'acf-post-type',
		'acf-taxonomy',
		'acf-ui-options-page',
	);

	private const PER_PAGE_OPTIONS = array( 20, 50, 100, 200 );
	private const DEFAULT_PER_PAGE = 50;

	public function slug(): string {
		return 'reorder';
	}

	public function label(): string {
		return __( 'Řazení', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Ruční řazení příspěvků a vlastních CPT přetažením.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Řazení', 'smrk-toolkit' );
	}

	public function register(): void {
		add_action( 'pre_get_posts', array( $this, 'filter_admin_post_query' ) );
		add_action( 'pre_get_terms', array( $this, 'filter_admin_term_query' ) );
		add_filter( 'terms_clauses', array( $this, 'filter_admin_term_clauses' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_smrk_reorder_posts', array( $this, 'handle_ajax_reorder_posts' ) );
		add_action( 'wp_ajax_smrk_reorder_terms_tree', array( $this, 'handle_ajax_reorder_terms_tree' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );
		add_action( 'admin_menu', array( $this, 'register_order_links' ), 999 );
	}

	public function conflicts(): array {
		return array(
			array(
				'label'  => 'Intuitive Custom Post Order',
				'active' => Conflicts::plugin_active( 'intuitive-custom-post-order/intuitive-custom-post-order.php' ),
			),
			array(
				'label'  => 'Simple Page Ordering',
				'active' => Conflicts::plugin_active( 'simple-page-ordering/simple-page-ordering.php' ),
			),
			array(
				'label'  => 'Reorder Posts (Metronet)',
				'active' => Conflicts::plugin_active( 'metronet-reorder-posts/index.php' ),
			),
			array(
				'label'  => 'Reorder by Term',
				'active' => Conflicts::plugin_active( 'reorder-by-term/reorder-by-term.php' ),
			),
		);
	}

	// ------------------------------------------------------------------
	// Bonus: stejné řazení i v běžných edit.php/edit-tags.php seznamech
	// ------------------------------------------------------------------

	public function filter_admin_post_query( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		// is_admin() je pravdivé i tam, kde wp-admin/includes/screen.php (a
		// tedy get_current_screen()) vůbec není načtené — typicky WP-CLI
		// (aktivace modulu odsud spouští backfill, který skrz pre_get_posts
		// projde právě tudy) nebo admin-ajax.php. Bez guardu fatal error.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || 'edit' !== $screen->base ) {
			return;
		}

		$post_type = $query->get( 'post_type' );

		if ( ! $post_type || ! $this->is_post_type_enabled( $post_type ) ) {
			return;
		}

		if ( ! $query->get( 'orderby' ) ) {
			$query->set( 'orderby', 'menu_order title' );
			$query->set( 'order', 'ASC' );
		}
	}

	public function filter_admin_term_query( \WP_Term_Query $query ): void {
		if ( ! is_admin() ) {
			return;
		}

		// Viz komentář u filter_admin_post_query() — get_current_screen()
		// nemusí existovat i když is_admin() vrací true.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || 'edit-tags' !== $screen->base ) {
			return;
		}

		$taxonomies = (array) ( $query->query_vars['taxonomy'] ?? array() );
		$taxonomy   = reset( $taxonomies );

		if ( ! $taxonomy || ! $this->is_taxonomy_enabled( $taxonomy ) ) {
			return;
		}

		$orderby = $query->query_vars['orderby'] ?? '';

		// 'name' je výchozí orderby WP_Terms_List_Table — pokud uživatel neklikl na
		// jiný sloupec, přebereme řazení my. Jakýkoliv jiný explicitní orderby necháme být.
		if ( '' === $orderby || 'name' === $orderby ) {
			// WP_Term_Query si $this->meta_query postaví ještě před tím, než se v téže
			// metodě zpracuje 'orderby' (teprve pak meta_query reparsuje z pozměněných
			// query_vars) — nastavení orderby=meta_value_num tady proto na výsledné
			// řazení nemá vliv. Místo toho jen označíme query a JOIN/ORDER BY doděláme
			// sami přes terms_clauses, který běží až po sestavení všech SQL kusů.
			$query->query_vars['smrk_reorder_terms'] = true;
			$query->query_vars['order']              = 'ASC';
		}
	}

	/**
	 * @param array<string,string> $clauses
	 * @param string[]             $taxonomies
	 * @param array<string,mixed>  $args
	 * @return array<string,string>
	 */
	public function filter_admin_term_clauses( array $clauses, array $taxonomies, array $args ): array {
		if ( empty( $args['smrk_reorder_terms'] ) ) {
			return $clauses;
		}

		global $wpdb;

		$clauses['join']   .= $wpdb->prepare(
			" LEFT JOIN {$wpdb->termmeta} AS smrk_order ON smrk_order.term_id = t.term_id AND smrk_order.meta_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			self::TERM_ORDER_META_KEY
		);
		$clauses['orderby'] = 'ORDER BY (smrk_order.meta_value+0)';

		return $clauses;
	}

	// ------------------------------------------------------------------
	// Vzorové query pro vývojáře — volané přímo z view šablon, úplně dole na stránce
	// ------------------------------------------------------------------

	public function render_posts_query_example( string $post_type ): void {
		if ( ! $this->is_developer_mode() ) {
			return;
		}

		$this->render_query_example_box(
			__( 'Tento CPT se řadí podle nativního sloupce menu_order:', 'smrk-toolkit' ),
			sprintf(
				"\$posts = get_posts( array(\n\t'post_type' => '%s',\n\t'orderby'   => 'menu_order',\n\t'order'     => 'ASC',\n) );",
				$post_type
			)
		);
	}

	public function render_terms_query_example( string $taxonomy ): void {
		if ( ! $this->is_developer_mode() ) {
			return;
		}

		$this->render_query_example_box(
			__( 'Tahle taxonomie nemá nativní pořadí — SMRK ho ukládá do term meta, query proto musí obsahovat orderby=meta_value_num:', 'smrk-toolkit' ),
			sprintf(
				"\$terms = get_terms( array(\n\t'taxonomy'   => '%s',\n\t'hide_empty' => false,\n\t'meta_key'   => '%s',\n\t'orderby'    => 'meta_value_num',\n\t'order'      => 'ASC',\n) );",
				$taxonomy,
				self::TERM_ORDER_META_KEY
			)
		);

		// Jeden příspěvek může být zároveň ve víc termech téhle taxonomie, takže
		// pořadí "uvnitř kategorie" nejde uložit jedním univerzálním číslem na
		// příspěvek — meta klíč proto obsahuje taxonomii i slug konkrétní kategorie
		// (formát shodný s pluginem Reorder by Term, viz "Řazení příspěvků" u termu níže).
		$this->render_query_example_box(
			__( 'Pořadí příspěvků uvnitř konkrétní kategorie — u termu níže klikni na „Řazení příspěvků“, nebo v menu na „Pořadí“ a vyber taxonomii. Meta klíč (kompatibilní s pluginem Reorder by Term):', 'smrk-toolkit' ),
			sprintf(
				"\$term_slug = 'nazev-kategorie'; // uprav podle konkrétní kategorie\n\$posts = get_posts( array(\n\t'post_type'   => 'tvuj_cpt',\n\t'tax_query'   => array(\n\t\tarray(\n\t\t\t'taxonomy' => '%1\$s',\n\t\t\t'field'    => 'slug',\n\t\t\t'terms'    => \$term_slug,\n\t\t),\n\t),\n\t'meta_key' => '%2\$s' . \$term_slug,\n\t'orderby'  => 'meta_value_num title',\n\t'order'    => 'ASC',\n) );",
				$taxonomy,
				self::TERM_SCOPED_ORDER_META_PREFIX . $taxonomy . '_'
			)
		);
	}

	/**
	 * Stejný formát query jako doplněk Reorder by Term (viz TERM_SCOPED_ORDER_META_PREFIX) —
	 * zobrazí se na stránce Pořadí, když je otevřená pro konkrétní term.
	 */
	public function render_term_scoped_query_example( string $post_type, string $taxonomy, string $term_slug ): void {
		if ( ! $this->is_developer_mode() ) {
			return;
		}

		$this->render_query_example_box(
			__( 'Pořadí je uložené v postmeta kompatibilním s pluginem Reorder by Term — stejná query funguje na obou:', 'smrk-toolkit' ),
			sprintf(
				"\$query = array(\n\t'orderby'        => 'meta_value_num title',\n\t'order'          => 'ASC',\n\t'post_status'    => 'publish',\n\t'post_type'      => '%s',\n\t'meta_key'       => '%s',\n\t'posts_per_page' => 50,\n);\n\$posts = get_posts( \$query );",
				$post_type,
				$this->term_order_meta_key( $taxonomy, $term_slug )
			)
		);
	}

	private function render_query_example_box( string $intro, string $code ): void {
		?>
		<div class="smrk-dev-query-box">
			<p><strong><?php esc_html_e( 'SMRK — vzorové query (vývojářský mód):', 'smrk-toolkit' ); ?></strong> <?php echo esc_html( $intro ); ?></p>
			<pre><?php echo esc_html( $code ); ?></pre>
		</div>
		<?php
	}

	// ------------------------------------------------------------------
	// JS + AJAX
	// ------------------------------------------------------------------

	public function enqueue_assets( string $hook ): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( str_starts_with( $page, 'smrk-reorder-posts-' ) ) {
			$post_type = substr( $page, strlen( 'smrk-reorder-posts-' ) );

			if ( $this->is_post_type_enabled( $post_type ) ) {
				$config = array(
					'mode'     => 'post',
					'postType' => $post_type,
				);

				$term_context = $this->resolve_term_context( $post_type );

				if ( $term_context ) {
					$config['taxonomy'] = $term_context['taxonomy'];
					$config['term']     = $term_context['term']->slug;
				}

				$this->enqueue_reorder_script( $config );
			}

			return;
		}

		if ( str_starts_with( $page, 'smrk-reorder-terms-' ) ) {
			$taxonomy = substr( $page, strlen( 'smrk-reorder-terms-' ) );

			if ( $this->is_taxonomy_enabled( $taxonomy ) ) {
				$this->enqueue_reorder_script(
					array(
						'mode'     => 'term',
						'taxonomy' => $taxonomy,
					)
				);
			}
		}
	}

	private function enqueue_reorder_script( array $config ): void {
		Vite::enqueue( 'resources/js/reorder.js', 'smrk-reorder', array( 'jquery', 'jquery-ui-sortable' ) );

		wp_add_inline_script(
			'smrk-reorder',
			'window.smrkReorder = ' . wp_json_encode(
				array_merge(
					array(
						'ajaxUrl' => admin_url( 'admin-ajax.php' ),
						'nonce'   => wp_create_nonce( 'smrk_reorder' ),
					),
					$config
				)
			) . ';',
			'before'
		);
	}

	public function handle_ajax_reorder_posts(): void {
		check_ajax_referer( 'smrk_reorder', 'nonce' );

		$post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';

		if ( ! $post_type || ! $this->is_post_type_enabled( $post_type ) ) {
			wp_send_json_error( 'invalid_post_type', 400 );
		}

		$post_type_object = get_post_type_object( $post_type );

		if ( ! $post_type_object || ! current_user_can( $post_type_object->cap->edit_posts ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}

		$order = isset( $_POST['order'] ) && is_array( $_POST['order'] ) ? array_map( 'absint', wp_unslash( $_POST['order'] ) ) : array();

		// Řazení uvnitř konkrétního termu (taxonomy+term v payloadu) — meta klíč si
		// sestavíme sami ze server-side ověřené taxonomie/termu, nikdy z klienta
		// přímo, ať nejde zapsat libovolný postmeta klíč.
		$taxonomy  = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		$term_slug = isset( $_POST['term'] ) ? sanitize_title( wp_unslash( $_POST['term'] ) ) : '';

		if ( $taxonomy && $term_slug && $this->is_taxonomy_enabled( $taxonomy ) && in_array( $taxonomy, get_object_taxonomies( $post_type ), true ) ) {
			$term = get_term_by( 'slug', $term_slug, $taxonomy );

			if ( ! $term || is_wp_error( $term ) ) {
				wp_send_json_error( 'invalid_term', 400 );
			}

			$meta_key = $this->term_order_meta_key( $taxonomy, $term_slug );
			// Seznam je stránkovaný i uvnitř termu — offset posune přiřazované indexy,
			// ať položky na jiných stránkách výpisu nepřepíšou.
			$term_offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;

			$this->backfill_term_scoped_order( $post_type, $taxonomy, $term, $meta_key );

			foreach ( $order as $index => $post_id ) {
				if ( $post_type !== get_post_type( $post_id ) || ! has_term( $term->term_id, $taxonomy, $post_id ) ) {
					continue; // obrana proti podvrženému ID mimo daný post type/term.
				}

				update_post_meta( $post_id, $meta_key, $term_offset + $index );
			}

			wp_send_json_success();
		}

		// Seznam je stránkovaný — offset posune přiřazovaná menu_order čísla, ať se
		// položky na jiných stránkách výpisu nepřepíšou.
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;

		foreach ( $order as $index => $post_id ) {
			if ( $post_type !== get_post_type( $post_id ) ) {
				continue; // obrana proti podvrženému ID mimo daný post type.
			}

			wp_update_post(
				array(
					'ID'         => $post_id,
					'menu_order' => $offset + $index,
				)
			);
		}

		wp_send_json_success();
	}

	public function handle_ajax_reorder_terms_tree(): void {
		check_ajax_referer( 'smrk_reorder', 'nonce' );

		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';

		if ( ! $taxonomy || ! $this->is_taxonomy_enabled( $taxonomy ) ) {
			wp_send_json_error( 'invalid_taxonomy', 400 );
		}

		$tax_object = get_taxonomy( $taxonomy );

		if ( ! $tax_object || ! current_user_can( $tax_object->cap->manage_terms ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}

		$tree = isset( $_POST['tree'] ) && is_array( $_POST['tree'] ) ? self::sanitize_term_tree( wp_unslash( $_POST['tree'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitizuje sanitize_term_tree()

		$counter = 0;
		$this->persist_term_tree( $tree, $taxonomy, 0, $counter );

		wp_send_json_success();
	}

	/**
	 * Odeslaný strom převede na čistou strukturu [ ['id' => int, 'children' => [...]], ... ]
	 * — jiné klíče zahodí, ID projdou absint(), hloubka je omezená.
	 *
	 * @param array<mixed> $nodes
	 * @return array<int,array{id:int,children:array<mixed>}>
	 */
	private static function sanitize_term_tree( array $nodes, int $depth = 0 ): array {
		$clean = array();

		if ( $depth > 50 ) {
			return $clean;
		}

		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}

			$term_id = isset( $node['id'] ) && is_scalar( $node['id'] ) ? absint( $node['id'] ) : 0;

			if ( ! $term_id ) {
				continue;
			}

			$clean[] = array(
				'id'       => $term_id,
				'children' => isset( $node['children'] ) && is_array( $node['children'] ) ? self::sanitize_term_tree( $node['children'], $depth + 1 ) : array(),
			);
		}

		return $clean;
	}

	/**
	 * Rekurzivně projde odeslaný strom (jen viditelná/stránkovaná část stromu —
	 * termy na jiných stránkách výpisu zůstávají nedotčené) a uloží pořadí i
	 * případnou změnu nadřazeného termu.
	 *
	 * @param array<int,array{id?:mixed,children?:mixed}> $nodes
	 */
	private function persist_term_tree( array $nodes, string $taxonomy, int $parent_id, int &$counter ): void {
		foreach ( $nodes as $node ) {
			$term_id = isset( $node['id'] ) ? absint( $node['id'] ) : 0;

			if ( ! $term_id ) {
				continue;
			}

			$term = get_term( $term_id, $taxonomy );

			if ( ! $term || is_wp_error( $term ) ) {
				continue; // obrana proti podvrženému/cizímu ID.
			}

			if ( (int) $term->parent !== $parent_id ) {
				wp_update_term( $term_id, $taxonomy, array( 'parent' => $parent_id ) );
			}

			update_term_meta( $term_id, self::TERM_ORDER_META_KEY, $counter++ );

			$children = isset( $node['children'] ) && is_array( $node['children'] ) ? $node['children'] : array();
			$this->persist_term_tree( $children, $taxonomy, $term_id, $counter );
		}
	}

	// ------------------------------------------------------------------
	// "Pořadí" odkazy v menu + samotné stránky
	// ------------------------------------------------------------------

	public function register_order_links(): void {
		// "Pořadí" (posty, menu_order + volitelně podle taxonomie) a "Pořadí
		// kategorií" (termy, strom) mají jasně odlišené názvy, takže obě položky
		// klidně existují vedle sebe ve stejném menu bez matoucí duplicity.
		$active_taxonomies_by_parent = array();
		foreach ( $this->eligible_taxonomies() as $taxonomy => $tax_object ) {
			if ( ! $this->is_taxonomy_enabled( $taxonomy ) ) {
				continue;
			}

			$active_taxonomies_by_parent[ $this->taxonomy_parent_slug( $taxonomy ) ][] = $taxonomy;
		}

		foreach ( $this->eligible_post_types() as $post_type => $post_type_object ) {
			if ( ! $this->is_post_type_enabled( $post_type ) ) {
				continue;
			}

			$parent_slug = 'post' === $post_type ? 'edit.php' : 'edit.php?post_type=' . $post_type;

			add_submenu_page(
				$parent_slug,
				__( 'Pořadí', 'smrk-toolkit' ),
				__( 'Pořadí', 'smrk-toolkit' ),
				$post_type_object->cap->edit_posts,
				$this->post_type_order_slug( $post_type ),
				function () use ( $post_type ) {
					$this->render_posts_reorder_page( $post_type );
				}
			);

			add_filter(
				'views_edit-' . $post_type,
				function ( array $views ) use ( $post_type ): array {
					return $this->add_order_view_link( $views, $post_type );
				}
			);
		}

		foreach ( $this->eligible_taxonomies() as $taxonomy => $tax_object ) {
			if ( ! $this->is_taxonomy_enabled( $taxonomy ) ) {
				continue;
			}

			$parent_slug = $this->taxonomy_parent_slug( $taxonomy );
			$siblings    = $active_taxonomies_by_parent[ $parent_slug ] ?? array();

			$label = count( $siblings ) > 1
				? sprintf( /* translators: %s: taxonomy label */ __( 'Pořadí kategorií: %s', 'smrk-toolkit' ), $tax_object->labels->name )
				: __( 'Pořadí kategorií', 'smrk-toolkit' );

			add_submenu_page(
				$parent_slug,
				$label,
				$label,
				$tax_object->cap->manage_terms,
				$this->taxonomy_order_slug( $taxonomy ),
				function () use ( $taxonomy ) {
					$this->render_terms_reorder_page( $taxonomy );
				}
			);
		}
	}

	/**
	 * Odkaz "Pořadí" do řádku filtrů (Vše/Publikováno/...) nad seznamem v edit.php —
	 * stejné místo, odkud se dá přepínat i na Koš, jen bez počtu v závorce (není
	 * to filtr, jen zkratka na stránku Pořadí).
	 *
	 * @param array<string,string> $views
	 * @return array<string,string>
	 */
	private function add_order_view_link( array $views, string $post_type ): array {
		$views['smrk_reorder'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $this->post_type_order_url( $post_type ) ),
			esc_html__( 'Pořadí', 'smrk-toolkit' )
		);

		return $views;
	}

	public function post_type_order_slug( string $post_type ): string {
		return 'smrk-reorder-posts-' . $post_type;
	}

	public function taxonomy_order_slug( string $taxonomy ): string {
		return 'smrk-reorder-terms-' . $taxonomy;
	}

	/**
	 * URL musí mít stejný tvar (edit.php?post_type=X&page=Y), jaký WP použije pro
	 * odkaz v samotném submenu — jinak WP admin nepozná, že je stránka "aktivní"
	 * (tučné zvýraznění v levém menu), i když se otevře správný obsah.
	 */
	public function post_type_order_url( string $post_type ): string {
		$parent_slug = 'post' === $post_type ? 'edit.php' : 'edit.php?post_type=' . $post_type;

		return $this->submenu_url( $parent_slug, $this->post_type_order_slug( $post_type ) );
	}

	public function taxonomy_order_url( string $taxonomy ): string {
		return $this->submenu_url( $this->taxonomy_parent_slug( $taxonomy ), $this->taxonomy_order_slug( $taxonomy ) );
	}

	private function submenu_url( string $parent_slug, string $page_slug ): string {
		$separator = str_contains( $parent_slug, '?' ) ? '&' : '?';

		return admin_url( $parent_slug . $separator . 'page=' . $page_slug );
	}

	private function taxonomy_parent_slug( string $taxonomy ): string {
		$tax_object  = get_taxonomy( $taxonomy );
		$object_type = $tax_object->object_type[0] ?? 'post';

		return 'post' === $object_type ? 'edit.php' : 'edit.php?post_type=' . $object_type;
	}

	private function requested_per_page(): int {
		$per_page = isset( $_GET['smrk_per_page'] ) ? absint( $_GET['smrk_per_page'] ) : self::DEFAULT_PER_PAGE; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return in_array( $per_page, self::PER_PAGE_OPTIONS, true ) ? $per_page : self::DEFAULT_PER_PAGE;
	}

	private function requested_paged(): int {
		return isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	public function render_posts_reorder_page( string $post_type ): void {
		$post_type_object = get_post_type_object( $post_type );

		if ( ! $post_type_object || ! $this->is_post_type_enabled( $post_type ) ) {
			wp_die( esc_html__( 'Neplatné CPT.', 'smrk-toolkit' ) );
		}

		$per_page              = $this->requested_per_page();
		$available_taxonomies  = $this->post_type_order_taxonomies( $post_type );
		$selected_taxonomy     = '';

		if ( isset( $_GET['smrk_taxonomy'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$candidate = sanitize_key( wp_unslash( $_GET['smrk_taxonomy'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( isset( $available_taxonomies[ $candidate ] ) ) {
				$selected_taxonomy = $candidate;
			}
		}

		$term_context = $this->resolve_term_context( $post_type );
		$page_roots          = array();
		$children_by_parent  = array();
		$posts               = array();

		if ( $term_context ) {
			// Režim "jeden konkrétní term" — deep-link z tlačítka "Řazení příspěvků".
			$mode     = 'term';
			$taxonomy = $term_context['taxonomy'];
			$term     = $term_context['term'];
			$meta_key = $this->term_order_meta_key( $taxonomy, $term->slug );

			$all_ids = $this->term_scoped_post_ids( $post_type, $taxonomy, $term, $meta_key );

			$total       = count( $all_ids );
			$total_pages = (int) max( 1, ceil( $total / $per_page ) );
			$paged       = min( $this->requested_paged(), $total_pages );
			$offset      = ( $paged - 1 ) * $per_page;
			$page_ids    = array_slice( $all_ids, $offset, $per_page );

			$posts = $page_ids ? get_posts(
				array(
					'post_type'      => $post_type,
					'post__in'       => $page_ids,
					'orderby'        => 'post__in',
					'posts_per_page' => -1,
					'post_status'    => 'any',
				)
			) : array();
		} elseif ( $selected_taxonomy ) {
			// Režim "celá taxonomie" — accordion všech termů, uvnitř řazení příspěvků.
			$mode     = 'accordion';
			$taxonomy = $selected_taxonomy;

			$all_terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );

			if ( is_wp_error( $all_terms ) ) {
				$all_terms = array();
			}

			foreach ( $all_terms as $t ) {
				$children_by_parent[ (int) $t->parent ][] = $t;
			}

			foreach ( $children_by_parent as &$group ) {
				usort(
					$group,
					function ( $a, $b ) {
						$order_a = get_term_meta( $a->term_id, self::TERM_ORDER_META_KEY, true );
						$order_b = get_term_meta( $b->term_id, self::TERM_ORDER_META_KEY, true );
						$order_a = '' === $order_a ? PHP_INT_MAX : (int) $order_a;
						$order_b = '' === $order_b ? PHP_INT_MAX : (int) $order_b;

						return $order_a <=> $order_b ?: strcasecmp( $a->name, $b->name );
					}
				);
			}
			unset( $group );

			$roots       = $children_by_parent[0] ?? array();
			$total       = count( $roots );
			$total_pages = (int) max( 1, ceil( $total / $per_page ) );
			$paged       = min( $this->requested_paged(), $total_pages );
			$offset      = ( $paged - 1 ) * $per_page;
			$page_roots  = array_slice( $roots, $offset, $per_page );
		} else {
			// Výchozí režim — plochý seznam, nativní menu_order.
			$mode = 'flat';

			$all_ids = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'any',
					'orderby'        => 'menu_order title',
					'order'          => 'ASC',
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);

			$total       = count( $all_ids );
			$total_pages = (int) max( 1, ceil( $total / $per_page ) );
			$paged       = min( $this->requested_paged(), $total_pages );
			$offset      = ( $paged - 1 ) * $per_page;
			$page_ids    = array_slice( $all_ids, $offset, $per_page );

			$posts = $page_ids ? get_posts(
				array(
					'post_type'      => $post_type,
					'post__in'       => $page_ids,
					'orderby'        => 'post__in',
					'posts_per_page' => -1,
					'post_status'    => 'any',
				)
			) : array();
		}

		$module           = $this;
		$per_page_options = self::PER_PAGE_OPTIONS;

		include SMRK_PLUGIN_DIR . 'includes/Modules/Reorder/views/reorder-posts.php';
	}

	/**
	 * Jen výběr zobrazení (který term se má řadit) — nic nezapisuje, proto bez
	 * nonce. Zápis pořadí jde výhradně přes AJAX s nonce a kontrolou oprávnění.
	 *
	 * @return array{taxonomy:string,term:\WP_Term}|null
	 */
	private function resolve_term_context( string $post_type ): ?array {
		if ( ! isset( $_GET['smrk_taxonomy'], $_GET['smrk_term'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return null;
		}

		$taxonomy = sanitize_key( wp_unslash( $_GET['smrk_taxonomy'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $this->is_taxonomy_enabled( $taxonomy ) || ! in_array( $taxonomy, get_object_taxonomies( $post_type ), true ) ) {
			return null;
		}

		$term_slug = sanitize_title( wp_unslash( $_GET['smrk_term'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$term      = get_term_by( 'slug', $term_slug, $taxonomy );

		if ( ! $term || is_wp_error( $term ) ) {
			return null;
		}

		return array( 'taxonomy' => $taxonomy, 'term' => $term );
	}

	/**
	 * Formát shodný s pluginem Reorder by Term — viz TERM_SCOPED_ORDER_META_PREFIX.
	 */
	public function term_order_meta_key( string $taxonomy, string $term_slug ): string {
		return self::TERM_SCOPED_ORDER_META_PREFIX . $taxonomy . '_' . $term_slug;
	}

	/**
	 * ID příspěvků termu v uloženém pořadí — jen čtení. orderby=meta_value_num
	 * vynechá příspěvky bez meta hodnoty (implicitní INNER JOIN), takže ty se
	 * připojí na konec ve stejném pořadí, v jakém jim ho při uložení doplní
	 * backfill_term_scoped_order().
	 *
	 * @return int[]
	 */
	private function term_scoped_post_ids( string $post_type, string $taxonomy, \WP_Term $term, string $meta_key ): array {
		$ordered_ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'tax_query'      => array( array( 'taxonomy' => $taxonomy, 'terms' => $term->term_id ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				'meta_key'       => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'        => 'meta_value_num title',
				'order'          => 'ASC',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		return array_merge( $ordered_ids, $this->term_posts_without_order( $post_type, $taxonomy, $term, $meta_key ) );
	}

	/**
	 * @return int[]
	 */
	private function term_posts_without_order( string $post_type, string $taxonomy, \WP_Term $term, string $meta_key ): array {
		return get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'tax_query'      => array( array( 'taxonomy' => $taxonomy, 'terms' => $term->term_id ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				'meta_query'     => array( array( 'key' => $meta_key, 'compare' => 'NOT EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
	}

	/**
	 * Doplní pořadí příspěvkům termu, které ho ještě nemají, ať se neztratí
	 * z výpisů přes orderby=meta_value_num. Pokračuje se od nejvyšší dosavadní
	 * hodnoty, ne od nuly. Zapisuje — volá se jen z handle_ajax_reorder_posts()
	 * po ověření nonce a oprávnění, nikdy při zobrazení stránky (GET).
	 */
	private function backfill_term_scoped_order( string $post_type, string $taxonomy, \WP_Term $term, string $meta_key ): void {
		$missing_ids = $this->term_posts_without_order( $post_type, $taxonomy, $term, $meta_key );

		if ( ! $missing_ids ) {
			return;
		}

		global $wpdb;
		$max = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(CAST(meta_value AS SIGNED)) FROM {$wpdb->postmeta} WHERE meta_key = %s", $meta_key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$next = null === $max ? 0 : ( (int) $max + 1 );

		foreach ( $missing_ids as $post_id ) {
			update_post_meta( $post_id, $meta_key, $next++ );
		}
	}

	public function render_terms_reorder_page( string $taxonomy ): void {
		$tax_object = get_taxonomy( $taxonomy );

		if ( ! $tax_object || ! $this->is_taxonomy_enabled( $taxonomy ) ) {
			wp_die( esc_html__( 'Neplatná taxonomie.', 'smrk-toolkit' ) );
		}

		$per_page = $this->requested_per_page();

		$all_terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );

		if ( is_wp_error( $all_terms ) ) {
			$all_terms = array();
		}

		$children_by_parent = array();
		foreach ( $all_terms as $term ) {
			$children_by_parent[ (int) $term->parent ][] = $term;
		}

		foreach ( $children_by_parent as &$group ) {
			usort(
				$group,
				function ( $a, $b ) {
					$order_a = get_term_meta( $a->term_id, self::TERM_ORDER_META_KEY, true );
					$order_b = get_term_meta( $b->term_id, self::TERM_ORDER_META_KEY, true );
					$order_a = '' === $order_a ? PHP_INT_MAX : (int) $order_a;
					$order_b = '' === $order_b ? PHP_INT_MAX : (int) $order_b;

					return $order_a <=> $order_b ?: strcasecmp( $a->name, $b->name );
				}
			);
		}
		unset( $group );

		$roots       = $children_by_parent[0] ?? array();
		$total       = count( $roots );
		$total_pages = (int) max( 1, ceil( $total / $per_page ) );
		$paged       = min( $this->requested_paged(), $total_pages );
		$offset      = ( $paged - 1 ) * $per_page;
		$page_roots  = array_slice( $roots, $offset, $per_page );

		$module           = $this;
		$per_page_options = self::PER_PAGE_OPTIONS;

		include SMRK_PLUGIN_DIR . 'includes/Modules/Reorder/views/reorder-terms.php';
	}

	/**
	 * Rekurzivně vykreslí vnořený strom termů — volané z reorder-terms.php.
	 *
	 * @param \WP_Term[]               $nodes
	 * @param array<int,\WP_Term[]>    $children_by_parent
	 */
	public function render_term_tree_nodes( array $nodes, array $children_by_parent, int $parent_id ): void {
		// Kořenová úroveň (parent_id 0) je vždy vidět. Vnořené seznamy s dětmi jsou
		// defaultně sbalené (accordion) — prázdné vnořené seznamy schované nejsou,
		// aby zůstaly použitelné jako drop-zóna při přetažení (viz JS refreshToggles).
		$hidden = 0 !== $parent_id && ! empty( $nodes );
		?>
		<ul class="smrk-term-children" data-parent="<?php echo esc_attr( (string) $parent_id ); ?>"<?php echo $hidden ? ' style="display:none"' : ''; ?>>
			<?php
			foreach ( $nodes as $term ) :
				$child_nodes = $children_by_parent[ $term->term_id ] ?? array();
				?>
				<li data-id="<?php echo esc_attr( (string) $term->term_id ); ?>" class="smrk-reorder-item">
					<div class="smrk-reorder-row">
						<?php if ( $child_nodes ) : ?>
							<button type="button" class="smrk-toggle is-collapsed" aria-expanded="false" title="<?php esc_attr_e( 'Sbalit/rozbalit podřazené termy', 'smrk-toolkit' ); ?>">
								<span class="dashicons dashicons-arrow-down-alt2"></span>
							</button>
						<?php else : ?>
							<span class="smrk-toggle-spacer"></span>
						<?php endif; ?>
						<span class="smrk-reorder-handle dashicons dashicons-menu" title="<?php esc_attr_e( 'Přetáhnout', 'smrk-toolkit' ); ?>"></span>
						<span class="smrk-reorder-title"><?php echo esc_html( $term->name ); ?></span>
						<span class="smrk-reorder-count">(<?php echo esc_html( (string) $term->count ); ?>)</span>
						<span class="smrk-reorder-arrows">
							<?php if ( $term->count > 0 && $this->term_posts_order_url( $term ) ) : ?>
								<a class="button" href="<?php echo esc_url( $this->term_posts_order_url( $term ) ); ?>"><?php esc_html_e( 'Řazení příspěvků', 'smrk-toolkit' ); ?></a>
							<?php endif; ?>
							<button type="button" class="button smrk-move-up" title="<?php esc_attr_e( 'Nahoru', 'smrk-toolkit' ); ?>">&uarr;</button>
							<button type="button" class="button smrk-move-down" title="<?php esc_attr_e( 'Dolů', 'smrk-toolkit' ); ?>">&darr;</button>
						</span>
					</div>
					<?php
					// Vždy vykreslit vnořený seznam (i prázdný) — jinak by nešlo přetažením
					// udělat dítětem termu, který zatím žádné děti nemá (viz JS makeSortable/connectWith).
					$this->render_term_tree_nodes( $child_nodes, $children_by_parent, $term->term_id );
					?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Odkaz "Řazení příspěvků" u termu — jen pokud je pro primární post_type
	 * téhle taxonomie taky zapnuté řazení (stejná podmínka jako u doplňku
	 * Reorder by Term, který vyžaduje aktivní Reorder Posts pro daný CPT).
	 */
	private function term_posts_order_url( \WP_Term $term ): ?string {
		$tax_object = get_taxonomy( $term->taxonomy );
		$post_type  = $tax_object->object_type[0] ?? '';

		if ( ! $post_type || ! $this->is_post_type_enabled( $post_type ) ) {
			return null;
		}

		return add_query_arg(
			array(
				'smrk_taxonomy' => $term->taxonomy,
				'smrk_term'     => $term->slug,
			),
			$this->post_type_order_url( $post_type )
		);
	}

	// ------------------------------------------------------------------
	// Sdílené vykreslení řádku příspěvku (plochý seznam i accordion podle termu)
	// ------------------------------------------------------------------

	public function render_post_item( \WP_Post $post, string $post_type ): void {
		$show_thumbnail     = $this->post_type_shows_thumbnail( $post_type );
		$meta_fields        = $this->post_type_meta_fields( $post_type );
		$display_taxonomies = $this->post_type_display_taxonomies( $post_type );
		?>
		<li data-id="<?php echo esc_attr( (string) $post->ID ); ?>" class="smrk-reorder-item">
			<div class="smrk-reorder-row">
				<span class="smrk-reorder-handle dashicons dashicons-menu" title="<?php esc_attr_e( 'Přetáhnout', 'smrk-toolkit' ); ?>"></span>
				<?php if ( $show_thumbnail ) : ?>
					<span class="smrk-reorder-thumb">
						<?php if ( has_post_thumbnail( $post ) ) : ?>
							<?php echo wp_kses_post( get_the_post_thumbnail( $post, array( 32, 32 ) ) ); ?>
						<?php endif; ?>
					</span>
				<?php endif; ?>
				<span class="smrk-reorder-title">
					<?php echo esc_html( get_the_title( $post ) ? get_the_title( $post ) : __( '(bez názvu)', 'smrk-toolkit' ) ); ?>
					<?php if ( 'publish' !== $post->post_status ) : ?>
						<?php $status_object = get_post_status_object( $post->post_status ); ?>
						<em class="smrk-reorder-status">— <?php echo esc_html( $status_object ? $status_object->label : $post->post_status ); ?></em>
					<?php endif; ?>
					<?php if ( $meta_fields || $display_taxonomies ) : ?>
						<?php
						$parts = array();
						foreach ( $meta_fields as $key ) {
							$value = get_post_meta( $post->ID, $key, true );

							if ( '' === $value || is_array( $value ) ) {
								continue;
							}

							$parts[] = $key . ': ' . $value;
						}

						foreach ( $display_taxonomies as $taxonomy ) {
							$terms = get_the_terms( $post, $taxonomy );

							if ( ! $terms || is_wp_error( $terms ) ) {
								continue;
							}

							$tax_object = get_taxonomy( $taxonomy );
							$label      = $tax_object ? $tax_object->labels->singular_name : $taxonomy;

							$parts[] = $label . ': ' . implode( ', ', wp_list_pluck( $terms, 'name' ) );
						}
						?>
						<?php if ( $parts ) : ?>
							<span class="smrk-reorder-meta"><?php echo esc_html( implode( ' · ', $parts ) ); ?></span>
						<?php endif; ?>
					<?php endif; ?>
				</span>
				<span class="smrk-reorder-arrows">
					<button type="button" class="button smrk-move-up" title="<?php esc_attr_e( 'Nahoru', 'smrk-toolkit' ); ?>">&uarr;</button>
					<button type="button" class="button smrk-move-down" title="<?php esc_attr_e( 'Dolů', 'smrk-toolkit' ); ?>">&darr;</button>
				</span>
			</div>
		</li>
		<?php
	}

	/**
	 * @return \WP_Post[]
	 */
	private function fetch_term_posts( string $post_type, string $taxonomy, \WP_Term $term ): array {
		$ids = $this->term_scoped_post_ids( $post_type, $taxonomy, $term, $this->term_order_meta_key( $taxonomy, $term->slug ) );

		if ( ! $ids ) {
			return array();
		}

		return get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'post__in'       => $ids,
				'orderby'        => 'post__in',
				'posts_per_page' => -1,
			)
		);
	}

	/**
	 * Sortable seznam příspěvků uvnitř jednoho termu — použité jak samostatně
	 * (odkaz "Řazení příspěvků" u konkrétního termu), tak opakovaně uvnitř
	 * accordionu při procházení celé taxonomie na stránce Pořadí.
	 */
	public function render_term_posts_sortable( string $post_type, string $taxonomy, \WP_Term $term ): void {
		$posts = $this->fetch_term_posts( $post_type, $taxonomy, $term );
		?>
		<ul
			class="smrk-reorder-list"
			data-offset="0"
			data-post-type="<?php echo esc_attr( $post_type ); ?>"
			data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"
			data-term="<?php echo esc_attr( $term->slug ); ?>"
		>
			<?php if ( empty( $posts ) ) : ?>
				<li class="smrk-reorder-empty"><?php esc_html_e( 'V téhle kategorii zatím nejsou žádné příspěvky.', 'smrk-toolkit' ); ?></li>
			<?php else : ?>
				<?php foreach ( $posts as $post ) : ?>
					<?php $this->render_post_item( $post, $post_type ); ?>
				<?php endforeach; ?>
			<?php endif; ?>
		</ul>
		<?php
	}

	/**
	 * Accordion se všemi termy taxonomie (podle stránkovaných kořenů + celý
	 * podstrom) — každý term jde rozbalit a uvnitř seřadit jeho příspěvky.
	 *
	 * @param \WP_Term[]            $page_roots
	 * @param array<int,\WP_Term[]> $children_by_parent
	 */
	public function render_taxonomy_posts_accordion( string $post_type, string $taxonomy, array $page_roots, array $children_by_parent ): void {
		?>
		<div id="smrk-taxonomy-accordion">
			<?php foreach ( $page_roots as $term ) : ?>
				<?php $this->render_accordion_term_node( $post_type, $taxonomy, $term, $children_by_parent, 0 ); ?>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * @param array<int,\WP_Term[]> $children_by_parent
	 */
	private function render_accordion_term_node( string $post_type, string $taxonomy, \WP_Term $term, array $children_by_parent, int $depth ): void {
		$children = $children_by_parent[ $term->term_id ] ?? array();
		?>
		<div class="smrk-accordion-term" style="margin-left: <?php echo esc_attr( (string) ( $depth * 24 ) ); ?>px;">
			<button type="button" class="smrk-accordion-term__toggle is-collapsed" aria-expanded="false">
				<span class="dashicons dashicons-arrow-down-alt2"></span>
				<span class="smrk-accordion-term__title"><?php echo esc_html( $term->name ); ?></span>
				<span class="smrk-reorder-count">(<?php echo esc_html( (string) $term->count ); ?>)</span>
			</button>
			<div class="smrk-accordion-term__body" style="display:none;">
				<?php $this->render_term_posts_sortable( $post_type, $taxonomy, $term ); ?>
			</div>
		</div>
		<?php
		foreach ( $children as $child ) {
			$this->render_accordion_term_node( $post_type, $taxonomy, $child, $children_by_parent, $depth + 1 );
		}
	}

	/**
	 * Taxonomie zapnuté pro řazení, které patří k danému post_type — nabídka
	 * pro výběr taxonomie na stránce Pořadí (posty).
	 *
	 * @return array<string,\WP_Taxonomy>
	 */
	public function post_type_order_taxonomies( string $post_type ): array {
		$result = array();

		foreach ( $this->eligible_taxonomies() as $taxonomy => $tax_object ) {
			if ( $this->is_taxonomy_enabled( $taxonomy ) && in_array( $taxonomy, get_object_taxonomies( $post_type ), true ) ) {
				$result[ $taxonomy ] = $tax_object;
			}
		}

		return $result;
	}

	// ------------------------------------------------------------------
	// Nastavení modulu
	// ------------------------------------------------------------------

	public function maybe_handle_save(): void {
		if ( ! isset( $_POST['smrk_reorder_nonce'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_reorder_save', 'smrk_reorder_nonce' );

		$submitted_post_types = array();
		if ( isset( $_POST['smrk_reorder_post_types'] ) && is_array( $_POST['smrk_reorder_post_types'] ) ) {
			$submitted_post_types = array_map( 'sanitize_key', wp_unslash( $_POST['smrk_reorder_post_types'] ) );
		}

		$submitted_taxonomies = array();
		if ( isset( $_POST['smrk_reorder_taxonomies'] ) && is_array( $_POST['smrk_reorder_taxonomies'] ) ) {
			$submitted_taxonomies = array_map( 'sanitize_key', wp_unslash( $_POST['smrk_reorder_taxonomies'] ) );
		}

		$config              = $this->settings()->module_config( $this->slug(), array( 'post_types' => array(), 'taxonomies' => array() ) );
		$previous_post_types = $config['post_types'];
		$previous_taxonomies = $config['taxonomies'];

		$post_types_map = array();
		$display_map    = array();
		foreach ( $this->eligible_post_types() as $post_type => $post_type_object ) {
			$post_types_map[ $post_type ] = in_array( $post_type, $submitted_post_types, true );

			if ( $post_types_map[ $post_type ] && empty( $previous_post_types[ $post_type ] ) ) {
				$this->backfill_menu_order( $post_type );
			}

			$meta_fields_raw = isset( $_POST['smrk_reorder_meta_fields'][ $post_type ] )
				? sanitize_text_field( wp_unslash( $_POST['smrk_reorder_meta_fields'][ $post_type ] ) )
				: '';

			$display_taxonomies_raw = isset( $_POST['smrk_reorder_display_taxonomies'][ $post_type ] )
				? sanitize_text_field( wp_unslash( $_POST['smrk_reorder_display_taxonomies'][ $post_type ] ) )
				: '';

			$display_map[ $post_type ] = array(
				'thumbnail'   => post_type_supports( $post_type, 'thumbnail' ) && isset( $_POST['smrk_reorder_thumbnail'][ $post_type ] ),
				'meta_fields' => $meta_fields_raw,
				'taxonomies'  => $display_taxonomies_raw,
			);
		}

		$taxonomies_map = array();
		foreach ( $this->eligible_taxonomies() as $taxonomy => $tax_object ) {
			$taxonomies_map[ $taxonomy ] = in_array( $taxonomy, $submitted_taxonomies, true );

			if ( $taxonomies_map[ $taxonomy ] && empty( $previous_taxonomies[ $taxonomy ] ) ) {
				$this->backfill_term_order( $taxonomy );
			}
		}

		$this->settings()->set_module_config(
			$this->slug(),
			array(
				'post_types'        => $post_types_map,
				'taxonomies'        => $taxonomies_map,
				'post_type_display' => $display_map,
				'developer_mode'    => isset( $_POST['smrk_reorder_developer_mode'] ),
			)
		);

		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-reorder' ) ) );
		exit;
	}

	/**
	 * Jednorázově při prvním zapnutí CPT přiřadí sekvenční menu_order podle data
	 * (nejnovější první), ať první přetažení nezpůsobí nečekaný skok.
	 */
	private function backfill_menu_order( string $post_type ): void {
		$post_ids = get_posts(
			array(
				'post_type'      => $post_type,
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'post_status'    => 'any',
			)
		);

		foreach ( $post_ids as $index => $post_id ) {
			wp_update_post(
				array(
					'ID'         => $post_id,
					'menu_order' => $index,
				)
			);
		}
	}

	/**
	 * Obdoba backfill_menu_order() pro termy — první zapnutí taxonomie přiřadí
	 * sekvenční pořadí podle abecedy, ať první přetažení nezpůsobí skok.
	 */
	private function backfill_term_order( string $taxonomy ): void {
		$term_ids = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
				'fields'     => 'ids',
			)
		);

		if ( is_wp_error( $term_ids ) ) {
			return;
		}

		foreach ( $term_ids as $index => $term_id ) {
			update_term_meta( $term_id, self::TERM_ORDER_META_KEY, $index );
		}
	}

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module      = $this;
		$saved       = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_types  = $this->eligible_post_types();
		$taxonomies  = $this->eligible_taxonomies();

		include SMRK_PLUGIN_DIR . 'includes/Modules/Reorder/views/submenu.php';
	}

	/**
	 * CPT s vlastní admin obrazovkou (show_ui) — nemusí být 'public' (řada interních
	 * CPT typu formulářová odeslání admin UI má, jen nejsou ve frontend permalinks/REST),
	 * bez interních/nástrojových CPT (viz EXCLUDED_POST_TYPES).
	 *
	 * @return array<string,\WP_Post_Type>
	 */
	private function eligible_post_types(): array {
		$post_types = array();

		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $post_type => $post_type_object ) {
			if ( in_array( $post_type, self::EXCLUDED_POST_TYPES, true ) ) {
				continue;
			}

			if ( current_user_can( $post_type_object->cap->edit_posts ) ) {
				$post_types[ $post_type ] = $post_type_object;
			}
		}

		return $post_types;
	}

	/**
	 * @return array<string,\WP_Taxonomy>
	 */
	private function eligible_taxonomies(): array {
		$taxonomies = array();

		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $taxonomy => $tax_object ) {
			if ( in_array( $taxonomy, self::EXCLUDED_TAXONOMIES, true ) ) {
				continue;
			}

			if ( current_user_can( $tax_object->cap->manage_terms ) ) {
				$taxonomies[ $taxonomy ] = $tax_object;
			}
		}

		return $taxonomies;
	}

	public function is_post_type_enabled( string $post_type ): bool {
		$map = $this->settings()->module_config( $this->slug(), array( 'post_types' => array() ) )['post_types'];

		return ! empty( $map[ $post_type ] );
	}

	public function is_taxonomy_enabled( string $taxonomy ): bool {
		$map = $this->settings()->module_config( $this->slug(), array( 'taxonomies' => array() ) )['taxonomies'];

		return ! empty( $map[ $taxonomy ] );
	}

	public function is_developer_mode(): bool {
		$config = $this->settings()->module_config( $this->slug(), array( 'developer_mode' => false ) );

		return ! empty( $config['developer_mode'] );
	}

	public function post_type_shows_thumbnail( string $post_type ): bool {
		return ! empty( $this->display_config( $post_type )['thumbnail'] );
	}

	public function post_type_meta_fields_raw( string $post_type ): string {
		return (string) ( $this->display_config( $post_type )['meta_fields'] ?? '' );
	}

	/**
	 * @return array<int,string>
	 */
	public function post_type_meta_fields( string $post_type ): array {
		$raw = $this->post_type_meta_fields_raw( $post_type );

		if ( '' === trim( $raw ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) );
	}

	public function post_type_display_taxonomies_raw( string $post_type ): string {
		return (string) ( $this->display_config( $post_type )['taxonomies'] ?? '' );
	}

	/**
	 * Jen slugy skutečně existujících taxonomií — uživatel je zadává ručně jako text,
	 * překlep tak jen tiše nic nezobrazí, místo pádu na neplatném get_the_terms() volání.
	 *
	 * @return array<int,string>
	 */
	public function post_type_display_taxonomies( string $post_type ): array {
		$raw = $this->post_type_display_taxonomies_raw( $post_type );

		if ( '' === trim( $raw ) ) {
			return array();
		}

		$slugs = array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) );

		return array_values( array_filter( $slugs, 'taxonomy_exists' ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	private function display_config( string $post_type ): array {
		$config = $this->settings()->module_config( $this->slug(), array( 'post_type_display' => array() ) );

		return (array) ( $config['post_type_display'][ $post_type ] ?? array() );
	}
}
