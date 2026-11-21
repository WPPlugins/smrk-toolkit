<?php
/**
 * @var \Smrk\Modules\Redirects\RedirectsModule $module
 * @var bool $saved
 * @var bool $error
 * @var array<int,object> $rules
 */

use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Předvyplnění zdroje při příchodu z Monitor 404 ("Vytvořit redirect").
$prefill_source = isset( $_GET['smrk_prefill_source'] ) ? sanitize_text_field( wp_unslash( $_GET['smrk_prefill_source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Přesměrování', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php if ( $error ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Vyplň prosím zdrojovou i cílovou adresu (cíl není potřeba jen u 410 a 451).', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Vlastní přesměrování adres. Zdrojová adresa je relativní cesta (např. /stara-stranka), cílová adresa může být relativní nebo úplná URL.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<div class="smrk-tab-bar" data-tab-group="redirects-main">
			<button type="button" class="smrk-tab is-active" data-tab="pridat"><?php esc_html_e( 'Přidat', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="existujici"><?php esc_html_e( 'Existující pravidla', 'smrk-toolkit' ); ?></button>
		</div>

		<div class="smrk-tab-panel" data-tab-group="redirects-main" data-tab="pridat">
			<form method="post" class="smrk-redirects-form">
				<?php wp_nonce_field( 'smrk_redirects_add', 'smrk_redirects_nonce' ); ?>

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="smrk_redirects_source"><?php esc_html_e( 'Zdroj', 'smrk-toolkit' ); ?></label></th>
							<td><input type="text" id="smrk_redirects_source" name="smrk_redirects_source" class="regular-text" value="<?php echo esc_attr( $prefill_source ); ?>" placeholder="/stara-stranka" required></td>
						</tr>
						<tr>
							<th scope="row"><label for="smrk_redirects_target"><?php esc_html_e( 'Cíl', 'smrk-toolkit' ); ?></label></th>
							<td><input type="text" id="smrk_redirects_target" name="smrk_redirects_target" class="regular-text" placeholder="/nova-stranka">
								<p class="description"><?php esc_html_e( 'U typu 410 a 451 nech prázdné — adresa vrátí stránku 404 s tímto kódem.', 'smrk-toolkit' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="smrk_redirects_status"><?php esc_html_e( 'Typ', 'smrk-toolkit' ); ?></label></th>
							<td>
								<select id="smrk_redirects_status" name="smrk_redirects_status">
									<option value="301"><?php esc_html_e( '301 — trvalé', 'smrk-toolkit' ); ?></option>
									<option value="302"><?php esc_html_e( '302 — dočasné', 'smrk-toolkit' ); ?></option>
									<option value="303"><?php esc_html_e( '303 — jiná adresa (See Other)', 'smrk-toolkit' ); ?></option>
									<option value="307"><?php esc_html_e( '307 — dočasné, zachová metodu', 'smrk-toolkit' ); ?></option>
									<option value="308"><?php esc_html_e( '308 — trvalé, zachová metodu', 'smrk-toolkit' ); ?></option>
									<option value="410"><?php esc_html_e( '410 — obsah trvale odstraněn (bez cíle)', 'smrk-toolkit' ); ?></option>
									<option value="451"><?php esc_html_e( '451 — nedostupné z právních důvodů (bez cíle)', 'smrk-toolkit' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Velikost písmen', 'smrk-toolkit' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="smrk_redirects_case_sensitive" value="1">
									<?php esc_html_e( 'Rozlišovat velikost písmen', 'smrk-toolkit' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Zapnuto: pravidlo /En zachytí jen /En, ne /en. Vypnuto: zdroj se porovnává bez ohledu na velikost písmen. Regulární výrazy jsou case sensitive, pokud nezačínají (?i).', 'smrk-toolkit' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Regulární výraz', 'smrk-toolkit' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="smrk_redirects_is_regex" value="1">
									<?php esc_html_e( 'Zdroj chápat jako regulární výraz (PCRE, bez oddělovačů)', 'smrk-toolkit' ); ?>
								</label>

								<div class="smrk-example-box">
									<div class="smrk-example-box__label">
										<span class="dashicons dashicons-lightbulb"></span>
										<?php esc_html_e( 'Příklad — přesměrování celé přejmenované sekce', 'smrk-toolkit' ); ?>
									</div>
									<div class="smrk-example-box__row">
										<span class="smrk-example-box__key"><?php esc_html_e( 'Zdroj', 'smrk-toolkit' ); ?></span>
										<code>^/novinky/(.+)$</code>
									</div>
									<div class="smrk-example-box__row">
										<span class="smrk-example-box__key"><?php esc_html_e( 'Cíl', 'smrk-toolkit' ); ?></span>
										<code>/aktuality/$1</code>
									</div>
									<p class="smrk-example-box__note">
										<?php esc_html_e( 'Přesměruje např. /novinky/nazev-clanku na /aktuality/nazev-clanku. V cíli lze použít zpětné reference na zachycené skupiny ze zdroje ($1, $2...).', 'smrk-toolkit' ); ?>
									</p>
								</div>
							</td>
						</tr>
					</tbody>
				</table>

				<p class="submit">
					<?php submit_button( __( 'Přidat pravidlo', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
				</p>
			</form>
		</div>

		<div class="smrk-tab-panel" data-tab-group="redirects-main" data-tab="existujici" hidden>
			<?php if ( empty( $rules ) ) : ?>
				<p><?php esc_html_e( 'Zatím žádná pravidla.', 'smrk-toolkit' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Zdroj', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Cíl', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Typ', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Zásahy', 'smrk-toolkit' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rules as $rule ) : ?>
							<tr>
								<td><code><?php echo esc_html( $rule->source ); ?></code><?php echo $rule->is_regex ? ' <em>(regex)</em>' : ''; ?><?php echo ! empty( $rule->case_sensitive ) && ! $rule->is_regex ? ' <em>(' . esc_html__( 'rozlišuje velikost písmen', 'smrk-toolkit' ) . ')</em>' : ''; ?></td>
								<td><?php if ( '' !== $rule->target ) : ?><code><?php echo esc_html( $rule->target ); ?></code><?php else : ?>—<?php endif; ?></td>
								<td><?php echo esc_html( $rule->status_code ); ?></td>
								<td><?php echo esc_html( $rule->hits ); ?></td>
								<td>
									<?php if ( $module->can_test_source( $rule ) ) : ?>
										<a href="<?php echo esc_url( home_url( $rule->source ) ); ?>" target="_blank" rel="noopener">
											<?php esc_html_e( 'Vyzkoušet', 'smrk-toolkit' ); ?>
										</a>
										|
									<?php endif; ?>
									<a href="<?php echo esc_url( $module->delete_url( (int) $rule->id ) ); ?>" class="button-link-delete" data-smrk-confirm="<?php echo esc_attr( __( 'Opravdu smazat toto pravidlo?', 'smrk-toolkit' ) ); ?>">
										<?php esc_html_e( 'Smazat', 'smrk-toolkit' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>
</div>
