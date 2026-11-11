<?php
/**
 * @var \Smrk\Modules\Seo\SeoModule $module
 * @var bool $saved
 * @var array<string,\WP_Post_Type> $post_types
 * @var array<int,string> $separators
 * @var string $default_description
 * @var string $title_separator
 * @var string $default_title_template
 * @var int $og_image_id
 * @var int $description_limit
 */

use Smrk\Support\Warnings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$og_image_url = $og_image_id ? wp_get_attachment_image_url( $og_image_id, 'medium' ) : '';
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'SEO', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Warnings::render_notice( $module->warnings() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Lehký SEO fallback — meta title, popis, OG titulek/popis, noindex přepínač a nastavení sitemapy. Určeno pro projekty BEZ plnohodnotného SEO pluginu (Rank Math, Yoast, Slim SEO).', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<?php if ( $module->dormant() ) : ?>
			<div class="notice notice-warning inline">
				<p>
					<span class="dashicons dashicons-warning" aria-hidden="true"></span>
					<?php
					printf(
						/* translators: %s: název detekovaného SEO pluginu */
						esc_html__( 'Detekován %s — modul je proto neaktivní (nezobrazuje meta box, nic nevypisuje do <head> a nekonfiguruje ani sitemapu), aby nevznikaly duplicity.', 'smrk-toolkit' ),
						esc_html( $module->active_seo_plugin_name() )
					);
					?>
				</p>
			</div>
		<?php else : ?>
			<form method="post">
				<?php wp_nonce_field( 'smrk_seo_settings_save', 'smrk_seo_settings_nonce' ); ?>

				<div class="smrk-tab-bar" data-tab-group="seo-settings">
					<button type="button" class="smrk-tab is-active" data-tab="nastaveni"><?php esc_html_e( 'Nastavení', 'smrk-toolkit' ); ?></button>
					<button type="button" class="smrk-tab" data-tab="cpt"><?php esc_html_e( 'CPT', 'smrk-toolkit' ); ?></button>
					<button type="button" class="smrk-tab" data-tab="sitemap"><?php esc_html_e( 'Sitemap', 'smrk-toolkit' ); ?></button>
				</div>

				<div class="smrk-tab-panel" data-tab-group="seo-settings" data-tab="nastaveni">
					<table class="form-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row"><label for="smrk_seo_default_description"><?php esc_html_e( 'Výchozí meta popis', 'smrk-toolkit' ); ?></label></th>
								<td>
									<textarea id="smrk_seo_default_description" name="smrk_seo_default_description" class="large-text" rows="3" data-smrk-limit="<?php echo esc_attr( $description_limit ); ?>"><?php echo esc_textarea( $default_description ); ?></textarea>
									<p class="description"><?php esc_html_e( 'Použije se, když u konkrétního příspěvku není vyplněný vlastní meta popis.', 'smrk-toolkit' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="smrk_seo_title_separator"><?php esc_html_e( 'Oddělovač v <title>', 'smrk-toolkit' ); ?></label></th>
								<td>
									<select id="smrk_seo_title_separator" name="smrk_seo_title_separator">
										<?php foreach ( $separators as $separator ) : ?>
											<option value="<?php echo esc_attr( $separator ); ?>" <?php selected( $separator, $title_separator ); ?>>
												<?php echo esc_html( $separator ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									<p class="description">
										<?php
										printf(
											/* translators: %s: ukázka výsledného titulku se zvoleným oddělovačem */
											esc_html__( 'Např. „Název stránky %s Název webu“.', 'smrk-toolkit' ),
											esc_html( $title_separator )
										);
										?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="smrk_seo_default_title_template"><?php esc_html_e( 'Výchozí formát <title>', 'smrk-toolkit' ); ?></label></th>
								<td>
									<input
										type="text"
										id="smrk_seo_default_title_template"
										name="smrk_seo_default_title_template"
										class="large-text"
										value="<?php echo esc_attr( $default_title_template ); ?>"
										placeholder="{{ title }} {{ sep }} {{ site.title }}"
									>
									<p class="description">
										<?php esc_html_e( 'Použije se u stránek bez vlastního meta title (viz pole Meta title výše). Proměnné: {{ title }} (název stránky), {{ site.title }} (název webu), {{ site.description }} (popis webu), {{ sep }} (oddělovač). Prázdné pole = titulek necháme tak, jak ho sestaví WordPress. Na homepage se tenhle formát nepoužívá.', 'smrk-toolkit' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Výchozí OG obrázek', 'smrk-toolkit' ); ?></th>
								<td>
									<div class="smrk-seo-og-image">
										<img
											id="smrk-seo-og-image-preview"
											src="<?php echo esc_url( $og_image_url ); ?>"
											<?php echo $og_image_url ? '' : 'hidden'; ?>
											alt=""
										>
										<div class="smrk-seo-og-image__actions">
											<input type="hidden" id="smrk-seo-og-image-id" name="smrk_seo_og_image_id" value="<?php echo esc_attr( $og_image_id ); ?>">
											<button
												type="button"
												id="smrk-seo-og-image-button"
												class="button"
												data-title="<?php esc_attr_e( 'Vybrat výchozí OG obrázek', 'smrk-toolkit' ); ?>"
												data-button-text="<?php esc_attr_e( 'Použít tento obrázek', 'smrk-toolkit' ); ?>"
											><?php esc_html_e( 'Vybrat obrázek', 'smrk-toolkit' ); ?></button>
											<button type="button" id="smrk-seo-og-image-remove" class="button-link-delete" <?php echo $og_image_url ? '' : 'hidden'; ?>>
												<?php esc_html_e( 'Odebrat', 'smrk-toolkit' ); ?>
											</button>
											<p class="description">
												<?php esc_html_e( 'Použije se jako og:image, když příspěvek nemá náhledový obrázek. Doporučeno 1200×630 px, formát JPG nebo PNG.', 'smrk-toolkit' ); ?>
											</p>
										</div>
									</div>
								</td>
							</tr>
						</tbody>
					</table>

					<p class="submit">
						<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
					</p>
				</div>

				<div class="smrk-tab-panel" data-tab-group="seo-settings" data-tab="cpt" hidden>
					<h2><?php esc_html_e( 'Pro které CPT SEO pole zobrazit', 'smrk-toolkit' ); ?></h2>

					<div class="smrk-reorder-config-list">
						<?php foreach ( $post_types as $post_type => $post_type_object ) : ?>
							<div class="smrk-reorder-config-row">
								<div class="smrk-reorder-config-row__main">
									<strong><?php echo esc_html( $post_type_object->labels->name ); ?></strong>
								</div>
								<div class="smrk-reorder-config-row__options">
									<label>
										<input
											type="checkbox"
											name="smrk_seo_post_types[]"
											value="<?php echo esc_attr( $post_type ); ?>"
											<?php checked( $module->is_post_type_enabled( $post_type ) ); ?>
										>
										<?php esc_html_e( 'Zobrazit nastavení v editaci příspěvku', 'smrk-toolkit' ); ?>
									</label>
									<label>
										<input
											type="checkbox"
											name="smrk_seo_noindex_post_types[]"
											value="<?php echo esc_attr( $post_type ); ?>"
											<?php checked( $module->is_post_type_noindex( $post_type ) ); ?>
										>
										<?php esc_html_e( 'Skrýt pro vyhledávače (noindex)', 'smrk-toolkit' ); ?>
									</label>
									<label>
										<input
											type="checkbox"
											name="smrk_seo_sitemap_exclude_post_types[]"
											value="<?php echo esc_attr( $post_type ); ?>"
											<?php checked( $module->is_post_type_excluded_from_sitemap( $post_type ) ); ?>
										>
										<?php esc_html_e( 'Vyloučit ze sitemap', 'smrk-toolkit' ); ?>
									</label>
								</div>
							</div>
						<?php endforeach; ?>
					</div>

					<p class="submit">
						<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
					</p>
				</div>

				<div class="smrk-tab-panel" data-tab-group="seo-settings" data-tab="sitemap" hidden>
					<h2><?php esc_html_e( 'Sitemap', 'smrk-toolkit' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Tenhle tab vlastní sitemapu negeneruje — nastavuje nativní WP Core sitemapu, aby respektovala „Skrýt pro vyhledávače (noindex)“ a „Vyloučit ze sitemap“ z tabu CPT výše. Žádná cache ani ruční přegenerování není potřeba, obsah je vždy živý.', 'smrk-toolkit' ); ?>
					</p>

					<div class="smrk-seo-sitemap-url">
						<input type="text" id="smrk-seo-sitemap-url" class="regular-text code" readonly value="<?php echo esc_url( $module->sitemap_url() ); ?>">
						<button type="button" class="button" data-copy-target="smrk-seo-sitemap-url" data-copy-label="<?php esc_attr_e( 'Kopírovat', 'smrk-toolkit' ); ?>" data-copied-label="<?php esc_attr_e( 'Zkopírováno!', 'smrk-toolkit' ); ?>">
							<?php esc_html_e( 'Kopírovat', 'smrk-toolkit' ); ?>
						</button>
						<a href="<?php echo esc_url( $module->sitemap_url() ); ?>" target="_blank" rel="noopener" class="button">
							<?php esc_html_e( 'Otevřít', 'smrk-toolkit' ); ?>
						</a>
					</div>

					<?php if ( '0' === get_option( 'blog_public' ) ) : ?>
						<div class="notice notice-warning inline">
							<p>
								<span class="dashicons dashicons-warning" aria-hidden="true"></span>
								<?php esc_html_e( 'Web je nastavený jako „Nedoporučovat vyhledávačům indexování tohoto webu“ (Nastavení → Čtení) — WordPress proto sitemapu vůbec negeneruje (vrátí 404).', 'smrk-toolkit' ); ?>
							</p>
						</div>
					<?php endif; ?>
				</div>
			</form>
		<?php endif; ?>
	</div>
</div>
