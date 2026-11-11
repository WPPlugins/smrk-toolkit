<?php

namespace Smrk\Modules\Cleanup;

use Smrk\Support\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bezpečné pročištění databáze — tři nezávislé cíle (revize/auto-drafty+koš/
 * prošlé transients), admin si vybere zaškrtávátky, co se má spustit. Mazání
 * jde vždy přes standardní WP API (wp_delete_post/wp_delete_comment/
 * wp_delete_post_revision), ne přímý SQL DELETE — díky tomu se správně
 * uklidí i navázaná meta data a cache, přesně jako při ručním smazání v adminu.
 *
 * Bez chunkovaného AJAX zpracování (stejně jako Search & Replace) — pevný
 * strop na běh, ať jeden request nevyprší. Web s víc položkami než limit
 * bude potřebovat tlačítko stisknout víckrát.
 */
class CleanupModule extends AbstractModule {

	private const MAX_ITEMS_PER_RUN = 500;

	public function slug(): string {
		return 'cleanup';
	}

	public function label(): string {
		return __( 'Cleanup', 'smrk-toolkit' );
	}

	public function description(): string {
		return __( 'Bezpečné pročištění databáze — staré revize, koš, prošlé transients.', 'smrk-toolkit' );
	}

	public function has_submenu(): bool {
		return true;
	}

	public function submenu_title(): string {
		return __( 'Cleanup', 'smrk-toolkit' );
	}

	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_handle_actions' ) );
		add_filter( 'wp_revisions_to_keep', array( $this, 'filter_revisions_to_keep' ) );
	}

	/**
	 * Omezí, kolik revizí si WP bude držet u NOVĚ vznikajících revizí (jádro
	 * samo smaže nejstarší při překročení) — nezávislé na jednorázovém
	 * promazání existujícího přebytku přes clean_revisions().
	 */
	public function filter_revisions_to_keep( $num ) {
		return (int) $this->config()['revisions_keep'];
	}

	/**
	 * @return array{revisions_keep:int, auto_draft_days:int, trash_days:int}
	 */
	public function config(): array {
		return $this->settings()->module_config(
			$this->slug(),
			array(
				'revisions_keep'  => 10,
				'auto_draft_days' => 7,
				'trash_days'      => 30,
			)
		);
	}

	/**
	 * Zapnutý modul Zálohování umožní nabídnout checkbox "Vytvořit zálohu"
	 * přímo u spuštění pročištění.
	 */
	public function backup_available(): bool {
		return class_exists( '\Smrk\Modules\Backup\BackupModule' ) && $this->settings()->is_enabled( 'backup' );
	}

	// ------------------------------------------------------------------
	// admin_init
	// ------------------------------------------------------------------

	/**
	 * Drobný odznak s počtem u checkboxu v "provést" tabu — kolik záznamů by
	 * se smazalo, kdyby se cíl spustil s aktuálním nastavením. Vrací jen text,
	 * markup odznaku skládá view a text escapuje při výpisu.
	 */
	public function count_label( int $count ): string {
		return sprintf(
			/* translators: %d: počet záznamů */
			_n( '%d záznam', '%d záznamů', $count, 'smrk-toolkit' ),
			$count
		);
	}

	public function maybe_handle_actions(): void {
		if ( ! $this->current_user_can_manage() ) {
			return;
		}

		if ( isset( $_POST['smrk_cleanup_run_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_cleanup_run_nonce'] ) ), 'smrk_cleanup_run' )
		) {
			$this->handle_run();
		}

		if ( isset( $_POST['smrk_cleanup_settings_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smrk_cleanup_settings_nonce'] ) ), 'smrk_cleanup_settings' )
		) {
			$this->settings()->set_module_config(
				$this->slug(),
				array(
					'revisions_keep'  => isset( $_POST['smrk_cleanup_revisions_keep'] ) ? max( 0, absint( $_POST['smrk_cleanup_revisions_keep'] ) ) : 10,
					'auto_draft_days' => isset( $_POST['smrk_cleanup_auto_draft_days'] ) ? max( 0, absint( $_POST['smrk_cleanup_auto_draft_days'] ) ) : 7,
					'trash_days'      => isset( $_POST['smrk_cleanup_trash_days'] ) ? max( 0, absint( $_POST['smrk_cleanup_trash_days'] ) ) : 30,
				)
			);

			wp_safe_redirect( add_query_arg( 'smrk_saved', '1', admin_url( 'admin.php?page=smrk-cleanup' ) ) );
			exit;
		}
	}

	private function handle_run(): void {
		check_admin_referer( 'smrk_cleanup_run', 'smrk_cleanup_run_nonce' );

		$targets = array();

		if ( isset( $_POST['smrk_cleanup_targets'] ) && is_array( $_POST['smrk_cleanup_targets'] ) ) {
			$targets = array_map( 'sanitize_key', wp_unslash( $_POST['smrk_cleanup_targets'] ) );
		}

		if ( $this->backup_available() && ! empty( $_POST['smrk_cleanup_create_backup'] ) ) {
			( new \Smrk\Modules\Backup\BackupModule() )->create_backup( 'manual', __( 'Před Cleanup', 'smrk-toolkit' ) );
		}

		$results = array();

		if ( in_array( 'revisions', $targets, true ) ) {
			$results['revisions'] = $this->clean_revisions();
		}

		if ( in_array( 'drafts_trash', $targets, true ) ) {
			$results['drafts_trash'] = $this->clean_drafts_and_trash();
		}

		if ( in_array( 'transients', $targets, true ) ) {
			$results['transients'] = $this->clean_transients();
		}

		set_transient( $this->result_transient_key(), $results, MINUTE_IN_SECONDS );

		wp_safe_redirect( add_query_arg( 'smrk_cleanup_done', '1', admin_url( 'admin.php?page=smrk-cleanup' ) ) );
		exit;
	}

	private function result_transient_key(): string {
		return 'smrk_cleanup_result_' . get_current_user_id();
	}

	/**
	 * @return array{revisions:int, drafts_trash:int, transients:int}|null
	 */
	public function last_result(): ?array {
		$result = get_transient( $this->result_transient_key() );
		delete_transient( $this->result_transient_key() );

		return is_array( $result ) ? $result : null;
	}

	// ------------------------------------------------------------------
	// Pročišťovací akce
	// ------------------------------------------------------------------

	/**
	 * Smaže revize NAD limit revisions_keep u každého příspěvku zvlášť
	 * (nejnovější N se vždy nechají). Přes wp_delete_post_revision(), ne
	 * přímý SQL DELETE — smaže i navázaná postmeta revize.
	 */
	/**
	 * Počty pro náhled v UI ("provést" tab) — kolik záznamů by se smazalo,
	 * kdyby se cíl spustil TEĎ, s aktuálním nastavením. Stejné dotazy jako
	 * clean_*(), jen COUNT místo SELECT+mazání a bez stropu MAX_ITEMS_PER_RUN
	 * (čistě informativní číslo, samotný běh se pak stejně omezí).
	 */
	public function count_excess_revisions(): int {
		global $wpdb;

		$keep = max( 1, (int) $this->config()['revisions_keep'] );

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} r1
				WHERE r1.post_type = 'revision'
				AND (
					SELECT COUNT(*) FROM {$wpdb->posts} r2
					WHERE r2.post_type = 'revision' AND r2.post_parent = r1.post_parent AND r2.post_date > r1.post_date
				) >= %d",
				$keep
			)
		);
	}

	public function count_drafts_and_trash(): int {
		global $wpdb;

		$config = $this->config();

		$auto_draft_cutoff = gmdate( 'Y-m-d H:i:s', time() - (int) $config['auto_draft_days'] * DAY_IN_SECONDS );
		$trash_cutoff       = gmdate( 'Y-m-d H:i:s', time() - (int) $config['trash_days'] * DAY_IN_SECONDS );

		$posts = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts}
				WHERE ( post_status = 'auto-draft' AND post_date < %s )
					OR ( post_status = 'trash' AND post_modified < %s )",
				$auto_draft_cutoff,
				$trash_cutoff
			)
		);

		$comments = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash' AND comment_date < %s",
				$trash_cutoff
			)
		);

		return $posts + $comments;
	}

	public function count_expired_transients(): int {
		global $wpdb;

		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_timeout\_%' AND option_value < UNIX_TIMESTAMP()" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		);
	}

	private function clean_revisions(): int {
		global $wpdb;

		$keep = max( 1, (int) $this->config()['revisions_keep'] );

		// Korelovaný poddotaz místo window funkce (ROW_NUMBER) kvůli širší
		// kompatibilitě s MySQL/MariaDB verzemi běžnými na sdíleném hostingu.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT r1.ID FROM {$wpdb->posts} r1
				WHERE r1.post_type = 'revision'
				AND (
					SELECT COUNT(*) FROM {$wpdb->posts} r2
					WHERE r2.post_type = 'revision' AND r2.post_parent = r1.post_parent AND r2.post_date > r1.post_date
				) >= %d
				LIMIT %d",
				$keep,
				self::MAX_ITEMS_PER_RUN
			)
		);

		$deleted = 0;

		foreach ( $ids as $id ) {
			if ( wp_delete_post_revision( (int) $id ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Auto-drafty (nedokončené koncepty, nikdy neuložené) a položky v koši
	 * (příspěvky/stránky/CPT i komentáře) starší než nastavený počet dnů.
	 * IDčka hledáme přímo přes SQL (ne WP_Query post_type=any, který
	 * vynechává CPT s exclude_from_search), samotné mazání přes wp_delete_post()/
	 * wp_delete_comment() — vyčistí i přílohy/meta navázané na daný záznam.
	 */
	private function clean_drafts_and_trash(): int {
		global $wpdb;

		$config = $this->config();

		$auto_draft_cutoff = gmdate( 'Y-m-d H:i:s', time() - (int) $config['auto_draft_days'] * DAY_IN_SECONDS );
		$trash_cutoff       = gmdate( 'Y-m-d H:i:s', time() - (int) $config['trash_days'] * DAY_IN_SECONDS );

		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				WHERE ( post_status = 'auto-draft' AND post_date < %s )
					OR ( post_status = 'trash' AND post_modified < %s )
				LIMIT %d",
				$auto_draft_cutoff,
				$trash_cutoff,
				self::MAX_ITEMS_PER_RUN
			)
		);

		$deleted = 0;

		foreach ( $post_ids as $id ) {
			if ( wp_delete_post( (int) $id, true ) ) {
				++$deleted;
			}
		}

		$comment_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = 'trash' AND comment_date < %s LIMIT %d",
				$trash_cutoff,
				self::MAX_ITEMS_PER_RUN
			)
		);

		foreach ( $comment_ids as $id ) {
			if ( wp_delete_comment( (int) $id, true ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Deleguje na core delete_expired_transients() — respektuje, jestli web
	 * běží na externí object cache (tam transients v DB vůbec nejsou).
	 */
	private function clean_transients(): int {
		global $wpdb;

		$count = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_timeout\_%' AND option_value < UNIX_TIMESTAMP()" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		);

		delete_expired_transients();

		return $count;
	}

	// ------------------------------------------------------------------
	// Render
	// ------------------------------------------------------------------

	public function render_page(): void {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'Nemáte oprávnění zobrazit tuto stránku.', 'smrk-toolkit' ) );
		}

		$module = $this;
		$config = $this->config();
		$result = $this->last_result();

		include SMRK_PLUGIN_DIR . 'includes/Modules/Cleanup/views/submenu.php';
	}
}
