<?php
/**
 * @var \Smrk\Modules\LoginPage\LoginPageModule $module
 * @var bool $saved
 * @var string $error
 */

use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$current_slug = $module->login_slug();
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Login page', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php if ( $error ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $error ); ?></p></div>
	<?php endif; ?>

	<?php if ( $module->is_disabled_by_constant() ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'Modul je vypnutý konstantou SMRK_LOGIN_PAGE_DISABLE ve wp-config.php — přihlašovací adresa je výchozí (wp-login.php).', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<strong><?php esc_html_e( 'Než uložíš, poznamenej si novou adresu — jinak se můžeš zamknout mimo administraci.', 'smrk-toolkit' ); ?></strong>
			</p>
			<p>
				<?php esc_html_e( 'Skryje výchozí wp-login.php (vrátí na něm 404) a nahradí ho adresou dle tvého výběru. Dokud pole níže neuložíš vyplněné, modul nic neblokuje.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<?php if ( '' !== $current_slug ) : ?>
			<div class="notice notice-info inline">
				<p>
					<?php esc_html_e( 'Aktuální přihlašovací adresa:', 'smrk-toolkit' ); ?>
					<strong><a href="<?php echo esc_url( $module->login_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $module->login_url() ); ?></a></strong>
				</p>
			</div>
		<?php endif; ?>

		<form method="post">
			<?php wp_nonce_field( 'smrk_login_page_save', 'smrk_login_page_nonce' ); ?>

			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="smrk_login_page_slug"><?php esc_html_e( 'Vlastní adresa', 'smrk-toolkit' ); ?></label></th>
						<td>
							<code><?php echo esc_html( home_url( '/' ) ); ?></code>
							<input type="text" id="smrk_login_page_slug" name="smrk_login_page_slug" value="<?php echo esc_attr( $current_slug ); ?>" placeholder="prihlaseni">
							<p class="description"><?php esc_html_e( 'Prázdné pole = modul nic neblokuje (bezpečný výchozí stav).', 'smrk-toolkit' ); ?></p>
						</td>
					</tr>
				</tbody>
			</table>

			<p class="submit">
				<?php submit_button( __( 'Uložit', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
			</p>
		</form>
	</div>
</div>
