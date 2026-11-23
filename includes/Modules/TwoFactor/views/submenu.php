<?php
/**
 * @var \Smrk\Modules\TwoFactor\TwoFactorModule $module
 * @var bool $saved
 */

use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smrk_config  = $module->config();
$smrk_roles   = wp_roles()->get_names();
$smrk_windows = array(
	0 => __( 'Bez tolerance (jen aktuální kód, 30 s)', 'smrk-toolkit' ),
	1 => __( '± 30 s — doporučeno', 'smrk-toolkit' ),
	2 => __( '± 60 s', 'smrk-toolkit' ),
);
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( '2FA přihlášení', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php if ( $module->is_disabled_by_constant() ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'Modul je vypnutý konstantou SMRK_2FA_DISABLE ve wp-config.php — přihlašuje se jen heslem. Nastavení uživatelů zůstává uložené.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Po zadání hesla se přihlášení dokončí 6místným kódem z aplikace pro ověřování — Google Authenticator, Microsoft Authenticator, Authy, 1Password a další (standard TOTP). Kdo nemá telefon u sebe, použije jeden ze záložních kódů.', 'smrk-toolkit' ); ?>
			</p>
			<p>
				<?php esc_html_e( 'Každý uživatel si 2FA zapíná sám v Uživatelé → Profil, sekce Dvoufázové přihlášení. Administrátor ho tam může jinému uživateli nouzově vypnout. Hesla aplikací (REST API) 2FA nepodléhají.', 'smrk-toolkit' ); ?>
			</p>
			<p>
				<?php
				/* translators: %d: počet uživatelů */
				echo esc_html( sprintf( __( 'Uživatelé se zapnutým 2FA: %d.', 'smrk-toolkit' ), $module->enabled_users_count() ) );
				?>
				<a href="<?php echo esc_url( admin_url( 'profile.php#smrk-2fa' ) ); ?>"><?php esc_html_e( 'Nastavit u svého účtu', 'smrk-toolkit' ); ?></a>
			</p>
		</div>

		<form method="post">
			<?php wp_nonce_field( 'smrk_two_factor_save', 'smrk_two_factor_nonce' ); ?>

			<h2><?php esc_html_e( 'Vynutit nastavení 2FA po přihlášení', 'smrk-toolkit' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Uživatel vybrané role bez nastaveného 2FA se po přihlášení dostane jen do svého profilu, dokud aplikaci nespáruje. Ostatní si 2FA zapínají dobrovolně.', 'smrk-toolkit' ); ?></p>

			<div class="smrk-checkbox-list">
				<?php foreach ( $smrk_roles as $smrk_role => $smrk_role_name ) : ?>
					<label>
						<input type="checkbox" name="smrk_two_factor_roles[]" value="<?php echo esc_attr( $smrk_role ); ?>" <?php checked( in_array( $smrk_role, $smrk_config['enforced_roles'], true ) ); ?>>
						<?php echo esc_html( translate_user_role( $smrk_role_name ) ); ?>
					</label>
				<?php endforeach; ?>
			</div>

			<div class="smrk-checkbox-list smrk-2fa-grace">
				<label>
					<input type="checkbox" name="smrk_two_factor_grace" value="1" <?php checked( '' !== $smrk_config['grace_until'] ); ?>>
					<?php esc_html_e( 'Volitelně umožnit přeskočení nastavení 2FA do', 'smrk-toolkit' ); ?>
					<input type="date" name="smrk_two_factor_grace_until" value="<?php echo esc_attr( $smrk_config['grace_until'] ); ?>" aria-label="<?php esc_attr_e( 'Datum konce odkladu', 'smrk-toolkit' ); ?>">
				</label>
				<p class="description">
					<?php esc_html_e( 'Do zvoleného dne (včetně) může uživatel výzvu po každém přihlášení přeskočit a kdo už 2FA má, může při přihlášení přeskočit zadání kódu. Potom se 2FA vynutí.', 'smrk-toolkit' ); ?>
					<?php if ( '' !== $smrk_config['grace_until'] && ! $module->in_grace() ) : ?>
						<strong><?php esc_html_e( 'Odklad už skončil, nastavení je vynucené.', 'smrk-toolkit' ); ?></strong>
					<?php endif; ?>
				</p>
			</div>

			<h2><?php esc_html_e( 'Tolerance časového posunu', 'smrk-toolkit' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Kolik předchozích a následujících kódů se ještě přijme, když hodiny telefonu a serveru nejdou úplně stejně.', 'smrk-toolkit' ); ?></p>

			<div class="smrk-checkbox-list">
				<?php foreach ( $smrk_windows as $smrk_window => $smrk_window_label ) : ?>
					<label>
						<input type="radio" name="smrk_two_factor_window" value="<?php echo esc_attr( (string) $smrk_window ); ?>" <?php checked( $smrk_window, $smrk_config['window'] ); ?>>
						<?php echo esc_html( $smrk_window_label ); ?>
					</label>
				<?php endforeach; ?>
			</div>

			<h2><?php esc_html_e( 'Zabezpečení', 'smrk-toolkit' ); ?></h2>
			<ul class="ul-disc">
				<li><?php esc_html_e( 'Tajné klíče jsou v databázi šifrované (libsodium) klíčem odvozeným ze solí ve wp-config.php, nebo z konstanty SMRK_2FA_KEY, pokud ji nadefinuješ. Po změně solí nebo klíče se jde přihlásit jen záložním kódem a aplikaci je potřeba spárovat znovu.', 'smrk-toolkit' ); ?></li>
				<li><?php esc_html_e( 'Po 3 neplatných kódech je potřeba znovu zadat heslo, po 5 se zadávání kódu na 15 minut zablokuje. Jeden kód z aplikace nejde použít dvakrát.', 'smrk-toolkit' ); ?></li>
				<li><?php esc_html_e( 'Záchranná brzda: define( \'SMRK_2FA_DISABLE\', true ); ve wp-config.php modul vypne a přihlásí se jen heslem.', 'smrk-toolkit' ); ?></li>
			</ul>

			<p class="submit">
				<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
			</p>
		</form>
	</div>
</div>
