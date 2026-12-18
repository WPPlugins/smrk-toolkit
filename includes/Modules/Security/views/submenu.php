<?php
/**
 * @var \Smrk\Modules\Security\SecurityModule $module
 * @var bool $saved
 * @var string $notice
 * @var string $invalid
 * @var string $filter_event
 * @var string $filter_ip
 * @var array<string,mixed> $config
 * @var array<string,int> $counts
 * @var array<string,array{until:int,reason:string,created:int}> $lockouts
 * @var array<int,object> $entries
 * @var array<int,array{icon:string,label:string,ok:bool,hint:string}> $checks
 * @var string $current_ip
 */

use Smrk\Modules\Security\Firewall;
use Smrk\Support\Conflicts;
use Smrk\Support\Warnings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smrk_events      = $module::event_labels();
$smrk_rule_labels = Firewall::rule_labels() + array(
	'blocklist'          => __( 'Trvale blokovaná IP', 'smrk-toolkit' ),
	'lockout'            => __( 'Dočasná blokace', 'smrk-toolkit' ),
	'firewall'           => __( 'Opakované útoky', 'smrk-toolkit' ),
	'too_many_attempts'  => __( 'Příliš mnoho pokusů', 'smrk-toolkit' ),
	'invalid_username'   => __( 'Neexistující jméno', 'smrk-toolkit' ),
	'invalid_email'      => __( 'Neexistující e-mail', 'smrk-toolkit' ),
	'incorrect_password' => __( 'Špatné heslo', 'smrk-toolkit' ),
);
$smrk_notices     = array(
	'unlocked' => __( 'IP adresa je odblokovaná.', 'smrk-toolkit' ),
	'blocked'  => __( 'IP adresa je přidaná mezi trvale blokované.', 'smrk-toolkit' ),
	'cleared'  => __( 'Log je vymazaný.', 'smrk-toolkit' ),
	'own_ip'   => __( 'Vlastní IP adresu nejde zablokovat, vynechal jsem ji.', 'smrk-toolkit' ),
	'invalid'  => __( 'Neplatná IP adresa.', 'smrk-toolkit' ),
);
$smrk_sources     = array(
	'REMOTE_ADDR'           => __( 'REMOTE_ADDR — přímé spojení (výchozí, nejde podvrhnout)', 'smrk-toolkit' ),
	'HTTP_CF_CONNECTING_IP' => __( 'CF-Connecting-IP — web za Cloudflare', 'smrk-toolkit' ),
	'HTTP_X_FORWARDED_FOR'  => __( 'X-Forwarded-For — web za proxy nebo load balancerem', 'smrk-toolkit' ),
	'HTTP_X_REAL_IP'        => __( 'X-Real-IP — web za proxy (nginx)', 'smrk-toolkit' ),
);
$smrk_detected    = $module->detected_ips();
$smrk_stats       = array(
	array( 'icon' => 'dashicons-shield', 'tone' => 'red', 'value' => (int) ( $counts['firewall'] ?? 0 ), 'label' => __( 'Zablokované útoky za 7 dní', 'smrk-toolkit' ) ),
	array( 'icon' => 'dashicons-admin-network', 'tone' => 'orange', 'value' => (int) ( $counts['login_failed'] ?? 0 ), 'label' => __( 'Neúspěšná přihlášení za 7 dní', 'smrk-toolkit' ) ),
	array( 'icon' => 'dashicons-clock', 'tone' => 'blue', 'value' => (int) ( $counts['lockout'] ?? 0 ), 'label' => __( 'Dočasné blokace IP za 7 dní', 'smrk-toolkit' ) ),
	array( 'icon' => 'dashicons-dismiss', 'tone' => 'gray', 'value' => count( $lockouts ), 'label' => __( 'Právě zablokované IP', 'smrk-toolkit' ) ),
);
$smrk_checks_ok   = count( array_filter( array_column( $checks, 'ok' ) ) );
// Co je potřeba upravit, nahoru; usort je od PHP 8 stabilní, pořadí uvnitř skupin zůstane.
usort(
	$checks,
	static function ( $a, $b ) {
		return (int) $a['ok'] - (int) $b['ok'];
	}
);
$smrk_hardening   = array(
	'disable_xmlrpc'    => array( __( 'Vypnout XML-RPC', 'smrk-toolkit' ), __( 'Starší rozhraní (xmlrpc.php) oblíbené k hádání hesel. Vypni, pokud web nepoužívá Jetpack ani mobilní aplikaci WordPress.', 'smrk-toolkit' ) ),
	'block_user_enum'   => array( __( 'Skrýt uživatelská jména', 'smrk-toolkit' ), __( 'Zablokuje zjišťování přihlašovacích jmen přes ?author=1, REST API /wp/v2/users, sitemapu autorů a oEmbed.', 'smrk-toolkit' ) ),
	'hide_version'      => array( __( 'Skrýt verzi WordPressu', 'smrk-toolkit' ), __( 'Odstraní meta generator z hlavičky stránek a RSS.', 'smrk-toolkit' ) ),
	'disable_file_edit' => array( __( 'Vypnout editor souborů v administraci', 'smrk-toolkit' ), __( 'Vzhled → Editor šablon a Pluginy → Editor pluginů zmizí (jako DISALLOW_FILE_EDIT).', 'smrk-toolkit' ) ),
	'security_headers'  => array( __( 'Bezpečnostní HTTP hlavičky', 'smrk-toolkit' ), __( 'X-Content-Type-Options: nosniff, X-Frame-Options: SAMEORIGIN (web nejde vložit do cizího iframe) a Referrer-Policy.', 'smrk-toolkit' ) ),
);
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Zabezpečení', 'smrk-toolkit' ) ) ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nastavení uloženo.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php if ( isset( $smrk_notices[ $notice ] ) ) : ?>
		<div class="notice <?php echo esc_attr( in_array( $notice, array( 'own_ip', 'invalid' ), true ) ? 'notice-warning' : 'notice-success' ); ?> is-dismissible"><p><?php echo esc_html( $smrk_notices[ $notice ] ); ?></p></div>
	<?php endif; ?>

	<?php if ( '' !== $invalid ) : ?>
		<div class="notice notice-warning is-dismissible"><p>
			<?php
			/* translators: %s: seznam neplatných řádků */
			echo esc_html( sprintf( __( 'Tyhle řádky nejsou platná IP adresa ani rozsah, neuložil jsem je: %s', 'smrk-toolkit' ), $invalid ) );
			?>
		</p></div>
	<?php endif; ?>

	<?php if ( $module->is_disabled_by_constant() ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'Modul je vypnutý konstantou SMRK_SECURITY_DISABLE ve wp-config.php — firewall, ochrana přihlášení ani zpevnění neběží. Nastavení zůstává uložené.', 'smrk-toolkit' ); ?></p></div>
	<?php endif; ?>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>
	<?php Warnings::render_notice( $module->warnings() ); ?>

	<div class="smrk-module-page smrk-module-page--wide smrk-security">
		<div class="smrk-tab-bar" data-tab-group="sec">
			<button type="button" class="smrk-tab is-active" data-tab="prehled"><?php esc_html_e( 'Přehled', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="firewall"><?php esc_html_e( 'Firewall', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="login"><?php esc_html_e( 'Přihlášení', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="hardening"><?php esc_html_e( 'Zpevnění', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="ip"><?php esc_html_e( 'IP adresy', 'smrk-toolkit' ); ?></button>
			<button type="button" class="smrk-tab" data-tab="log"><?php esc_html_e( 'Log', 'smrk-toolkit' ); ?></button>
		</div>

		<div class="smrk-tab-panel" data-tab-group="sec" data-tab="prehled">
			<div class="smrk-sec-stats">
				<?php foreach ( $smrk_stats as $smrk_stat ) : ?>
					<div class="smrk-sec-stat smrk-sec-stat--<?php echo esc_attr( $smrk_stat['tone'] ); ?>">
						<span class="smrk-sec-stat__icon dashicons <?php echo esc_attr( $smrk_stat['icon'] ); ?>" aria-hidden="true"></span>
						<span class="smrk-sec-stat__body">
							<span class="smrk-sec-stat__value"><?php echo esc_html( number_format_i18n( $smrk_stat['value'] ) ); ?></span>
							<span class="smrk-sec-stat__label"><?php echo esc_html( $smrk_stat['label'] ); ?></span>
						</span>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="smrk-sec-heading">
				<h2><?php esc_html_e( 'Kontrola webu', 'smrk-toolkit' ); ?></h2>
				<span class="smrk-sec-score <?php echo esc_attr( $smrk_checks_ok === count( $checks ) ? 'is-ok' : 'is-bad' ); ?>">
					<?php
					/* translators: 1: počet splněných kontrol, 2: počet všech kontrol */
					echo esc_html( sprintf( __( '%1$d z %2$d v pořádku', 'smrk-toolkit' ), $smrk_checks_ok, count( $checks ) ) );
					?>
				</span>
			</div>
			<ul class="smrk-sec-checks">
				<?php foreach ( $checks as $smrk_check ) : ?>
					<li class="smrk-sec-check <?php echo esc_attr( $smrk_check['ok'] ? 'is-ok' : 'is-bad' ); ?>">
						<span class="smrk-sec-check__icon dashicons <?php echo esc_attr( $smrk_check['icon'] ); ?>" aria-hidden="true"></span>
						<span class="smrk-sec-check__body">
							<strong><?php echo esc_html( $smrk_check['label'] ); ?></strong>
							<span class="smrk-sec-check__status">
								<span class="dashicons <?php echo esc_attr( $smrk_check['ok'] ? 'dashicons-yes-alt' : 'dashicons-warning' ); ?>" aria-hidden="true"></span>
								<?php echo esc_html( $smrk_check['ok'] ? __( 'V pořádku', 'smrk-toolkit' ) : __( 'Doporučujeme upravit', 'smrk-toolkit' ) ); ?>
							</span>
							<?php if ( ! $smrk_check['ok'] ) : ?>
								<span class="smrk-sec-check__hint"><?php echo esc_html( $smrk_check['hint'] ); ?></span>
							<?php endif; ?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>

			<h2><?php esc_html_e( 'Právě zablokované IP adresy', 'smrk-toolkit' ); ?></h2>
			<?php if ( empty( $lockouts ) ) : ?>
				<p><?php esc_html_e( 'Žádná IP adresa teď není dočasně zablokovaná.', 'smrk-toolkit' ); ?></p>
			<?php else : ?>
				<div class="smrk-sec-table-wrap">
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'IP adresa', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Blokováno', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Konec blokace', 'smrk-toolkit' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $lockouts as $smrk_ip => $smrk_lockout ) : ?>
							<tr>
								<td class="smrk-sec-nowrap"><code><?php echo esc_html( (string) $smrk_ip ); ?></code></td>
								<td><?php echo esc_html( 'firewall' === $smrk_lockout['reason'] ? __( 'Celý web (opakované útoky)', 'smrk-toolkit' ) : __( 'Přihlášení (neúspěšné pokusy)', 'smrk-toolkit' ) ); ?></td>
								<td>
									<?php
									/* translators: %s: doba, např. „15 minut“ */
									echo esc_html( sprintf( __( 'za %s', 'smrk-toolkit' ), human_time_diff( time(), (int) $smrk_lockout['until'] ) ) );
									?>
								</td>
								<td class="smrk-sec-actions">
									<a href="<?php echo esc_url( $module->action_url( 'unlock', (string) $smrk_ip ) ); ?>"><?php esc_html_e( 'Odblokovat', 'smrk-toolkit' ); ?></a>
									|
									<a href="<?php echo esc_url( $module->action_url( 'block', (string) $smrk_ip ) ); ?>" class="button-link-delete" data-smrk-confirm="<?php esc_attr_e( 'Zablokovat tuto IP adresu trvale?', 'smrk-toolkit' ); ?>"><?php esc_html_e( 'Blokovat trvale', 'smrk-toolkit' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			<?php endif; ?>
		</div>

		<form method="post">
			<?php wp_nonce_field( 'smrk_security_save', 'smrk_security_nonce' ); ?>
			<input type="hidden" name="smrk_sec_tab" value="" data-smrk-active-tab="sec">

			<div class="smrk-tab-panel" data-tab-group="sec" data-tab="firewall" hidden>
				<div class="smrk-module-page__intro">
					<p><?php esc_html_e( 'Firewall kontroluje každý požadavek na web (adresu, parametry formulářů, User-Agent) a typické útoky zablokuje dřív, než je zpracuje šablona, formulář nebo REST API. Přihlášený administrátor se nikdy nezablokuje.', 'smrk-toolkit' ); ?></p>
					<p><?php esc_html_e( 'Stránky servírované z Cache Lite jdou rovnou z disku, tam platí jen blokace IP adres v Apache/nginx, ne firewall.', 'smrk-toolkit' ); ?></p>
				</div>

				<div class="smrk-checkbox-list">
					<label>
						<input type="checkbox" name="smrk_sec_firewall_enabled" value="1" <?php checked( $config['firewall_enabled'] ); ?>>
						<strong><?php esc_html_e( 'Zapnout firewall', 'smrk-toolkit' ); ?></strong>
					</label>
				</div>

				<h2><?php esc_html_e( 'Režim', 'smrk-toolkit' ); ?></h2>
				<div class="smrk-checkbox-list">
					<label>
						<input type="radio" name="smrk_sec_firewall_mode" value="block" <?php checked( 'block', $config['firewall_mode'] ); ?>>
						<?php esc_html_e( 'Blokovat — útočník dostane chybu 403', 'smrk-toolkit' ); ?>
					</label>
					<label>
						<input type="radio" name="smrk_sec_firewall_mode" value="log" <?php checked( 'log', $config['firewall_mode'] ); ?>>
						<?php esc_html_e( 'Jen zaznamenávat — pro vyzkoušení na novém webu, nic se neblokuje', 'smrk-toolkit' ); ?>
					</label>
				</div>

				<h2><?php esc_html_e( 'Pravidla', 'smrk-toolkit' ); ?></h2>
				<div class="smrk-checkbox-list">
					<?php foreach ( Firewall::rule_labels() as $smrk_rule => $smrk_rule_label ) : ?>
						<label>
							<input type="checkbox" name="smrk_sec_firewall_rules[]" value="<?php echo esc_attr( $smrk_rule ); ?>" <?php checked( in_array( $smrk_rule, $config['firewall_rules'], true ) ); ?>>
							<?php echo esc_html( $smrk_rule_label ); ?>
						</label>
					<?php endforeach; ?>
					<label>
						<input type="checkbox" name="smrk_sec_firewall_skip_editors" value="1" <?php checked( $config['firewall_skip_editors'] ); ?>>
						<?php esc_html_e( 'Nekontrolovat obsah od přihlášených redaktorů (ukládají HTML a skripty legitimně)', 'smrk-toolkit' ); ?>
					</label>
				</div>

				<h2><?php esc_html_e( 'Automatická blokace útočníka', 'smrk-toolkit' ); ?></h2>
				<div class="smrk-checkbox-list smrk-sec-inline">
					<label>
						<?php esc_html_e( 'Po', 'smrk-toolkit' ); ?>
						<input type="number" class="small-text" min="0" max="1000" name="smrk_sec_autoban_hits" value="<?php echo esc_attr( (string) $config['autoban_hits'] ); ?>">
						<?php esc_html_e( 'zablokovaných požadavcích za 10 minut zablokovat IP na celém webu na', 'smrk-toolkit' ); ?>
						<input type="number" class="small-text" min="1" max="10080" name="smrk_sec_autoban_minutes" value="<?php echo esc_attr( (string) $config['autoban_minutes'] ); ?>">
						<?php esc_html_e( 'minut', 'smrk-toolkit' ); ?>
					</label>
					<p class="description"><?php esc_html_e( '0 = automatickou blokaci vypnout.', 'smrk-toolkit' ); ?></p>
				</div>

				<h2><?php esc_html_e( 'Blokované User-Agenty', 'smrk-toolkit' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Jeden na řádek, stačí část názvu (bez ohledu na velikost písmen). Platí s pravidlem „Známé skenery zranitelností“.', 'smrk-toolkit' ); ?></p>
				<p><textarea name="smrk_sec_firewall_agents" rows="8" class="large-text code"><?php echo esc_textarea( implode( "\n", $config['firewall_agents'] ) ); ?></textarea></p>

				<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ) ); ?>
			</div>

			<div class="smrk-tab-panel" data-tab-group="sec" data-tab="login" hidden>
				<div class="smrk-module-page__intro">
					<p><?php esc_html_e( 'Počítá neúspěšná přihlášení z jedné IP adresy (wp-login.php, WooCommerce, XML-RPC i REST API s heslem) a po překročení limitu IP zablokuje — nepřihlásí se ani se správným heslem. Zbytek webu jí zůstane přístupný.', 'smrk-toolkit' ); ?></p>
				</div>

				<div class="smrk-checkbox-list">
					<label>
						<input type="checkbox" name="smrk_sec_login_enabled" value="1" <?php checked( $config['login_enabled'] ); ?>>
						<strong><?php esc_html_e( 'Zapnout ochranu přihlášení', 'smrk-toolkit' ); ?></strong>
					</label>
				</div>

				<h2><?php esc_html_e( 'Limit pokusů', 'smrk-toolkit' ); ?></h2>
				<div class="smrk-checkbox-list smrk-sec-inline">
					<label>
						<?php esc_html_e( 'Po', 'smrk-toolkit' ); ?>
						<input type="number" class="small-text" min="1" max="100" name="smrk_sec_login_max_attempts" value="<?php echo esc_attr( (string) $config['login_max_attempts'] ); ?>">
						<?php esc_html_e( 'neúspěšných pokusech během', 'smrk-toolkit' ); ?>
						<input type="number" class="small-text" min="1" max="1440" name="smrk_sec_login_window" value="<?php echo esc_attr( (string) $config['login_window'] ); ?>">
						<?php esc_html_e( 'minut zablokovat přihlášení z IP na', 'smrk-toolkit' ); ?>
						<input type="number" class="small-text" min="1" max="10080" name="smrk_sec_login_lockout" value="<?php echo esc_attr( (string) $config['login_lockout'] ); ?>">
						<?php esc_html_e( 'minut', 'smrk-toolkit' ); ?>
					</label>
				</div>

				<h2><?php esc_html_e( 'Další volby', 'smrk-toolkit' ); ?></h2>
				<div class="smrk-checkbox-list smrk-sec-options">
					<label>
						<input type="checkbox" name="smrk_sec_login_ban_invalid" value="1" <?php checked( $config['login_ban_invalid'] ); ?>>
						<span>
							<?php esc_html_e( 'Zablokovat IP hned při pokusu o neexistující uživatelské jméno', 'smrk-toolkit' ); ?>
							<span class="description"><?php esc_html_e( 'Roboti zkoušejí jména jako admin nebo název webu. Pozor na uživatele, kteří se přihlašují e-mailem a spletou se.', 'smrk-toolkit' ); ?></span>
						</span>
					</label>
					<label>
						<input type="checkbox" name="smrk_sec_login_generic_errors" value="1" <?php checked( $config['login_generic_errors'] ); ?>>
						<span>
							<?php esc_html_e( 'Obecná chybová hláška', 'smrk-toolkit' ); ?>
							<span class="description"><?php esc_html_e( 'Místo „neznámé uživatelské jméno“ nebo „špatné heslo“ jedna hláška — útočník nezjistí, které účty existují.', 'smrk-toolkit' ); ?></span>
						</span>
					</label>
				</div>

				<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ) ); ?>
			</div>

			<div class="smrk-tab-panel" data-tab-group="sec" data-tab="hardening" hidden>
				<div class="smrk-checkbox-list smrk-sec-options">
					<?php foreach ( $smrk_hardening as $smrk_key => $smrk_option ) : ?>
						<label>
							<input type="checkbox" name="smrk_sec_<?php echo esc_attr( $smrk_key ); ?>" value="1" <?php checked( $config[ $smrk_key ] ); ?>>
							<span>
								<?php echo esc_html( $smrk_option[0] ); ?>
								<span class="description"><?php echo esc_html( $smrk_option[1] ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</div>

				<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ) ); ?>
			</div>

			<div class="smrk-tab-panel" data-tab-group="sec" data-tab="ip" hidden>
				<div class="smrk-module-page__intro">
					<p>
						<?php
						/* translators: %s: IP adresa */
						echo esc_html( sprintf( __( 'Tvoje IP adresa: %s', 'smrk-toolkit' ), '' !== $current_ip ? $current_ip : '—' ) );
						?>
					</p>
				</div>

				<h2><?php esc_html_e( 'Zdroj IP adresy návštěvníka', 'smrk-toolkit' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Když je web za Cloudflare nebo proxy, vidí server jen její adresu a blokace by zasáhla všechny návštěvníky. Hlavičku proxy zvol jen tehdy, když web za ní opravdu je — jinak ji útočník podvrhne.', 'smrk-toolkit' ); ?></p>
				<div class="smrk-checkbox-list">
					<?php foreach ( $smrk_sources as $smrk_source => $smrk_source_label ) : ?>
						<label>
							<input type="radio" name="smrk_sec_ip_source" value="<?php echo esc_attr( $smrk_source ); ?>" <?php checked( $smrk_source, $config['ip_source'] ); ?>>
							<?php echo esc_html( $smrk_source_label ); ?>
							<?php if ( isset( $smrk_detected[ $smrk_source ] ) ) : ?>
								<code><?php echo esc_html( $smrk_detected[ $smrk_source ] ); ?></code>
							<?php endif; ?>
						</label>
					<?php endforeach; ?>
				</div>

				<h2><?php esc_html_e( 'Vždy povolené IP adresy', 'smrk-toolkit' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Na tyhle adresy se firewall ani blokace nevztahují (kancelář, monitoring). Jedna IP nebo rozsah (např. 192.168.1.0/24) na řádek.', 'smrk-toolkit' ); ?></p>
				<p><textarea name="smrk_sec_allowlist" rows="5" class="large-text code"><?php echo esc_textarea( implode( "\n", $config['allowlist'] ) ); ?></textarea></p>

				<h2><?php esc_html_e( 'Trvale blokované IP adresy', 'smrk-toolkit' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Tyhle adresy dostanou na celém webu chybu 403. Jedna IP nebo rozsah na řádek. Vlastní adresu zablokovat nejde.', 'smrk-toolkit' ); ?></p>
				<p><textarea name="smrk_sec_blocklist" rows="8" class="large-text code"><?php echo esc_textarea( implode( "\n", $config['blocklist'] ) ); ?></textarea></p>

				<?php submit_button( __( 'Uložit nastavení', 'smrk-toolkit' ) ); ?>
			</div>
		</form>

		<div class="smrk-tab-panel" data-tab-group="sec" data-tab="log" hidden>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#sec-log' ); ?>" class="smrk-sec-filter">
				<input type="hidden" name="page" value="smrk-security">
				<select name="smrk_sec_event" aria-label="<?php esc_attr_e( 'Typ události', 'smrk-toolkit' ); ?>">
					<option value=""><?php esc_html_e( 'Všechny události', 'smrk-toolkit' ); ?></option>
					<?php foreach ( $smrk_events as $smrk_event => $smrk_event_label ) : ?>
						<option value="<?php echo esc_attr( $smrk_event ); ?>" <?php selected( $smrk_event, $filter_event ); ?>><?php echo esc_html( $smrk_event_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="text" name="smrk_sec_ip" value="<?php echo esc_attr( $filter_ip ); ?>" placeholder="<?php esc_attr_e( 'IP adresa', 'smrk-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'IP adresa', 'smrk-toolkit' ); ?>">
				<?php submit_button( __( 'Filtrovat', 'smrk-toolkit' ), 'secondary', '', false ); ?>
			</form>

			<?php if ( empty( $entries ) ) : ?>
				<p><?php esc_html_e( 'Zatím žádné záznamy.', 'smrk-toolkit' ); ?></p>
			<?php else : ?>
				<div class="smrk-sec-table-wrap">
				<table class="widefat striped smrk-sec-log">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Kdy', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Událost', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'IP adresa', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Podrobnosti', 'smrk-toolkit' ); ?></th>
							<th><?php esc_html_e( 'Adresa', 'smrk-toolkit' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $entries as $smrk_entry ) : ?>
							<tr>
								<?php // created je v GMT (SecurityLog::add) — „UTC“ kvůli serverům s jiným výchozím časovým pásmem PHP. ?>
								<td class="smrk-sec-nowrap"><?php echo esc_html( wp_date( 'j. n. Y H:i', (int) strtotime( $smrk_entry->created . ' UTC' ) ) ); ?></td>
								<td><?php echo esc_html( $smrk_events[ $smrk_entry->event ] ?? $smrk_entry->event ); ?></td>
								<td class="smrk-sec-nowrap"><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'smrk-security', 'smrk_sec_ip' => $smrk_entry->ip ), admin_url( 'admin.php' ) ) . '#sec-log' ); ?>"><code><?php echo esc_html( $smrk_entry->ip ); ?></code></a></td>
								<td>
									<?php echo esc_html( $smrk_rule_labels[ $smrk_entry->rule ] ?? $smrk_entry->rule ); ?>
									<?php if ( '' !== $smrk_entry->detail ) : ?>
										<br><code class="smrk-sec-detail"><?php echo esc_html( $smrk_entry->detail ); ?></code>
									<?php endif; ?>
								</td>
								<td class="smrk-sec-uri"><code><?php echo esc_html( $smrk_entry->uri ); ?></code></td>
								<td class="smrk-sec-actions">
									<?php if ( $smrk_entry->ip !== $current_ip && ! in_array( $smrk_entry->ip, $config['blocklist'], true ) ) : ?>
										<a href="<?php echo esc_url( $module->action_url( 'block', $smrk_entry->ip ) ); ?>" class="button-link-delete" data-smrk-confirm="<?php esc_attr_e( 'Zablokovat tuto IP adresu trvale?', 'smrk-toolkit' ); ?>"><?php esc_html_e( 'Blokovat IP', 'smrk-toolkit' ); ?></a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				</div>

				<p class="description">
					<?php
					/* translators: %d: počet dní */
					echo esc_html( sprintf( __( 'Posledních 200 záznamů. Starší než %d dní se mažou automaticky.', 'smrk-toolkit' ), \Smrk\Modules\Security\SecurityLog::RETENTION_DAYS ) );
					?>
				</p>

				<form method="post" data-smrk-confirm="<?php esc_attr_e( 'Opravdu vymazat celý log?', 'smrk-toolkit' ); ?>">
					<?php wp_nonce_field( 'smrk_sec_clear', 'smrk_sec_clear_nonce' ); ?>
					<?php submit_button( __( 'Vymazat log', 'smrk-toolkit' ), 'delete', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
	</div>
</div>
