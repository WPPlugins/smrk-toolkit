<?php

namespace Smrk\Modules\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Souhrn běhu importu — počty naimportováno / přeskočeno / chyby, důvody
 * přeskočení seskupené podle textu a pár ukázkových chybových hlášek.
 * Ukládá se do option (viz ImportModule::store_result()), proto to_array()/from_array().
 */
class ImportResult {

	private const MAX_MESSAGES = 30;

	public int $imported = 0;

	public int $skipped = 0;

	public int $errors = 0;

	/**
	 * Důvod přeskočení => počet.
	 *
	 * @var array<string,int>
	 */
	public array $skip_reasons = array();

	/**
	 * Ukázky chyb a nepodporovaných položek (max. MAX_MESSAGES).
	 *
	 * @var array<int,string>
	 */
	public array $messages = array();

	/**
	 * Data zdroje, která Toolkit neumí uložit (pole, typ přesměrování…) => počet.
	 *
	 * @var array<string,int>
	 */
	public array $unsupported = array();

	public bool $dry_run = false;

	public bool $done = false;

	/**
	 * Počet už zpracovaných zdrojových položek — offset pro pokračování.
	 */
	public int $offset = 0;

	public int $total = 0;

	public string $finished_at = '';

	public function imported( int $count = 1 ): void {
		$this->imported += $count;
	}

	public function skip( string $reason, string $detail = '' ): void {
		++$this->skipped;
		$this->skip_reasons[ $reason ] = ( $this->skip_reasons[ $reason ] ?? 0 ) + 1;

		if ( '' !== $detail ) {
			$this->message( $reason . ': ' . $detail );
		}
	}

	/**
	 * Zaznamená zdrojová data, která Toolkit neumí převzít — nejde o přeskočenou
	 * položku, jen o informaci do souhrnu (např. canonical u jinak importované stránky).
	 */
	public function unsupported( string $what, int $count = 1 ): void {
		$this->unsupported[ $what ] = ( $this->unsupported[ $what ] ?? 0 ) + $count;
	}

	/**
	 * Informativní hláška do souhrnu, bez vlivu na počty.
	 */
	public function note( string $message ): void {
		$this->message( $message );
	}

	public function error( string $message ): void {
		++$this->errors;
		$this->message( $message );
	}

	private function message( string $message ): void {
		if ( count( $this->messages ) < self::MAX_MESSAGES ) {
			$this->messages[] = $message;
		}
	}

	/**
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'imported'     => $this->imported,
			'skipped'      => $this->skipped,
			'errors'       => $this->errors,
			'skip_reasons' => $this->skip_reasons,
			'messages'     => $this->messages,
			'unsupported'  => $this->unsupported,
			'dry_run'      => $this->dry_run,
			'done'         => $this->done,
			'offset'       => $this->offset,
			'total'        => $this->total,
			'finished_at'  => $this->finished_at,
		);
	}

	/**
	 * @param array<string,mixed> $data
	 */
	public static function from_array( array $data ): self {
		$result               = new self();
		$result->imported     = (int) ( $data['imported'] ?? 0 );
		$result->skipped      = (int) ( $data['skipped'] ?? 0 );
		$result->errors       = (int) ( $data['errors'] ?? 0 );
		$result->skip_reasons = array_map( 'intval', (array) ( $data['skip_reasons'] ?? array() ) );
		$result->messages     = array_map( 'strval', (array) ( $data['messages'] ?? array() ) );
		$result->unsupported  = array_map( 'intval', (array) ( $data['unsupported'] ?? array() ) );
		$result->dry_run      = ! empty( $data['dry_run'] );
		$result->done         = ! empty( $data['done'] );
		$result->offset       = (int) ( $data['offset'] ?? 0 );
		$result->total        = (int) ( $data['total'] ?? 0 );
		$result->finished_at  = (string) ( $data['finished_at'] ?? '' );

		return $result;
	}
}
