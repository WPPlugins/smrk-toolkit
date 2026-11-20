<?php

namespace Smrk;

use Smrk\Admin\Assets;
use Smrk\Admin\MenuController;
use Smrk\Admin\SettingsPage;
use Smrk\Contracts\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Singleton bootstrap pluginu — drží Settings a seznam nabootovaných modulů.
 */
class Plugin {

	const VERSION_OPTION = 'smrk_version';

	private static ?Plugin $instance = null;

	private Settings $settings;

	/**
	 * @var array<string, ModuleInterface>
	 */
	private array $booted_modules = array();

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		$this->settings = new Settings();
	}

	public function boot(): void {
		add_action( 'init', array( $this, 'maybe_upgrade' ), 5 );
		add_action( 'init', array( $this, 'boot_modules' ), 20 );

		// Zpracování uložení formulářů MUSÍ proběhnout na admin_init — tedy dřív, než
		// WP admin-header.php začne cokoliv vypisovat. Uděláme to až uvnitř page callbacku
		// (při renderu), redirect by přišel pozdě (hlavičky už odeslané) a jen by usekl stránku.
		add_action( 'admin_init', array( new SettingsPage( $this ), 'maybe_handle_save' ) );

		new MenuController( $this );
		new Assets( $this );
	}

	/**
	 * Po aktualizaci pluginu jednorázově promaže Cache Lite — uložené HTML ze
	 * staré verze by jinak dál odkazovalo na staré hashované assety a obsahovalo
	 * výstup odebraných modulů (Code Snippets), dokud nevyprší jeho TTL.
	 */
	public function maybe_upgrade(): void {
		if ( get_option( self::VERSION_OPTION ) === SMRK_VERSION ) {
			return;
		}

		\SMRK_Cache::purge_all();

		if ( $this->settings->is_enabled( 'redirects' ) ) {
			( new \Smrk\Modules\Redirects\RedirectsModule() )->upgrade_schema();
		}

		// Drop-in advanced-cache.php nese verzi pluginu — přepsat ho a znovu exportovat jeho konfiguraci.
		if ( $this->settings->is_enabled( 'cache' ) ) {
			( new \Smrk\Modules\Cache\CacheModule() )->sync_dropin();
		}

		update_option( self::VERSION_OPTION, SMRK_VERSION, false );
	}

	public function boot_modules(): void {
		$this->booted_modules = ModuleRegistry::boot( $this->settings );
	}

	public function settings(): Settings {
		return $this->settings;
	}

	/**
	 * @return array<string, ModuleInterface>
	 */
	public function booted_modules(): array {
		return $this->booted_modules;
	}

	/**
	 * Znovuzapnutí pluginu se zapnutým modulem Cache Lite vrátí drop-in advanced-cache.php.
	 */
	public static function activate(): void {
		if ( self::instance()->settings()->is_enabled( 'cache' ) ) {
			( new \Smrk\Modules\Cache\CacheModule() )->sync_dropin();
		}
	}

	/**
	 * Deaktivace uklidí jen vlastní drop-in (se značkou SMRK) a jeho konfiguraci.
	 */
	public static function deactivate(): void {
		( new \Smrk\Modules\Cache\CacheDropIn( new \Smrk\Modules\Cache\CacheStorage() ) )->uninstall();
	}
}
