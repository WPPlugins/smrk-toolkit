<?php
/**
 * @var \Smrk\Modules\Cache\CacheModule $module
 * @var array{enabled:bool, ttl_hours:int, debug_headers:bool, bypass_cookies:array<int,string>, url_exclusions:array<int,string>, woocommerce_bypass_cart:bool, browser_enabled:bool, auto_preload_after_purge:bool} $config
 * @var array{count:int, size:int, oldest:?int, newest:?int} $stats
 * @var array<int, array{key:string, url:string, path:string, size:int, created_at:int}> $entries
 * @var int $preload_remaining
 * @var array<string,mixed> $early Stav drop-inu (CacheDropIn::status()).
 * @var array{result:string, header:string, checked_at:int}|null $early_probe
 * @var string $early_contents
 */

use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Cache Lite', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( isset( $_GET['smrk_cache_purged'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Cache promazána.', 'smrk-toolkit' ); ?></p></div>
	<?php elseif ( isset( $_GET['smrk_cache_preload_started'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				printf(
					/* translators: %d: počet URL zařazených do preloadu */
					esc_html__( 'Preload spuštěn — do fronty zařazeno %d URL, postupně se zpracují na pozadí.', 'smrk-toolkit' ),
					(int) sanitize_text_field( wp_unslash( $_GET['smrk_cache_preload_started'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				);
				?>
			</p>
		</div>
	<?php elseif ( isset( $_GET['smrk_cache_dropin'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<?php
		$smrk_dropin_result   = sanitize_key( wp_unslash( $_GET['smrk_cache_dropin'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$smrk_dropin_messages = array(
			'ok'            => array( 'success', __( 'Soubor advanced-cache.php je zapsaný.', 'smrk-toolkit' ) ),
			'removed'       => array( 'success', __( 'Soubor advanced-cache.php je odebraný.', 'smrk-toolkit' ) ),
			'foreign'       => array( 'warning', __( 'advanced-cache.php patří jinému pluginu — nepřepsán.', 'smrk-toolkit' ) ),
			'not-writable'  => array( 'error', __( 'Soubor advanced-cache.php nejde zapsat (práva souborů). Nainstaluj ho ručně podle návodu v záložce Konfigurace.', 'smrk-toolkit' ) ),
			'remove-failed' => array( 'error', __( 'Soubor advanced-cache.php nejde smazat (práva souborů). Smaž soubor ručně.', 'smrk-toolkit' ) ),
			'unsupported'   => array( 'warning', __( 'Včasná cache není v multisite podporovaná.', 'smrk-toolkit' ) ),
		);
		$smrk_dropin_message  = $smrk_dropin_messages[ $smrk_dropin_result ] ?? null;
		$smrk_wpc_result      = isset( $_GET['smrk_cache_wp_cache'] ) ? sanitize_key( wp_unslash( $_GET['smrk_cache_wp_cache'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'ok' === $smrk_dropin_result && 'ok' === $smrk_wpc_result ) {
			$smrk_dropin_message = array( 'success', __( 'Soubor advanced-cache.php je zapsaný a WP_CACHE zapnuté.', 'smrk-toolkit' ) );
		} elseif ( 'ok' === $smrk_dropin_result && '' !== $smrk_wpc_result ) {
			$smrk_dropin_message = array( 'warning', __( 'Soubor advanced-cache.php je zapsaný, ale WP_CACHE se zapnout nepovedlo. Dokonči ho ručně podle návodu v záložce Konfigurace.', 'smrk-toolkit' ) );
		}
		?>
		<?php if ( null !== $smrk_dropin_message ) : ?>
			<div class="notice notice-<?php echo esc_attr( $smrk_dropin_message[0] ); ?> is-dismissible"><p><?php echo esc_html( $smrk_dropin_message[1] ); ?></p></div>
		<?php endif; ?>
	<?php elseif ( isset( $_GET['smrk_cache_probed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-info is-dismissible"><p><?php esc_html_e( 'Ověření včasné cache proběhlo, výsledek je v záložce Konfigurace.', 'smrk-toolkit' ); ?></p></div>
	<?php elseif ( isset( $_GET['smrk_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Lehká full-page HTML cache — žádné CSS/JS/image optimalizace, jen bezpečné ukládání vyrenderovaných stránek na disk a automatická invalidace při změnách obsahu.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<div class="smrk-tab-bar" data-tab-group="cache-main">
			<button type="button" class="smrk-tab is-active" data-tab="stav"><?php esc_html_e( 'Stav', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="vcasna">
				<?php esc_html_e( 'Konfigurace', 'smrk-toolkit' ); ?>
				<?php if ( $early['supported'] && ( 'installed' !== $early['dropin'] || ! $early['wp_cache'] ) ) : ?>
					<span class="smrk-tab__badge smrk-tab__badge--warning"><?php esc_html_e( 'Nedokončeno', 'smrk-toolkit' ); ?></span>
				<?php endif; ?>
			</button>
			<button type="button" class="smrk-tab" data-tab="obecne"><?php esc_html_e( 'Obecné', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="vyjimky"><?php esc_html_e( 'Výjimky', 'smrk-toolkit' ); ?></button>
			<?php if ( $module->woocommerce_active() ) : ?>
				<button type="button" class="smrk-tab" data-tab="woocommerce">WooCommerce</button>
			<?php endif; ?>
			<button type="button" class="smrk-tab" data-tab="debug"><?php esc_html_e( 'Debug', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="dokumentace"><?php esc_html_e( 'Dokumentace', 'smrk-toolkit' ); ?></button>
		</div>

		<div class="smrk-tab-panel" data-tab-group="cache-main" data-tab="stav">
			<?php if ( ! empty( $config['enabled'] ) ) : ?>
				<div class="smrk-status-badge smrk-status-badge--active">
					<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
					<strong><?php esc_html_e( 'Stav: Cache aktivní', 'smrk-toolkit' ); ?></strong>
				</div>
			<?php else : ?>
				<div class="smrk-status-badge smrk-status-badge--inactive">
					<span class="dashicons dashicons-warning" aria-hidden="true"></span>
					<strong><?php esc_html_e( 'Stav: Cache vypnutá', 'smrk-toolkit' ); ?></strong>
				</div>
			<?php endif; ?>

			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Cachovaných stránek', 'smrk-toolkit' ); ?></th>
						<td><?php echo esc_html( (string) $stats['count'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Celková velikost', 'smrk-toolkit' ); ?></th>
						<td><?php echo esc_html( size_format( $stats['size'] ) ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Nejstarší záznam', 'smrk-toolkit' ); ?></th>
						<td><?php echo $stats['oldest'] ? esc_html( human_time_diff( $stats['oldest'] ) . ' ' . __( 'zpět', 'smrk-toolkit' ) ) : esc_html__( '—', 'smrk-toolkit' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Nejnovější záznam', 'smrk-toolkit' ); ?></th>
						<td><?php echo $stats['newest'] ? esc_html( human_time_diff( $stats['newest'] ) . ' ' . __( 'zpět', 'smrk-toolkit' ) ) : esc_html__( '—', 'smrk-toolkit' ); ?></td>
					</tr>
				</tbody>
			</table>

			<p>
				<form method="post" style="display:inline-block;">
					<?php wp_nonce_field( 'smrk_cache_purge_all_form', 'smrk_cache_purge_all_nonce' ); ?>
					<?php submit_button( __( 'Promazat vše', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
				</form>

				<?php if ( $preload_remaining > 0 ) : ?>
					<span class="smrk-count-badge">
						<?php
						printf(
							/* translators: %d: počet URL zbývajících v preload frontě */
							esc_html__( 'Preload běží — zbývá %d URL', 'smrk-toolkit' ),
							(int) $preload_remaining
						);
						?>
					</span>
				<?php else : ?>
					<form method="post" style="display:inline-block;">
						<?php wp_nonce_field( 'smrk_cache_preload', 'smrk_cache_preload_nonce' ); ?>
						<?php submit_button( __( 'Spustit preload', 'smrk-toolkit' ), 'secondary', 'submit', false ); ?>
					</form>
				<?php endif; ?>
			</p>
			<p class="description">
				<?php esc_html_e( 'Preload zkusí najít URL v sitemapě (nativní WP, Yoast, RankMath/AIOSEO) a postupně je (po malých dávkách přes WP-Cron) navštíví, ať jsou v cachi hned připravené. Bez jakékoliv sitemapy použije jako zálohu přímý výpis publikovaného obsahu.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<div class="smrk-tab-panel" data-tab-group="cache-main" data-tab="vcasna" hidden>
			<?php include SMRK_PLUGIN_DIR . 'includes/Modules/Cache/views/early-cache.php'; ?>
		</div>

		<form method="post">
			<?php wp_nonce_field( 'smrk_cache_settings', 'smrk_cache_settings_nonce' ); ?>

			<div class="smrk-tab-panel" data-tab-group="cache-main" data-tab="obecne" hidden>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Cache aktivní', 'smrk-toolkit' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="smrk_cache_enabled" value="1" <?php checked( ! empty( $config['enabled'] ) ); ?>>
									<?php esc_html_e( 'Zapnout full-page cache', 'smrk-toolkit' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Vypni při vývoji/ladění — cache se pak globálně obchází bez ohledu na ostatní nastavení.', 'smrk-toolkit' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="smrk_cache_ttl_hours"><?php esc_html_e( 'TTL (hodiny)', 'smrk-toolkit' ); ?></label></th>
							<td>
								<input type="number" id="smrk_cache_ttl_hours" name="smrk_cache_ttl_hours" min="0" max="8760" class="small-text" value="<?php echo esc_attr( (string) $config['ttl_hours'] ); ?>">
								<p class="description"><?php esc_html_e( 'Jak dlouho je záznam platný, než se považuje za expirovaný (výchozí 24). 0 = cache automaticky neexpiruje.', 'smrk-toolkit' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Preload po promazání', 'smrk-toolkit' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="smrk_cache_auto_preload_after_purge" value="1" <?php checked( ! empty( $config['auto_preload_after_purge'] ) ); ?>>
									<?php esc_html_e( 'Po kompletním promazání (tlačítko "Promazat vše" i admin bar) automaticky spustit preload', 'smrk-toolkit' ); ?>
								</label>
							</td>
						</tr>
					</tbody>
				</table>

				<p class="submit">
					<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
				</p>
			</div>

			<div class="smrk-tab-panel" data-tab-group="cache-main" data-tab="vyjimky" hidden>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="smrk_cache_bypass_cookies"><?php esc_html_e( 'Vlastní cookies', 'smrk-toolkit' ); ?></label></th>
							<td>
								<textarea id="smrk_cache_bypass_cookies" name="smrk_cache_bypass_cookies" rows="5" class="large-text code"><?php echo esc_textarea( implode( "\n", $config['bypass_cookies'] ) ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Jeden název cookie na řádek. Pokud ji návštěvník má, cache se pro něj obchází.', 'smrk-toolkit' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="smrk_cache_url_exclusions"><?php esc_html_e( 'Vyloučené URL', 'smrk-toolkit' ); ?></label></th>
							<td>
								<textarea id="smrk_cache_url_exclusions" name="smrk_cache_url_exclusions" rows="5" class="large-text code"><?php echo esc_textarea( implode( "\n", $config['url_exclusions'] ) ); ?></textarea>
								<p class="description">
									<?php
									printf(
										/* translators: 1: příklad vzoru, 2: příklad vzoru */
										esc_html__( 'Jedna cesta/vzor na řádek, podporuje wildcard *. Např. %1$s nebo %2$s.', 'smrk-toolkit' ),
										'<code>/account/*</code>',
										'<code>/special-page/</code>'
									);
									?>
								</p>
							</td>
						</tr>
					</tbody>
				</table>

				<p class="submit">
					<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
				</p>
			</div>

			<?php if ( $module->woocommerce_active() ) : ?>
				<div class="smrk-tab-panel" data-tab-group="cache-main" data-tab="woocommerce" hidden>
					<div class="smrk-example-box">
						<div class="smrk-example-box__label">
							<span class="dashicons dashicons-cart" aria-hidden="true"></span>
							<?php esc_html_e( 'Automaticky vyloučeno', 'smrk-toolkit' ); ?>
						</div>
						<p class="smrk-example-box__note" style="margin-top:0;">
							<?php esc_html_e( 'Košík, pokladna, Můj účet a requesty add-to-cart/wc-ajax se necachují nikdy, bez ohledu na nastavení níže.', 'smrk-toolkit' ); ?>
						</p>
					</div>

					<table class="form-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row"><?php esc_html_e( 'Neprázdný košík', 'smrk-toolkit' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="smrk_cache_woocommerce_bypass_cart" value="1" <?php checked( ! empty( $config['woocommerce_bypass_cart'] ) ); ?>>
										<?php esc_html_e( 'Obcházet cache, když má návštěvník produkt v košíku', 'smrk-toolkit' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Detekuje se přes WooCommerce cookie, ne přes bootování session — běžní návštěvníci bez produktů v košíku tak dál plně využijí cache.', 'smrk-toolkit' ); ?></p>
								</td>
							</tr>
						</tbody>
					</table>

					<p class="submit">
						<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
					</p>
				</div>
			<?php endif; ?>

			<div class="smrk-tab-panel" data-tab-group="cache-main" data-tab="debug" hidden>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Debug hlavičky', 'smrk-toolkit' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="smrk_cache_debug_headers" value="1" <?php checked( ! empty( $config['debug_headers'] ) ); ?>>
									<?php esc_html_e( 'Posílat X-SMRK-Cache: HIT/MISS/BYPASS (+ X-SMRK-Cache-Reason)', 'smrk-toolkit' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Prohlížeč cache', 'smrk-toolkit' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="smrk_cache_browser_enabled" value="1" <?php checked( ! empty( $config['browser_enabled'] ) ); ?>>
									<?php esc_html_e( 'Zobrazovat seznam jednotlivých cachovaných URL níže', 'smrk-toolkit' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Vypni na velkých webech, kde by výpis zbytečně zatěžoval admin stránku.', 'smrk-toolkit' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>

				<p class="submit">
					<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
				</p>

				<?php if ( ! empty( $config['browser_enabled'] ) ) : ?>
					<h2><?php esc_html_e( 'Prohlížeč cache', 'smrk-toolkit' ); ?></h2>

					<?php if ( empty( $entries ) ) : ?>
						<p><?php esc_html_e( 'Cache je zatím prázdná.', 'smrk-toolkit' ); ?></p>
					<?php else : ?>
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'URL', 'smrk-toolkit' ); ?></th>
									<th><?php esc_html_e( 'Velikost', 'smrk-toolkit' ); ?></th>
									<th><?php esc_html_e( 'Vytvořeno', 'smrk-toolkit' ); ?></th>
									<th><?php esc_html_e( 'Akce', 'smrk-toolkit' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $entries as $entry ) : ?>
									<tr>
										<td><a href="<?php echo esc_url( $entry['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $entry['path'] ?: $entry['url'] ); ?></a></td>
										<td><?php echo esc_html( size_format( $entry['size'] ) ); ?></td>
										<td><?php echo esc_html( human_time_diff( $entry['created_at'] ) . ' ' . __( 'zpět', 'smrk-toolkit' ) ); ?></td>
										<td>
											<a
												href="<?php echo esc_url( $module->delete_entry_url( $entry['key'] ) ); ?>"
												class="button button-small smrk-button-danger"
												data-smrk-confirm="<?php echo esc_attr( __( 'Smazat tenhle záznam z cache?', 'smrk-toolkit' ) ); ?>"
											>
												<?php esc_html_e( 'Smazat', 'smrk-toolkit' ); ?>
											</a>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<p class="description"><?php esc_html_e( 'Zobrazeno nejnovějších 200 záznamů.', 'smrk-toolkit' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</form>

		<div class="smrk-tab-panel" data-tab-group="cache-main" data-tab="dokumentace" hidden>
			<div class="smrk-example-box">
				<div class="smrk-example-box__label">
					<span class="dashicons dashicons-editor-code" aria-hidden="true"></span>
					<?php esc_html_e( 'Ruční invalidace z jiného kódu/pluginu', 'smrk-toolkit' ); ?>
				</div>
				<p class="smrk-example-box__note" style="margin-top:0;">
					<?php esc_html_e( 'SMRK_Cache je globální PHP třída — funguje bez ohledu na to, jestli je modul Cache Lite zapnutý (purge na prázdné/neexistující cachi je jen no-op), takže ji jde bezpečně volat i z jiných pluginů bez tvrdé závislosti.', 'smrk-toolkit' ); ?>
				</p>
				<code class="smrk-code">// Smazat celou cache
SMRK_Cache::purge_all();

// Smazat cache jen jedné konkrétní URL (vč. jejích query-string variant)
SMRK_Cache::purge_url( get_permalink( $post_id ) );</code>
			</div>

			<div class="smrk-example-box">
				<div class="smrk-example-box__label">
					<span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span>
					<?php esc_html_e( 'Hook pro pluginy bez znalosti SMRK_Cache třídy', 'smrk-toolkit' ); ?>
				</div>
				<p class="smrk-example-box__note" style="margin-top:0;">
					<?php esc_html_e( 'Alternativa úplně bez závislosti na SMRK_Cache — stačí zavolat standardní WP akci, Cache Lite si ji sama poslouchá a provede kompletní purge:', 'smrk-toolkit' ); ?>
				</p>
				<code class="smrk-code">do_action( 'smrk_cache_purge' );</code>
			</div>

			<div class="smrk-example-box">
				<div class="smrk-example-box__label">
					<span class="dashicons dashicons-info" aria-hidden="true"></span>
					<?php esc_html_e( 'Co už se automaticky purguje samo', 'smrk-toolkit' ); ?>
				</div>
				<p class="smrk-example-box__note" style="margin-top:0;">
					<?php esc_html_e( 'Publikace/úprava/smazání příspěvku, stránky nebo libovolného CPT (+ jeho archiv, blog index a homepage), komentáře, taxonomie, menu, ACF pole (vč. Options Page) a řazení (Reorder modul) — ruční volání výše je potřeba jen pro vlastní/cizí kód, který cache modul sám o sobě nevidí.', 'smrk-toolkit' ); ?>
				</p>
			</div>
		</div>
	</div>
</div>
