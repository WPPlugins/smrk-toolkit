<?php

namespace Smrk\Modules\Import\Importers;

use Smrk\Modules\Import\ImporterInterface;
use Smrk\Modules\Import\ImportResult;
use Smrk\Modules\Seo\SeoModule;
use Smrk\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Společný základ SEO importérů (Yoast, Rank Math) — z postmeta zdroje doplní
 * SEO pole Toolkitu (title, popis, noindex, OG title/popis). Už vyplněné pole
 * Toolkitu nikdy nepřepisuje, proto je import idempotentní.
 *
 * Proměnné šablon: v Meta title se převádí na proměnné Toolkitu ({{ title }}…),
 * ostatní pole Toolkit nevyhodnocuje, proto se tam proměnné nahradí hodnotou.
 * Neznámé proměnné se odstraní a vypíšou v souhrnu.
 */
abstract class AbstractSeoImporter implements ImporterInterface {

	/**
	 * Zdrojový klíč meta => cílový klíč Toolkitu (title, description, og_title, og_description).
	 *
	 * @return array<string,string>
	 */
	abstract protected function field_map(): array;

	/**
	 * Zdrojový meta klíč s robots nastavením.
	 */
	abstract protected function robots_key(): string;

	/**
	 * @param mixed $robots_value Hodnota robots meta zdroje.
	 * @return array{noindex:bool,nofollow:bool}
	 */
	abstract protected function robots_flags( $robots_value ): array;

	/**
	 * Zdrojové meta klíče, které Toolkit neumí (klíč => popis do souhrnu).
	 *
	 * @return array<string,string>
	 */
	abstract protected function unsupported_keys(): array;

	/**
	 * Proměnná zdroje (bez oddělovačů) => proměnná Toolkitu v Meta title.
	 *
	 * @return array<string,string>
	 */
	abstract protected function variable_map(): array;

	/**
	 * Regex jedné proměnné zdroje, skupina 1 = název proměnné.
	 */
	abstract protected function variable_pattern(): string;

	/**
	 * Oddělovač titulku z globálního nastavení zdroje ('' = nenastaveno).
	 */
	abstract protected function source_separator(): string;

	/**
	 * Doplňkové informace o datech, která se nepřevádějí (např. SEO termínů).
	 */
	protected function note_unsupported_globals( ImportResult $result ): void {
	}

	public function group(): string {
		return __( 'SEO', 'smrk-toolkit' );
	}

	public function target_module(): string {
		return 'seo';
	}

	/**
	 * @return array<int,string>
	 */
	private function source_keys(): array {
		return array_merge( array_keys( $this->field_map() ), array( $this->robots_key() ) );
	}

	public function count(): int {
		global $wpdb;

		$keys = $this->source_keys();
		$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type <> 'revision' WHERE pm.meta_key IN ({$in}) AND pm.meta_value <> ''", $keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery -- $in jsou jen zástupné %s podle počtu klíčů.
	}

	public function import_batch( int $offset, int $limit, ImportResult $result, bool $dry_run ): int {
		global $wpdb;

		if ( 0 === $offset ) {
			$this->import_separator( $result, $dry_run );
			$this->note_unsupported_globals( $result );
		}

		$keys     = $this->source_keys();
		$in       = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type <> 'revision' WHERE pm.meta_key IN ({$in}) AND pm.meta_value <> '' ORDER BY pm.post_id ASC LIMIT %d, %d", array_merge( $keys, array( $offset, $limit ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery -- $in jsou jen zástupné %s podle počtu klíčů.

		foreach ( $post_ids as $post_id ) {
			$this->import_post( (int) $post_id, $result, $dry_run );
		}

		return count( $post_ids );
	}

	private function import_post( int $post_id, ImportResult $result, bool $dry_run ): void {
		$targets = array(
			'title'          => SeoModule::META_TITLE,
			'description'    => SeoModule::META_DESCRIPTION,
			'og_title'       => SeoModule::META_OG_TITLE,
			'og_description' => SeoModule::META_OG_DESCRIPTION,
		);
		$written = 0;
		$filled  = 0;

		foreach ( $this->field_map() as $source_key => $field ) {
			$value = (string) get_post_meta( $post_id, $source_key, true );
			$value = 'title' === $field ? $this->convert_title( $value, $post_id, $result ) : $this->resolve_variables( $value, $post_id, $result );

			if ( '' === $value ) {
				continue;
			}

			if ( '' !== (string) get_post_meta( $post_id, $targets[ $field ], true ) ) {
				++$filled;
				continue;
			}

			if ( ! $dry_run ) {
				update_post_meta( $post_id, $targets[ $field ], 'title' === $field ? sanitize_text_field( $value ) : sanitize_textarea_field( $value ) );
			}

			++$written;
		}

		$robots = $this->robots_flags( get_post_meta( $post_id, $this->robots_key(), true ) );

		if ( $robots['nofollow'] ) {
			$result->unsupported( __( 'Nofollow', 'smrk-toolkit' ) );
		}

		if ( $robots['noindex'] ) {
			if ( '1' === get_post_meta( $post_id, SeoModule::META_NOINDEX, true ) ) {
				++$filled;
			} else {
				if ( ! $dry_run ) {
					update_post_meta( $post_id, SeoModule::META_NOINDEX, '1' );
				}

				++$written;
			}
		}

		foreach ( $this->unsupported_keys() as $key => $label ) {
			if ( '' !== (string) get_post_meta( $post_id, $key, true ) ) {
				$result->unsupported( $label );
			}
		}

		if ( $written > 0 ) {
			$result->imported();
		} elseif ( $filled > 0 ) {
			$result->skip( __( 'SEO pole už vyplněná v Toolkitu', 'smrk-toolkit' ) );
		} else {
			$result->skip( __( 'Nic k převzetí (jen výchozí hodnoty)', 'smrk-toolkit' ) );
		}
	}

	/**
	 * Meta title: proměnné zdroje → proměnné Toolkitu, neznámé pryč.
	 */
	private function convert_title( string $value, int $post_id, ImportResult $result ): string {
		$map = $this->variable_map();

		$value = (string) preg_replace_callback(
			$this->variable_pattern(),
			function ( array $match ) use ( $map, $post_id, $result ): string {
				$name = strtolower( $match[1] );

				if ( array_key_exists( $name, $map ) ) {
					return $map[ $name ];
				}

				$this->note_unknown_variable( $match[0], $post_id, $result );

				return '';
			},
			$value
		);

		return $this->normalize_spaces( $value );
	}

	/**
	 * Popis a OG pole Toolkit nevyhodnocuje — proměnné se nahradí aktuální hodnotou.
	 */
	private function resolve_variables( string $value, int $post_id, ImportResult $result ): string {
		$values = array(
			'{{title}}'            => get_the_title( $post_id ),
			'{{site.title}}'       => get_bloginfo( 'name' ),
			'{{site.description}}' => get_bloginfo( 'description' ),
			'{{sep}}'              => $this->toolkit_separator(),
			''                     => '',
		);
		$map    = $this->variable_map();
		$post   = $this->post_values( $post_id );

		$value = (string) preg_replace_callback(
			$this->variable_pattern(),
			function ( array $match ) use ( $map, $values, $post, $post_id, $result ): string {
				$name = strtolower( $match[1] );

				if ( array_key_exists( $name, $post ) ) {
					return $post[ $name ];
				}

				if ( array_key_exists( $name, $map ) ) {
					return $values[ $map[ $name ] ] ?? '';
				}

				$this->note_unknown_variable( $match[0], $post_id, $result );

				return '';
			},
			$value
		);

		return $this->normalize_spaces( $value );
	}

	/**
	 * Hodnoty proměnných, které závisí na obsahu příspěvku (výtah, rubriky) — Yoast i Rank Math
	 * je v popisu vyhodnotí, Toolkit je proto dosadí natvrdo.
	 *
	 * @return array<string,string>
	 */
	private function post_values( int $post_id ): array {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return array();
		}

		$excerpt    = (string) $post->post_excerpt;
		$categories = get_the_terms( $post_id, 'category' );
		$categories = is_array( $categories ) ? implode( ', ', wp_list_pluck( $categories, 'name' ) ) : '';

		return array(
			'excerpt'      => '' !== $excerpt ? $excerpt : wp_html_excerpt( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 155 ),
			'excerpt_only' => $excerpt,
			'category'     => $categories,
			'categories'   => $categories,
		);
	}

	private function note_unknown_variable( string $variable, int $post_id, ImportResult $result ): void {
		/* translators: %s: název proměnné zdrojového pluginu */
		$result->unsupported( sprintf( __( 'Proměnná %s (odstraněna)', 'smrk-toolkit' ), $variable ) );

		$result->note(
			sprintf(
				/* translators: 1: ID příspěvku, 2: proměnná */
				__( 'Příspěvek #%1$d: proměnná %2$s nemá v Toolkitu obdobu, byla odstraněna', 'smrk-toolkit' ),
				$post_id,
				$variable
			)
		);
	}

	private function normalize_spaces( string $value ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
	}

	private function toolkit_config(): array {
		return Plugin::instance()->settings()->module_config( 'seo' );
	}

	private function toolkit_separator(): string {
		$separator = $this->toolkit_config()['title_separator'] ?? '';

		if ( '' === $separator ) {
			$separator = $this->source_separator();
		}

		return in_array( $separator, SeoModule::SEPARATORS, true ) ? $separator : '-';
	}

	/**
	 * Oddělovač titulku převezme jen tehdy, když ho Toolkit ještě nemá uložený.
	 */
	private function import_separator( ImportResult $result, bool $dry_run ): void {
		$separator = $this->source_separator();
		$config    = $this->toolkit_config();

		if ( '' === $separator || isset( $config['title_separator'] ) ) {
			return;
		}

		if ( ! in_array( $separator, SeoModule::SEPARATORS, true ) ) {
			/* translators: %s: oddělovač titulku */
			$result->unsupported( sprintf( __( 'Oddělovač titulku „%s“', 'smrk-toolkit' ), $separator ) );
			return;
		}

		if ( ! $dry_run ) {
			$config['title_separator'] = $separator;
			Plugin::instance()->settings()->set_module_config( 'seo', $config );
		}

		/* translators: %s: oddělovač titulku */
		$result->note( sprintf( __( 'Oddělovač titulku převzat: %s', 'smrk-toolkit' ), $separator ) );
	}
}
