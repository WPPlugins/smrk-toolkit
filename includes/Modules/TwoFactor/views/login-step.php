<?php
/**
 * Druhý krok přihlášení (uvnitř login_header()/login_footer() z wp-login.php).
 *
 * @var string $action_url
 * @var string $grace_date Datum konce odkladu, prázdné = přeskočit nejde.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form name="smrk_2fa_form" id="loginform" action="<?php echo esc_url( $action_url ); ?>" method="post" autocomplete="off">
	<?php wp_nonce_field( 'smrk_2fa_login', 'smrk_2fa_nonce' ); ?>

	<p>
		<label for="smrk_2fa_code"><?php esc_html_e( 'Ověřovací kód', 'smrk-toolkit' ); ?></label>
		<input type="text" name="smrk_2fa_code" id="smrk_2fa_code" class="input" value="" size="20" autocomplete="one-time-code" autocapitalize="off" spellcheck="false" required="required">
	</p>

	<p class="description"><?php esc_html_e( 'Nemáš u sebe telefon? Zadej do stejného pole jeden ze záložních kódů (např. abcd-efgh). Každý jde použít jen jednou.', 'smrk-toolkit' ); ?></p>

	<p class="submit">
		<input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Ověřit a přihlásit', 'smrk-toolkit' ); ?>">
	</p>

	<?php if ( '' !== $grace_date ) : ?>
		<p class="smrk-2fa-skip">
			<?php
			/* translators: %s: datum konce odkladu */
			echo esc_html( sprintf( __( 'Ověření kódem je zatím nepovinné, přeskočit ho jde do %s.', 'smrk-toolkit' ), $grace_date ) );
			?>
			<button type="submit" name="smrk_2fa_skip" value="1" class="button button-secondary" formnovalidate="formnovalidate"><?php esc_html_e( 'Přeskočit a přihlásit', 'smrk-toolkit' ); ?></button>
		</p>
	<?php endif; ?>
</form>

<p id="nav">
	<a href="<?php echo esc_url( wp_login_url() ); ?>"><?php esc_html_e( '← Zpět na přihlášení', 'smrk-toolkit' ); ?></a>
</p>
