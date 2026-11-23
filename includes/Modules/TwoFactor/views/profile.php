<?php
/**
 * Sekce 2FA v profilu uživatele (uvnitř formuláře profilu WordPressu).
 *
 * @var \WP_User                                      $user
 * @var \Smrk\Modules\TwoFactor\UserTwoFactor         $tfa
 * @var \Smrk\Modules\TwoFactor\TwoFactorModule       $module
 * @var bool                                          $is_self
 * @var array{secret:string,uri:string}|null          $setup
 * @var array<int,string>                             $codes
 */

use Smrk\Modules\TwoFactor\Totp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smrk_enabled    = $tfa->is_enabled();
$smrk_enforced   = $module->is_enforced_for( $user );
$smrk_locked     = $tfa->locked_for();
$smrk_codes_left = $tfa->recovery_codes_left();
?>
<div class="smrk-2fa" id="smrk-2fa">
	<h2><?php esc_html_e( 'Dvoufázové přihlášení', 'smrk-toolkit' ); ?></h2>
	<?php wp_nonce_field( 'smrk_2fa_profile_' . $user->ID, 'smrk_2fa_nonce' ); ?>

	<?php if ( ! empty( $codes ) ) : ?>
		<div class="smrk-2fa__codes notice notice-success inline">
			<p><strong><?php esc_html_e( 'Záložní kódy — ulož si je hned (vytiskni nebo vlož do správce hesel). Znovu se už nezobrazí.', 'smrk-toolkit' ); ?></strong></p>
			<ol class="smrk-2fa__code-list">
				<?php foreach ( $codes as $smrk_code ) : ?>
					<li><code><?php echo esc_html( $smrk_code ); ?></code></li>
				<?php endforeach; ?>
			</ol>
			<p class="description"><?php esc_html_e( 'Každý kód jde při přihlášení použít místo kódu z aplikace jen jednou — třeba když ztratíš telefon.', 'smrk-toolkit' ); ?></p>
		</div>
	<?php endif; ?>

	<table class="form-table" role="presentation">
		<tbody>
			<tr>
				<th scope="row"><?php esc_html_e( 'Stav', 'smrk-toolkit' ); ?></th>
				<td>
					<?php if ( $smrk_enabled ) : ?>
						<span class="smrk-2fa__status smrk-2fa__status--on"><?php esc_html_e( 'Zapnuto', 'smrk-toolkit' ); ?></span>
						<?php if ( $tfa->enabled_at() ) : ?>
							<?php
							/* translators: %s: datum zapnutí */
							echo esc_html( sprintf( __( 'od %s', 'smrk-toolkit' ), wp_date( get_option( 'date_format' ), $tfa->enabled_at() ) ) );
							?>
						<?php endif; ?>
						<p class="description">
							<?php
							/* translators: %d: počet zbývajících záložních kódů */
							echo esc_html( sprintf( __( 'Nepoužité záložní kódy: %d', 'smrk-toolkit' ), $smrk_codes_left ) );
							?>
						</p>
					<?php else : ?>
						<span class="smrk-2fa__status"><?php esc_html_e( 'Vypnuto', 'smrk-toolkit' ); ?></span>
						<?php if ( $smrk_enforced ) : ?>
							<p class="description"><strong><?php esc_html_e( 'Pro tuhle roli je dvoufázové přihlášení povinné.', 'smrk-toolkit' ); ?></strong></p>
						<?php endif; ?>
					<?php endif; ?>

					<?php if ( $smrk_locked > 0 ) : ?>
						<p class="description"><?php esc_html_e( 'Zadávání kódu je po opakovaných neplatných pokusech dočasně zablokované.', 'smrk-toolkit' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>

			<?php if ( null !== $setup ) : ?>
				<tr class="smrk-2fa__setup">
					<th scope="row">
						<?php echo $smrk_enabled ? esc_html__( 'Nový klíč', 'smrk-toolkit' ) : esc_html__( 'Spárování aplikace', 'smrk-toolkit' ); ?>
					</th>
					<td>
						<ol class="smrk-2fa__steps">
							<li><?php esc_html_e( 'V telefonu otevři aplikaci pro ověřování (Google Authenticator, Microsoft Authenticator, Authy, 1Password…) a přidej nový účet.', 'smrk-toolkit' ); ?></li>
							<li><?php esc_html_e( 'Naskenuj QR kód, nebo klíč pod ním opiš ručně (typ „podle času“).', 'smrk-toolkit' ); ?></li>
							<li><?php esc_html_e( 'Opiš 6místný kód z aplikace do pole níže a klikni na Aktualizovat profil.', 'smrk-toolkit' ); ?></li>
						</ol>

						<div class="smrk-2fa__qr" data-smrk-2fa-qr="<?php echo esc_attr( $setup['uri'] ); ?>" role="img" aria-label="<?php esc_attr_e( 'QR kód pro aplikaci pro ověřování', 'smrk-toolkit' ); ?>">
							<noscript><?php esc_html_e( 'QR kód se zobrazí jen se zapnutým JavaScriptem — použij klíč níže.', 'smrk-toolkit' ); ?></noscript>
						</div>

						<p>
							<?php esc_html_e( 'Klíč pro ruční zadání:', 'smrk-toolkit' ); ?>
							<code class="smrk-2fa__secret"><?php echo esc_html( Totp::format_secret( $setup['secret'] ) ); ?></code>
						</p>

						<p>
							<label for="smrk_2fa_setup_code"><?php esc_html_e( 'Ověřovací kód z aplikace', 'smrk-toolkit' ); ?></label><br>
							<input type="text" id="smrk_2fa_setup_code" name="smrk_2fa_setup_code" class="regular-text smrk-2fa__code-input" value="" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" placeholder="123456">
						</p>

						<?php if ( $smrk_enabled ) : ?>
							<p class="description"><?php esc_html_e( 'Dokud nový klíč neověříš kódem, platí dál ten původní.', 'smrk-toolkit' ); ?></p>
							<label><input type="checkbox" name="smrk_2fa_cancel_rekey" value="1"> <?php esc_html_e( 'Zrušit výměnu klíče', 'smrk-toolkit' ); ?></label>
						<?php endif; ?>
					</td>
				</tr>
			<?php endif; ?>

			<?php if ( $is_self && $smrk_enabled ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Akce', 'smrk-toolkit' ); ?></th>
					<td>
						<fieldset class="smrk-2fa__actions">
							<label><input type="checkbox" name="smrk_2fa_regenerate" value="1"> <?php esc_html_e( 'Vygenerovat nové záložní kódy (staré přestanou platit)', 'smrk-toolkit' ); ?></label><br>
							<?php if ( null === $setup ) : ?>
								<label><input type="checkbox" name="smrk_2fa_new_secret" value="1"> <?php esc_html_e( 'Spárovat nový klíč (např. nový telefon)', 'smrk-toolkit' ); ?></label><br>
							<?php endif; ?>
							<?php if ( ! $smrk_enforced ) : ?>
								<label><input type="checkbox" name="smrk_2fa_disable" value="1" data-smrk-2fa-confirm="<?php esc_attr_e( 'Opravdu vypnout dvoufázové přihlášení? Klíč i záložní kódy se smažou.', 'smrk-toolkit' ); ?>"> <?php esc_html_e( 'Vypnout dvoufázové přihlášení', 'smrk-toolkit' ); ?></label>
							<?php endif; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Zaškrtnuté akce se provedou tlačítkem Aktualizovat profil.', 'smrk-toolkit' ); ?></p>
					</td>
				</tr>
			<?php endif; ?>

			<?php if ( ! $is_self && ( $smrk_enabled || $smrk_locked > 0 ) ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Správa', 'smrk-toolkit' ); ?></th>
					<td>
						<fieldset class="smrk-2fa__actions">
							<?php if ( $smrk_enabled ) : ?>
								<label><input type="checkbox" name="smrk_2fa_disable" value="1" data-smrk-2fa-confirm="<?php esc_attr_e( 'Opravdu uživateli vypnout dvoufázové přihlášení? Klíč i záložní kódy se smažou.', 'smrk-toolkit' ); ?>"> <?php esc_html_e( 'Nouzově vypnout dvoufázové přihlášení (ztracený telefon i záložní kódy)', 'smrk-toolkit' ); ?></label><br>
							<?php endif; ?>
							<?php if ( $smrk_locked > 0 ) : ?>
								<label><input type="checkbox" name="smrk_2fa_unlock" value="1"> <?php esc_html_e( 'Zrušit blokaci zadávání kódu', 'smrk-toolkit' ); ?></label>
							<?php endif; ?>
						</fieldset>
						<?php if ( $smrk_enforced ) : ?>
							<p class="description"><?php esc_html_e( 'Role uživatele 2FA vyžaduje — po vypnutí ho při dalším vstupu do administrace bude muset nastavit znovu.', 'smrk-toolkit' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			<?php endif; ?>
		</tbody>
	</table>
</div>
