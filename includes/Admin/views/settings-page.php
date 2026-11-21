<?php
/**
 * @var array $definitions
 * @var \Smrk\Settings $settings
 * @var bool $saved
 * @var array{hide_credit:bool,custom_name:string} $branding
 */

use Smrk\ModuleRegistry;
use Smrk\Support\Conflicts;
use Smrk\Support\Warnings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $settings->dashboard_title() ); ?></h1>
	<p class="description"><?php esc_html_e( 'Zapni si moduly, které chceš na tomhle webu používat.', 'smrk-toolkit' ); ?></p>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<form method="post">
		<?php wp_nonce_field( 'smrk_save_settings', 'smrk_settings_nonce' ); ?>

		<div class="smrk-tab-bar" data-tab-group="smrk-dashboard">
			<button type="button" class="smrk-tab is-active" data-tab="moduly"><?php esc_html_e( 'Moduly', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="opravneni"><?php esc_html_e( 'Oprávnění', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="nastaveni"><?php esc_html_e( 'Nastavení', 'smrk-toolkit' ); ?></button>
			<a href="https://toolkit.smrkstudio.cz" target="_blank" rel="noopener" class="smrk-tab">
				<?php esc_html_e( 'Dokumentace', 'smrk-toolkit' ); ?>
				<span class="dashicons dashicons-external" aria-hidden="true"></span>
			</a>
		</div>

		<div class="smrk-tab-panel" data-tab-group="smrk-dashboard" data-tab="moduly">
			<div class="smrk-modules-grid">
				<?php foreach ( $definitions as $slug => $definition ) : ?>
					<?php
					$has_class = ! empty( $definition['class'] );
					$checked   = $has_class && $settings->is_enabled( $slug );
					$icon      = ! empty( $definition['icon'] ) ? $definition['icon'] : 'dashicons-admin-generic';
					$module    = $has_class ? ModuleRegistry::instantiate( $slug ) : null;
					$conflicts = $module ? Conflicts::has_active( $module->conflicts() ) : false;
					$warnings  = $module ? Warnings::has_active( $module->warnings() ) : false;
					// Zapnutý modul jde vypnout vždy, zapnout jen dostupný.
					$blocked   = $has_class && ! $checked ? ModuleRegistry::unavailable_reason( $slug ) : '';
					$can_turn  = $has_class && '' === $blocked;
					?>
					<article class="smrk-module-tile<?php echo $checked ? ' is-enabled' : ''; ?><?php echo $checked || $can_turn ? '' : ' is-disabled'; ?>">
						<div class="smrk-module-tile__icon">
							<span class="dashicons <?php echo esc_attr( $icon ); ?>"></span>
						</div>

						<div class="smrk-module-tile__body">
							<h2 class="smrk-module-tile__title"><?php echo esc_html( $definition['label'] ); ?></h2>
							<p class="smrk-module-tile__description"><?php echo esc_html( $definition['description'] ); ?></p>
							<?php if ( '' !== $blocked ) : ?>
								<p class="smrk-module-tile__unavailable"><?php echo esc_html( $blocked ); ?></p>
							<?php endif; ?>

							<div class="smrk-module-tile__meta">
								<?php if ( $conflicts ) : ?>
									<span class="smrk-status smrk-status--conflict" title="<?php esc_attr_e( 'Detekován konfliktní plugin — podrobnosti v nastavení modulu.', 'smrk-toolkit' ); ?>">
										<span class="dashicons dashicons-warning" aria-hidden="true"></span>
										<?php esc_html_e( 'Konflikt', 'smrk-toolkit' ); ?>
									</span>
								<?php endif; ?>

								<?php if ( $warnings ) : ?>
									<span class="smrk-status smrk-status--warning" title="<?php esc_attr_e( 'Detekován konfigurační stav, který stojí za pozornost — podrobnosti v nastavení modulu.', 'smrk-toolkit' ); ?>">
										<span class="dashicons dashicons-warning" aria-hidden="true"></span>
										<?php esc_html_e( 'Upozornění', 'smrk-toolkit' ); ?>
									</span>
								<?php endif; ?>

								<?php if ( $checked && $module && $module->has_submenu() ) : ?>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=smrk-' . $slug ) ); ?>" class="smrk-module-tile__configure">
										<?php esc_html_e( 'Nastavení', 'smrk-toolkit' ); ?>
									</a>
								<?php endif; ?>
							</div>
						</div>

						<?php if ( $checked && $module && $module->has_submenu() ) : ?>
							<label class="smrk-menu-visibility-toggle" title="<?php esc_attr_e( 'Zobrazit/skrýt v menu SMRK (modul zůstává aktivní)', 'smrk-toolkit' ); ?>">
								<input
									type="checkbox"
									name="smrk_menu_visible[]"
									value="<?php echo esc_attr( $slug ); ?>"
									<?php checked( ! $settings->is_menu_hidden( $slug ) ); ?>
								>
								<span class="dashicons dashicons-visibility smrk-menu-visibility-toggle__icon--visible" aria-hidden="true"></span>
								<span class="dashicons dashicons-hidden smrk-menu-visibility-toggle__icon--hidden" aria-hidden="true"></span>
							</label>
						<?php endif; ?>

						<label class="smrk-switch">
							<input
								type="checkbox"
								name="smrk_modules[]"
								value="<?php echo esc_attr( $slug ); ?>"
								<?php checked( $checked ); ?>
								<?php disabled( ! $checked && ! $can_turn ); ?>
							>
							<span class="smrk-switch__track"><span class="smrk-switch__thumb"></span></span>
						</label>
					</article>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="smrk-tab-panel" data-tab-group="smrk-dashboard" data-tab="opravneni" hidden>
			<p class="description">
				<?php esc_html_e( 'Viditelnost v menu SMRK a přístup role Editor (vidět a spravovat nastavení modulu, ne zapínání/vypínání zde na Rozcestníku) — u Editora nevyžaduje trvalou úpravu role, jde okamžitě vypnout.', 'smrk-toolkit' ); ?>
			</p>

			<?php
			$permission_rows = array_filter(
				$definitions,
				static function ( array $definition, string $slug ) use ( $settings ): bool {
					return ! empty( $definition['class'] ) && $settings->is_enabled( $slug );
				},
				ARRAY_FILTER_USE_BOTH
			);
			?>

			<?php if ( empty( $permission_rows ) ) : ?>
				<p><?php esc_html_e( 'Zatím nemáš zapnutý žádný modul.', 'smrk-toolkit' ); ?></p>
			<?php else : ?>
				<table class="widefat striped smrk-modules-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Modul', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Viditelnost v menu', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Přístup pro Editora', 'smrk-toolkit' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $permission_rows as $slug => $definition ) : ?>
							<?php $module = ModuleRegistry::instantiate( $slug ); ?>
							<?php if ( ! $module || ! $module->has_submenu() ) : ?>
								<?php continue; ?>
							<?php endif; ?>
							<?php
							// Moduly, které si vlastní submenu_capability() natvrdo drží na
							// manage_options, nenabízí sloupec Editor přístup — checkbox by
							// beztak nic neudělal.
							$delegable = 0 === strpos( $module->submenu_capability(), 'smrk_manage_' );
							?>
							<tr>
								<td><strong><?php echo esc_html( $definition['label'] ); ?></strong></td>
								<td>
									<label>
										<input
											type="checkbox"
											name="smrk_menu_visible[]"
											value="<?php echo esc_attr( $slug ); ?>"
											<?php checked( ! $settings->is_menu_hidden( $slug ) ); ?>
										>
										<?php esc_html_e( 'Zobrazit v menu', 'smrk-toolkit' ); ?>
									</label>
								</td>
								<td>
									<?php if ( $delegable ) : ?>
										<label>
											<input
												type="checkbox"
												name="smrk_editor_access[]"
												value="<?php echo esc_attr( $slug ); ?>"
												<?php checked( $settings->has_editor_access( $slug ) ); ?>
											>
											<?php esc_html_e( 'Povolit', 'smrk-toolkit' ); ?>
										</label>
									<?php else : ?>
										<span class="description">&mdash;</span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<div class="smrk-tab-panel" data-tab-group="smrk-dashboard" data-tab="nastaveni" hidden>
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="smrk_custom_name"><?php esc_html_e( 'Vlastní název', 'smrk-toolkit' ); ?></label></th>
						<td>
							<input
								type="text"
								id="smrk_custom_name"
								name="smrk_custom_name"
								class="regular-text"
								placeholder="<?php esc_attr_e( 'SMRK Toolkit', 'smrk-toolkit' ); ?>"
								value="<?php echo esc_attr( $branding['custom_name'] ); ?>"
							>
							<p class="description"><?php esc_html_e( 'Nahradí „SMRK“ v admin menu a v nadpisech všech modulových stránek. Prázdné pole = výchozí název.', 'smrk-toolkit' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Poznámka o vývoji', 'smrk-toolkit' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="smrk_hide_credit" value="1" <?php checked( ! empty( $branding['hide_credit'] ) ); ?>>
								<?php esc_html_e( 'Skrýt „Vyvinulo SMRK studio ▲“ dole na téhle stránce', 'smrk-toolkit' ); ?>
							</label>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<p class="submit">
			<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
		</p>
	</form>

	<?php if ( empty( $branding['hide_credit'] ) ) : ?>
		<p class="smrk-credit">
			<?php
			printf(
				/* translators: %s: odkaz na smrkstudio.cz */
				esc_html__( 'Vyvinulo %s ▲', 'smrk-toolkit' ),
				'<a href="https://smrkstudio.cz" target="_blank" rel="noopener noreferrer">SMRK studio</a>'
			);
			?>
		</p>
	<?php endif; ?>
</div>
