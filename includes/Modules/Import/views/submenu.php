<?php
/**
 * @var \Smrk\Modules\Import\ImportModule $module
 * @var array<string,array<int,\Smrk\Modules\Import\ImporterInterface>> $groups
 * @var bool $error
 * @var string $done_id
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Import', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $error ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Import nešel spustit — neznámý zdroj nebo je cílový modul vypnutý.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php if ( '' !== $done_id && $module->importer( $done_id ) ) : ?>
		<?php $smrk_done = $module->last_result( $done_id ); ?>
		<?php if ( $smrk_done ) : ?>
			<div class="notice <?php echo $smrk_done->done ? 'notice-success' : 'notice-warning'; ?> is-dismissible">
				<p>
					<?php
					echo esc_html(
						sprintf(
							$smrk_done->dry_run
								/* translators: 1: název zdroje, 2: naimportováno, 3: přeskočeno, 4: chyby */
								? __( 'Náhled %1$s: naimportovalo by se %2$d, přeskočilo %3$d, chyby %4$d. Nic se nezapsalo.', 'smrk-toolkit' )
								/* translators: 1: název zdroje, 2: naimportováno, 3: přeskočeno, 4: chyby */
								: __( 'Import %1$s: naimportováno %2$d, přeskočeno %3$d, chyby %4$d.', 'smrk-toolkit' ),
							$module->importer( $done_id )->label(),
							$smrk_done->imported,
							$smrk_done->skipped,
							$smrk_done->errors
						)
					);
					?>
					<?php if ( ! $smrk_done->done ) : ?>
						<strong><?php esc_html_e( 'Ještě není hotovo — pokračuj tlačítkem Pokračovat.', 'smrk-toolkit' ); ?></strong>
					<?php endif; ?>
				</p>
			</div>
		<?php endif; ?>
	<?php endif; ?>

	<div class="smrk-module-page smrk-module-page--wide">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Jednorázové převzetí dat z jiných pluginů. Nabízí se jen pluginy, které jsou právě aktivní. Zdrojová data se nemění ani nemažou.', 'smrk-toolkit' ); ?>
			</p>
			<p>
				<?php esc_html_e( 'Import jde pustit opakovaně — co už v Toolkitu je, se přeskočí a nic se nezdvojí. Nejdřív si pusť Náhled, ten nic nezapíše.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<?php if ( empty( $groups ) ) : ?>
			<p><?php esc_html_e( 'Není aktivní žádný plugin, ze kterého jde importovat. Zapni zdrojový plugin (např. Yoast SEO nebo Redirection) a stránku obnov.', 'smrk-toolkit' ); ?></p>
		<?php endif; ?>

		<?php foreach ( $groups as $smrk_group => $smrk_importers ) : ?>
			<h2><?php echo esc_html( $smrk_group ); ?></h2>

			<table class="widefat striped smrk-import-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Zdroj', 'smrk-toolkit' ); ?></th>
						<th><?php esc_html_e( 'Data v DB', 'smrk-toolkit' ); ?></th>
						<th><?php esc_html_e( 'Cíl', 'smrk-toolkit' ); ?></th>
						<th><?php esc_html_e( 'Poslední běh', 'smrk-toolkit' ); ?></th>
						<th><?php esc_html_e( 'Akce', 'smrk-toolkit' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $smrk_importers as $smrk_importer ) : ?>
						<?php
						$smrk_count   = $smrk_importer->count();
						$smrk_enabled = $module->target_enabled( $smrk_importer );
						$smrk_last    = $module->last_result( $smrk_importer->id() );
						?>
						<tr id="smrk-import-<?php echo esc_attr( $smrk_importer->id() ); ?>">
							<td>
								<strong><?php echo esc_html( $smrk_importer->label() ); ?></strong>
								<p class="description"><?php echo esc_html( $smrk_importer->description() ); ?></p>
							</td>
							<td data-label="<?php esc_attr_e( 'Data v DB', 'smrk-toolkit' ); ?>">
								<?php if ( $smrk_count > 0 ) : ?>
									<?php
									/* translators: %d: počet položek */
									echo esc_html( sprintf( _n( '%d položka', '%d položek', $smrk_count, 'smrk-toolkit' ), $smrk_count ) );
									?>
								<?php else : ?>
									<span class="description"><?php esc_html_e( 'Nenalezena', 'smrk-toolkit' ); ?></span>
								<?php endif; ?>
							</td>
							<td data-label="<?php esc_attr_e( 'Cíl', 'smrk-toolkit' ); ?>">
								<?php echo esc_html( $module->target_label( $smrk_importer ) ); ?>
								<?php if ( ! $smrk_enabled ) : ?>
									<br><span class="smrk-status smrk-status--warning"><?php esc_html_e( 'Modul vypnutý', 'smrk-toolkit' ); ?></span>
								<?php endif; ?>
							</td>
							<td data-label="<?php esc_attr_e( 'Poslední běh', 'smrk-toolkit' ); ?>">
								<?php if ( $smrk_last ) : ?>
									<details>
										<summary>
											<?php
											echo esc_html(
												sprintf(
													/* translators: 1: náhled/import, 2: naimportováno, 3: přeskočeno, 4: chyby */
													__( '%1$s: naimportováno %2$d, přeskočeno %3$d, chyby %4$d', 'smrk-toolkit' ),
													$smrk_last->dry_run ? __( 'Náhled', 'smrk-toolkit' ) : __( 'Import', 'smrk-toolkit' ),
													$smrk_last->imported,
													$smrk_last->skipped,
													$smrk_last->errors
												)
											);
											?>
											<?php if ( ! $smrk_last->done ) : ?>
												<span class="smrk-status smrk-status--warning"><?php esc_html_e( 'Rozpracováno', 'smrk-toolkit' ); ?></span>
											<?php endif; ?>
										</summary>
										<p class="description">
											<?php
											echo esc_html(
												sprintf(
													/* translators: 1: datum a čas, 2: zpracováno, 3: celkem */
													__( '%1$s — zpracováno %2$d z %3$d položek.', 'smrk-toolkit' ),
													$smrk_last->finished_at,
													$smrk_last->offset,
													$smrk_last->total
												)
											);
											?>
										</p>
										<?php if ( $smrk_last->skip_reasons ) : ?>
											<ul class="smrk-import-list">
												<?php foreach ( $smrk_last->skip_reasons as $smrk_reason => $smrk_reason_count ) : ?>
													<li><?php echo esc_html( $smrk_reason . ': ' . $smrk_reason_count ); ?></li>
												<?php endforeach; ?>
											</ul>
										<?php endif; ?>
										<?php if ( $smrk_last->unsupported ) : ?>
											<p class="description"><?php esc_html_e( 'Toolkit nepodporuje (nepřevedeno):', 'smrk-toolkit' ); ?></p>
											<ul class="smrk-import-list">
												<?php foreach ( $smrk_last->unsupported as $smrk_what => $smrk_what_count ) : ?>
													<li><?php echo esc_html( $smrk_what . ': ' . $smrk_what_count ); ?></li>
												<?php endforeach; ?>
											</ul>
										<?php endif; ?>
										<?php if ( $smrk_last->messages ) : ?>
											<ul class="smrk-import-list smrk-import-list--messages">
												<?php foreach ( $smrk_last->messages as $smrk_message ) : ?>
													<li><code><?php echo esc_html( $smrk_message ); ?></code></li>
												<?php endforeach; ?>
											</ul>
										<?php endif; ?>
									</details>
								<?php else : ?>
									<span class="description">—</span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $smrk_count > 0 && $smrk_enabled ) : ?>
									<form method="post" class="smrk-import-actions">
										<?php wp_nonce_field( 'smrk_import_run', 'smrk_import_nonce' ); ?>
										<input type="hidden" name="smrk_import_id" value="<?php echo esc_attr( $smrk_importer->id() ); ?>">
										<?php if ( $smrk_last && ! $smrk_last->done ) : ?>
											<button type="submit" name="smrk_import_mode" value="continue" class="button button-primary"><?php esc_html_e( 'Pokračovat', 'smrk-toolkit' ); ?></button>
										<?php endif; ?>
										<button type="submit" name="smrk_import_mode" value="preview" class="button"><?php esc_html_e( 'Náhled', 'smrk-toolkit' ); ?></button>
										<button type="submit" name="smrk_import_mode" value="import" class="button<?php echo $smrk_last && ! $smrk_last->done ? '' : ' button-primary'; ?>"><?php esc_html_e( 'Spustit import', 'smrk-toolkit' ); ?></button>
									</form>
								<?php elseif ( $smrk_count > 0 ) : ?>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=smrk' ) ); ?>"><?php esc_html_e( 'Zapnout cílový modul', 'smrk-toolkit' ); ?></a>
								<?php else : ?>
									<span class="description">—</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>

		<p class="description">
			<?php esc_html_e( 'Z příkazové řádky: wp smrk-import list a wp smrk-import run <id> [--dry-run].', 'smrk-toolkit' ); ?>
		</p>
	</div>
</div>
