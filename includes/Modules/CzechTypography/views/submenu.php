<?php
/**
 * @var \Smrk\Modules\CzechTypography\CzechTypographyModule $module
 * @var bool $saved
 */

use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Čeština: zalomení', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Po zapnutí tohoto modulu se za jednopísmenné předložky a spojky (k, s, v, z, o, u, a, i) vloží nedělitelná mezera, ať nezůstávají osamocené na konci řádku.', 'smrk-toolkit' ); ?>
				<br>
				<code>Byl jsem u moře a v horách.</code> &rarr; <code>Byl jsem u&amp;nbsp;moře a&amp;nbsp;v&amp;nbsp;horách.</code>
			</p>
			<p>
				<strong><?php esc_html_e( 'ACF pole', 'smrk-toolkit' ); ?></strong><br>
				<?php esc_html_e( 'ACF pole typu text/textarea/wysiwyg se ošetří automaticky při každém get_field()/the_field() — nezávisle na tom, jestli šablona používá Twig, PHP nebo cokoliv jiného, a bez nutnosti cokoliv ručně volat v šabloně.', 'smrk-toolkit' ); ?>
			</p>

			<?php if ( $module->timber_active() ) : ?>
				<p>
					<strong><?php esc_html_e( 'Timber detekován', 'smrk-toolkit' ); ?></strong><br>
					<?php esc_html_e( 'Pro text, který neprochází ani ACF, ani WP content filtry (např. řetězec napsaný přímo v šabloně), je navíc k dispozici Twig filtr:', 'smrk-toolkit' ); ?>
					<br>
					<code>{{ "text"|nbsp }}</code>
				</p>
			<?php endif; ?>
		</div>

		<form method="post">
			<?php wp_nonce_field( 'smrk_czech_typography_save', 'smrk_czech_typography_nonce' ); ?>

			<h2><?php esc_html_e( 'Kde nedělitelné mezery použít', 'smrk-toolkit' ); ?></h2>

			<div class="smrk-checkbox-list">
				<label>
					<input type="checkbox" name="smrk_czech_typography_targets[]" value="content" <?php checked( $module->is_target_enabled( 'content' ) ); ?>>
					<?php esc_html_e( 'Obsah příspěvků/stránek', 'smrk-toolkit' ); ?>
				</label>
				<label>
					<input type="checkbox" name="smrk_czech_typography_targets[]" value="title" <?php checked( $module->is_target_enabled( 'title' ) ); ?>>
					<?php esc_html_e( 'Nadpisy', 'smrk-toolkit' ); ?>
				</label>
				<label>
					<input type="checkbox" name="smrk_czech_typography_targets[]" value="excerpt" <?php checked( $module->is_target_enabled( 'excerpt' ) ); ?>>
					<?php esc_html_e( 'Perex/úryvek', 'smrk-toolkit' ); ?>
				</label>
				<label>
					<input type="checkbox" name="smrk_czech_typography_targets[]" value="acf" <?php checked( $module->is_target_enabled( 'acf' ) ); ?>>
					<?php esc_html_e( 'ACF pole (text, textarea, wysiwyg)', 'smrk-toolkit' ); ?>
				</label>
			</div>

			<p class="submit">
				<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
			</p>
		</form>
	</div>
</div>
