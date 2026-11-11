<?php
/**
 * @var \Smrk\Modules\AdminNotices\AdminNoticesModule $module
 * @var bool $saved
 * @var bool $cleared
 * @var array<string, array{text:string, first_seen:int}> $catalog
 * @var array<int,string> $suppressed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Admin notices', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php if ( $cleared ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Historie i potlačené hlášky byly vymazány.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'SMRK zachytává hlášky, které se v administraci zobrazí, a nabízí je tu k trvalému potlačení. Dole se objeví postupně — hlášku musíš nejdřív aspoň jednou vidět, aby se dostala do seznamu.', 'smrk-toolkit' ); ?>
			</p>
			<p>
				<?php esc_html_e( 'Pozor: potlačení může skrýt i důležité bezpečnostní/aktualizační upozornění — vybírej s rozvahou.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<?php if ( empty( $catalog ) ) : ?>
			<p><?php esc_html_e( 'Zatím žádné hlášky nezachyceny — projdi si pár admin obrazovek a vrať se sem.', 'smrk-toolkit' ); ?></p>
		<?php else : ?>
			<form method="post">
				<?php wp_nonce_field( 'smrk_admin_notices_save', 'smrk_admin_notices_nonce' ); ?>

				<table class="widefat striped">
					<thead>
						<tr>
							<th style="width:40px;"><?php esc_html_e( 'Potlačit', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Text hlášky', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Poprvé zachyceno', 'smrk-toolkit' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $catalog as $signature => $entry ) : ?>
							<tr>
								<td>
									<input
										type="checkbox"
										name="smrk_admin_notices_suppress[]"
										value="<?php echo esc_attr( $signature ); ?>"
										<?php checked( $module->is_suppressed( $signature ) ); ?>
									>
								</td>
								<td><?php echo esc_html( $entry['text'] ); ?></td>
								<td><?php echo esc_html( human_time_diff( $entry['first_seen'] ) ); ?> <?php esc_html_e( 'zpět', 'smrk-toolkit' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<p class="submit">
					<?php submit_button( __( 'Uložit potlačené', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
				</p>
			</form>

			<form method="post" data-smrk-confirm="<?php echo esc_attr( __( 'Opravdu vymazat celou historii a potlačené hlášky?', 'smrk-toolkit' ) ); ?>">
				<?php wp_nonce_field( 'smrk_admin_notices_clear', 'smrk_admin_notices_clear_nonce' ); ?>
				<?php submit_button( __( 'Vymazat historii', 'smrk-toolkit' ), 'delete', 'submit', false ); ?>
			</form>
		<?php endif; ?>
	</div>
</div>
