<?php
/**
 * Záložka „Konfigurace“ — stav drop-inu advanced-cache.php, WP_CACHE a návod na ruční instalaci.
 *
 * @var \Smrk\Modules\Cache\CacheModule $module
 * @var array{supported:bool, dropin:string, version:?string, foreign_label:?string, wp_cache:bool, wp_cache_owned:bool, wp_cache_check:string, wp_cache_target:string, bedrock:bool, loaded:bool, config:bool, cache_dir_writable:bool, dropin_writable:bool, path:string, config_path:string} $early
 * @var array{result:string, header:string, checked_at:int}|null $early_probe
 * @var string $early_contents
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smrk_early_own       = in_array( $early['dropin'], array( 'installed', 'outdated' ), true );
$smrk_early_step_file = 'installed' === $early['dropin'];
$smrk_early_step_wpc  = $early['wp_cache'];
$smrk_early_verified  = null !== $early_probe && 'hit' === $early_probe['result'];
$smrk_early_running   = $smrk_early_step_file && $smrk_early_step_wpc && $early['loaded'] && $early['config'] && $smrk_early_verified;
$smrk_early_bedrock   = $early['bedrock'];
$smrk_early_wpcfg     = \Smrk\Modules\Cache\WpCacheSwitch::wp_config_path();
$smrk_early_appcfg    = \Smrk\Modules\Cache\WpCacheSwitch::application_config_path();
// Automaticky jde dokončit, když advanced-cache.php jde zapsat a WP_CACHE je zapnuté nebo jde zapsat.
$smrk_early_can_auto  = 'foreign' !== $early['dropin']
	&& ( $smrk_early_step_file || $early['dropin_writable'] )
	&& ( $smrk_early_step_wpc || 'auto' === $early['wp_cache_check'] );
$smrk_early_needs_auto = ! $smrk_early_step_file || ( ! $smrk_early_step_wpc && 'auto' === $early['wp_cache_check'] );
$smrk_early_wpc_notes = array(
	'defined-elsewhere' => __( 'WP_CACHE je už definované jinde (nebo v souboru cizím řádkem) — plugin ho nepřepisuje.', 'smrk-toolkit' ),
	'bedrock-config'    => __( 'config/application.php konstantu WP_CACHE z .env nečte — je to kód v gitu, řádek je potřeba přidat a nasadit.', 'smrk-toolkit' ),
	'not-writable'      => __( 'Soubor nejde zapsat (práva souborů).', 'smrk-toolkit' ),
);
$smrk_early_dropins = array(
	'installed' => __( 'Nainstalován', 'smrk-toolkit' ),
	'outdated'  => __( 'Zastaralá verze (bude přepsán)', 'smrk-toolkit' ),
	'missing'   => __( 'Chybí', 'smrk-toolkit' ),
	'foreign'   => __( 'Cizí soubor', 'smrk-toolkit' ),
);
?>
<?php if ( ! $early['supported'] ) : ?>
	<div class="smrk-status-badge smrk-status-badge--inactive">
		<span class="dashicons dashicons-warning" aria-hidden="true"></span>
		<strong><?php esc_html_e( 'Včasná cache není v multisite podporovaná — stránky z cache vrací WordPress jako dosud.', 'smrk-toolkit' ); ?></strong>
	</div>
	<?php return; ?>
<?php endif; ?>

<?php if ( $smrk_early_running ) : ?>
	<div class="smrk-status-badge smrk-status-badge--active">
		<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
		<strong><?php esc_html_e( 'Včasná cache běží — stránky z cache jdou ven bez startu WordPressu.', 'smrk-toolkit' ); ?></strong>
	</div>
<?php elseif ( $smrk_early_step_file && $smrk_early_step_wpc ) : ?>
	<div class="smrk-status-badge smrk-status-badge--inactive">
		<span class="dashicons dashicons-warning" aria-hidden="true"></span>
		<strong><?php esc_html_e( 'Soubor advanced-cache.php i WP_CACHE jsou nastavené, ale zatím neověřené — klikni na „Ověřit“.', 'smrk-toolkit' ); ?></strong>
	</div>
<?php else : ?>
	<div class="smrk-status-badge smrk-status-badge--inactive">
		<span class="dashicons dashicons-warning" aria-hidden="true"></span>
		<strong><?php esc_html_e( 'Včasná cache zatím neběží — stránky z cache vrací WordPress až po svém startu (pomalejší).', 'smrk-toolkit' ); ?></strong>
	</div>
<?php endif; ?>

<p class="description">
	<?php esc_html_e( 'Soubor advanced-cache.php načte WordPress hned po wp-config.php, ještě před databází a pluginy. Když je stránka v cache, pošle ji rovnou — na pomalém hostingu to zkrátí odezvu z vteřin na desetiny. Ukládání, invalidace a všechny výjimky zůstávají stejné. Administraci to nezrychlí.', 'smrk-toolkit' ); ?>
</p>

<?php if ( 'foreign' === $early['dropin'] ) : ?>
	<div class="notice notice-warning inline">
		<p>
			<?php
			printf(
				/* translators: 1: cesta k souboru, 2: název pluginu */
				esc_html__( 'Soubor %1$s patří jinému cache pluginu (%2$s). SMRK Toolkit ho nepřepíše. Pro včasnou cache Cache Lite nejdřív vypni ten plugin a jeho advanced-cache.php odeber.', 'smrk-toolkit' ),
				'<code>' . esc_html( $early['path'] ) . '</code>',
				esc_html( (string) $early['foreign_label'] )
			);
			?>
		</p>
	</div>
<?php endif; ?>

<table class="form-table" role="presentation">
	<tbody>
		<tr>
			<th scope="row"><?php esc_html_e( 'advanced-cache.php', 'smrk-toolkit' ); ?></th>
			<td>
				<?php echo esc_html( $smrk_early_dropins[ $early['dropin'] ] ?? $early['dropin'] ); ?>
				<?php if ( null !== $early['version'] ) : ?>
					(<?php echo esc_html( $early['version'] ); ?>)
				<?php endif; ?>
				<br><code><?php echo esc_html( $early['path'] ); ?></code>
			</td>
		</tr>
		<tr>
			<th scope="row"><code>WP_CACHE</code></th>
			<td>
				<?php if ( $early['wp_cache'] ) : ?>
					<?php esc_html_e( 'Zapnuto', 'smrk-toolkit' ); ?>
				<?php elseif ( $early['wp_cache_owned'] ) : ?>
					<?php esc_html_e( 'Zapsáno, ale zatím se neprojevilo (jiná hodnota v prostředí serveru?)', 'smrk-toolkit' ); ?>
				<?php else : ?>
					<?php esc_html_e( 'Vypnuto', 'smrk-toolkit' ); ?>
				<?php endif; ?>
				<?php if ( $early['wp_cache_owned'] ) : ?>
					<br><span class="description">
						<?php
						printf(
							/* translators: %s: cesta k wp-config.php nebo .env */
							esc_html__( 'Řádek zapsal SMRK Toolkit do %s, při vypnutí modulu ho zase odebere.', 'smrk-toolkit' ),
							'<code>' . esc_html( $early['wp_cache_target'] ) . '</code>'
						);
						?>
					</span>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'advanced-cache.php načtený WordPressem', 'smrk-toolkit' ); ?></th>
			<td><?php echo $early['loaded'] ? esc_html__( 'Ano', 'smrk-toolkit' ) : esc_html__( 'Ne', 'smrk-toolkit' ); ?></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Konfigurace pro advanced-cache.php', 'smrk-toolkit' ); ?></th>
			<td>
				<?php echo $early['config'] ? esc_html__( 'Exportována', 'smrk-toolkit' ) : esc_html__( 'Chybí (vytvoří se uložením nastavení)', 'smrk-toolkit' ); ?>
				<br><code><?php echo esc_html( $early['config_path'] ); ?></code>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Složka cache zapisovatelná', 'smrk-toolkit' ); ?></th>
			<td><?php echo $early['cache_dir_writable'] ? esc_html__( 'Ano', 'smrk-toolkit' ) : esc_html__( 'Ne — cache se nemůže ukládat', 'smrk-toolkit' ); ?></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Ověření', 'smrk-toolkit' ); ?></th>
			<td>
				<?php if ( null === $early_probe ) : ?>
					<?php esc_html_e( 'Zatím neověřeno.', 'smrk-toolkit' ); ?>
				<?php elseif ( 'hit' === $early_probe['result'] ) : ?>
					<?php esc_html_e( 'Testovací požadavek na úvodní stránku vrátil stránku z cache (X-SMRK-Cache-Early: HIT).', 'smrk-toolkit' ); ?>
				<?php elseif ( 'miss' === $early_probe['result'] ) : ?>
					<?php
					printf(
						/* translators: %s: hodnota hlavičky X-SMRK-Cache-Early */
						esc_html__( 'advanced-cache.php běží, ale úvodní stránku z cache nevrátil: %s', 'smrk-toolkit' ),
						'<code>' . esc_html( $early_probe['header'] ) . '</code>'
					);
					?>
				<?php elseif ( 'error' === $early_probe['result'] ) : ?>
					<?php
					printf(
						/* translators: %s: chybová hláška HTTP požadavku */
						esc_html__( 'Testovací požadavek selhal: %s', 'smrk-toolkit' ),
						esc_html( $early_probe['header'] )
					);
					?>
				<?php else : ?>
					<?php esc_html_e( 'advanced-cache.php na testovací požadavek neodpověděl (chybí soubor nebo WP_CACHE).', 'smrk-toolkit' ); ?>
				<?php endif; ?>
				<?php if ( null !== $early_probe ) : ?>
					<br><span class="description"><?php echo esc_html( human_time_diff( $early_probe['checked_at'] ) . ' ' . __( 'zpět', 'smrk-toolkit' ) ); ?></span>
				<?php endif; ?>
			</td>
		</tr>
	</tbody>
</table>

<p>
	<?php if ( $smrk_early_can_auto && $smrk_early_needs_auto ) : ?>
		<form method="post" style="display:inline-block;">
			<?php wp_nonce_field( 'smrk_cache_dropin_install', 'smrk_cache_dropin_install_nonce' ); ?>
			<?php submit_button( __( 'Nainstalovat automaticky', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
		</form>
	<?php endif; ?>

	<form method="post" style="display:inline-block;">
		<?php wp_nonce_field( 'smrk_cache_dropin_probe', 'smrk_cache_dropin_probe_nonce' ); ?>
		<?php submit_button( __( 'Ověřit', 'smrk-toolkit' ), 'secondary', 'submit', false ); ?>
	</form>

	<?php if ( $smrk_early_own ) : ?>
		<form method="post" style="display:inline-block;" data-smrk-confirm="<?php echo esc_attr( __( 'Odebrat advanced-cache.php? Cache dál poběží ve WordPressu (pomaleji).', 'smrk-toolkit' ) ); ?>">
			<?php wp_nonce_field( 'smrk_cache_dropin_remove', 'smrk_cache_dropin_remove_nonce' ); ?>
			<?php submit_button( __( 'Odebrat advanced-cache.php', 'smrk-toolkit' ), 'secondary', 'submit', false ); ?>
		</form>
	<?php endif; ?>
</p>

<?php if ( 'foreign' !== $early['dropin'] && ! $smrk_early_can_auto && ( ! $smrk_early_step_file || ! $smrk_early_step_wpc ) ) : ?>
	<h2><?php esc_html_e( 'Ruční instalace', 'smrk-toolkit' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Plugin všechno zapsat sám nemohl (práva souborů, read-only deploy, Bedrock z gitu). Hotové kroky jsou označené, zbytek dokonči ručně:', 'smrk-toolkit' ); ?>
	</p>

	<div class="smrk-example-box">
		<div class="smrk-example-box__label">
			1. <?php esc_html_e( 'Nahrát soubor advanced-cache.php', 'smrk-toolkit' ); ?>
			<?php if ( $smrk_early_step_file ) : ?>
				<span class="smrk-step-done"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Hotovo', 'smrk-toolkit' ); ?></span>
			<?php endif; ?>
		</div>
		<?php if ( ! $smrk_early_step_file ) : ?>
			<p class="smrk-example-box__note" style="margin-top:0;">
				<?php
				printf(
					/* translators: %s: cesta k souboru advanced-cache.php */
					esc_html__( 'Ulož ho na tomhle webu jako %s (složka wp-content, v Bedrocku web/app). Obsah platí jen pro tenhle web (cesty) — nahraj ho beze změny, konfiguraci si plugin vytvoří sám.', 'smrk-toolkit' ),
					'<code>' . esc_html( $early['path'] ) . '</code>'
				);
				?>
			</p>
			<textarea id="smrk-cache-dropin-contents" class="large-text code" rows="14" readonly><?php echo esc_textarea( $early_contents ); ?></textarea>
			<p>
				<button type="button" class="button button-primary" data-smrk-download="smrk-cache-dropin-contents" data-smrk-filename="advanced-cache.php"><?php esc_html_e( 'Stáhnout advanced-cache.php', 'smrk-toolkit' ); ?></button>
				<button type="button" class="button" data-smrk-copy="smrk-cache-dropin-contents" data-smrk-copied-label="<?php echo esc_attr( __( 'Zkopírováno', 'smrk-toolkit' ) ); ?>"><?php esc_html_e( 'Zkopírovat', 'smrk-toolkit' ); ?></button>
			</p>
		<?php endif; ?>
	</div>

	<div class="smrk-example-box">
		<div class="smrk-example-box__label">
			2. <?php esc_html_e( 'Zapnout WP_CACHE', 'smrk-toolkit' ); ?>
			<?php if ( $smrk_early_step_wpc ) : ?>
				<span class="smrk-step-done"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Hotovo', 'smrk-toolkit' ); ?></span>
			<?php endif; ?>
		</div>
		<?php if ( ! $smrk_early_step_wpc ) : ?>
			<?php if ( isset( $smrk_early_wpc_notes[ $early['wp_cache_check'] ] ) ) : ?>
				<p class="smrk-example-box__note" style="margin-top:0;"><?php echo esc_html( $smrk_early_wpc_notes[ $early['wp_cache_check'] ] ); ?></p>
			<?php endif; ?>
			<?php if ( ! $smrk_early_bedrock ) : ?>
				<p class="smrk-example-box__note" style="margin-top:0;">
					<?php
					printf(
						/* translators: %s: cesta k wp-config.php */
						esc_html__( 'Do %s nad řádek „That’s all, stop editing!“ přidej (případnou jinou definici WP_CACHE odeber):', 'smrk-toolkit' ),
						'<code>' . esc_html( $smrk_early_wpcfg ) . '</code>'
					);
					?>
				</p>
				<code class="smrk-code">define( 'WP_CACHE', true );</code>
			<?php else : ?>
				<p class="smrk-example-box__note" style="margin-top:0;">
					<?php
					printf(
						/* translators: 1: cesta ke config/application.php, 2: soubor .env */
						esc_html__( 'Tenhle web běží na Bedrocku: do %1$s (k ostatním Config::define) a do %2$s na serveru:', 'smrk-toolkit' ),
						'<code>' . esc_html( $smrk_early_appcfg ) . '</code>',
						'<code>.env</code>'
					);
					?>
				</p>
				<code class="smrk-code">Config::define( 'WP_CACHE', env( 'WP_CACHE' ) ?? false );

# .env
WP_CACHE=true</code>
			<?php endif; ?>
		<?php endif; ?>
	</div>

	<div class="smrk-example-box">
		<div class="smrk-example-box__label">
			3. <?php esc_html_e( 'Ověřit, že běží', 'smrk-toolkit' ); ?>
			<?php if ( $smrk_early_verified ) : ?>
				<span class="smrk-step-done"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Hotovo', 'smrk-toolkit' ); ?></span>
			<?php endif; ?>
		</div>
		<?php if ( ! $smrk_early_verified ) : ?>
			<p class="smrk-example-box__note" style="margin-top:0;">
				<?php esc_html_e( 'Klikni výše na „Ověřit“ — stav musí ukázat „Včasná cache běží“. Nebo zapni v záložce Debug debug hlavičky a v anonymním okně / přes curl zkontroluj druhé načtení stránky:', 'smrk-toolkit' ); ?>
			</p>
			<code class="smrk-code">curl -sI <?php echo esc_html( home_url( '/' ) ); ?> | grep -i x-smrk-cache
# X-SMRK-Cache-Early: HIT</code>
		<?php endif; ?>
	</div>
<?php endif; ?>

<details class="smrk-example-box">
	<summary class="smrk-example-box__label"><?php esc_html_e( 'Jak to vrátit zpět', 'smrk-toolkit' ); ?></summary>
	<p class="smrk-example-box__note">
		<?php esc_html_e( 'Vypni modul Cache Lite (nebo klikni na „Odebrat advanced-cache.php“) — plugin smaže svůj advanced-cache.php i řádek WP_CACHE, který sám zapsal. Ručně nahraný soubor smaž a ručně přidaný řádek s WP_CACHE vrať na false nebo odeber. Samotné WP_CACHE bez souboru nic nedělá.', 'smrk-toolkit' ); ?>
	</p>
</details>
