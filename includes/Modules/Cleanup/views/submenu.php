<?php
/**
 * @var \Smrk\Modules\Cleanup\CleanupModule $module
 * @var array{revisions_keep:int, auto_draft_days:int, trash_days:int} $config
 * @var array{revisions:int, drafts_trash:int, transients:int}|null $result
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Cleanup', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $result ) : ?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				$parts = array();

				if ( isset( $result['revisions'] ) ) {
					/* translators: %d: počet smazaných revizí */
					$parts[] = sprintf( _n( '%d revize', '%d revizí', $result['revisions'], 'smrk-toolkit' ), $result['revisions'] );
				}

				if ( isset( $result['drafts_trash'] ) ) {
					/* translators: %d: počet smazaných auto-draftů a položek koše */
					$parts[] = sprintf( _n( '%d položka z auto-draftů/koše', '%d položek z auto-draftů/koše', $result['drafts_trash'], 'smrk-toolkit' ), $result['drafts_trash'] );
				}

				if ( isset( $result['transients'] ) ) {
					/* translators: %d: počet prošlých transients */
					$parts[] = sprintf( _n( '%d prošlý transient', '%d prošlých transients', $result['transients'], 'smrk-toolkit' ), $result['transients'] );
				}

				echo esc_html( __( 'Hotovo — smazáno: ', 'smrk-toolkit' ) . implode( ', ', $parts ) . '.' );
				?>
			</p>
		</div>
	<?php elseif ( isset( $_GET['smrk_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Bezpečné pročištění databáze — vyber, co se má smazat, a spusť. Mazání jde vždy přes standardní WP funkce (ne přímo SQL), takže se uklidí i navázaná meta data.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<div class="smrk-tab-bar" data-tab-group="cleanup-main">
			<button type="button" class="smrk-tab is-active" data-tab="provest"><?php esc_html_e( 'Provést', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="nastaveni"><?php esc_html_e( 'Nastavení', 'smrk-toolkit' ); ?></button>
		</div>

		<div class="smrk-tab-panel" data-tab-group="cleanup-main" data-tab="provest">
			<form method="post">
				<?php wp_nonce_field( 'smrk_cleanup_run', 'smrk_cleanup_run_nonce' ); ?>

				<div class="smrk-checkbox-list">
					<label>
						<input type="checkbox" name="smrk_cleanup_targets[]" value="revisions" checked>
						<?php
						printf(
							/* translators: %d: kolik revizí zůstane */
							esc_html__( 'Staré revize příspěvků (nechá posledních %d na příspěvek)', 'smrk-toolkit' ),
							(int) $config['revisions_keep']
						);
						?>
						<span class="smrk-count-badge"><?php echo esc_html( $module->count_label( $module->count_excess_revisions() ) ); ?></span>
					</label>
					<label>
						<input type="checkbox" name="smrk_cleanup_targets[]" value="drafts_trash" checked>
						<?php
						printf(
							/* translators: 1: dny pro auto-drafty, 2: dny pro koš */
							esc_html__( 'Nedokončené koncepty starší %1$d dnů a koš (příspěvky i komentáře) starší %2$d dnů', 'smrk-toolkit' ),
							(int) $config['auto_draft_days'],
							(int) $config['trash_days']
						);
						?>
						<span class="smrk-count-badge"><?php echo esc_html( $module->count_label( $module->count_drafts_and_trash() ) ); ?></span>
					</label>
					<label>
						<input type="checkbox" name="smrk_cleanup_targets[]" value="transients" checked>
						<?php esc_html_e( 'Prošlé transients (dočasná cache data)', 'smrk-toolkit' ); ?>
						<span class="smrk-count-badge"><?php echo esc_html( $module->count_label( $module->count_expired_transients() ) ); ?></span>
					</label>
				</div>

				<?php if ( $module->backup_available() ) : ?>
					<p style="margin-top:16px;">
						<label>
							<input type="checkbox" name="smrk_cleanup_create_backup" value="1" checked>
							<?php esc_html_e( 'Vytvořit zálohu databáze před spuštěním', 'smrk-toolkit' ); ?>
						</label>
					</p>
				<?php endif; ?>

				<p class="submit">
					<?php submit_button( __( 'Spustit pročištění', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
				</p>
			</form>
		</div>

		<div class="smrk-tab-panel" data-tab-group="cleanup-main" data-tab="nastaveni" hidden>
			<form method="post">
				<?php wp_nonce_field( 'smrk_cleanup_settings', 'smrk_cleanup_settings_nonce' ); ?>

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="smrk_cleanup_revisions_keep"><?php esc_html_e( 'Kolik revizí na příspěvek nechat', 'smrk-toolkit' ); ?></label></th>
							<td>
								<input type="number" id="smrk_cleanup_revisions_keep" name="smrk_cleanup_revisions_keep" min="0" max="100" class="small-text" value="<?php echo esc_attr( (string) $config['revisions_keep'] ); ?>">
								<p class="description"><?php esc_html_e( 'Platí pro tlačítko "Provést" i napřed — WP si nově vzniklé revize nad tenhle počet sám průběžně maže.', 'smrk-toolkit' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="smrk_cleanup_auto_draft_days"><?php esc_html_e( 'Stáří nedokončených konceptů (dny)', 'smrk-toolkit' ); ?></label></th>
							<td>
								<input type="number" id="smrk_cleanup_auto_draft_days" name="smrk_cleanup_auto_draft_days" min="0" max="365" class="small-text" value="<?php echo esc_attr( (string) $config['auto_draft_days'] ); ?>">
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="smrk_cleanup_trash_days"><?php esc_html_e( 'Stáří koše (dny)', 'smrk-toolkit' ); ?></label></th>
							<td>
								<input type="number" id="smrk_cleanup_trash_days" name="smrk_cleanup_trash_days" min="0" max="365" class="small-text" value="<?php echo esc_attr( (string) $config['trash_days'] ); ?>">
							</td>
						</tr>
					</tbody>
				</table>

				<p class="submit">
					<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
				</p>
			</form>
		</div>
	</div>
</div>
