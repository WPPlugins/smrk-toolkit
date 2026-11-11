<?php
/**
 * Zjednodušený Rozcestník pro roli Editor s povoleným přístupem k aspoň
 * jednomu modulu (viz SettingsPage::render_editor_index()) — žádné
 * zapínání/vypínání modulů, Oprávnění ani bílý štítek, jen odkazy na
 * moduly, které Editor smí spravovat.
 *
 * @var array $accessible
 * @var string $title
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $title ); ?></h1>

	<?php if ( empty( $accessible ) ) : ?>
		<p><?php esc_html_e( 'Zatím ti není povolena správa žádného modulu.', 'smrk-toolkit' ); ?></p>
	<?php else : ?>
		<p class="description"><?php esc_html_e( 'Moduly, které smíš zobrazit a spravovat:', 'smrk-toolkit' ); ?></p>

		<div class="smrk-modules-grid">
			<?php foreach ( $accessible as $slug => $definition ) : ?>
				<?php $icon = ! empty( $definition['icon'] ) ? $definition['icon'] : 'dashicons-admin-generic'; ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=smrk-' . $slug ) ); ?>" class="smrk-module-tile is-enabled">
					<div class="smrk-module-tile__icon">
						<span class="dashicons <?php echo esc_attr( $icon ); ?>"></span>
					</div>
					<div class="smrk-module-tile__body">
						<h2 class="smrk-module-tile__title"><?php echo esc_html( $definition['label'] ); ?></h2>
						<p class="smrk-module-tile__description"><?php echo esc_html( $definition['description'] ); ?></p>
					</div>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
