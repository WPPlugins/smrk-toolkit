<?php
/**
 * @var \Smrk\Modules\SearchReplace\SearchReplaceModule $module
 * @var array<int,string> $tables
 * @var int $error
 * @var array{search:string,replace:string,tables:array<int,string>,matches:array<int,array{table:string,id:int,label:string,count:int}>}|null $preview
 * @var string $preview_token
 * @var int|false|null $executed_count
 */

use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Search & Replace', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( null !== $executed_count ) : ?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				if ( false === $executed_count ) {
					esc_html_e( 'Výsledek se nepodařilo dohledat (transient vypršel) — pravděpodobně už proběhlo.', 'smrk-toolkit' );
				} else {
					printf(
						/* translators: %d: počet nahrazení */
						esc_html( _n( 'Hotovo — provedeno %d nahrazení.', 'Hotovo — provedeno %d nahrazení.', (int) $executed_count, 'smrk-toolkit' ) ),
						(int) $executed_count
					);
				}
				?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( 1 === $error ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Vyplň hledaný výraz a vyber aspoň jednu tabulku.', 'smrk-toolkit' ); ?></p></div>
	<?php elseif ( 2 === $error ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Náhled vypršel nebo je neplatný — spusť dry-run znovu.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Hromadné nahrazení textu napříč databází — bezpečné i pro serializovaná data (ACF pole, widgety apod.). Než se cokoliv změní, musíš nejdřív spustit náhled (dry-run).', 'smrk-toolkit' ); ?>
			</p>
			<p>
				<strong><?php esc_html_e( 'Doporučujeme zálohu databáze před spuštěním.', 'smrk-toolkit' ); ?></strong>
				<?php esc_html_e( 'Citlivé klíče v nastavení webu (siteurl, home, aktivní pluginy, bezpečnostní klíče apod.) jsou z náhledu i provedení natvrdo vyloučené.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<div class="smrk-tab-bar" data-tab-group="sr-main">
			<button type="button" class="smrk-tab is-active" data-tab="obecne"><?php esc_html_e( 'Obecné', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="export"><?php esc_html_e( 'Export databáze', 'smrk-toolkit' ); ?></button>
		</div>

		<div class="smrk-tab-panel" data-tab-group="sr-main" data-tab="obecne">
			<?php if ( $preview ) : ?>
				<h2><?php esc_html_e( 'Náhled', 'smrk-toolkit' ); ?></h2>

				<p>
					<?php
					printf(
						/* translators: 1: hledaný výraz, 2: nahrazovaný výraz */
						esc_html__( 'Hledám „%1$s“ → nahradím za „%2$s“.', 'smrk-toolkit' ),
						'<code>' . esc_html( $preview['search'] ) . '</code>',
						'<code>' . esc_html( $preview['replace'] ) . '</code>'
					);
					?>
				</p>

				<?php if ( empty( $preview['matches'] ) ) : ?>
					<p><?php esc_html_e( 'Žádné shody nenalezeny.', 'smrk-toolkit' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Tabulka', 'smrk-toolkit' ); ?></th>
								<th><?php esc_html_e( 'Záznam', 'smrk-toolkit' ); ?></th>
								<th><?php esc_html_e( 'Shod', 'smrk-toolkit' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $preview['matches'] as $match ) : ?>
								<tr>
									<td><?php echo esc_html( $module->table_label( $match['table'] ) ); ?></td>
									<td>#<?php echo esc_html( $match['id'] ); ?> — <?php echo esc_html( $match['label'] ); ?></td>
									<td><?php echo esc_html( $match['count'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>

					<form method="post" style="margin-top: 16px;">
						<?php wp_nonce_field( 'smrk_sr_execute', 'smrk_sr_execute_nonce' ); ?>
						<input type="hidden" name="smrk_sr_token" value="<?php echo esc_attr( $preview_token ); ?>">
						<?php if ( $module->backup_available() ) : ?>
							<p>
								<label>
									<input type="checkbox" name="smrk_sr_create_backup" value="1" checked>
									<?php esc_html_e( 'Vytvořit zálohu databáze před spuštěním', 'smrk-toolkit' ); ?>
								</label>
							</p>
						<?php endif; ?>
						<?php submit_button( __( 'Spustit nahrazení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
					</form>
				<?php endif; ?>

				<p style="margin-top: 16px;"><a href="<?php echo esc_url( admin_url( 'admin.php?page=smrk-search-replace' ) ); ?>">&larr; <?php esc_html_e( 'Zpět na formulář', 'smrk-toolkit' ); ?></a></p>

			<?php else : ?>
				<form method="post">
					<?php wp_nonce_field( 'smrk_sr_dry_run', 'smrk_sr_nonce' ); ?>
					<input type="hidden" name="smrk_sr_action" value="dry_run">

					<table class="form-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row"><label for="smrk_sr_search"><?php esc_html_e( 'Hledat', 'smrk-toolkit' ); ?></label></th>
								<td><input type="text" id="smrk_sr_search" name="smrk_sr_search" class="regular-text" required></td>
							</tr>
							<tr>
								<th scope="row"><label for="smrk_sr_replace"><?php esc_html_e( 'Nahradit za', 'smrk-toolkit' ); ?></label></th>
								<td><input type="text" id="smrk_sr_replace" name="smrk_sr_replace" class="regular-text"></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Kde hledat', 'smrk-toolkit' ); ?></th>
								<td>
									<div class="smrk-post-types">
										<?php foreach ( $tables as $table_key ) : ?>
											<label>
												<input type="checkbox" name="smrk_sr_tables[]" value="<?php echo esc_attr( $table_key ); ?>" checked>
												<?php echo esc_html( $module->table_label( $table_key ) ); ?>
											</label>
										<?php endforeach; ?>
									</div>
								</td>
							</tr>
						</tbody>
					</table>

					<p class="submit">
						<?php submit_button( __( 'Spustit náhled (dry-run)', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
					</p>
				</form>
			<?php endif; ?>
		</div>

		<div class="smrk-tab-panel" data-tab-group="sr-main" data-tab="export" hidden>
			<div class="smrk-example-box">
				<div class="smrk-example-box__label">
					<span class="dashicons dashicons-database-export"></span>
					<?php esc_html_e( 'Export databáze', 'smrk-toolkit' ); ?>
				</div>
				<p class="smrk-example-box__note" style="margin-top:0;">
					<?php esc_html_e( 'Stáhne .sql soubor se všemi tabulkami tohoto webu (podle prefixu) — ideální rychlá záloha těsně před nahrazením.', 'smrk-toolkit' ); ?>
				</p>
				<form method="post">
					<?php wp_nonce_field( 'smrk_sr_export', 'smrk_sr_export_nonce' ); ?>
					<?php submit_button( __( 'Stáhnout export databáze (.sql)', 'smrk-toolkit' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>
		</div>
	</div>
</div>
