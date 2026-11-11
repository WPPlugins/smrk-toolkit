<?php

namespace Smrk\Modules\CookieConsent;

use Smrk\Support\AbstractModule;
use Smrk\Support\Conflicts;
use Smrk\Support\Vite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GDPR cookie lišta postavená na knihovně vanilla-cookieconsent (v3, MIT,
 * https://cookieconsent.orestbida.com) — kategorie, GUI/barvy, texty po jazycích
 * (WPML/Polylang). Jediný modul v pluginu, který běží i na frontendu.
 */
class CookieConsentModule extends AbstractModule {

	private const DEFAULT_LANG_KEY = 'default';

	private const GTM_HANDLE = 'smrk-gtm';

	private const OPTIONAL_CATEGORIES = array( 'analytics', 'marketing' );

	private const GUI_LAYOUTS = array( 'box', 'cloud', 'bar' );

	private const GUI_POSITIONS = array(
		'bottom left',
		'bottom center',
		'bottom right',
		'middle center',
		'top left',
		'top center',
		'top right',
	);

	private const THEME_MODES = array( 'light', 'dark', 'auto' );

	/**
	 * Mapa klíč v configu => CSS proměnná knihovny (kurátorovaná podmnožina --cc-*).
	 */
	private const COLOR_VARS = array(
		'bg'                     => '--cc-bg',
		'text'                   => '--cc-text',
		'btn_primary_bg'         => '--cc-btn-primary-bg',
		'btn_primary_hover_bg'   => '--cc-btn-primary-hover-bg',
		'btn_secondary_bg'       => '--cc-btn-secondary-bg',
		'btn_secondary_hover_bg' => '--cc-btn-secondary-hover-bg',
		'toggle_on_bg'           => '--cc-toggle-on-bg',
	);

	/**
	 * Zaoblení — jedna hodnota (px) pro všechny 4 rohy, zvlášť pro box a tlačítka.
	 */
	private const RADIUS_VARS = array(
		'modal' => '--cc-modal-border-radius',
		'btn'   => '--cc-btn-border-radius',
	);

	public function slug(): string {
		return 'cookie-consent';
	}

	public function label(): string {
		return __( 'Cookies lišta', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'GDPR lišta pro souhlas s cookies (vanilla-cookieconsent) — kategorie, barvy, texty po jazycích.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Cookies lišta', 'smrk-toolkit' );
	}

	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_gtm' ), 1 );
		add_filter( 'wp_inline_script_attributes', array( $this, 'gtm_inline_script_attributes' ) );
		add_action( 'wp_body_open', array( $this, 'render_gtm_body' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_save' ) );
		add_action( 'wp_ajax_smrk_cc_generate_page', array( $this, 'ajax_generate_page' ) );
		add_action( 'wp_ajax_smrk_cc_save_generator_data', array( $this, 'ajax_save_generator_data' ) );
	}

	/**
	 * Jiné pluginy řešící totéž (cookie lišta / GDPR souhlas) — pokud běží spolu
	 * s tímhle modulem, návštěvník by dostal dvě nezávislé lišty najednou.
	 */
	public function conflicts(): array {
		return array(
			array( 'label' => 'Complianz', 'active' => Conflicts::plugin_active( 'complianz-gdpr/complianz-gpdr.php' ) ),
			array( 'label' => 'CookieYes / GDPR Cookie Consent', 'active' => Conflicts::plugin_active( 'cookie-law-info/cookie-law-info.php' ) ),
			array( 'label' => 'Cookiebot', 'active' => Conflicts::plugin_active( 'cookiebot/cookiebot.php' ) ),
			array( 'label' => 'Cookie Notice', 'active' => Conflicts::plugin_active( 'cookie-notice/cookie-notice.php' ) ),
		);
	}

	// ------------------------------------------------------------------
	// Frontend
	// ------------------------------------------------------------------

	public function enqueue_frontend_assets(): void {
		Vite::enqueue( 'resources/js/cookie-consent.js', 'smrk-cookie-consent' );

		wp_add_inline_script(
			'smrk-cookie-consent',
			'window.smrkCookieConsent = ' . wp_json_encode( $this->assemble_frontend_config() ) . ';',
			'before'
		);

		$css = $this->style_override_css();

		if ( '' !== $css && wp_style_is( 'smrk-cookie-consent', 'registered' ) ) {
			wp_add_inline_style( 'smrk-cookie-consent', $css );
		}
	}

	/**
	 * Sestaví config pro CookieConsent.run() — volá se na KAŽDÉM frontend requestu,
	 * musí zůstat levné (jen práce s už načteným smrk_settings polem + 2 filtry).
	 *
	 * DŮLEŽITÉ: `categories` a `preferences_modal.sections` se sestavují v JEDNÉ
	 * smyčce, ne odděleně — jinak snadno vznikne kategorie bez textu, nebo text
	 * bez kategorie (viz konstanta OPTIONAL_CATEGORIES).
	 *
	 * @return array<string,mixed>
	 */
	public function assemble_frontend_config(): array {
		$config = $this->settings()->module_config( $this->slug(), $this->default_config() );
		$lang   = $this->current_frontend_language();
		$texts  = $this->resolved_texts( $lang, $config );

		$categories = array(
			'necessary' => array(
				'enabled'  => true,
				'readOnly' => true,
			),
		);

		$sections = array(
			array(
				'title'          => $texts['preferences_modal']['sections']['necessary']['title'],
				'description'    => $texts['preferences_modal']['sections']['necessary']['description'],
				'linkedCategory' => 'necessary',
			),
		);

		foreach ( self::OPTIONAL_CATEGORIES as $category ) {
			if ( empty( $config['categories'][ $category ]['offered'] ) ) {
				continue;
			}

			$categories[ $category ] = array(
				'enabled'  => false,
				'readOnly' => false,
			);

			$sections[] = array(
				'title'          => $texts['preferences_modal']['sections'][ $category ]['title'],
				'description'    => $texts['preferences_modal']['sections'][ $category ]['description'],
				'linkedCategory' => $category,
			);
		}

		return array(
			'cookie'     => array(
				'name' => 'smrk_cc_consent',
			),
			'categories' => $categories,
			'language'   => array(
				'default'      => $lang,
				'translations' => array(
					$lang => array(
						'consentModal'     => array(
							'title'                => $texts['consent_modal']['title'],
							'description'          => $texts['consent_modal']['description'],
							'acceptAllBtn'         => $texts['consent_modal']['accept_all_btn'],
							'acceptNecessaryBtn'   => $texts['consent_modal']['accept_necessary_btn'],
							// Prázdný string = knihovna tlačítko vůbec nevykreslí (viz "jen 2
							// tlačítka" v nastavení Vzhledu) — návštěvník se pak k Nastavení
							// cookies dostane jen přes odkaz/tlačítko, které si sám umístí v patičce.
							'showPreferencesBtn'   => empty( $config['gui']['hide_preferences_btn'] ) ? $texts['consent_modal']['show_preferences_btn'] : '',
							'closeIconLabel'       => $texts['consent_modal']['close_icon_label'],
							'footer'               => $this->footer_html( $texts['consent_modal'] ),
						),
						'preferencesModal' => array(
							'title'              => $texts['preferences_modal']['title'],
							'acceptAllBtn'       => $texts['preferences_modal']['accept_all_btn'],
							'acceptNecessaryBtn' => $texts['preferences_modal']['accept_necessary_btn'],
							'savePreferencesBtn' => $texts['preferences_modal']['save_preferences_btn'],
							'closeIconLabel'     => $texts['preferences_modal']['close_icon_label'],
							'sections'           => $sections,
						),
					),
				),
				// 'autoDetect' záměrně chybí — jazyk už vyřešil WP/WPML/Polylang na
				// serveru, nemá smysl nechat knihovnu hádat znovu na klientovi.
			),
			'guiOptions' => array(
				'consentModal'     => array(
					'layout'             => $this->consent_modal_layout( $config ),
					'position'           => $config['gui']['position'],
					'equalWeightButtons' => (bool) $config['gui']['equal_weight_buttons'],
					'flipButtons'        => (bool) $config['gui']['flip_buttons'],
				),
				'preferencesModal' => array(
					'layout' => 'box',
				),
			),
			'theme'      => array(
				// Jediné pole z configu, které JS skutečně čte (theme mode → cc--darkmode
				// třída) — barvy jde na frontend jen jako inline CSS (style_override_css()),
				// knihovna sama je z JS configu nečte.
				'mode' => in_array( $config['theme']['mode'], self::THEME_MODES, true ) ? $config['theme']['mode'] : 'light',
			),
		);
	}

	/**
	 * Patička = volné HTML (footer) + automaticky vygenerované odkazy na Podmínky/
	 * Zásady, pokud má admin vyplněné URL. Knihovna footer bere jako hotové HTML,
	 * proto se tu jen skládá string, ne pole.
	 *
	 * @param array<string,mixed> $consent_modal_texts
	 */
	private function footer_html( array $consent_modal_texts ): string {
		$links = array();

		if ( ! empty( $consent_modal_texts['terms_url'] ) ) {
			$links[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener">%s</a>',
				esc_url( $consent_modal_texts['terms_url'] ),
				esc_html( $consent_modal_texts['terms_link_label'] )
			);
		}

		if ( ! empty( $consent_modal_texts['privacy_url'] ) ) {
			$links[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener">%s</a>',
				esc_url( $consent_modal_texts['privacy_url'] ),
				esc_html( $consent_modal_texts['privacy_link_label'] )
			);
		}

		$html = implode( ' ', $links );
		$free = trim( (string) ( $consent_modal_texts['footer'] ?? '' ) );

		if ( '' !== $free ) {
			$html = trim( $html . ' ' . $free );
		}

		return $html;
	}

	/**
	 * Knihovna barvy/zaoblení nečte z JS configu, jen z CSS proměnných — tenhle
	 * blok jde přes wp_add_inline_style() k enqueue handlu. Obsahuje i drobnou
	 * kompenzaci šířky modalu pro režim "jen 2 tlačítka" — viz consent_modal_layout().
	 */
	private function style_override_css(): string {
		$config = $this->settings()->module_config( $this->slug(), $this->default_config() );
		$vars   = array();

		foreach ( self::COLOR_VARS as $key => $css_var ) {
			$value = $config['colors'][ $key ] ?? '';

			if ( '' !== $value ) {
				$vars[] = sprintf( '%s:%s', $css_var, $value );
			}
		}

		foreach ( self::RADIUS_VARS as $key => $css_var ) {
			$value = $config['radius'][ $key ] ?? '';

			if ( '' !== $value ) {
				$vars[] = sprintf( '%s:%spx', $css_var, absint( $value ) );
			}
		}

		$css = empty( $vars ) ? '' : ( ':root{' . implode( ';', $vars ) . '}' );

		if ( 'box' === $config['gui']['layout'] && ! empty( $config['gui']['hide_preferences_btn'] ) ) {
			// "wide" (viz consent_modal_layout()) mimo řazení tlačítek do řádku taky
			// rozšíří celý modal na 36em (kvůli běžnému 3. tlačítku) — u 2 tlačítek
			// je to zbytečně široké, vrátit zpět na původní šířku samotného "box" (23em).
			$css .= '#cc-main .cm--wide{max-width:23em!important}';
			// grid-auto-columns:minmax(0,1fr) nechá šířku sloupců plavat podle obsahu
			// tlačítka (delší text = širší sloupec) — každé tlačítko má být přesně 50 %.
			// margin-left mezi tlačítky (knihovní CSS) by druhému ubíral z jeho track
			// šířky, proto se nahrazuje grid gapem, který stojí MEZI sloupci, ne uvnitř.
			// width:100% je nutné explicitně — bez něj se skupina zmenší na obsah
			// a 1fr/1fr nemá v čem rozdělovat prostor rovnoměrně.
			$css .= '#cc-main .cm--wide .cm__btn-group{grid-template-columns:1fr 1fr!important;gap:.375rem!important;width:100%!important}';
			$css .= '#cc-main .cm--wide .cm__btn+.cm__btn{margin-left:0!important}';
		}

		return $css;
	}

	/**
	 * U "jen 2 tlačítka" (bez Nastavení cookies) potřebujeme tlačítka vedle sebe
	 * na jednom řádku. Knihovna svoji vlastní CSS (#cc-main .cm__btn-group)
	 * defaultně natvrdo přepíná na display:flex + flex-direction:column !important
	 * — přebít to vlastním CSS nejde (má nižší prioritu). Správný, knihovnou
	 * podporovaný způsob je layout modifikátor "wide" (jen pro "box"), který mj.
	 * zapíná i grid řazení tlačítek do řádku — proto se tu nepoužívá surové CSS,
	 * ale změna samotné hodnoty layoutu předané do guiOptions. Šířka modalu, kterou
	 * "wide" navíc přidá, se vrací zpět dolů v style_override_css().
	 */
	private function consent_modal_layout( array $config ): string {
		$layout = $config['gui']['layout'];

		if ( 'box' === $layout && ! empty( $config['gui']['hide_preferences_btn'] ) ) {
			return 'box wide';
		}

		return $layout;
	}

	// ------------------------------------------------------------------
	// WPML / Polylang
	// ------------------------------------------------------------------

	/**
	 * @return array<string,string> kód jazyka => zobrazovaný název; prázdné pole
	 *                                = jednojazyčný web (žádný WPML/Polylang)
	 */
	public function active_site_languages(): array {
		if ( has_filter( 'wpml_active_languages' ) ) {
			$languages = apply_filters( 'wpml_active_languages', null );
			$result    = array();

			if ( is_array( $languages ) ) {
				foreach ( $languages as $code => $language ) {
					$result[ $code ] = $language['native_name'] ?? $code;
				}
			}

			return $result;
		}

		if ( function_exists( 'pll_languages_list' ) ) {
			$codes = pll_languages_list( array( 'fields' => 'locale' ) );
			$names = pll_languages_list( array( 'fields' => 'name' ) );
			$slugs = pll_languages_list( array( 'fields' => 'slug' ) );

			if ( ! is_array( $codes ) || ! is_array( $slugs ) ) {
				return array();
			}

			$result = array();

			foreach ( $slugs as $index => $slug ) {
				$result[ $slug ] = $names[ $index ] ?? $slug;
			}

			return $result;
		}

		return array();
	}

	public function current_frontend_language(): string {
		if ( has_filter( 'wpml_current_language' ) ) {
			$current = apply_filters( 'wpml_current_language', null );

			return $current ? (string) $current : self::DEFAULT_LANG_KEY;
		}

		if ( function_exists( 'pll_current_language' ) ) {
			$current = pll_current_language( 'slug' );

			return $current ? (string) $current : self::DEFAULT_LANG_KEY;
		}

		return self::DEFAULT_LANG_KEY;
	}

	// ------------------------------------------------------------------
	// Texty — merge uloženého configu s výchozími (viz Settings::module_config(),
	// který dělá jen plytký merge, ne rekurzivní).
	// ------------------------------------------------------------------

	/**
	 * @param array<string,mixed> $config plná module_config() struktura
	 * @return array<string,mixed>
	 */
	public function resolved_texts( string $lang, array $config ): array {
		$defaults = $this->default_texts_for( $lang );
		// Pozor: NEPADAT zpět na $config['texts'][DEFAULT_LANG_KEY] (čeština) —
		// ten klíč je jen pro jednojazyčné weby (tam se ale $lang rovnou rovná
		// DEFAULT_LANG_KEY, takže se stejně použije). Na vícejazyčném webu bez
		// vlastního uloženého překladu má přednost jazykový default výše, ne čeština.
		$stored = $config['texts'][ $lang ] ?? array();

		$consent_modal = wp_parse_args( $stored['consent_modal'] ?? array(), $defaults['consent_modal'] );

		$preferences_modal              = wp_parse_args( $stored['preferences_modal'] ?? array(), $defaults['preferences_modal'] );
		$preferences_modal['sections']  = $preferences_modal['sections'] ?? array();
		$stored_sections                = $stored['preferences_modal']['sections'] ?? array();

		foreach ( $defaults['preferences_modal']['sections'] as $category => $default_section ) {
			$preferences_modal['sections'][ $category ] = wp_parse_args(
				$stored_sections[ $category ] ?? array(),
				$default_section
			);
		}

		return array(
			'consent_modal'     => $consent_modal,
			'preferences_modal' => $preferences_modal,
		);
	}

	/**
	 * Výchozí texty pro daný jazyk — jediný zdroj pravdy, ze kterého se seedují
	 * jak čerstvě zapnutý modul, tak (částečně) chybějící pole u jazyka, který
	 * má v uloženém configu jen některé hodnoty vyplněné. Neznámý jazyk spadne
	 * zpět na češtinu (zdrojový jazyk pluginu).
	 *
	 * Toto NENÍ i18n pluginového UI (proto bez __()) — je to výchozí OBSAH cookie
	 * lišty, který si admin může v textech kdykoliv přepsat.
	 *
	 * @return array<string,mixed>
	 */
	private function default_texts_for( string $lang ): array {
		$pool = $this->translations_pool();

		if ( self::DEFAULT_LANG_KEY === $lang ) {
			return $pool['cs'];
		}

		$lang = strtolower( $lang );

		if ( isset( $pool[ $lang ] ) ) {
			return $pool[ $lang ];
		}

		return $pool[ substr( $lang, 0, 2 ) ] ?? $pool['cs'];
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	private function translations_pool(): array {
		return array(
			'cs' => array(
				'consent_modal'     => array(
					'title'                => 'Používáme cookies',
					'description'          => 'Tento web používá cookies pro zajištění základní funkčnosti a se souhlasem i pro analytické a marketingové účely. Podrobnosti najdete v nastavení.',
					'accept_all_btn'       => 'Přijmout vše',
					'accept_necessary_btn' => 'Pouze nezbytné',
					'show_preferences_btn' => 'Nastavení cookies',
					'close_icon_label'     => 'Zavřít',
					'footer'               => '',
					'terms_url'            => '',
					'terms_link_label'     => 'Podmínky používání cookies',
					'privacy_url'          => '',
					'privacy_link_label'   => 'Zásady ochrany osobních údajů',
				),
				'preferences_modal' => array(
					'title'                => 'Nastavení cookies',
					'accept_all_btn'       => 'Přijmout vše',
					'accept_necessary_btn' => 'Pouze nezbytné',
					'save_preferences_btn' => 'Uložit nastavení',
					'close_icon_label'     => 'Zavřít',
					'sections'             => array(
						'necessary' => array(
							'title'       => 'Nezbytné',
							'description' => 'Tyto cookies jsou nutné pro základní fungování webu a nelze je vypnout.',
						),
						'analytics' => array(
							'title'       => 'Analytické',
							'description' => 'Pomáhají nám pochopit, jak web používáte, a postupně ho vylepšovat.',
						),
						'marketing' => array(
							'title'       => 'Marketingové',
							'description' => 'Používají se k zobrazování relevantní reklamy a měření její účinnosti.',
						),
					),
				),
			),
			'en' => array(
				'consent_modal'     => array(
					'title'                => 'We use cookies',
					'description'          => 'This website uses cookies to ensure basic functionality and, with your consent, for analytics and marketing purposes. See settings for details.',
					'accept_all_btn'       => 'Accept all',
					'accept_necessary_btn' => 'Necessary only',
					'show_preferences_btn' => 'Cookie settings',
					'close_icon_label'     => 'Close',
					'footer'               => '',
					'terms_url'            => '',
					'terms_link_label'     => 'Cookie Terms',
					'privacy_url'          => '',
					'privacy_link_label'   => 'Privacy Policy',
				),
				'preferences_modal' => array(
					'title'                => 'Cookie settings',
					'accept_all_btn'       => 'Accept all',
					'accept_necessary_btn' => 'Necessary only',
					'save_preferences_btn' => 'Save preferences',
					'close_icon_label'     => 'Close',
					'sections'             => array(
						'necessary' => array(
							'title'       => 'Necessary',
							'description' => 'These cookies are required for the website to function properly and cannot be disabled.',
						),
						'analytics' => array(
							'title'       => 'Analytics',
							'description' => 'Help us understand how you use the website so we can keep improving it.',
						),
						'marketing' => array(
							'title'       => 'Marketing',
							'description' => 'Used to display relevant advertising and measure its effectiveness.',
						),
					),
				),
			),
			'de' => array(
				'consent_modal'     => array(
					'title'                => 'Wir verwenden Cookies',
					'description'          => 'Diese Website verwendet Cookies, um die grundlegende Funktionalität sicherzustellen, und mit Ihrer Zustimmung auch für Analyse- und Marketingzwecke. Weitere Informationen finden Sie in den Einstellungen.',
					'accept_all_btn'       => 'Alle akzeptieren',
					'accept_necessary_btn' => 'Nur notwendige',
					'show_preferences_btn' => 'Cookie-Einstellungen',
					'close_icon_label'     => 'Schließen',
					'footer'               => '',
					'terms_url'            => '',
					'terms_link_label'     => 'Cookie-Bedingungen',
					'privacy_url'          => '',
					'privacy_link_label'   => 'Datenschutzerklärung',
				),
				'preferences_modal' => array(
					'title'                => 'Cookie-Einstellungen',
					'accept_all_btn'       => 'Alle akzeptieren',
					'accept_necessary_btn' => 'Nur notwendige',
					'save_preferences_btn' => 'Einstellungen speichern',
					'close_icon_label'     => 'Schließen',
					'sections'             => array(
						'necessary' => array(
							'title'       => 'Notwendig',
							'description' => 'Diese Cookies sind für die grundlegende Funktion der Website erforderlich und können nicht deaktiviert werden.',
						),
						'analytics' => array(
							'title'       => 'Analyse',
							'description' => 'Helfen uns zu verstehen, wie Sie die Website nutzen, damit wir sie stetig verbessern können.',
						),
						'marketing' => array(
							'title'       => 'Marketing',
							'description' => 'Werden verwendet, um relevante Werbung anzuzeigen und deren Wirksamkeit zu messen.',
						),
					),
				),
			),
			'pl' => array(
				'consent_modal'     => array(
					'title'                => 'Używamy plików cookie',
					'description'          => 'Ta strona korzysta z plików cookie w celu zapewnienia podstawowej funkcjonalności oraz, po wyrażeniu zgody, do celów analitycznych i marketingowych. Szczegóły znajdziesz w ustawieniach.',
					'accept_all_btn'       => 'Akceptuj wszystkie',
					'accept_necessary_btn' => 'Tylko niezbędne',
					'show_preferences_btn' => 'Ustawienia plików cookie',
					'close_icon_label'     => 'Zamknij',
					'footer'               => '',
					'terms_url'            => '',
					'terms_link_label'     => 'Warunki dotyczące plików cookie',
					'privacy_url'          => '',
					'privacy_link_label'   => 'Polityka prywatności',
				),
				'preferences_modal' => array(
					'title'                => 'Ustawienia plików cookie',
					'accept_all_btn'       => 'Akceptuj wszystkie',
					'accept_necessary_btn' => 'Tylko niezbędne',
					'save_preferences_btn' => 'Zapisz ustawienia',
					'close_icon_label'     => 'Zamknij',
					'sections'             => array(
						'necessary' => array(
							'title'       => 'Niezbędne',
							'description' => 'Te pliki cookie są konieczne do prawidłowego działania strony i nie można ich wyłączyć.',
						),
						'analytics' => array(
							'title'       => 'Analityczne',
							'description' => 'Pomagają nam zrozumieć, jak korzystasz ze strony, i stopniowo ją ulepszać.',
						),
						'marketing' => array(
							'title'       => 'Marketingowe',
							'description' => 'Służą do wyświetlania odpowiednich reklam i mierzenia ich skuteczności.',
						),
					),
				),
			),
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public function default_config(): array {
		return array(
			'categories' => array(
				'analytics' => array( 'offered' => true ),
				'marketing' => array( 'offered' => true ),
			),
			'gui'        => array(
				'layout'               => 'box',
				'position'             => 'bottom right',
				'equal_weight_buttons' => false,
				'flip_buttons'         => false,
				'hide_preferences_btn' => false,
			),
			'theme'      => array( 'mode' => 'light' ),
			'colors'     => array(
				'bg'                     => '',
				'text'                   => '',
				'btn_primary_bg'         => '',
				'btn_primary_hover_bg'   => '',
				'btn_secondary_bg'       => '',
				'btn_secondary_hover_bg' => '',
				'toggle_on_bg'           => '',
			),
			'radius'     => array(
				'modal' => '',
				'btn'   => '',
			),
			'texts'      => array(
				self::DEFAULT_LANG_KEY => $this->default_texts_for( self::DEFAULT_LANG_KEY ),
			),
			'integrations' => array(
				'gtm_id'        => '',
				'gtm_unblocked' => false,
			),
			'page_generator' => array(
				'company' => array(
					'firma'   => '',
					'adresa'  => '',
					'ico'     => '',
					'email'   => '',
					'telefon' => '',
					'web'     => '',
					'datum'   => '',
				),
				'docs' => array(
					'privacy-policy' => array(
						'forms'           => array(),
						'account_section' => false,
					),
				),
				'generated_pages' => array(
					'cookie-terms'   => 0,
					'privacy-policy' => 0,
				),
			),
		);
	}

	public function gtm_id(): string {
		$config = $this->settings()->module_config( $this->slug(), $this->default_config() );

		return (string) ( $config['integrations']['gtm_id'] ?? '' );
	}

	public function gtm_unblocked(): bool {
		$config = $this->settings()->module_config( $this->slug(), $this->default_config() );

		return ! empty( $config['integrations']['gtm_unblocked'] );
	}

	/**
	 * Defaultně je GTM bootstrap script v <head> zabalený jako
	 * type="text/plain" data-category="analytics" — knihovna ho aktivuje
	 * (přepíše na skutečný spustitelný skript) až po odsouhlasení kategorie Analytické,
	 * stejně jako jakýkoliv jiný skript zablokovaný podle návodu na stránce modulu.
	 * Volba "vložit bez blokování" tohle obchází a vloží GTM natvrdo — souhlas
	 * (Consent Mode, blokování tagů uvnitř GTM apod.) si pak řeší admin sám
	 * přímo v GTM, ne přes tenhle modul.
	 *
	 * Snippet jde přes handle bez souboru + wp_add_inline_script(), atributy
	 * pro blokování doplní gtm_inline_script_attributes().
	 */
	public function enqueue_gtm(): void {
		$gtm_id = $this->gtm_id();

		if ( '' === $gtm_id ) {
			return;
		}

		wp_register_script( self::GTM_HANDLE, false, array(), SMRK_VERSION, false );
		wp_enqueue_script( self::GTM_HANDLE );
		wp_add_inline_script(
			self::GTM_HANDLE,
			"(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':" .
			"new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0]," .
			"j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=" .
			"'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);" .
			"})(window,document,'script','dataLayer'," . wp_json_encode( $gtm_id ) . ');'
		);
	}

	/**
	 * @param array<string,mixed> $attributes
	 * @return array<string,mixed>
	 */
	public function gtm_inline_script_attributes( array $attributes ): array {
		if ( ( $attributes['id'] ?? '' ) !== self::GTM_HANDLE . '-js-after' || $this->gtm_unblocked() ) {
			return $attributes;
		}

		$attributes['type']          = 'text/plain';
		$attributes['data-category'] = 'analytics';

		return $attributes;
	}

	/**
	 * <noscript> fallback bez JS nejde souhlasem podmínit (souhlas i samotné
	 * blokování skriptů řeší JS knihovny) — tiskne se proto jen v režimu
	 * "bez blokování". Při blokování do souhlasu by jinak návštěvník bez JS
	 * načetl GTM bez souhlasu.
	 */
	public function render_gtm_body(): void {
		$gtm_id = $this->gtm_id();

		if ( '' === $gtm_id || ! $this->gtm_unblocked() ) {
			return;
		}

		printf(
			"<!-- Google Tag Manager (noscript) -->\n" .
			'<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=%s" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n" .
			"<!-- End Google Tag Manager (noscript) -->\n",
			esc_attr( $gtm_id )
		);
	}

	// ------------------------------------------------------------------
	// Admin
	// ------------------------------------------------------------------

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		wp_enqueue_style( 'wp-color-picker' );
		Vite::enqueue( 'resources/js/cookie-consent-admin.js', 'smrk-cookie-consent-admin', array( 'wp-color-picker', 'jquery' ) );

		$module          = $this;
		$saved           = isset( $_GET['smrk_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$config          = $this->settings()->module_config( $this->slug(), $this->default_config() );
		$languages       = $this->active_site_languages();
		$color_vars      = self::COLOR_VARS;
		$gui_layouts     = self::GUI_LAYOUTS;
		$gui_positions   = self::GUI_POSITIONS;
		$theme_modes     = self::THEME_MODES;
		// Pro rychlý výběr Stránky u odkazů na Podmínky/Zásady v patičce (viz Texty).
		$pages           = get_pages( array( 'sort_column' => 'menu_order, post_title' ) );
		// Uložené vstupy Generátoru stránek — viz ajax_save_generator_data().
		$generator_state = $config['page_generator'];

		wp_add_inline_script(
			'smrk-cookie-consent-admin',
			'window.smrkCcPageGenerator = ' . wp_json_encode( $this->page_generator_data( $config ) ) . ';',
			'before'
		);

		include SMRK_PLUGIN_DIR . 'includes/Modules/CookieConsent/views/submenu.php';
	}

	public function maybe_handle_save(): void {
		if ( ! isset( $_POST['smrk_cookie_consent_nonce'] ) ) {
			return; // formulář nebyl odeslán.
		}

		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění provést tuhle akci.', 'smrk-toolkit' ), 403 );
		}

		// Při chybějícím nebo neplatném nonce skončí wp_die().
		check_admin_referer( 'smrk_cookie_consent_save', 'smrk_cookie_consent_nonce' );

		$layout   = isset( $_POST['smrk_cc_layout'] ) ? sanitize_key( wp_unslash( $_POST['smrk_cc_layout'] ) ) : 'box';
		$layout   = in_array( $layout, self::GUI_LAYOUTS, true ) ? $layout : 'box';

		$position = isset( $_POST['smrk_cc_position'] ) ? sanitize_text_field( wp_unslash( $_POST['smrk_cc_position'] ) ) : 'bottom right';
		$position = in_array( $position, self::GUI_POSITIONS, true ) ? $position : 'bottom right';

		$theme_mode = isset( $_POST['smrk_cc_theme_mode'] ) ? sanitize_key( wp_unslash( $_POST['smrk_cc_theme_mode'] ) ) : 'light';
		$theme_mode = in_array( $theme_mode, self::THEME_MODES, true ) ? $theme_mode : 'light';

		$colors = array();
		foreach ( self::COLOR_VARS as $key => $css_var ) {
			$raw          = isset( $_POST[ 'smrk_cc_color_' . $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'smrk_cc_color_' . $key ] ) ) : '';
			$colors[ $key ] = (string) ( sanitize_hex_color( $raw ) ?? '' );
		}

		$radius = array();
		foreach ( self::RADIUS_VARS as $key => $css_var ) {
			$raw = isset( $_POST[ 'smrk_cc_radius_' . $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'smrk_cc_radius_' . $key ] ) ) : '';
			$radius[ $key ] = '' === trim( $raw ) ? '' : (string) absint( $raw );
		}

		$categories = array();
		foreach ( self::OPTIONAL_CATEGORIES as $category ) {
			$categories[ $category ] = array( 'offered' => isset( $_POST[ 'smrk_cc_category_' . $category ] ) );
		}

		$texts_input = array();
		if ( isset( $_POST['smrk_cc_texts'] ) && is_array( $_POST['smrk_cc_texts'] ) ) {
			$texts_input = wp_unslash( $_POST['smrk_cc_texts'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- vnořené pole, sanitizuje se po položkách níže
		}

		$texts = array();
		foreach ( $texts_input as $lang => $lang_texts ) {
			$lang = sanitize_key( $lang );

			if ( '' === $lang || ! is_array( $lang_texts ) ) {
				continue;
			}

			$consent_modal_input     = is_array( $lang_texts['consent_modal'] ?? null ) ? $lang_texts['consent_modal'] : array();
			$preferences_modal_input = is_array( $lang_texts['preferences_modal'] ?? null ) ? $lang_texts['preferences_modal'] : array();
			$sections_input          = is_array( $preferences_modal_input['sections'] ?? null ) ? $preferences_modal_input['sections'] : array();

			$sections = array();
			foreach ( array( 'necessary', 'analytics', 'marketing' ) as $category ) {
				$section_input          = is_array( $sections_input[ $category ] ?? null ) ? $sections_input[ $category ] : array();
				$sections[ $category ] = array(
					'title'       => sanitize_text_field( $section_input['title'] ?? '' ),
					'description' => sanitize_textarea_field( $section_input['description'] ?? '' ),
				);
			}

			$texts[ $lang ] = array(
				'consent_modal'     => array(
					'title'                => sanitize_text_field( $consent_modal_input['title'] ?? '' ),
					'description'          => sanitize_textarea_field( $consent_modal_input['description'] ?? '' ),
					'accept_all_btn'       => sanitize_text_field( $consent_modal_input['accept_all_btn'] ?? '' ),
					'accept_necessary_btn' => sanitize_text_field( $consent_modal_input['accept_necessary_btn'] ?? '' ),
					'show_preferences_btn' => sanitize_text_field( $consent_modal_input['show_preferences_btn'] ?? '' ),
					'close_icon_label'     => sanitize_text_field( $consent_modal_input['close_icon_label'] ?? '' ),
					'footer'               => wp_kses_post( $consent_modal_input['footer'] ?? '' ),
					'terms_url'            => esc_url_raw( $consent_modal_input['terms_url'] ?? '' ),
					'terms_link_label'     => sanitize_text_field( $consent_modal_input['terms_link_label'] ?? '' ),
					'privacy_url'          => esc_url_raw( $consent_modal_input['privacy_url'] ?? '' ),
					'privacy_link_label'   => sanitize_text_field( $consent_modal_input['privacy_link_label'] ?? '' ),
				),
				'preferences_modal' => array(
					'title'                => sanitize_text_field( $preferences_modal_input['title'] ?? '' ),
					'accept_all_btn'       => sanitize_text_field( $preferences_modal_input['accept_all_btn'] ?? '' ),
					'accept_necessary_btn' => sanitize_text_field( $preferences_modal_input['accept_necessary_btn'] ?? '' ),
					'save_preferences_btn' => sanitize_text_field( $preferences_modal_input['save_preferences_btn'] ?? '' ),
					'close_icon_label'     => sanitize_text_field( $preferences_modal_input['close_icon_label'] ?? '' ),
					'sections'             => $sections,
				),
			);
		}

		if ( empty( $texts ) ) {
			$texts = array( self::DEFAULT_LANG_KEY => $this->default_texts_for( self::DEFAULT_LANG_KEY ) );
		}

		$gtm_id = isset( $_POST['smrk_cc_gtm_id'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['smrk_cc_gtm_id'] ) ) ) : '';
		$gtm_id = preg_match( '/^GTM-[A-Z0-9]+$/', $gtm_id ) ? $gtm_id : '';

		// set_module_config() celý config PŘEPÍŠE (není to merge) — 'page_generator' se
		// neukládá přes tenhle formulář (má vlastní AJAX, viz ajax_save_generator_data()),
		// takže se sem musí ručně přenést, jinak by uložení Vzhledu/GTM/Textů smazalo
		// vyplněné údaje z Generátoru stránek.
		$existing_config = $this->settings()->module_config( $this->slug(), $this->default_config() );

		$this->settings()->set_module_config(
			$this->slug(),
			array(
				'categories'     => $categories,
				'gui'            => array(
					'layout'               => $layout,
					'position'             => $position,
					'equal_weight_buttons' => isset( $_POST['smrk_cc_equal_weight_buttons'] ),
					'flip_buttons'         => isset( $_POST['smrk_cc_flip_buttons'] ),
					'hide_preferences_btn' => isset( $_POST['smrk_cc_hide_preferences_btn'] ),
				),
				'theme'          => array( 'mode' => $theme_mode ),
				'colors'         => $colors,
				'radius'         => $radius,
				'texts'          => $texts,
				'integrations'   => array(
					'gtm_id'        => $gtm_id,
					'gtm_unblocked' => isset( $_POST['smrk_cc_gtm_unblocked'] ),
				),
				'page_generator' => $existing_config['page_generator'] ?? $this->default_config()['page_generator'],
			)
		);

		wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-cookie-consent' ) ) );
		exit;
	}

	// ------------------------------------------------------------------
	// Generátor stránek (Podmínky používání cookies / Zásady ochrany osobních údajů)
	// ------------------------------------------------------------------

	private const GENERATOR_DOCS = array( 'cookie-terms', 'privacy-policy' );

	/**
	 * Skládání výsledného dokumentu ze šablony žije celé v JS (viz cookie-consent-admin.js)
	 * — je to jen kopírovací pomůcka do schránky. Vyplněné údaje o firmě a nastavení
	 * jednotlivých dokumentů (formuláře, sekce pro přihlášené) se ale ukládají server-side
	 * (viz ajax_save_generator_data()), aby šlo dokument kdykoliv v budoucnu znovu
	 * přegenerovat, i z jiného prohlížeče/zařízení.
	 *
	 * @param array<string,mixed> $config plná module_config() struktura
	 * @return array<string,mixed>
	 */
	private function page_generator_data( array $config ): array {
		$languages = $this->active_site_languages();
		$lang      = $languages ? (string) array_key_first( $languages ) : self::DEFAULT_LANG_KEY;
		$texts     = $this->resolved_texts( $lang, $config );

		return array(
			'templates'  => array(
				'cookie-terms'   => $this->read_template( 'cookie-terms.html' ),
				'privacy-policy' => $this->read_template( 'privacy-policy.html' ),
			),
			'titles'     => array(
				'cookie-terms'   => __( 'Podmínky používání cookies', 'smrk-toolkit' ),
				'privacy-policy' => __( 'Zásady ochrany osobních údajů', 'smrk-toolkit' ),
			),
			'categories' => array(
				'analytics' => ! empty( $config['categories']['analytics']['offered'] ),
				'marketing' => ! empty( $config['categories']['marketing']['offered'] ),
			),
			'links'      => array(
				'terms_url'   => $texts['consent_modal']['terms_url'] ?? '',
				'privacy_url' => $texts['consent_modal']['privacy_url'] ?? '',
			),
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'smrk_cc_generator' ),
		);
	}

	private function read_template( string $filename ): string {
		$path = SMRK_PLUGIN_DIR . 'includes/Modules/CookieConsent/templates/' . $filename;

		return file_exists( $path ) ? (string) file_get_contents( $path ) : '';
	}

	/**
	 * Vrací URL editace už dřív vygenerované stránky pro daný dokument, pokud ještě
	 * existuje (nebyla smazána/dána do koše) — jinak prázdný string, což view bere
	 * jako "zatím nevytvořeno" a nabídne tlačítko "Vytvořit prázdnou stránku" znovu.
	 */
	public function generated_page_edit_url( string $doc, array $config ): string {
		$page_id = (int) ( $config['page_generator']['generated_pages'][ $doc ] ?? 0 );

		if ( ! $page_id ) {
			return '';
		}

		$post = get_post( $page_id );

		if ( ! $post || 'page' !== $post->post_type || 'trash' === $post->post_status ) {
			return '';
		}

		return (string) get_edit_post_link( $page_id, 'raw' );
	}

	/**
	 * Zakládá jen PRÁZDNOU draft stránku, do které admin ručně vloží zkopírovaný
	 * vygenerovaný obsah — automatické vložení obsahu by vyžadovalo znát bloky
	 * aktuální šablony, což modul neví (viz zadání funkce v adminu). ID stránky se
	 * uloží, aby se po znovunačtení stránky nabídla rovnou už jako existující.
	 */
	public function ajax_generate_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Nemáte oprávnění.', 'smrk-toolkit' ) ), 403 );
		}

		check_ajax_referer( 'smrk_cc_generator', 'nonce' );

		$doc = isset( $_POST['doc'] ) ? sanitize_key( wp_unslash( $_POST['doc'] ) ) : '';

		if ( ! in_array( $doc, self::GENERATOR_DOCS, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Neznámý typ dokumentu.', 'smrk-toolkit' ) ) );
		}

		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : __( 'Nová stránka', 'smrk-toolkit' );

		$page_id = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
				'post_title'  => $title,
			),
			true
		);

		if ( is_wp_error( $page_id ) ) {
			wp_send_json_error( array( 'message' => $page_id->get_error_message() ) );
		}

		$config = $this->settings()->module_config( $this->slug(), $this->default_config() );
		$config['page_generator']['generated_pages'][ $doc ] = $page_id;
		$this->settings()->set_module_config( $this->slug(), $config );

		wp_send_json_success(
			array(
				'edit_url' => get_edit_post_link( $page_id, 'raw' ),
			)
		);
	}

	/**
	 * Uloží vyplněné údaje o firmě (sdílené pro oba dokumenty) a specifika Zásad
	 * (formuláře na webu, sekce pro přihlášené) — volá se z JS při každém kliknutí
	 * na "Vygenerovat"/"Vytvořit prázdnou stránku", ať se nic nikdy neztratí a jde
	 * to kdykoliv v budoucnu znovu přegenerovat.
	 */
	public function ajax_save_generator_data(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Nemáte oprávnění.', 'smrk-toolkit' ) ), 403 );
		}

		check_ajax_referer( 'smrk_cc_generator', 'nonce' );

		$company_input = isset( $_POST['company'] ) && is_array( $_POST['company'] ) ? wp_unslash( $_POST['company'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- vnořené pole, sanitizuje se po položkách níže

		$datum = (string) ( $company_input['datum'] ?? '' );

		$company = array(
			'firma'   => sanitize_text_field( $company_input['firma'] ?? '' ),
			'adresa'  => sanitize_text_field( $company_input['adresa'] ?? '' ),
			'ico'     => sanitize_text_field( $company_input['ico'] ?? '' ),
			'email'   => sanitize_email( $company_input['email'] ?? '' ),
			'telefon' => sanitize_text_field( $company_input['telefon'] ?? '' ),
			'web'     => sanitize_text_field( $company_input['web'] ?? '' ),
			'datum'   => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $datum ) ? $datum : '',
		);

		$forms_input = isset( $_POST['forms'] ) && is_array( $_POST['forms'] ) ? wp_unslash( $_POST['forms'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- vnořené pole, sanitizuje se po položkách níže
		$forms       = array();

		foreach ( $forms_input as $form_input ) {
			if ( ! is_array( $form_input ) ) {
				continue;
			}

			$name   = sanitize_text_field( $form_input['name'] ?? '' );
			$fields = array();

			if ( isset( $form_input['fields'] ) && is_array( $form_input['fields'] ) ) {
				foreach ( $form_input['fields'] as $field ) {
					$field = sanitize_text_field( $field );

					if ( '' !== $field ) {
						$fields[] = $field;
					}
				}
			}

			if ( '' !== $name && ! empty( $fields ) ) {
				$forms[] = array(
					'name'   => $name,
					'fields' => $fields,
				);
			}
		}

		$config = $this->settings()->module_config( $this->slug(), $this->default_config() );

		$config['page_generator']['company']                          = $company;
		$config['page_generator']['docs']['privacy-policy']['forms']           = $forms;
		$config['page_generator']['docs']['privacy-policy']['account_section'] = ! empty( $_POST['account_section'] );

		$this->settings()->set_module_config( $this->slug(), $config );

		wp_send_json_success();
	}
}
