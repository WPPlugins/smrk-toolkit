<?php
/**
 * @var \Smrk\Modules\Backup\BackupModule $module
 * @var array<int,\stdClass> $backups
 * @var array{auto_enabled:bool, keep_auto:int} $config
 */

use Smrk\Support\Conflicts;
use Smrk\Support\Warnings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Zálohování', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( isset( $_GET['smrk_backup_done'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Záloha vytvořena.', 'smrk-toolkit' ); ?></p></div>
	<?php elseif ( isset( $_GET['smrk_backup_deleted'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Záloha smazána.', 'smrk-toolkit' ); ?></p></div>
	<?php elseif ( isset( $_GET['smrk_backup_restored'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Obnova proběhla úspěšně. Pro jistotu přibyla ještě záloha stavu před obnovou.', 'smrk-toolkit' ); ?></p></div>
	<?php elseif ( isset( $_GET['smrk_backup_restore_error'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-error is-dismissible"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['smrk_backup_restore_error'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
	<?php elseif ( isset( $_GET['smrk_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>
	<?php Warnings::render_notice( $module->warnings() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Zálohy databáze (.sql) — na klik i automaticky, uložené v uploads/smrk_backup/ pod náhodným názvem. Stažení i obnova jdou vždy přes tuhle stránku, soubory nejsou nikde veřejně odkázané.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<div class="smrk-tab-bar" data-tab-group="backup-main">
			<button type="button" class="smrk-tab is-active" data-tab="zalohy"><?php esc_html_e( 'Zálohy', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="nastaveni"><?php esc_html_e( 'Automatické zálohování', 'smrk-toolkit' ); ?></button>
		</div>

		<div class="smrk-tab-panel" data-tab-group="backup-main" data-tab="zalohy">
			<form method="post" style="margin: 12px 0;">
				<?php wp_nonce_field( 'smrk_backup_create', 'smrk_backup_create_nonce' ); ?>
				<?php submit_button( __( 'Vytvořit zálohu teď', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
			</form>

			<?php if ( empty( $backups ) ) : ?>
				<p><?php esc_html_e( 'Zatím žádné zálohy.', 'smrk-toolkit' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Vytvořeno', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Typ', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Poznámka', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Velikost', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Akce', 'smrk-toolkit' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $backups as $backup ) : ?>
							<tr>
								<td><?php echo esc_html( mysql2date( 'j. n. Y H:i', $backup->created_at ) ); ?></td>
								<td>
									<?php if ( 'auto' === $backup->type ) : ?>
										<span class="smrk-status"><?php esc_html_e( 'Automatická', 'smrk-toolkit' ); ?></span>
									<?php else : ?>
										<span class="smrk-status"><?php esc_html_e( 'Ruční', 'smrk-toolkit' ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $backup->note ); ?></td>
								<td><?php echo esc_html( size_format( (int) $backup->size ) ); ?></td>
								<td>
									<a href="<?php echo esc_url( $module->download_url( (int) $backup->id ) ); ?>" class="button button-small">
										<?php esc_html_e( 'Stáhnout', 'smrk-toolkit' ); ?>
									</a>
									<a
										href="<?php echo esc_url( $module->restore_url( (int) $backup->id ) ); ?>"
										class="button button-small"
										data-smrk-confirm="<?php echo esc_attr( __( 'Opravdu obnovit databázi z téhle zálohy? Aktuální stav se PŘEPÍŠE (i tak se ale pro jistotu ještě před obnovou uloží záloha aktuálního stavu).', 'smrk-toolkit' ) ); ?>"
									>
										<?php esc_html_e( 'Obnovit', 'smrk-toolkit' ); ?>
									</a>
									<a
										href="<?php echo esc_url( $module->delete_url( (int) $backup->id ) ); ?>"
										class="button button-small smrk-button-danger"
										data-smrk-confirm="<?php echo esc_attr( __( 'Opravdu smazat tuhle zálohu?', 'smrk-toolkit' ) ); ?>"
									>
										<?php esc_html_e( 'Smazat', 'smrk-toolkit' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<div class="smrk-tab-panel" data-tab-group="backup-main" data-tab="nastaveni" hidden>
			<form method="post">
				<?php wp_nonce_field( 'smrk_backup_settings', 'smrk_backup_settings_nonce' ); ?>

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Automatické zálohy', 'smrk-toolkit' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="smrk_backup_auto_enabled" value="1" <?php checked( ! empty( $config['auto_enabled'] ) ); ?>>
									<?php esc_html_e( 'Zálohovat automaticky 1× denně', 'smrk-toolkit' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Přes nativní WP-Cron — spustí se při první návštěvě webu po termínu, ne přesně na čas.', 'smrk-toolkit' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="smrk_backup_keep_auto"><?php esc_html_e( 'Kolik automatických záloh držet', 'smrk-toolkit' ); ?></label></th>
							<td>
								<input type="number" id="smrk_backup_keep_auto" name="smrk_backup_keep_auto" min="1" max="30" class="small-text" value="<?php echo esc_attr( (string) $config['keep_auto'] ); ?>">
								<p class="description">
									<?php esc_html_e( 'Starší automatické zálohy nad tenhle počet se po každé nové automaticky smažou. Ruční zálohy tenhle limit nepočítá a musí se mazat ručně.', 'smrk-toolkit' ); ?>
								</p>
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
