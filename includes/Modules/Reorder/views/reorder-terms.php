<?php
/**
 * @var \Smrk\Modules\Reorder\ReorderModule $module
 * @var \WP_Taxonomy $tax_object
 * @var array<int,\WP_Term[]> $children_by_parent
 * @var \WP_Term[] $page_roots
 * @var int $per_page
 * @var int $paged
 * @var int $total_pages
 * @var int $total
 * @var string $taxonomy
 * @var array<int,int> $per_page_options
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// edit.php?post_type=X&page=Y, ne admin.php?page=Y — jinak WP admin nepodsvítí
// položku v levém menu jako aktivní (viz taxonomy_order_url()).
$base_url = $module->taxonomy_order_url( $taxonomy );
?>
<div class="wrap smrk-settings">
	<h1>
		<?php
		echo esc_html(
			$module->heading(
				sprintf(
					/* translators: %s: post type or taxonomy label */
					__( 'Pořadí: %s', 'smrk-toolkit' ),
					$tax_object->labels->name
				)
			)
		);
		?>
	</h1>

	<p class="description">
		<?php esc_html_e( 'Přetáhni položky myší za úchyt — přesunem do jiné úrovně změníš i nadřazený term. Šipky nahoru/dolů mění pořadí, šipka vedle úchytu sbalí/rozbalí podřazené termy. Ukládá se okamžitě.', 'smrk-toolkit' ); ?>
	</p>

	<?php if ( $total_pages > 1 ) : ?>
		<p class="description">
			<?php esc_html_e( 'Pro přesun položky mezi stránkami nejdřív přepni počet položek na stránku níže, ať jsou obě cílové pozice na stejné stránce.', 'smrk-toolkit' ); ?>
		</p>
	<?php endif; ?>

	<form method="get" class="smrk-perpage-form">
		<input type="hidden" name="page" value="<?php echo esc_attr( $module->taxonomy_order_slug( $taxonomy ) ); ?>">
		<label>
			<?php esc_html_e( 'Počet kořenových položek na stránku:', 'smrk-toolkit' ); ?>
			<select name="smrk_per_page" data-smrk-autosubmit>
				<?php foreach ( $per_page_options as $option ) : ?>
					<option value="<?php echo esc_attr( (string) $option ); ?>" <?php selected( $per_page, $option ); ?>><?php echo esc_html( (string) $option ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<noscript><button type="submit" class="button"><?php esc_html_e( 'Zobrazit', 'smrk-toolkit' ); ?></button></noscript>
	</form>

	<?php if ( empty( $page_roots ) ) : ?>
		<p><?php esc_html_e( 'Žádné položky.', 'smrk-toolkit' ); ?></p>
	<?php else : ?>
		<div id="smrk-reorder-terms-tree" data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>">
			<?php $module->render_term_tree_nodes( $page_roots, $children_by_parent, 0 ); ?>
		</div>

		<?php if ( $total_pages > 1 ) : ?>
			<div class="tablenav"><div class="tablenav-pages">
				<span class="displaying-num">
					<?php
					printf(
						/* translators: 1: number of root terms shown on this page, 2: total root terms */
						esc_html__( 'Vypisuji %1$d kořenových položek z celkových %2$d', 'smrk-toolkit' ),
						count( $page_roots ),
						(int) $total
					);
					?>
				</span>
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'      => add_query_arg( array( 'paged' => '%#%', 'smrk_per_page' => $per_page ), $base_url ),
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
			<p class="description"><?php esc_html_e( 'Stránkování platí jen pro kořenové položky — jejich podřazené termy se vždy zobrazí celé.', 'smrk-toolkit' ); ?></p>
		<?php endif; ?>
	<?php endif; ?>

	<?php $module->render_terms_query_example( $taxonomy ); ?>
</div>
