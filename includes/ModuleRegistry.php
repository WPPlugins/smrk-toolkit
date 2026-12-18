<?php

namespace Smrk;

use Smrk\Contracts\ModuleInterface;
use Smrk\Modules\AdminNotices\AdminNoticesModule;
use Smrk\Modules\Backup\BackupModule;
use Smrk\Modules\Breadcrumbs\BreadcrumbsModule;
use Smrk\Modules\Cache\CacheModule;
use Smrk\Modules\CleanFilenames\CleanFilenamesModule;
use Smrk\Modules\Cleanup\CleanupModule;
use Smrk\Modules\CookieConsent\CookieConsentModule;
use Smrk\Modules\CzechTypography\CzechTypographyModule;
use Smrk\Modules\Duplicate\DuplicateModule;
use Smrk\Modules\Import\ImportModule;
use Smrk\Modules\LoginPage\LoginPageModule;
use Smrk\Modules\MediaFolders\MediaFoldersModule;
use Smrk\Modules\Monitor404\Monitor404Module;
use Smrk\Modules\Redirects\RedirectsModule;
use Smrk\Modules\Reorder\ReorderModule;
use Smrk\Modules\SearchReplace\SearchReplaceModule;
use Smrk\Modules\Security\SecurityModule;
use Smrk\Modules\Seo\SeoModule;
use Smrk\Modules\SvgUpload\SvgUploadModule;
use Smrk\Modules\TwoFactor\TwoFactorModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Centrální seznam všech modulů SMRK.
 *
 * Pro moduly bez třídy (zatím nepostavené) drží jen metadata pro zobrazení
 * na Settings stránce (label/description) — takový modul nejde zapnout.
 * Volitelný klíč 'unavailable' je callable vracející důvod, proč modul teď
 * nejde zapnout ('' = jde) — vyhodnocuje se jen na Rozcestníku.
 */
class ModuleRegistry {

	/**
	 * @return array<string, array{label:string, description:string, class:?string}>
	 */
	public static function definitions(): array {
		$definitions = array(
			'duplicate'         => array(
				'label'       => __( 'Duplikace', 'smrk-toolkit' ),
				'description' => __( 'Rychlé duplikování příspěvků a vlastních CPT vč. taxonomií a meta polí.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-admin-page',
				'class'       => DuplicateModule::class,
			),
			'reorder'           => array(
				'label'       => __( 'Řazení', 'smrk-toolkit' ),
				'description' => __( 'Ruční řazení příspěvků a vlastních CPT přetažením.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-menu-alt',
				'class'       => ReorderModule::class,
			),
			'search-replace'    => array(
				'label'       => __( 'Search & Replace', 'smrk-toolkit' ),
				'description' => __( 'Hromadné vyhledání a nahrazení textu napříč databází, bezpečné pro serializovaná data.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-search',
				'class'       => SearchReplaceModule::class,
			),
			'seo'               => array(
				'label'       => __( 'SEO', 'smrk-toolkit' ),
				'description' => __( 'Základní SEO pole (title, popis, OG) a sitemapa pro projekty bez Rank Math/Yoast.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-chart-line',
				'class'       => SeoModule::class,
			),
			'admin-notices'     => array(
				'label'       => __( 'Admin notices', 'smrk-toolkit' ),
				'description' => __( 'Trvalé potlačení vybraných hlášek v administraci.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-bell',
				'class'       => AdminNoticesModule::class,
			),
			'redirects'         => array(
				'label'       => __( 'Přesměrování', 'smrk-toolkit' ),
				'description' => __( 'Vlastní přesměrování adres (301/302).', 'smrk-toolkit' ),
				'icon'        => 'dashicons-randomize',
				'class'       => RedirectsModule::class,
			),
			'clean-filenames'   => array(
				'label'       => __( 'Bezpečné názvy souborů', 'smrk-toolkit' ),
				'description' => __( 'Automatický převod diakritiky a mezer v názvech nahrávaných souborů.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-media-default',
				'class'       => CleanFilenamesModule::class,
			),
			'czech-typography'  => array(
				'label'       => __( 'Čeština: zalomení', 'smrk-toolkit' ),
				'description' => __( 'Nedělitelné mezery za jednopísmennými předložkami a spojkami.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-editor-spellcheck',
				'class'       => CzechTypographyModule::class,
			),
			'login-page'        => array(
				'label'       => __( 'Login page', 'smrk-toolkit' ),
				'description' => __( 'Změna adresy přihlašovací stránky.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-lock',
				'class'       => LoginPageModule::class,
			),
			'two-factor'        => array(
				'label'       => __( '2FA přihlášení', 'smrk-toolkit' ),
				'description' => __( 'Dvoufázové přihlášení kódem z aplikace (Google Authenticator, Authy…) se záložními kódy.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-smartphone',
				'class'       => TwoFactorModule::class,
			),
			'security'          => array(
				'label'       => __( 'Zabezpečení', 'smrk-toolkit' ),
				'description' => __( 'Firewall proti běžným útokům, ochrana přihlášení proti hádání hesel, blokace IP adres, zpevnění WordPressu a log událostí.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-shield-alt',
				'class'       => SecurityModule::class,
			),
			'media-folders'     => array(
				'label'       => __( 'Média adresáře', 'smrk-toolkit' ),
				'description' => __( 'Organizace Media Library do složek s drag & drop.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-portfolio',
				'class'       => MediaFoldersModule::class,
			),
			'monitor-404'       => array(
				'label'       => __( 'Monitor 404', 'smrk-toolkit' ),
				'description' => __( 'Přehled a sledování chyb 404 na webu.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-visibility',
				'class'       => Monitor404Module::class,
			),
			'svg-upload'        => array(
				'label'       => __( 'SVG upload', 'smrk-toolkit' ),
				'description' => __( 'Bezpečné nahrávání SVG souborů do médiatéky se sanitizací proti XSS.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-media-code',
				'class'       => SvgUploadModule::class,
			),
			'cookie-consent'    => array(
				'label'       => __( 'Cookies lišta', 'smrk-toolkit' ),
				'description' => __( 'GDPR lišta pro souhlas s cookies (vanilla-cookieconsent) — kategorie, barvy, texty po jazycích.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-shield',
				'class'       => CookieConsentModule::class,
			),
			'breadcrumbs'       => array(
				'label'       => __( 'Breadcrumbs', 'smrk-toolkit' ),
				'description' => __( 'Drobečková navigace — PHP funkce/shortcode s vlastními odkazy na taxonomie a archivní stránky per CPT.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-list-view',
				'class'       => BreadcrumbsModule::class,
			),
			'backup'            => array(
				'label'       => __( 'Zálohování', 'smrk-toolkit' ),
				'description' => __( 'Zálohy databáze na klik i automaticky, s jednoduchou obnovou.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-database-export',
				'class'       => BackupModule::class,
			),
			'cleanup'           => array(
				'label'       => __( 'Cleanup', 'smrk-toolkit' ),
				'description' => __( 'Bezpečné pročištění databáze — staré revize, koš, prošlé transients.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-trash',
				'class'       => CleanupModule::class,
			),
			'cache'             => array(
				'label'       => __( 'Cache Lite', 'smrk-toolkit' ),
				'description' => __( 'Lehká full-page HTML cache — bezpečné cachování, automatická invalidace, žádné CSS/JS/image optimalizace.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-performance',
				'class'       => CacheModule::class,
			),
			'import'            => array(
				'label'       => __( 'Import', 'smrk-toolkit' ),
				'description' => __( 'Převzetí dat z jiných pluginů — SEO z Yoast a Rank Math, složky médií z FileBird, přesměrování.', 'smrk-toolkit' ),
				'icon'        => 'dashicons-download',
				'class'       => ImportModule::class,
				'unavailable' => array( ImportModule::class, 'unavailable_reason' ),
			),
		);

		/**
		 * Umožňuje doplnit další moduly zvenčí (např. budoucí pro-rozšíření).
		 */
		return apply_filters( 'smrk/modules', $definitions );
	}

	/**
	 * Důvod, proč modul teď nejde zapnout (klíč 'unavailable'), '' = jde.
	 */
	public static function unavailable_reason( string $slug ): string {
		$callback = self::definitions()[ $slug ]['unavailable'] ?? null;

		return is_callable( $callback ) ? (string) call_user_func( $callback ) : '';
	}

	public static function instantiate( string $slug ): ?ModuleInterface {
		$definition = self::definitions()[ $slug ] ?? null;

		if ( ! $definition || empty( $definition['class'] ) ) {
			return null;
		}

		return new $definition['class']();
	}

	/**
	 * Nabootuje a vrátí instance všech ZAPNUTÝCH modulů, které mají hotovou třídu.
	 * Volá se jen jednou za request; jediné místo, které rozhoduje, zda modul
	 * dostane šanci zaregistrovat WP hooky.
	 *
	 * @return array<string, ModuleInterface>
	 */
	public static function boot( Settings $settings ): array {
		$booted = array();

		foreach ( self::definitions() as $slug => $definition ) {
			if ( empty( $definition['class'] ) || ! $settings->is_enabled( $slug ) ) {
				continue;
			}

			$instance = new $definition['class']();
			$instance->register();

			$booted[ $slug ] = $instance;
		}

		return $booted;
	}
}
