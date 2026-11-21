<?php

namespace Smrk\Modules\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pouští importér po dávkách, dokud nedojdou data nebo časový limit requestu.
 * Při vypršení limitu vrátí rozpracovaný výsledek (done = false, offset = kde
 * pokračovat) — administrace pak nabídne „Pokračovat“, WP-CLI běží bez limitu.
 */
class ImportRunner {

	public const BATCH_SIZE = 100;

	/**
	 * @param float $time_budget Sekundy na jeden request (0 = bez limitu, WP-CLI).
	 */
	public function run( ImporterInterface $importer, bool $dry_run, ?ImportResult $resume = null, float $time_budget = 20.0 ): ImportResult {
		$result = $resume && ! $resume->done && $resume->dry_run === $dry_run ? $resume : new ImportResult();

		$result->dry_run = $dry_run;
		$result->total   = $importer->count();
		$started         = microtime( true );

		do {
			$processed       = $importer->import_batch( $result->offset, self::BATCH_SIZE, $result, $dry_run );
			$result->offset += $processed;
			$result->done    = $processed < self::BATCH_SIZE;
		} while ( ! $result->done && ( $time_budget <= 0 || microtime( true ) - $started < $time_budget ) );

		$result->finished_at = current_time( 'mysql' );

		return $result;
	}
}
