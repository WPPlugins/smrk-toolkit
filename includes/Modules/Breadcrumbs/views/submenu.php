<?php
/**
 * @var \Smrk\Modules\Breadcrumbs\BreadcrumbsModule $module
 * @var bool $saved
 * @var array<string,mixed> $config
 * @var array<string,\WP_Post_Type> $post_types
 * @var array<int,\WP_Post> $pages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Breadcrumbs', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Drobečková navigace k použití v šabloně — buď přes globální PHP funkci smrk_breadcrumbs() (v Twig dostupná automaticky, viz tab Dokumentace), nebo hotovým shortcode [smrk_breadcrumbs].', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<form method="post">
			<?php wp_nonce_field( 'smrk_breadcrumbs_save', 'smrk_breadcrumbs_nonce' ); ?>

			<div class="smrk-tab-bar" data-tab-group="bc-main">
				<button type="button" class="smrk-tab is-active" data-tab="domu"><?php esc_html_e( 'Domů', 'smrk-toolkit' ); ?></button>
				<button type="button" class="smrk-tab" data-tab="oddelovac"><?php esc_html_e( 'Oddělovač', 'smrk-toolkit' ); ?></button>
				<button type="button" class="smrk-tab" data-tab="cpt"><?php esc_html_e( 'CPT', 'smrk-toolkit' ); ?></button>
				<button type="button" class="smrk-tab" data-tab="nastaveni"><?php esc_html_e( 'Nastavení', 'smrk-toolkit' ); ?></button>
				<button type="button" class="smrk-tab" data-tab="dokumentace"><?php esc_html_e( 'Dokumentace', 'smrk-toolkit' ); ?></button>
			</div>

			<div class="smrk-tab-panel" data-tab-group="bc-main" data-tab="domu">
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'První odkaz na Domů', 'smrk-toolkit' ); ?></th>
							<td>
								<label>
									<input type="checkbox" id="smrk_bc_home_enabled" name="smrk_bc_home_enabled" value="1" <?php checked( ! empty( $config['home']['enabled'] ) ); ?>>
									<?php esc_html_e( 'Zobrazit jako první položku trasy', 'smrk-toolkit' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Obsah', 'smrk-toolkit' ); ?></th>
							<td>
								<label>
									<input type="radio" name="smrk_bc_home_mode" value="text" data-bc-mode-toggle="home" <?php checked( 'html' !== $config['home']['mode'] ); ?>>
									<?php esc_html_e( 'Text', 'smrk-toolkit' ); ?>
								</label>
								<label>
									<input type="radio" name="smrk_bc_home_mode" value="html" data-bc-mode-toggle="home" <?php checked( 'html' === $config['home']['mode'] ); ?>>
									<?php esc_html_e( 'Vlastní HTML', 'smrk-toolkit' ); ?>
								</label>

								<p class="smrk-bc-mode-field" data-bc-mode-field="home-text" <?php echo 'html' === $config['home']['mode'] ? 'hidden' : ''; ?>>
									<input type="text" id="smrk_bc_home_text" name="smrk_bc_home_text" class="regular-text" value="<?php echo esc_attr( $config['home']['text'] ); ?>">
								</p>
								<p class="smrk-bc-mode-field" data-bc-mode-field="home-html" <?php echo 'html' === $config['home']['mode'] ? '' : 'hidden'; ?>>
									<textarea id="smrk_bc_home_html" name="smrk_bc_home_html" class="large-text code" rows="5"><?php echo esc_textarea( $config['home']['html'] ); ?></textarea>
									<span class="description"><?php esc_html_e( 'Např. vlastní ikona domečku.', 'smrk-toolkit' ); ?></span>
								</p>
							</td>
						</tr>
					</tbody>
				</table>

				<p class="submit">
					<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
				</p>
			</div>

			<div class="smrk-tab-panel" data-tab-group="bc-main" data-tab="oddelovac" hidden>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Oddělovač mezi položkami', 'smrk-toolkit' ); ?></th>
							<td>
								<label>
									<input type="radio" name="smrk_bc_separator_mode" value="text" data-bc-mode-toggle="separator" <?php checked( 'html' !== $config['separator']['mode'] ); ?>>
									<?php esc_html_e( 'Text', 'smrk-toolkit' ); ?>
								</label>
								<label>
									<input type="radio" name="smrk_bc_separator_mode" value="html" data-bc-mode-toggle="separator" <?php checked( 'html' === $config['separator']['mode'] ); ?>>
									<?php esc_html_e( 'Vlastní HTML', 'smrk-toolkit' ); ?>
								</label>

								<p class="smrk-bc-mode-field" data-bc-mode-field="separator-text" <?php echo 'html' === $config['separator']['mode'] ? 'hidden' : ''; ?>>
									<input type="text" id="smrk_bc_separator_text" name="smrk_bc_separator_text" class="regular-text" value="<?php echo esc_attr( $config['separator']['text'] ); ?>">
								</p>
								<p class="smrk-bc-mode-field" data-bc-mode-field="separator-html" <?php echo 'html' === $config['separator']['mode'] ? '' : 'hidden'; ?>>
									<textarea id="smrk_bc_separator_html" name="smrk_bc_separator_html" class="large-text code" rows="5"><?php echo esc_textarea( $config['separator']['html'] ); ?></textarea>
									<span class="description"><?php esc_html_e( 'Např. SVG šipka.', 'smrk-toolkit' ); ?></span>
								</p>
							</td>
						</tr>
					</tbody>
				</table>

				<p class="submit">
					<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
				</p>
			</div>

			<div class="smrk-tab-panel" data-tab-group="bc-main" data-tab="cpt" hidden>
				<h2><?php esc_html_e( 'Nastavení podle typu obsahu', 'smrk-toolkit' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Hlavní taxonomie a archivní stránka jsou nepovinné — bez nich se u nehierarchického obsahu ukáže jen Domů a název příspěvku (případně archiv CPT, pokud existuje).', 'smrk-toolkit' ); ?>
				</p>

				<div class="smrk-reorder-config-list">
					<?php foreach ( $post_types as $post_type => $post_type_object ) : ?>
						<?php
						$pt_config      = $module->post_type_config( $post_type );
						$taxonomies     = get_object_taxonomies( $post_type, 'objects' );
						$archive_link   = get_post_type_archive_link( $post_type );
						$fallback_label = $archive_link ? $post_type_object->labels->name : '';
						$example_title  = __( 'Název příspěvku', 'smrk-toolkit' );
						$archive_raw    = (int) $pt_config['archive_page'];
						// 0 = automaticky (fallback na archiv CPT), -1 = admin explicitně nechce
						// žádnou položku, kladné číslo = konkrétní vybraná stránka.
						$archive_value  = 0 === $archive_raw ? '' : ( -1 === $archive_raw ? 'none' : (string) $archive_raw );
						?>
						<div class="smrk-reorder-config-row smrk-bc-cpt-row" data-example-title="<?php echo esc_attr( $example_title ); ?>">
							<div class="smrk-reorder-config-row__main">
								<strong><?php echo esc_html( $post_type_object->labels->name ); ?></strong>
							</div>
							<div class="smrk-reorder-config-row__options">
								<label class="smrk-reorder-config-row__text-field">
									<?php esc_html_e( 'Hlavní taxonomie', 'smrk-toolkit' ); ?>
									<select name="smrk_bc_post_types[<?php echo esc_attr( $post_type ); ?>][taxonomy]" data-bc-taxonomy>
										<option value=""><?php esc_html_e( '— Žádná —', 'smrk-toolkit' ); ?></option>
										<?php foreach ( $taxonomies as $taxonomy_slug => $taxonomy_object ) : ?>
											<?php
											$example_term = get_terms(
												array(
													'taxonomy'   => $taxonomy_slug,
													'number'     => 1,
													'hide_empty' => false,
												)
											);
											$example_term_name = ( ! is_wp_error( $example_term ) && ! empty( $example_term ) ) ? $example_term[0]->name : '';
											?>
											<option
												value="<?php echo esc_attr( $taxonomy_slug ); ?>"
												data-example="<?php echo esc_attr( $example_term_name ); ?>"
												<?php selected( $pt_config['taxonomy'], $taxonomy_slug ); ?>
											>
												<?php echo esc_html( $taxonomy_object->labels->name ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</label>

								<label class="smrk-bc-taxonomy-no-link">
									<input type="checkbox" name="smrk_bc_post_types[<?php echo esc_attr( $post_type ); ?>][taxonomy_no_link]" value="1" <?php checked( ! empty( $pt_config['taxonomy_no_link'] ) ); ?>>
									<?php esc_html_e( 'Bez odkazu', 'smrk-toolkit' ); ?>
								</label>

								<label class="smrk-reorder-config-row__text-field">
									<?php esc_html_e( 'Stránka se všemi příspěvky', 'smrk-toolkit' ); ?>
									<select name="smrk_bc_post_types[<?php echo esc_attr( $post_type ); ?>][archive_page]" data-bc-archive-page data-fallback-label="<?php echo esc_attr( $fallback_label ); ?>">
										<option value="" <?php selected( $archive_value, '' ); ?>><?php esc_html_e( '— Automaticky (archiv CPT, pokud existuje) —', 'smrk-toolkit' ); ?></option>
										<option value="none" <?php selected( $archive_value, 'none' ); ?>><?php esc_html_e( '— Žádná (nezobrazovat) —', 'smrk-toolkit' ); ?></option>
										<?php foreach ( $pages as $page_obj ) : ?>
											<option value="<?php echo esc_attr( $page_obj->ID ); ?>" <?php selected( $archive_value, (string) $page_obj->ID ); ?>>
												<?php echo esc_html( $page_obj->post_title ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</label>
							</div>
							<p class="smrk-bc-preview">
								<strong><?php esc_html_e( 'Náhled:', 'smrk-toolkit' ); ?></strong>
								<span class="smrk-bc-preview-text"></span>
							</p>
						</div>
					<?php endforeach; ?>
				</div>

				<p class="submit">
					<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
				</p>
			</div>

			<div class="smrk-tab-panel" data-tab-group="bc-main" data-tab="nastaveni" hidden>
				<h2><?php esc_html_e( 'Vzhled', 'smrk-toolkit' ); ?></h2>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Výchozí CSS', 'smrk-toolkit' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="smrk_bc_disable_css" value="1" <?php checked( ! empty( $config['disable_css'] ) ); ?>>
									<?php esc_html_e( 'Nevkládat minimální výchozí CSS pro [smrk_breadcrumbs]', 'smrk-toolkit' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Zapni, pokud si vzhled shortcode výstupu stylueš vlastním CSS v šabloně — třídy (.smrk-breadcrumbs, .smrk-breadcrumbs__sep...) zůstávají stejné.', 'smrk-toolkit' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>

				<p class="submit">
					<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
				</p>
			</div>

			<div class="smrk-tab-panel" data-tab-group="bc-main" data-tab="dokumentace" hidden>
				<div class="smrk-example-box">
					<div class="smrk-example-box__label">
						<span class="dashicons dashicons-editor-code" aria-hidden="true"></span>
						<?php esc_html_e( 'Vložení přes Twig', 'smrk-toolkit' ); ?>
					</div>
					<code class="smrk-code">&lt;nav class="breadcrumbs"&gt;
	&lt;ul&gt;
	{% for item in smrk_breadcrumbs() %}
		&lt;li&gt;
		{% if item.url %}
			&lt;a href="{{ item.url }}"&gt;{{ item.label }}&lt;/a&gt;
		{% else %}
			&lt;span&gt;{{ item.label }}&lt;/span&gt;
		{% endif %}
		&lt;/li&gt;
		{% if not loop.last %}
			&lt;li aria-hidden="true"&gt;{{ smrk_breadcrumbs_separator() }}&lt;/li&gt;
		{% endif %}
	{% endfor %}
	&lt;/ul&gt;
&lt;/nav&gt;</code>
					<p class="smrk-example-box__note">
						<?php esc_html_e( 'Pole nese i item.is_html (true jen u Domů ve "Vlastní HTML" režimu) — v tomhle theme se nevyužívá, protože Twig auto-escaping je vypnuté. Na projektu, kde zapnuté je, přidej u HTML položek filtr |raw.', 'smrk-toolkit' ); ?>
					</p>
				</div>

				<div class="smrk-example-box smrk-example-box--warning">
					<div class="smrk-example-box__label">
						<span class="dashicons dashicons-warning" aria-hidden="true"></span>
						<?php esc_html_e( 'Pozor: obal si include podmínkou', 'smrk-toolkit' ); ?>
					</div>
					<p class="smrk-example-box__note" style="margin-top:0;">
						<?php esc_html_e( 'Když je SMRK vypnutý/deaktivovaný, smrk_breadcrumbs() v Twig neexistuje a šablona, která ji volá, spadne na fatal error hned při načtení — samotný {% if %} kolem volání uvnitř TÉ SAMÉ šablony to nezachrání. Řešení: breadcrumbs vkládej přes {% include %} a ten obal podmínkou v místě, kam ho vkládáš:', 'smrk-toolkit' ); ?>
					</p>
					<code class="smrk-code">{% if fn('function_exists', 'smrk_breadcrumbs') %}
	{% include "parts/breadcrumbs.twig" %}
{% endif %}</code>
					<p class="smrk-example-box__note">
						<?php esc_html_e( 'fn() je vestavěná Timber funkce (zavolá libovolnou PHP funkci podle jména) a je dostupná bez ohledu na to, jestli je SMRK aktivní — proto je bezpečné ji použít i jako podmínku.', 'smrk-toolkit' ); ?>
					</p>
				</div>

				<div class="smrk-example-box">
					<div class="smrk-example-box__label">
						<span class="dashicons dashicons-editor-code" aria-hidden="true"></span>
						<?php esc_html_e( 'Použití v čistém PHP', 'smrk-toolkit' ); ?>
					</div>
					<code class="smrk-code">if ( function_exists( 'smrk_breadcrumbs' ) ) {
	$items = smrk_breadcrumbs();
	$last  = count( $items ) - 1;

	foreach ( $items as $index =&gt; $item ) {
		$label = $item['is_html'] ? $item['label'] : esc_html( $item['label'] );

		echo $item['url']
			? '&lt;a href="' . esc_url( $item['url'] ) . '"&gt;' . $label . '&lt;/a&gt;'
			: $label;

		if ( $index &lt; $last ) {
			echo smrk_breadcrumbs_separator();
		}
	}
}</code>
					<p class="smrk-example-box__note">
						<?php esc_html_e( 'V čistém PHP na rozdíl od Twig žádný speciální trik potřeba není — function_exists() stačí, protože se vyhodnocuje až za běhu.', 'smrk-toolkit' ); ?>
					</p>
				</div>

				<div class="smrk-example-box">
					<div class="smrk-example-box__label">
						<span class="dashicons dashicons-shortcode" aria-hidden="true"></span>
						<?php esc_html_e( 'Shortcode (klasický obsah / editor)', 'smrk-toolkit' ); ?>
					</div>
					<code class="smrk-code">[smrk_breadcrumbs]</code>
					<p class="smrk-example-box__note">
						<?php esc_html_e( 'Vykreslí kompletní <nav><ol> včetně schema.org BreadcrumbList mikrodat, s texty Domů/Oddělovač z nastavení výše.', 'smrk-toolkit' ); ?>
					</p>
				</div>
			</div>
		</form>
	</div>
</div>
