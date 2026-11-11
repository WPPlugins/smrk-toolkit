<?php
/**
 * @var array<string,\WP_Post_Type> $post_types
 * @var \Smrk\Modules\Duplicate\DuplicateModule $module
 * @var bool $saved
 */

use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Duplikace', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Po zapnutí tohoto modulu se u vybraných CPT v seznamu (rychlé akce pod názvem) objeví nové tlačítko „Duplikovat“ a stejné tlačítko i v postranním panelu při editaci konkrétního obsahu.', 'smrk-toolkit' ); ?>
			</p>
			<p>
				<?php esc_html_e( 'Duplikát se vytvoří jako koncept (draft) se zkopírovaným obsahem, taxonomiemi i všemi meta poli (vč. ACF) — originál zůstává beze změny.', 'smrk-toolkit' ); ?>
			</p>
			<?php if ( class_exists( 'WooCommerce' ) ) : ?>
				<p>
					<?php esc_html_e( 'Detekován WooCommerce — produkty a objednávky proto v seznamu níže nejsou. WooCommerce má vlastní duplikaci produktů a duplikace objednávek nedává smysl.', 'smrk-toolkit' ); ?>
				</p>
			<?php endif; ?>
		</div>

		<form method="post">
			<?php wp_nonce_field( 'smrk_duplicate_save', 'smrk_duplicate_nonce' ); ?>

			<h2><?php esc_html_e( 'Pro které CPT duplikaci povolit', 'smrk-toolkit' ); ?></h2>

			<div class="smrk-post-types">
				<?php foreach ( $post_types as $post_type => $post_type_object ) : ?>
					<label>
						<input
							type="checkbox"
							name="smrk_duplicate_post_types[]"
							value="<?php echo esc_attr( $post_type ); ?>"
							<?php checked( $module->is_post_type_enabled( $post_type ) ); ?>
						>
						<?php echo esc_html( $post_type_object->labels->name ); ?>
					</label>
				<?php endforeach; ?>
			</div>

			<h2><?php esc_html_e( 'Zobrazení', 'smrk-toolkit' ); ?></h2>

			<div class="smrk-checkbox-list">
				<label>
					<input
						type="checkbox"
						name="smrk_duplicate_show_detail_button"
						<?php checked( $module->is_detail_button_enabled() ); ?>
					>
					<?php esc_html_e( 'Zobrazit button pro duplikaci v detailu', 'smrk-toolkit' ); ?>
				</label>
			</div>

			<p class="submit">
				<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
			</p>
		</form>
	</div>
</div>
