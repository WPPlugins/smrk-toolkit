<?php
/**
 * @var \Smrk\Modules\CookieConsent\CookieConsentModule $module
 * @var bool $saved
 * @var array<string,mixed> $config
 * @var array<string,string> $languages code => zobrazovaný název; prázdné = jednojazyčný web
 * @var array<string,string> $color_vars klíč configu => CSS proměnná
 * @var array<int,string> $gui_layouts
 * @var array<int,string> $gui_positions
 * @var array<int,string> $theme_modes
 * @var array<int,\WP_Post> $pages
 * @var array<string,mixed> $generator_state uložené vstupy Generátoru stránek (page_generator)
 */

use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$color_labels = array(
	'bg'                     => __( 'Pozadí', 'smrk-toolkit' ),
	'text'                   => __( 'Text', 'smrk-toolkit' ),
	'btn_primary_bg'         => __( 'Hlavní tlačítko', 'smrk-toolkit' ),
	'btn_primary_hover_bg'   => __( 'Hlavní tlačítko (hover)', 'smrk-toolkit' ),
	'btn_secondary_bg'       => __( 'Vedlejší tlačítko', 'smrk-toolkit' ),
	'btn_secondary_hover_bg' => __( 'Vedlejší tlačítko (hover)', 'smrk-toolkit' ),
	'toggle_on_bg'           => __( 'Přepínač (zapnuto)', 'smrk-toolkit' ),
);

$theme_mode_labels = array(
	'light' => __( 'Světlý', 'smrk-toolkit' ),
	'dark'  => __( 'Tmavý', 'smrk-toolkit' ),
	'auto'  => __( 'Automaticky (podle systému)', 'smrk-toolkit' ),
);

// Bez WPML/Polylang jde jen o jednu neobalenou sadu polí pod sentinel klíčem 'default'.
$lang_codes     = $languages ? array_keys( $languages ) : array( 'default' );
$gtm_needs_attention = '' === $module->gtm_id();

// Generátor stránek — obě karty mají stejnou strukturu (skládání a kopírování
// řeší JS, viz cookie-consent-admin.js), jen Zásady navíc mají sekci formulářů
// a sekci pro přihlášené. Uložený stav (company/docs) viz ajax_save_generator_data().
$generator_docs = array(
	'cookie-terms'   => array(
		'title'          => __( 'Podmínky používání cookies', 'smrk-toolkit' ),
		'has_forms'      => false,
		'has_membership' => false,
	),
	'privacy-policy' => array(
		'title'          => __( 'Zásady ochrany osobních údajů', 'smrk-toolkit' ),
		'has_forms'      => true,
		'has_membership' => true,
	),
);

$generator_company = $generator_state['company'];
// Prázdné = ještě nikdy neuloženo — předvyplnit rozumným výchozím, ale nic neukládat,
// dokud admin sám nezmáčkne Vygenerovat/Vytvořit stránku.
$generator_company['web']   = '' !== $generator_company['web'] ? $generator_company['web'] : get_bloginfo( 'name' );
$generator_company['datum'] = '' !== $generator_company['datum'] ? $generator_company['datum'] : current_time( 'Y-m-d' );

$generator_privacy_state = $generator_state['docs']['privacy-policy'];
$generator_forms         = ! empty( $generator_privacy_state['forms'] ) ? $generator_privacy_state['forms'] : array( array( 'name' => '', 'fields' => array( '' ) ) );
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Cookies lišta', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'GDPR lišta pro souhlas s cookies postavená na knihovně vanilla-cookieconsent. Návštěvník musí souhlas udělit aktivně — kategorie Analytické/Marketingové jsou vždy defaultně nezaškrtnuté.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<form method="post">
			<?php wp_nonce_field( 'smrk_cookie_consent_save', 'smrk_cookie_consent_nonce' ); ?>

			<div class="smrk-tab-bar" data-tab-group="cc-main">
				<button type="button" class="smrk-tab is-active" data-tab="vzhled"><?php esc_html_e( 'Vzhled', 'smrk-toolkit' ); ?></button>
				<button type="button" class="smrk-tab" data-tab="gtm">
					GTM
					<?php if ( $gtm_needs_attention ) : ?>
						<span class="dashicons dashicons-warning smrk-tab__warning" title="<?php esc_attr_e( 'GTM zatím není vyplněné', 'smrk-toolkit' ); ?>"></span>
					<?php endif; ?>
				</button>
				<button type="button" class="smrk-tab" data-tab="texty"><?php esc_html_e( 'Texty', 'smrk-toolkit' ); ?></button>
				<button type="button" class="smrk-tab" data-tab="generator"><?php esc_html_e( 'Generátor stránek', 'smrk-toolkit' ); ?></button>
				<button type="button" class="smrk-tab" data-tab="ostatni"><?php esc_html_e( 'Dokumentace', 'smrk-toolkit' ); ?></button>
			</div>

			<div class="smrk-tab-panel" data-tab-group="cc-main" data-tab="vzhled">
				<h2><?php esc_html_e( 'Vzhled', 'smrk-toolkit' ); ?></h2>

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="smrk_cc_layout"><?php esc_html_e( 'Layout', 'smrk-toolkit' ); ?></label></th>
							<td>
								<select id="smrk_cc_layout" name="smrk_cc_layout">
									<?php foreach ( $gui_layouts as $layout ) : ?>
										<option value="<?php echo esc_attr( $layout ); ?>" <?php selected( $config['gui']['layout'], $layout ); ?>>
											<?php echo esc_html( $layout ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="smrk_cc_position"><?php esc_html_e( 'Pozice', 'smrk-toolkit' ); ?></label></th>
							<td>
								<select id="smrk_cc_position" name="smrk_cc_position">
									<?php foreach ( $gui_positions as $position ) : ?>
										<option value="<?php echo esc_attr( $position ); ?>" <?php selected( $config['gui']['position'], $position ); ?>>
											<?php echo esc_html( $position ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'U layoutu "bar" se bere v úvahu jen nahoře/dole, zbytek knihovna sama ignoruje.', 'smrk-toolkit' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Tlačítka', 'smrk-toolkit' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="smrk_cc_equal_weight_buttons" value="1" <?php checked( ! empty( $config['gui']['equal_weight_buttons'] ) ); ?>>
									<?php esc_html_e( 'Stejně výrazná tlačítka (bez zvýraznění "Přijmout vše")', 'smrk-toolkit' ); ?>
								</label>
								<br>
								<label>
									<input type="checkbox" name="smrk_cc_flip_buttons" value="1" <?php checked( ! empty( $config['gui']['flip_buttons'] ) ); ?>>
									<?php esc_html_e( 'Prohodit pořadí tlačítek', 'smrk-toolkit' ); ?>
								</label>
								<br>
								<label>
									<input type="checkbox" name="smrk_cc_hide_preferences_btn" value="1" <?php checked( ! empty( $config['gui']['hide_preferences_btn'] ) ); ?>>
									<?php esc_html_e( 'Zobrazit jen 2 tlačítka na jednom řádku (bez tlačítka "Nastavení cookies")', 'smrk-toolkit' ); ?>
								</label>
								<?php if ( 'box' === $config['gui']['layout'] ) : ?>
									<p class="description"><?php esc_html_e( 'U layoutu "box" se pro tenhle režim modal mírně rozšíří (knihovnou podporovaná varianta "wide").', 'smrk-toolkit' ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Motiv', 'smrk-toolkit' ); ?></h2>

				<div class="smrk-checkbox-list">
					<?php foreach ( $theme_modes as $mode ) : ?>
						<label>
							<input type="radio" name="smrk_cc_theme_mode" value="<?php echo esc_attr( $mode ); ?>" <?php checked( $config['theme']['mode'], $mode ); ?>>
							<?php echo esc_html( $theme_mode_labels[ $mode ] ?? $mode ); ?>
						</label>
					<?php endforeach; ?>
				</div>

				<h2><?php esc_html_e( 'Barvy', 'smrk-toolkit' ); ?></h2>

				<p class="description"><?php esc_html_e( 'Prázdné pole = použije se výchozí vzhled knihovny.', 'smrk-toolkit' ); ?></p>

				<div class="smrk-cc-colors-grid">
					<?php foreach ( $color_vars as $key => $css_var ) : ?>
						<div class="smrk-cc-color-field-wrap">
							<label for="smrk_cc_color_<?php echo esc_attr( $key ); ?>">
								<?php echo esc_html( $color_labels[ $key ] ?? $key ); ?>
								<span class="smrk-cc-color-var">(<?php echo esc_html( $css_var ); ?>)</span>
							</label>
							<input
								type="text"
								id="smrk_cc_color_<?php echo esc_attr( $key ); ?>"
								name="smrk_cc_color_<?php echo esc_attr( $key ); ?>"
								class="smrk-cc-color-field"
								value="<?php echo esc_attr( $config['colors'][ $key ] ?? '' ); ?>"
								data-default-color=""
							>
						</div>
					<?php endforeach; ?>
				</div>

				<h2><?php esc_html_e( 'Zaoblení', 'smrk-toolkit' ); ?></h2>

				<p class="description"><?php esc_html_e( 'Jedna hodnota v px pro všechny 4 rohy. Prázdné pole = výchozí vzhled knihovny.', 'smrk-toolkit' ); ?></p>

				<div class="smrk-cc-colors-grid">
					<div class="smrk-cc-color-field-wrap">
						<label for="smrk_cc_radius_modal"><?php esc_html_e( 'Zaoblení boxu (px)', 'smrk-toolkit' ); ?></label>
						<input
							type="number"
							min="0"
							step="1"
							id="smrk_cc_radius_modal"
							name="smrk_cc_radius_modal"
							class="small-text"
							value="<?php echo esc_attr( $config['radius']['modal'] ?? '' ); ?>"
						>
					</div>
					<div class="smrk-cc-color-field-wrap">
						<label for="smrk_cc_radius_btn"><?php esc_html_e( 'Zaoblení tlačítek (px)', 'smrk-toolkit' ); ?></label>
						<input
							type="number"
							min="0"
							step="1"
							id="smrk_cc_radius_btn"
							name="smrk_cc_radius_btn"
							class="small-text"
							value="<?php echo esc_attr( $config['radius']['btn'] ?? '' ); ?>"
						>
					</div>
				</div>

				<h2><?php esc_html_e( 'Kategorie', 'smrk-toolkit' ); ?></h2>

				<div class="smrk-checkbox-list">
					<p class="description" style="margin:0 0 4px;">
						<?php esc_html_e( 'Nezbytné — vždy nabízené a vždy zapnuté, nejde vypnout.', 'smrk-toolkit' ); ?>
					</p>
					<label>
						<input type="checkbox" name="smrk_cc_category_analytics" value="1" <?php checked( ! empty( $config['categories']['analytics']['offered'] ) ); ?>>
						<?php esc_html_e( 'Nabízet kategorii Analytické', 'smrk-toolkit' ); ?>
					</label>
					<label>
						<input type="checkbox" name="smrk_cc_category_marketing" value="1" <?php checked( ! empty( $config['categories']['marketing']['offered'] ) ); ?>>
						<?php esc_html_e( 'Nabízet kategorii Marketingové', 'smrk-toolkit' ); ?>
					</label>
				</div>
			</div>

			<div class="smrk-tab-panel" data-tab-group="cc-main" data-tab="gtm" hidden>
				<h2><?php esc_html_e( 'Integrace', 'smrk-toolkit' ); ?></h2>

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="smrk_cc_gtm_id"><?php esc_html_e( 'Google Tag Manager', 'smrk-toolkit' ); ?></label></th>
							<td>
								<input
									type="text"
									id="smrk_cc_gtm_id"
									name="smrk_cc_gtm_id"
									class="regular-text"
									placeholder="GTM-XXXXXXX"
									value="<?php echo esc_attr( $module->gtm_id() ); ?>"
								>
								<p class="description">
									<?php esc_html_e( 'Stačí vyplnit kód kontejneru (GTM-XXXXXXX) — modul sám vygeneruje standardní snippet do <head> a hned za <body>.', 'smrk-toolkit' ); ?>
								</p>
								<label class="smrk-cc-gtm-unblocked">
									<input type="checkbox" name="smrk_cc_gtm_unblocked" value="1" <?php checked( $module->gtm_unblocked() ); ?>>
									<?php esc_html_e( 'Vložit natvrdo bez blokování (souhlas a spouštění tagů si řeším sám přímo v GTM)', 'smrk-toolkit' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Bez zaškrtnutí je skript v <head> automaticky zablokovaný do souhlasu s kategorií Analytické (musí být výše nabízená) — stejně jako u ostatních skriptů podle návodu nahoře. Záložní <noscript> za <body> se v tom případě nevkládá, bez JavaScriptu souhlas získat nejde.', 'smrk-toolkit' ); ?>
								</p>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<div class="smrk-tab-panel" data-tab-group="cc-main" data-tab="texty" hidden>
				<h2><?php esc_html_e( 'Texty', 'smrk-toolkit' ); ?></h2>

				<?php if ( $languages ) : ?>
					<div class="smrk-tab-bar" data-tab-group="cc-lang">
						<?php foreach ( $languages as $code => $name ) : ?>
							<button type="button" class="smrk-tab<?php echo $code === $lang_codes[0] ? ' is-active' : ''; ?>" data-tab="<?php echo esc_attr( $code ); ?>">
								<?php echo esc_html( $name ); ?>
							</button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php foreach ( $lang_codes as $index => $lang ) : ?>
					<?php $texts = $module->resolved_texts( $lang, $config ); ?>
					<div class="smrk-tab-panel" data-tab-group="cc-lang" data-tab="<?php echo esc_attr( $lang ); ?>" <?php echo ( $languages && 0 !== $index ) ? 'hidden' : ''; ?>>
						<table class="form-table" role="presentation">
							<tbody>
								<tr>
									<th scope="row"><?php esc_html_e( 'Nadpis', 'smrk-toolkit' ); ?></th>
									<td><input type="text" class="regular-text" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][consent_modal][title]" value="<?php echo esc_attr( $texts['consent_modal']['title'] ); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Popis', 'smrk-toolkit' ); ?></th>
									<td><textarea class="large-text" rows="3" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][consent_modal][description]"><?php echo esc_textarea( $texts['consent_modal']['description'] ); ?></textarea></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Tlačítko "Přijmout vše"', 'smrk-toolkit' ); ?></th>
									<td><input type="text" class="regular-text" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][consent_modal][accept_all_btn]" value="<?php echo esc_attr( $texts['consent_modal']['accept_all_btn'] ); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Tlačítko "Pouze nezbytné"', 'smrk-toolkit' ); ?></th>
									<td><input type="text" class="regular-text" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][consent_modal][accept_necessary_btn]" value="<?php echo esc_attr( $texts['consent_modal']['accept_necessary_btn'] ); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Tlačítko "Nastavení cookies"', 'smrk-toolkit' ); ?></th>
									<td><input type="text" class="regular-text" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][consent_modal][show_preferences_btn]" value="<?php echo esc_attr( $texts['consent_modal']['show_preferences_btn'] ); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Popisek "Zavřít" (ikona)', 'smrk-toolkit' ); ?></th>
									<td><input type="text" class="regular-text" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][consent_modal][close_icon_label]" value="<?php echo esc_attr( $texts['consent_modal']['close_icon_label'] ); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Odkaz — Podmínky používání cookies', 'smrk-toolkit' ); ?></th>
									<td>
										<select class="smrk-cc-page-picker" data-target="smrk_cc_terms_url_<?php echo esc_attr( $lang ); ?>">
											<option value=""><?php esc_html_e( '— Vybrat stránku —', 'smrk-toolkit' ); ?></option>
											<?php foreach ( $pages as $page_obj ) : ?>
												<option value="<?php echo esc_url( get_permalink( $page_obj ) ); ?>"><?php echo esc_html( $page_obj->post_title ); ?></option>
											<?php endforeach; ?>
										</select>
										<br>
										<input type="url" id="smrk_cc_terms_url_<?php echo esc_attr( $lang ); ?>" class="regular-text" placeholder="https://…" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][consent_modal][terms_url]" value="<?php echo esc_attr( $texts['consent_modal']['terms_url'] ?? '' ); ?>">
										<input type="text" class="regular-text" placeholder="<?php esc_attr_e( 'Text odkazu', 'smrk-toolkit' ); ?>" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][consent_modal][terms_link_label]" value="<?php echo esc_attr( $texts['consent_modal']['terms_link_label'] ?? '' ); ?>">
										<p class="description"><?php esc_html_e( 'Vyber stránku ze seznamu, nebo vlož libovolnou URL ručně. Prázdné URL = odkaz se v patičce nezobrazí.', 'smrk-toolkit' ); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Odkaz — Zásady ochrany osobních údajů', 'smrk-toolkit' ); ?></th>
									<td>
										<select class="smrk-cc-page-picker" data-target="smrk_cc_privacy_url_<?php echo esc_attr( $lang ); ?>">
											<option value=""><?php esc_html_e( '— Vybrat stránku —', 'smrk-toolkit' ); ?></option>
											<?php foreach ( $pages as $page_obj ) : ?>
												<option value="<?php echo esc_url( get_permalink( $page_obj ) ); ?>"><?php echo esc_html( $page_obj->post_title ); ?></option>
											<?php endforeach; ?>
										</select>
										<br>
										<input type="url" id="smrk_cc_privacy_url_<?php echo esc_attr( $lang ); ?>" class="regular-text" placeholder="https://…" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][consent_modal][privacy_url]" value="<?php echo esc_attr( $texts['consent_modal']['privacy_url'] ?? '' ); ?>">
										<input type="text" class="regular-text" placeholder="<?php esc_attr_e( 'Text odkazu', 'smrk-toolkit' ); ?>" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][consent_modal][privacy_link_label]" value="<?php echo esc_attr( $texts['consent_modal']['privacy_link_label'] ?? '' ); ?>">
										<p class="description"><?php esc_html_e( 'Vyber stránku ze seznamu, nebo vlož libovolnou URL ručně. Prázdné URL = odkaz se v patičce nezobrazí.', 'smrk-toolkit' ); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Patička — volitelné doplňkové HTML', 'smrk-toolkit' ); ?></th>
									<td>
										<textarea class="large-text" rows="2" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][consent_modal][footer]"><?php echo esc_textarea( $texts['consent_modal']['footer'] ); ?></textarea>
										<p class="description"><?php esc_html_e( 'Zobrazí se za odkazy výše — volitelné, může obsahovat další HTML.', 'smrk-toolkit' ); ?></p>
									</td>
								</tr>
							</tbody>
						</table>

						<h3><?php esc_html_e( 'Panel nastavení', 'smrk-toolkit' ); ?></h3>

						<table class="form-table" role="presentation">
							<tbody>
								<tr>
									<th scope="row"><?php esc_html_e( 'Nadpis', 'smrk-toolkit' ); ?></th>
									<td><input type="text" class="regular-text" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][preferences_modal][title]" value="<?php echo esc_attr( $texts['preferences_modal']['title'] ); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Tlačítko "Přijmout vše"', 'smrk-toolkit' ); ?></th>
									<td><input type="text" class="regular-text" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][preferences_modal][accept_all_btn]" value="<?php echo esc_attr( $texts['preferences_modal']['accept_all_btn'] ); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Tlačítko "Pouze nezbytné"', 'smrk-toolkit' ); ?></th>
									<td><input type="text" class="regular-text" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][preferences_modal][accept_necessary_btn]" value="<?php echo esc_attr( $texts['preferences_modal']['accept_necessary_btn'] ); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Tlačítko "Uložit nastavení"', 'smrk-toolkit' ); ?></th>
									<td><input type="text" class="regular-text" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][preferences_modal][save_preferences_btn]" value="<?php echo esc_attr( $texts['preferences_modal']['save_preferences_btn'] ); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Popisek "Zavřít" (ikona)', 'smrk-toolkit' ); ?></th>
									<td><input type="text" class="regular-text" name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][preferences_modal][close_icon_label]" value="<?php echo esc_attr( $texts['preferences_modal']['close_icon_label'] ); ?>"></td>
								</tr>
							</tbody>
						</table>

						<h3><?php esc_html_e( 'Texty kategorií', 'smrk-toolkit' ); ?></h3>

						<table class="form-table" role="presentation">
							<tbody>
								<?php foreach ( array( 'necessary', 'analytics', 'marketing' ) as $category ) : ?>
									<tr>
										<th scope="row">
											<?php
											echo esc_html(
												array(
													'necessary' => __( 'Nezbytné', 'smrk-toolkit' ),
													'analytics' => __( 'Analytické', 'smrk-toolkit' ),
													'marketing' => __( 'Marketingové', 'smrk-toolkit' ),
												)[ $category ]
											);
											?>
										</th>
										<td>
											<input
												type="text"
												class="regular-text"
												placeholder="<?php esc_attr_e( 'Nadpis kategorie', 'smrk-toolkit' ); ?>"
												name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][preferences_modal][sections][<?php echo esc_attr( $category ); ?>][title]"
												value="<?php echo esc_attr( $texts['preferences_modal']['sections'][ $category ]['title'] ); ?>"
											>
											<textarea
												class="large-text"
												rows="2"
												placeholder="<?php esc_attr_e( 'Popis kategorie', 'smrk-toolkit' ); ?>"
												name="smrk_cc_texts[<?php echo esc_attr( $lang ); ?>][preferences_modal][sections][<?php echo esc_attr( $category ); ?>][description]"
											><?php echo esc_textarea( $texts['preferences_modal']['sections'][ $category ]['description'] ); ?></textarea>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="smrk-tab-panel" data-tab-group="cc-main" data-tab="ostatni" hidden>
				<p class="description">
					<?php
					printf(
						wp_kses(
							/* translators: 1: link to vanilla-cookieconsent docs */
							__( 'Modul je postavený nad open-source knihovnou <strong>vanilla-cookieconsent</strong> (MIT licence). Kompletní dokumentace, všechny konfigurační možnosti a API najdeš na %s.', 'smrk-toolkit' ),
							array( 'strong' => array() )
						),
						'<a href="https://cookieconsent.orestbida.com" target="_blank" rel="noopener">cookieconsent.orestbida.com</a>'
					);
					?>
				</p>

				<div class="smrk-example-box">
					<div class="smrk-example-box__label">
						<span class="dashicons dashicons-editor-code" aria-hidden="true"></span>
						<?php esc_html_e( 'Jak zablokovat skript do souhlasu', 'smrk-toolkit' ); ?>
					</div>
					<p class="smrk-example-box__note" style="margin-top:0;">
						<?php esc_html_e( 'Samotné zapnutí modulu žádné skripty automaticky neblokuje. Externí skripty (Google Analytics, GTM apod.) je potřeba v šabloně označit přes data-category — knihovna je pak spustí až po odsouhlasení dané kategorie:', 'smrk-toolkit' ); ?>
					</p>
					<code class="smrk-code">&lt;script type="text/plain" data-category="analytics" data-src="https://www.googletagmanager.com/gtag/js?id=..."&gt;&lt;/script&gt;</code>
				</div>

				<div class="smrk-example-box">
					<div class="smrk-example-box__label">
						<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
						<?php esc_html_e( 'Jak přidat odkaz "Nastavení cookies" na web', 'smrk-toolkit' ); ?>
					</div>
					<p class="smrk-example-box__note" style="margin-top:0;">
						<?php esc_html_e( 'Ano, jde to — třeba do patičky šablony. Kliknutím se znovu otevře panel s nastavením kategorií (užitečné hlavně v režimu "jen 2 tlačítka", kde tlačítko Nastavení cookies v liště chybí):', 'smrk-toolkit' ); ?>
					</p>
					<code class="smrk-code">&lt;a href="#" onclick="window.CookieConsent.showPreferences(); return false;"&gt;Nastavení cookies&lt;/a&gt;</code>
				</div>
			</div>

			<div class="smrk-tab-panel" data-tab-group="cc-main" data-tab="generator" hidden>
				<h2><?php esc_html_e( 'Generátor stránek', 'smrk-toolkit' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Vyplň údaje o firmě, vygeneruj základní obsah pro Podmínky používání cookies a Zásady ochrany osobních údajů, zkopíruj ho do schránky a vlož do nově vytvořené stránky. Vyplněné údaje se ukládají, ať jde dokument kdykoliv v budoucnu snadno přegenerovat.', 'smrk-toolkit' ); ?>
				</p>

				<h3><?php esc_html_e( 'Údaje o firmě', 'smrk-toolkit' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Použijí se v obou dokumentech níže a uloží se (Vygenerovat/Vytvořit stránku), ať je jde kdykoliv v budoucnu znovu přegenerovat.', 'smrk-toolkit' ); ?></p>

				<div class="smrk-cc-generator-fields">
					<div class="smrk-cc-generator-field-wrap">
						<label for="smrk_cc_gen_firma"><?php esc_html_e( 'Název firmy', 'smrk-toolkit' ); ?></label>
						<input type="text" id="smrk_cc_gen_firma" class="regular-text" data-cc-shared-field="firma" value="<?php echo esc_attr( $generator_company['firma'] ); ?>">
					</div>
					<div class="smrk-cc-generator-field-wrap">
						<label for="smrk_cc_gen_adresa"><?php esc_html_e( 'Adresa sídla', 'smrk-toolkit' ); ?></label>
						<input type="text" id="smrk_cc_gen_adresa" class="regular-text" data-cc-shared-field="adresa" value="<?php echo esc_attr( $generator_company['adresa'] ); ?>">
					</div>
					<div class="smrk-cc-generator-field-wrap">
						<label for="smrk_cc_gen_ico"><?php esc_html_e( 'IČ (volitelné)', 'smrk-toolkit' ); ?></label>
						<input type="text" id="smrk_cc_gen_ico" class="regular-text" data-cc-shared-field="ico" value="<?php echo esc_attr( $generator_company['ico'] ); ?>">
					</div>
					<div class="smrk-cc-generator-field-wrap">
						<label for="smrk_cc_gen_email"><?php esc_html_e( 'E-mail', 'smrk-toolkit' ); ?></label>
						<input type="email" id="smrk_cc_gen_email" class="regular-text" data-cc-shared-field="email" value="<?php echo esc_attr( $generator_company['email'] ); ?>">
					</div>
					<div class="smrk-cc-generator-field-wrap">
						<label for="smrk_cc_gen_telefon"><?php esc_html_e( 'Telefon (volitelné)', 'smrk-toolkit' ); ?></label>
						<input type="text" id="smrk_cc_gen_telefon" class="regular-text" data-cc-shared-field="telefon" value="<?php echo esc_attr( $generator_company['telefon'] ); ?>">
					</div>
					<div class="smrk-cc-generator-field-wrap">
						<label for="smrk_cc_gen_web"><?php esc_html_e( 'Název webu', 'smrk-toolkit' ); ?></label>
						<input type="text" id="smrk_cc_gen_web" class="regular-text" data-cc-shared-field="web" value="<?php echo esc_attr( $generator_company['web'] ); ?>">
					</div>
					<div class="smrk-cc-generator-field-wrap">
						<label for="smrk_cc_gen_datum"><?php esc_html_e( 'Účinnost od', 'smrk-toolkit' ); ?></label>
						<input type="date" id="smrk_cc_gen_datum" data-cc-shared-field="datum" value="<?php echo esc_attr( $generator_company['datum'] ); ?>">
					</div>
				</div>

				<?php foreach ( $generator_docs as $doc_key => $doc ) : ?>
					<?php $edit_url = $module->generated_page_edit_url( $doc_key, $config ); ?>
					<div class="smrk-cc-generator-card" data-doc="<?php echo esc_attr( $doc_key ); ?>">
						<h3><?php echo esc_html( $doc['title'] ); ?></h3>

						<?php if ( $doc['has_forms'] ) : ?>
							<label class="smrk-cc-generator-forms-toggle">
								<input type="checkbox" data-cc-forms-toggle <?php checked( ! empty( $generator_privacy_state['forms'] ) ); ?>>
								<?php esc_html_e( 'Web obsahuje formuláře (kontaktní, poptávkový...) — může jich být i víc', 'smrk-toolkit' ); ?>
							</label>

							<div class="smrk-cc-generator-formfields" <?php echo empty( $generator_privacy_state['forms'] ) ? 'hidden' : ''; ?>>
								<div class="smrk-cc-generator-forms-list">
									<?php foreach ( $generator_forms as $form ) : ?>
										<div class="smrk-cc-generator-form-block">
											<div class="smrk-cc-generator-form-block__header">
												<input
													type="text"
													class="regular-text"
													data-cc-form-name
													placeholder="<?php esc_attr_e( 'Název formuláře, např. Kontaktní formulář', 'smrk-toolkit' ); ?>"
													value="<?php echo esc_attr( $form['name'] ?? '' ); ?>"
												>
												<button type="button" class="button-link-delete" data-action="remove-form"><?php esc_html_e( 'Odebrat formulář', 'smrk-toolkit' ); ?></button>
											</div>
											<p class="description"><?php esc_html_e( 'Jaká pole tenhle formulář sbírá?', 'smrk-toolkit' ); ?></p>
											<div class="smrk-cc-generator-formfields-list">
												<?php foreach ( ( ! empty( $form['fields'] ) ? $form['fields'] : array( '' ) ) as $field ) : ?>
													<div class="smrk-cc-generator-formfield-row">
														<input type="text" class="regular-text" placeholder="<?php esc_attr_e( 'např. Jméno', 'smrk-toolkit' ); ?>" value="<?php echo esc_attr( $field ); ?>">
														<button type="button" class="button-link-delete" data-action="remove-field">&times;</button>
													</div>
												<?php endforeach; ?>
											</div>
											<button type="button" class="button" data-action="add-field" data-placeholder="<?php esc_attr_e( 'Název pole', 'smrk-toolkit' ); ?>">
												<?php esc_html_e( '+ Přidat pole', 'smrk-toolkit' ); ?>
											</button>
										</div>
									<?php endforeach; ?>
								</div>
								<button type="button" class="button" data-action="add-form">
									<?php esc_html_e( '+ Přidat další formulář', 'smrk-toolkit' ); ?>
								</button>
							</div>
						<?php endif; ?>

						<?php if ( $doc['has_membership'] ) : ?>
							<label class="smrk-cc-generator-forms-toggle">
								<input type="checkbox" data-cc-account-toggle <?php checked( ! empty( $generator_privacy_state['account_section'] ) ); ?>>
								<?php esc_html_e( 'Web má speciální sekci jen pro přihlášené uživatele', 'smrk-toolkit' ); ?>
							</label>
						<?php endif; ?>

						<p class="smrk-cc-generator-actions">
							<button type="button" class="button button-primary" data-action="generate"><?php esc_html_e( 'Vygenerovat', 'smrk-toolkit' ); ?></button>
							<button type="button" class="button" data-action="copy" hidden><?php esc_html_e( 'Kopírovat do schránky', 'smrk-toolkit' ); ?></button>
							<span class="smrk-cc-generator-page-state">
								<?php if ( $edit_url ) : ?>
									<span class="smrk-cc-generator-page-exists">
										<?php esc_html_e( 'Stránka již existuje.', 'smrk-toolkit' ); ?>
										<a href="<?php echo esc_url( $edit_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Upravit', 'smrk-toolkit' ); ?></a>
									</span>
								<?php else : ?>
									<button type="button" class="button" data-action="create-page"><?php esc_html_e( 'Vytvořit prázdnou stránku', 'smrk-toolkit' ); ?></button>
								<?php endif; ?>
							</span>
							<span
								class="smrk-cc-generator-copy-status"
								data-success="<?php esc_attr_e( 'Zkopírováno!', 'smrk-toolkit' ); ?>"
								data-error="<?php esc_attr_e( 'Kopírování se nepodařilo, zkus to prosím ručně (výběr + Ctrl/Cmd+C).', 'smrk-toolkit' ); ?>"
								hidden
							></span>
						</p>

						<div class="smrk-cc-generator-preview" hidden></div>
					</div>
				<?php endforeach; ?>
			</div>

			<p class="submit" id="smrk-cc-submit-row">
				<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ), 'primary', 'submit', false ); ?>
			</p>
		</form>
	</div>
</div>
