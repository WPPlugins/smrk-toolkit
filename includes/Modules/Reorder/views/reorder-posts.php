<?php
/**
 * @var \Smrk\Modules\Reorder\ReorderModule $module
 * @var \WP_Post_Type $post_type_object
 * @var string $post_type
 * @var string $mode 'flat'|'term'|'accordion'
 * @var array<string,\WP_Taxonomy> $available_taxonomies
 * @var string $selected_taxonomy
 * @var int $per_page
 * @var array<int,int> $per_page_options
 * @var \WP_Post[] $posts                         'flat'|'term' mode
 * @var \WP_Term[] $page_roots                     'accordion' mode
 * @var array<int,\WP_Term[]> $children_by_parent  'accordion' mode
 * @var array{taxonomy:string,term:\WP_Term}|null $term_context  jen 'term' mode (přes $taxonomy/$term)
 * @var int $paged
 * @var int $total_pages
 * @var int $offset
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// edit.php?post_type=X&page=Y, ne admin.php?page=Y — jinak WP admin nepodsvítí
// položku v levém menu jako aktivní (viz post_type_order_url()).
$base_url = $module->post_type_order_url( $post_type );
?>
<div class="wrap smrk-settings">
	<?php if ( 'term' === $mode ) : ?>
		<p class="description">
			<a href="<?php echo esc_url( $module->taxonomy_order_url( $taxonomy ) ); ?>">&larr; <?php esc_html_e( 'Zpět na Pořadí kategorií', 'smrk-toolkit' ); ?></a>
		</p>
		<h1>
			<?php
			echo esc_html(
				$module->heading(
					sprintf(
						/* translators: 1: post type label, 2: term name */
						__( 'Pořadí: %1$s v kategorii „%2$s“', 'smrk-toolkit' ),
						$post_type_object->labels->name,
						$term->name
					)
				)
			);
			?>
		</h1>
		<p class="description">
			<?php esc_html_e( 'Pořadí uvnitř téhle kategorie — příspěvek může být zároveň v jiných kategoriích s jiným pořadím. Přetáhni položky myší za úchyt, nebo použij šipky. Ukládá se okamžitě.', 'smrk-toolkit' ); ?>
		</p>
	<?php elseif ( 'accordion' === $mode ) : ?>
		<h1>
			<?php
			echo esc_html(
				$module->heading(
					sprintf(
						/* translators: 1: post type label, 2: taxonomy label */
						__( 'Pořadí: %1$s podle %2$s', 'smrk-toolkit' ),
						$post_type_object->labels->name,
						$available_taxonomies[ $selected_taxonomy ]->labels->name
					)
				)
			);
			?>
		</h1>
		<p class="description">
			<?php esc_html_e( 'Rozbal kategorii a přetažením nebo šipkami seřaď příspěvky uvnitř ní. Každá kategorie má vlastní pořadí, nezávislé na ostatních.', 'smrk-toolkit' ); ?>
		</p>
	<?php else : ?>
		<h1>
			<?php
			echo esc_html(
				$module->heading(
					sprintf(
						/* translators: %s: post type or taxonomy label */
						__( 'Pořadí: %s', 'smrk-toolkit' ),
						$post_type_object->labels->name
					)
				)
			);
			?>
		</h1>
		<p class="description">
			<?php esc_html_e( 'Přetáhni položky myší za úchyt, nebo použij šipky. Pořadí se ukládá okamžitě.', 'smrk-toolkit' ); ?>
		</p>
	<?php endif; ?>

	<?php if ( $total_pages > 1 ) : ?>
		<p class="description">
			<?php esc_html_e( 'Pro přesun položky mezi stránkami nejdřív přepni počet položek na stránku níže, ať jsou obě cílové pozice na stejné stránce.', 'smrk-toolkit' ); ?>
		</p>
	<?php endif; ?>

	<?php if ( $available_taxonomies ) : ?>
		<div class="smrk-tab-bar">
			<a href="<?php echo esc_url( $base_url ); ?>" class="smrk-tab<?php echo 'flat' === $mode ? ' is-active' : ''; ?>">
				<?php esc_html_e( 'Vše', 'smrk-toolkit' ); ?>
			</a>
			<?php foreach ( $available_taxonomies as $tax_key => $tax_object ) : ?>
				<a
					href="<?php echo esc_url( add_query_arg( 'smrk_taxonomy', $tax_key, $base_url ) ); ?>"
					class="smrk-tab<?php echo ( 'accordion' === $mode && $selected_taxonomy === $tax_key ) ? ' is-active' : ''; ?>"
				>
					<?php echo esc_html( $tax_object->labels->name ); ?>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<form method="get" class="smrk-perpage-form">
		<input type="hidden" name="page" value="<?php echo esc_attr( $module->post_type_order_slug( $post_type ) ); ?>">
		<?php if ( 'term' === $mode ) : ?>
			<input type="hidden" name="smrk_taxonomy" value="<?php echo esc_attr( $taxonomy ); ?>">
			<input type="hidden" name="smrk_term" value="<?php echo esc_attr( $term->slug ); ?>">
		<?php elseif ( 'accordion' === $mode ) : ?>
			<input type="hidden" name="smrk_taxonomy" value="<?php echo esc_attr( $selected_taxonomy ); ?>">
		<?php endif; ?>
		<label>
			<?php esc_html_e( 'Počet položek na stránku:', 'smrk-toolkit' ); ?>
			<select name="smrk_per_page" data-smrk-autosubmit>
				<?php foreach ( $per_page_options as $option ) : ?>
					<option value="<?php echo esc_attr( (string) $option ); ?>" <?php selected( $per_page, $option ); ?>><?php echo esc_html( (string) $option ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<noscript><button type="submit" class="button"><?php esc_html_e( 'Zobrazit', 'smrk-toolkit' ); ?></button></noscript>
	</form>

	<?php if ( 'accordion' === $mode ) : ?>

		<?php if ( empty( $page_roots ) ) : ?>
			<p><?php esc_html_e( 'V téhle taxonomii zatím nejsou žádné kategorie.', 'smrk-toolkit' ); ?></p>
		<?php else : ?>
			<?php $module->render_taxonomy_posts_accordion( $post_type, $selected_taxonomy, $page_roots, $children_by_parent ); ?>
		<?php endif; ?>

		<?php if ( $total_pages > 1 ) : ?>
			<div class="tablenav"><div class="tablenav-pages">
				<span class="displaying-num">
					<?php
					printf(
						/* translators: 1: number of root categories shown on this page, 2: total root categories */
						esc_html__( 'Vypisuji %1$d kategorií z celkových %2$d', 'smrk-toolkit' ),
						count( $page_roots ),
						(int) $total
					);
					?>
				</span>
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'      => add_query_arg( array( 'paged' => '%#%', 'smrk_per_page' => $per_page, 'smrk_taxonomy' => $selected_taxonomy ), $base_url ),
							'format'    => '',
							'current'   => $paged,
							'total'     => $total_pages,
							'prev_text' => __( '&laquo;', 'smrk-toolkit' ),
							'next_text' => __( '&raquo;', 'smrk-toolkit' ),
						)
					)
				);
				?>
			</div></div>
			<p class="description"><?php esc_html_e( 'Stránkování platí jen pro kořenové kategorie — jejich podřazené kategorie se vždy zobrazí celé.', 'smrk-toolkit' ); ?></p>
		<?php endif; ?>

	<?php else : ?>

		<?php if ( empty( $posts ) ) : ?>
			<p><?php esc_html_e( 'Žádné položky.', 'smrk-toolkit' ); ?></p>
		<?php else : ?>
			<ul
				id="smrk-reorder-posts-list"
				class="smrk-reorder-list"
				data-offset="<?php echo esc_attr( (string) $offset ); ?>"
				data-post-type="<?php echo esc_attr( $post_type ); ?>"
				<?php if ( 'term' === $mode ) : ?>
					data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"
					data-term="<?php echo esc_attr( $term->slug ); ?>"
				<?php endif; ?>
			>
				<?php foreach ( $posts as $post ) : ?>
					<?php $module->render_post_item( $post, $post_type ); ?>
				<?php endforeach; ?>
			</ul>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<span class="displaying-num">
						<?php
						printf(
							/* translators: 1: number of posts shown on this page, 2: total posts */
							esc_html__( 'Vypisuji %1$d příspěvků z celkových %2$d', 'smrk-toolkit' ),
							count( $posts ),
							(int) $total
						);
						?>
					</span>
					<?php
					$page_args = array( 'paged' => '%#%', 'smrk_per_page' => $per_page );
					if ( 'term' === $mode ) {
						$page_args['smrk_taxonomy'] = $taxonomy;
						$page_args['smrk_term']     = $term->slug;
					}
					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => add_query_arg( $page_args, $base_url ),
								'format'    => '',
								'current'   => $paged,
								'total'     => $total_pages,
								'prev_text' => __( '&laquo;', 'smrk-toolkit' ),
								'next_text' => __( '&raquo;', 'smrk-toolkit' ),
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		<?php endif; ?>

	<?php endif; ?>

	<?php if ( 'term' === $mode ) : ?>
		<?php $module->render_term_scoped_query_example( $post_type, $taxonomy, $term->slug ); ?>
	<?php elseif ( 'accordion' === $mode ) : ?>
		<?php $module->render_term_scoped_query_example( $post_type, $selected_taxonomy, '{slug-kategorie}' ); ?>
	<?php else : ?>
		<?php $module->render_posts_query_example( $post_type ); ?>
	<?php endif; ?>
</div>
