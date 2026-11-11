<?php

namespace Smrk\Modules\SearchReplace;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nahrazuje text uvnitř hodnot bezpečně i pro serializovaná data — nikdy string/regex
 * replace přímo na serializovaném blobu (rozbilo by to délkové prefixy `s:N:"..."`).
 * Serializovaný řetězec se vždy unserializuje, projde rekurzivně (nahradí jen
 * textové LEAF hodnoty, nikdy klíče), a znovu serializuje.
 */
class SerializeSafeReplacer {

	/**
	 * @param mixed $value
	 */
	public static function count_matches( $value, string $search ): int {
		if ( '' === $search ) {
			return 0;
		}

		if ( is_serialized( $value ) ) {
			$data  = @unserialize( $value ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$count = 0;
			self::count_walk( $data, $search, $count );

			return $count;
		}

		return substr_count( (string) $value, $search );
	}

	/**
	 * @param mixed $value
	 */
	public static function replace( $value, string $search, string $replace, ?int &$count = null ): string {
		$count = 0;

		if ( is_serialized( $value ) ) {
			$data = @unserialize( $value ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

			// unserialize() vrací false jak při chybě, tak legitimně pro serializované "b:0;" —
			// is_serialized() už ověřilo platný tvar, takže false ber jako chybu jen když vstup
			// nebyl přesně "b:0;".
			if ( false === $data && 'b:0;' !== $value ) {
				$count = substr_count( (string) $value, $search );
				return str_replace( $search, $replace, (string) $value );
			}

			$data = self::walk( $data, $search, $replace, $count );

			return serialize( $data );
		}

		$count = substr_count( (string) $value, $search );

		return str_replace( $search, $replace, (string) $value );
	}

	/**
	 * @param mixed $data
	 * @return mixed
	 */
	private static function walk( $data, string $search, string $replace, int &$count ) {
		if ( is_string( $data ) ) {
			$c = substr_count( $data, $search );

			if ( $c > 0 ) {
				$count += $c;
				return str_replace( $search, $replace, $data );
			}

			return $data;
		}

		if ( is_array( $data ) ) {
			foreach ( $data as $key => $item ) {
				$data[ $key ] = self::walk( $item, $search, $replace, $count ); // klíče se nedotýkáme.
			}

			return $data;
		}

		if ( is_object( $data ) ) {
			foreach ( get_object_vars( $data ) as $key => $item ) {
				$data->$key = self::walk( $item, $search, $replace, $count );
			}

			return $data;
		}

		return $data; // int/float/bool/null beze změny.
	}

	/**
	 * @param mixed $data
	 */
	private static function count_walk( $data, string $search, int &$count ): void {
		if ( is_string( $data ) ) {
			$count += substr_count( $data, $search );
		} elseif ( is_array( $data ) ) {
			foreach ( $data as $item ) {
				self::count_walk( $item, $search, $count );
			}
		} elseif ( is_object( $data ) ) {
			foreach ( get_object_vars( $data ) as $item ) {
				self::count_walk( $item, $search, $count );
			}
		}
	}
}
