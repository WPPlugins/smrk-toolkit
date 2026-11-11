<?php
/**
 * @var \Smrk\Modules\CleanFilenames\CleanFilenamesModule $module
 * @var bool $saved
 */

use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$scope = $module->mime_scope();
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Bezpečné názvy souborů', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Po zapnutí tohoto modulu se názvy nově nahrávaných souborů automaticky převedou na bezpečný tvar — diakritika a azbuka/řečtina se přepíšou na latinku, mezery a podtržítka na pomlčky, vše malými písmeny.', 'smrk-toolkit' ); ?>
				<br>
				<code>Žluťoučký_Kůň.jpg</code> &rarr; <code>zlutoucky-kun.jpg</code>
			</p>
			<p>
				<?php esc_html_e( 'Původní název souboru se zachová jako titulek přílohy v knihovně médií, takže zůstane čitelný i po přejmenování samotného souboru.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<form method="post">
			<?php wp_nonce_field( 'smrk_clean_filenames_save', 'smrk_clean_filenames_nonce' ); ?>

			<h2><?php esc_html_e( 'Pro které soubory čištění provádět', 'smrk-toolkit' ); ?></h2>

			<div class="smrk-checkbox-list">
				<label>
					<input type="radio" name="smrk_clean_filenames_scope" value="images" <?php checked( 'images', $scope ); ?>>
					<?php esc_html_e( 'Jen obrázky', 'smrk-toolkit' ); ?>
				</label>
				<label>
					<input type="radio" name="smrk_clean_filenames_scope" value="all" <?php checked( 'all', $scope ); ?>>
					<?php esc_html_e( 'Všechny typy souborů', 'smrk-toolkit' ); ?>
				</label>
			</div>

			<p class="submit">
				<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
			</p>
		</form>
	</div>
</div>
