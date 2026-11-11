<?php
/**
 * @var \Smrk\Modules\SvgUpload\SvgUploadModule $module
 * @var bool $saved
 * @var array<string,array<string,mixed>> $roles
 */

use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'SVG upload', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Po zapnutí půjde do médiatéky nahrávat SVG soubory. Každý nahraný soubor projde sanitizací přes knihovnu enshrined/svg-sanitize (stejnou jako plugin Safe SVG) — z SVG se odstraní prvky script, on* event handlery a další prvky, které by šlo zneužít k XSS útoku.', 'smrk-toolkit' ); ?>
			</p>
			<p>
				<strong><?php esc_html_e( 'SVG i po vyčištění zůstává rizikovější než rastrový obrázek', 'smrk-toolkit' ); ?></strong>
				<?php esc_html_e( '— dovol nahrávání jen rolím, kterým opravdu důvěřuješ.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<div class="smrk-example-box">
			<div class="smrk-example-box__label">
				<span class="dashicons dashicons-shield"></span>
				<?php esc_html_e( 'Co sanitizace odstraní', 'smrk-toolkit' ); ?>
			</div>
			<p class="smrk-example-box__note" style="margin-top:0;">
				<?php esc_html_e( 'Prvky script a foreignObject, on* handlery (onload, onclick...), odkazy na vzdálené zdroje a další nebezpečné prvky. Samotná kresba (cesty, tvary, barvy, viewBox) zůstane beze změny.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<form method="post">
			<?php wp_nonce_field( 'smrk_svg_upload_save', 'smrk_svg_upload_nonce' ); ?>

			<h2><?php esc_html_e( 'Kdo smí SVG nahrávat', 'smrk-toolkit' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Dokud nezaškrtneš žádnou roli, platí výchozí chování WordPressu — nahrát smí kdokoliv s oprávněním nahrávat soubory (upload_files).', 'smrk-toolkit' ); ?>
			</p>

			<div class="smrk-checkbox-list">
				<?php foreach ( $roles as $role_key => $role ) : ?>
					<label>
						<input type="checkbox" name="smrk_svg_upload_roles[]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( $module->is_role_allowed( $role_key ) ); ?>>
						<?php echo esc_html( translate_user_role( $role['name'] ) ); ?>
					</label>
				<?php endforeach; ?>
			</div>

			<h2><?php esc_html_e( 'Velké soubory', 'smrk-toolkit' ); ?></h2>

			<div class="smrk-checkbox-list">
				<label>
					<input type="checkbox" name="smrk_svg_upload_large" value="1" <?php checked( $module->allow_large_files() ); ?>>
					<?php esc_html_e( 'Povolit sanitizaci i u neobvykle velkých SVG souborů', 'smrk-toolkit' ); ?>
				</label>
			</div>
			<p class="description">
				<?php esc_html_e( 'Sanitizátor má výchozí bezpečnostní limit velikosti — u velkých souborů (tisíce elementů) zapni jen, pokud jim důvěřuješ, sanitizace pak trvá déle.', 'smrk-toolkit' ); ?>
			</p>

			<p class="submit">
				<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
			</p>
		</form>
	</div>
</div>
