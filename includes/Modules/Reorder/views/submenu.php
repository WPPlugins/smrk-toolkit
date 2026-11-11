<?php
/**
 * @var \Smrk\Modules\Reorder\ReorderModule $module
 * @var bool $saved
 * @var array<string,\WP_Post_Type> $post_types
 * @var array<string,\WP_Taxonomy> $taxonomies
 */

use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Řazení', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Po zapnutí půjde u vybraných CPT a taxonomií měnit pořadí přetažením přímo v seznamu — bez nutnosti ručně zadávat číslo pořadí. Zapnuté položky navíc dostanou vlastní odkaz ve svém admin menu.', 'smrk-toolkit' ); ?>
			</p>
			<p>
				<?php esc_html_e( 'Stránky (page) v tomto modulu záměrně nejsou — tam WP core řeší hierarchii (nadřazená stránka) jinak.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<form method="post">
			<?php wp_nonce_field( 'smrk_reorder_save', 'smrk_reorder_nonce' ); ?>

			<div class="smrk-tab-bar" data-tab-group="reorder-settings">
				<button type="button" class="smrk-tab is-active" data-tab="cpt"><?php esc_html_e( 'CPT', 'smrk-toolkit' ); ?></button>
				<button type="button" class="smrk-tab" data-tab="taxonomie"><?php esc_html_e( 'Taxonomie', 'smrk-toolkit' ); ?></button>
				<button type="button" class="smrk-tab" data-tab="ostatni"><?php esc_html_e( 'Ostatní', 'smrk-toolkit' ); ?></button>
			</div>

			<div class="smrk-tab-panel" data-tab-group="reorder-settings" data-tab="cpt">
				<h2><?php esc_html_e( 'Pro které CPT řazení zapnout', 'smrk-toolkit' ); ?></h2>

				<div class="smrk-reorder-config-list">
					<?php foreach ( $post_types as $post_type => $post_type_object ) : ?>
						<?php
						$enabled            = $module->is_post_type_enabled( $post_type );
						$supports_thumbnail = post_type_supports( $post_type, 'thumbnail' );
						?>
						<div class="smrk-reorder-config-row">
							<div class="smrk-reorder-config-row__main">
								<label>
									<input
										type="checkbox"
										class="smrk-reorder-config-row__toggle"
										name="smrk_reorder_post_types[]"
										value="<?php echo esc_attr( $post_type ); ?>"
										<?php checked( $enabled ); ?>
									>
									<?php echo esc_html( $post_type_object->labels->name ); ?>
									<span class="smrk-reorder-config-row__hint">(<?php echo esc_html( $post_type ); ?>)</span>
								</label>
								<?php if ( $enabled ) : ?>
									<a href="<?php echo esc_url( $module->post_type_order_url( $post_type ) ); ?>" class="smrk-module-tile__configure">
										<?php esc_html_e( 'Pořadí →', 'smrk-toolkit' ); ?>
									</a>
								<?php endif; ?>
							</div>
							<div class="smrk-reorder-config-row__options" <?php echo $enabled ? '' : 'hidden'; ?>>
								<label<?php echo $supports_thumbnail ? '' : ' class="is-disabled" title="' . esc_attr__( 'Tento CPT nepodporuje náhledový obrázek.', 'smrk-toolkit' ) . '"'; ?>>
									<input
										type="checkbox"
										name="smrk_reorder_thumbnail[<?php echo esc_attr( $post_type ); ?>]"
										value="1"
										<?php checked( $supports_thumbnail && $module->post_type_shows_thumbnail( $post_type ) ); ?>
										<?php disabled( ! $supports_thumbnail ); ?>
									>
									<?php esc_html_e( 'Zobrazit náhledový obrázek v seznamu Pořadí', 'smrk-toolkit' ); ?>
								</label>
								<label class="smrk-reorder-config-row__text-field">
									<?php esc_html_e( 'Meta pole k zobrazení (klíče oddělené čárkou):', 'smrk-toolkit' ); ?>
									<input
										type="text"
										class="regular-text"
										name="smrk_reorder_meta_fields[<?php echo esc_attr( $post_type ); ?>]"
										value="<?php echo esc_attr( $module->post_type_meta_fields_raw( $post_type ) ); ?>"
										placeholder="např. cena, isbn"
									>
								</label>
								<label class="smrk-reorder-config-row__text-field">
									<?php esc_html_e( 'Taxonomie k zobrazení (slugy oddělené čárkou):', 'smrk-toolkit' ); ?>
									<input
										type="text"
										class="regular-text"
										name="smrk_reorder_display_taxonomies[<?php echo esc_attr( $post_type ); ?>]"
										value="<?php echo esc_attr( $module->post_type_display_taxonomies_raw( $post_type ) ); ?>"
										placeholder="např. product_cat, product_tag"
									>
								</label>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="smrk-tab-panel" data-tab-group="reorder-settings" data-tab="taxonomie" hidden>
				<h2><?php esc_html_e( 'Pro které taxonomie řazení zapnout', 'smrk-toolkit' ); ?></h2>

				<p class="description">
					<?php esc_html_e( 'Termy nemají nativní pořadí jako posty — ukládá se do vlastního term meta a frontend query ho musí explicitně respektovat (viz Vývojářský mód níže).', 'smrk-toolkit' ); ?>
				</p>

				<div class="smrk-reorder-config-list">
					<?php foreach ( $taxonomies as $taxonomy => $tax_object ) : ?>
						<?php
						$enabled          = $module->is_taxonomy_enabled( $taxonomy );
						$connected_labels = array();
						foreach ( $tax_object->object_type as $connected_post_type ) {
							$connected_post_type_object = get_post_type_object( $connected_post_type );
							$connected_labels[]          = $connected_post_type_object ? $connected_post_type_object->labels->name : $connected_post_type;
						}
						?>
						<div class="smrk-reorder-config-row">
							<div class="smrk-reorder-config-row__main">
								<label>
									<input
										type="checkbox"
										name="smrk_reorder_taxonomies[]"
										value="<?php echo esc_attr( $taxonomy ); ?>"
										<?php checked( $enabled ); ?>
									>
									<?php echo esc_html( $tax_object->labels->name ); ?>
									<span class="smrk-reorder-config-row__hint">(<?php echo esc_html( $taxonomy ); ?>)</span>
									<?php if ( $connected_labels ) : ?>
										<span class="smrk-reorder-config-row__hint">
										<?php
										printf(
											/* translators: %s: connected post type label(s) */
											esc_html__( '(pro: %s)', 'smrk-toolkit' ),
											esc_html( implode( ', ', $connected_labels ) )
										);
										?>
										</span>
									<?php endif; ?>
								</label>
								<?php if ( $enabled ) : ?>
									<a href="<?php echo esc_url( $module->taxonomy_order_url( $taxonomy ) ); ?>" class="smrk-module-tile__configure">
										<?php esc_html_e( 'Pořadí kategorií →', 'smrk-toolkit' ); ?>
									</a>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="smrk-tab-panel" data-tab-group="reorder-settings" data-tab="ostatni" hidden>
				<h2><?php esc_html_e( 'Pro vývojáře', 'smrk-toolkit' ); ?></h2>

				<div class="smrk-checkbox-list">
					<label>
						<input type="checkbox" name="smrk_reorder_developer_mode" value="1" <?php checked( $module->is_developer_mode() ); ?>>
						<?php esc_html_e( 'Vývojářský mód — zobrazit vzorové query pro řazený výpis na frontendu', 'smrk-toolkit' ); ?>
					</label>
				</div>
			</div>

			<p class="submit">
				<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
			</p>
		</form>

		<?php if ( $module->is_developer_mode() ) : ?>
			<p class="description">
				<?php esc_html_e( 'Vzorové query pro konkrétní CPT nebo taxonomii najdeš přímo nad jejich seznamem — klikni na odkaz „Pořadí →“ výše.', 'smrk-toolkit' ); ?>
			</p>
		<?php endif; ?>
	</div>
</div>
