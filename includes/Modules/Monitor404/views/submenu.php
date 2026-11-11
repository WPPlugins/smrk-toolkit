<?php
/**
 * @var \Smrk\Modules\Monitor404\Monitor404Module $module
 * @var bool $saved
 * @var bool $show_ignored
 * @var array<int,object> $entries
 * @var string $order 'ASC'|'DESC' — aktuální řazení podle počtu pokusů
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Monitor 404', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<div class="smrk-module-page smrk-module-page--wide">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Přehled adres, na které narazili návštěvníci a skončily na 404. Časté šumy (favicon, robots.txt, .well-known) se vůbec nezaznamenávají.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<p>
			<?php if ( $show_ignored ) : ?>
				<a href="<?php echo esc_url( remove_query_arg( 'smrk_show_ignored' ) ); ?>"><?php esc_html_e( 'Skrýt ignorované', 'smrk-toolkit' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( add_query_arg( 'smrk_show_ignored', '1' ) ); ?>"><?php esc_html_e( 'Zobrazit i ignorované', 'smrk-toolkit' ); ?></a>
			<?php endif; ?>
		</p>

		<?php if ( empty( $entries ) ) : ?>
			<p><?php esc_html_e( 'Zatím žádné zaznamenané 404.', 'smrk-toolkit' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Adresa', 'smrk-toolkit' ); ?></th>
						<th>
							<a href="<?php echo esc_url( add_query_arg( 'smrk_order', 'DESC' === $order ? 'asc' : 'desc' ) ); ?>">
								<?php esc_html_e( 'Pokusy', 'smrk-toolkit' ); ?>
								<?php echo 'DESC' === $order ? '▼' : '▲'; ?>
							</a>
						</th>
						<th><?php esc_html_e( 'Naposledy', 'smrk-toolkit' ); ?></th>
						<th><?php esc_html_e( 'Referrer', 'smrk-toolkit' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $entries as $entry ) : ?>
						<tr<?php echo $entry->ignored ? ' style="opacity:.5;"' : ''; ?>>
							<td><code><?php echo esc_html( $entry->url ); ?></code></td>
							<td><?php echo esc_html( $entry->hits ); ?></td>
							<?php // last_seen je uložený v GMT (viz maybe_log_404) — explicitní "UTC" tady chrání proti serverům s jiným výchozím PHP timezone, jinak by strtotime() bral řetězec podle date.timezone z php.ini. ?>
							<td><?php echo esc_html( human_time_diff( strtotime( $entry->last_seen . ' UTC' ) ) ); ?> <?php esc_html_e( 'zpět', 'smrk-toolkit' ); ?></td>
							<td><?php echo $entry->referrer ? esc_html( $entry->referrer ) : '—'; ?></td>
							<td style="white-space:nowrap;">
								<a href="<?php echo esc_url( $module->create_redirect_url( $entry->url ) ); ?>"><?php esc_html_e( 'Vytvořit redirect', 'smrk-toolkit' ); ?></a>
								|
								<?php if ( $entry->ignored ) : ?>
									<a href="<?php echo esc_url( $module->restore_url( (int) $entry->id ) ); ?>"><?php esc_html_e( 'Obnovit', 'smrk-toolkit' ); ?></a>
								<?php else : ?>
									<a href="<?php echo esc_url( $module->ignore_url( (int) $entry->id ) ); ?>"><?php esc_html_e( 'Ignorovat', 'smrk-toolkit' ); ?></a>
								<?php endif; ?>
								|
								<a href="<?php echo esc_url( $module->delete_url( (int) $entry->id ) ); ?>" class="button-link-delete" data-smrk-confirm="<?php echo esc_attr( __( 'Opravdu smazat tento záznam?', 'smrk-toolkit' ) ); ?>">
									<?php esc_html_e( 'Smazat', 'smrk-toolkit' ); ?>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<form method="post" style="margin-top:16px;" data-smrk-confirm="<?php echo esc_attr( __( 'Opravdu vymazat celý log 404?', 'smrk-toolkit' ) ); ?>">
				<?php wp_nonce_field( 'smrk_404_clear', 'smrk_404_clear_nonce' ); ?>
				<?php submit_button( __( 'Vymazat log', 'smrk-toolkit' ), 'delete', 'submit', false ); ?>
			</form>
		<?php endif; ?>
	</div>
</div>
