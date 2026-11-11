<?php

namespace Smrk\Admin;

use Smrk\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Top-level menu "SMRK" + vždy přítomné Settings submenu + submenu položky
 * zapnutých modulů, které o ně stojí (has_submenu() === true).
 *
 * Dynamické capabilities pro Editora (viz user_has_cap()) — admin má
 * smrk_view_toolkit/smrk_manage_{slug} vždy (mapováno na manage_options),
 * Editor jen když je mu to výslovně povoleno v tabu Oprávnění na
 * Rozcestníku. Nejde o trvalou změnu role (žádné add_cap/remove_cap), takže
 * se nic nemusí uklízet při deaktivaci/odinstalaci pluginu.
 */
class MenuController {

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_filter( 'user_has_cap', array( $this, 'grant_dynamic_caps' ), 10, 4 );
	}

	public function register_menu(): void {
		$settings_page = new SettingsPage( $this->plugin );
		$settings      = $this->plugin->settings();
		$title         = $settings->dashboard_title();

		add_menu_page(
			$title,
			$title,
			'smrk_view_toolkit',
			'smrk',
			array( $settings_page, 'render' ),
			$this->menu_icon(),
			80
		);

		add_submenu_page(
			'smrk',
			__( 'Nastavení', 'smrk-toolkit' ),
			__( 'Nastavení', 'smrk-toolkit' ),
			'smrk_view_toolkit',
			'smrk',
			array( $settings_page, 'render' )
		);

		$modules = $this->plugin->booted_modules();

		uasort(
			$modules,
			static function ( $a, $b ): int {
				return strnatcasecmp( $a->submenu_title(), $b->submenu_title() );
			}
		);

		$hidden_slugs = array();

		foreach ( $modules as $module ) {
			if ( ! $module->has_submenu() ) {
				continue;
			}

			add_submenu_page(
				'smrk',
				$module->submenu_title(),
				$module->submenu_title(),
				$module->submenu_capability(),
				'smrk-' . $module->slug(),
				array( $module, 'render_page' )
			);

			if ( $settings->is_menu_hidden( $module->slug() ) ) {
				$hidden_slugs[] = $module->slug();
			}
		}

		if ( ! empty( $hidden_slugs ) ) {
			add_action(
				'admin_enqueue_scripts',
				function () use ( $hidden_slugs ): void {
					$this->enqueue_hidden_menu_css( $hidden_slugs );
				}
			);
		}
	}

	/**
	 * Schování z bočního menu řešíme čistě CSS, NE remove_submenu_page() —
	 * ta by sice zmizela ze $submenu, ale get_admin_page_parent() (WP core,
	 * wp-admin/includes/plugin.php) si "rodiče" aktuální stránky dohledává
	 * PRÁVĚ procházením $submenu. Bez záznamu v něm vrátí prázdný parent,
	 * user_can_access_admin_page() pak spočítá špatný hook a i plně
	 * oprávněný uživatel dostane "Sorry, you are not allowed to access this
	 * page." — přímá URL (dlaždice "Nastavení") tak přestane fungovat úplně.
	 * CSS schová jen vzhled, WP interní routing/capability zůstává netknutý.
	 *
	 * Připojeno inline k jádrovému handlu 'admin-menu' (wp_add_inline_style),
	 * ne vlastní výpis stylu — handle je vždy zaregistrovaný a natažený na každé
	 * stránce administrace, takže nejde o žádný extra request.
	 *
	 * @param array<int,string> $slugs
	 */
	private function enqueue_hidden_menu_css( array $slugs ): void {
		$selectors = array();

		foreach ( $slugs as $slug ) {
			$selectors[] = '#adminmenu a[href="admin.php?page=smrk-' . esc_attr( $slug ) . '"]';
		}

		wp_add_inline_style( 'admin-menu', implode( ',', $selectors ) . '{display:none !important;}' );
	}

	/**
	 * @param array<string,bool>       $allcaps
	 * @param array<int,string>        $caps
	 * @param array<int,mixed>         $args
	 */
	public function grant_dynamic_caps( array $allcaps, array $caps, array $args, \WP_User $user ): array {
		$requested = isset( $args[0] ) ? (string) $args[0] : '';

		// Rychlý výstup pro naprostou většinu current_user_can() volání v
		// běžném requestu (cizí capabilities) — user_has_cap() se volá na
		// KAŽDÉ current_user_can(), tenhle filtr proto nesmí přidávat overhead
		// mimo naše vlastní smrk_* capabilities.
		if ( 0 !== strpos( $requested, 'smrk_' ) ) {
			return $allcaps;
		}

		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ $requested ] = true;
			return $allcaps;
		}

		if ( ! in_array( 'editor', (array) $user->roles, true ) ) {
			return $allcaps;
		}

		$settings = $this->plugin->settings();

		if ( 'smrk_view_toolkit' === $requested ) {
			$allcaps['smrk_view_toolkit'] = $settings->any_editor_access();
			return $allcaps;
		}

		if ( 0 === strpos( $requested, 'smrk_manage_' ) ) {
			$slug = substr( $requested, strlen( 'smrk_manage_' ) );
			$allcaps[ $requested ] = $settings->is_enabled( $slug ) && $settings->has_editor_access( $slug );
		}

		return $allcaps;
	}

	/**
	 * Plochý trojúhelník ve stylu core dashicons. WP admin CSS pro obrázkové (ne-font)
	 * menu ikony mění jen opacitu (.6 v klidu, 1 při current/hover), ne barvu — SVG proto
	 * musí mít světlou výplň (bílá), jinak na tmavém pozadí menu splyne/problikne do černé.
	 */
	private function menu_icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="white" d="M10 3.5 17.5 16h-15z"/></svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}
}
