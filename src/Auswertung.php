<?php
/**
 * Auswertung der Ergebnisse je Judoka und Saison.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Medaillen und Kampfbilanz. Eine Saison ist das Kalenderjahr, in dem das Turnier beginnt.
 *
 * Abgesagte und künftige Turniere zählen nicht (dort sind Judoka oft nur gemeldet). Prüft keine Rechte, das machen
 * die Aufrufer: Die Zeilen enthalten volle Namen (mindestens Leserecht).
 */
final class Auswertung {

	/** Leere Zählung. */
	private const LEER = array(
		'teilnahmen'  => 0,
		'gold'        => 0,
		'silber'      => 0,
		'bronze'      => 0,
		'siege'       => 0,
		'niederlagen' => 0,
	);

	/**
	 * Saisons mit gewerteten Teilnahmen, neueste zuerst.
	 *
	 * @return int[]
	 */
	public function saisons(): array {
		$jahre = array_unique( array_map( array( self::class, 'jahr' ), $this->teilnahmen() ) );
		rsort( $jahre );
		return $jahre;
	}

	/**
	 * Zählung je Judoka, sortiert nach Medaillen (Gold, Silber, Bronze), Siegen, Niederlagen und Name.
	 *
	 * @param int $saison Kalenderjahr, 0 = alle Saisons.
	 * @return array<int, array<string, mixed>> Je Zeile judoka_id, vorname, nachname, jahrgang, teilnahmen, gold, silber,
	 *                                          bronze, siege, niederlagen.
	 */
	public function je_judoka( int $saison = 0 ): array {
		$ergebnis = array();
		foreach ( $this->teilnahmen( $saison ) as $z ) {
			$id                = (int) $z['judoka_id'];
			$ergebnis[ $id ] ??= array(
				'judoka_id' => $id,
				'vorname'   => (string) $z['vorname'],
				'nachname'  => (string) $z['nachname'],
				'jahrgang'  => (int) $z['jahrgang'],
			) + self::LEER;
			$ergebnis[ $id ]   = self::zaehlen( $ergebnis[ $id ], $z );
		}
		$schluessel = static fn( array $z ): array => array(
			-$z['gold'],
			-$z['silber'],
			-$z['bronze'],
			-$z['siege'],
			$z['niederlagen'],
			mb_strtolower( $z['nachname'] . ' ' . $z['vorname'] ),
		);
		usort( $ergebnis, static fn( array $a, array $b ): int => $schluessel( $a ) <=> $schluessel( $b ) );
		return $ergebnis;
	}

	/**
	 * Zählung eines Judoka je Saison, neueste zuerst.
	 *
	 * @param int $judoka_id Judoka.
	 * @return array<int, array<string, int>> Jahr => Zählung.
	 */
	public function je_saison( int $judoka_id ): array {
		if ( $judoka_id <= 0 ) {
			return array();
		}
		$ergebnis = array();
		foreach ( $this->teilnahmen( 0, $judoka_id ) as $z ) {
			$jahr              = self::jahr( $z );
			$ergebnis[ $jahr ] = self::zaehlen( $ergebnis[ $jahr ] ?? self::LEER, $z );
		}
		krsort( $ergebnis );
		return $ergebnis;
	}

	/**
	 * Summe mehrerer Zählungen.
	 *
	 * @param array<int, array<string, mixed>> $zeilen Zeilen aus je_judoka() oder je_saison().
	 * @return array<string, int>
	 */
	public static function summe( array $zeilen ): array {
		$summe = self::LEER;
		foreach ( $zeilen as $z ) {
			foreach ( array_keys( self::LEER ) as $feld ) {
				$summe[ $feld ] += (int) $z[ $feld ];
			}
		}
		return $summe;
	}

	/**
	 * Anteil gewonnener Kämpfe in Prozent.
	 *
	 * @param array<string, mixed> $zaehlung Zählung mit siege und niederlagen.
	 * @return int|null null ohne erfasste Kämpfe.
	 */
	public static function siegquote( array $zaehlung ): ?int {
		$kaempfe = (int) $zaehlung['siege'] + (int) $zaehlung['niederlagen'];
		return $kaempfe > 0 ? (int) round( 100 * (int) $zaehlung['siege'] / $kaempfe ) : null;
	}

	/**
	 * Siegquote für die Anzeige („75 %“, ohne Kämpfe „–“).
	 *
	 * @param array<string, mixed> $zaehlung Zählung.
	 * @return string
	 */
	public static function siegquote_text( array $zaehlung ): string {
		$quote = self::siegquote( $zaehlung );
		return null === $quote ? '–' : $quote . ' %';
	}

	/**
	 * Addiert eine Teilnahme.
	 *
	 * @param array<string, mixed> $zaehlung  Bisherige Zählung.
	 * @param array<string, mixed> $teilnahme Datenbankzeile.
	 * @return array<string, mixed>
	 */
	private static function zaehlen( array $zaehlung, array $teilnahme ): array {
		++$zaehlung['teilnahmen'];
		$medaille = match ( (int) $teilnahme['platz'] ) {
			1       => 'gold',
			2       => 'silber',
			3       => 'bronze',
			default => '',
		};
		if ( '' !== $medaille ) {
			++$zaehlung[ $medaille ];
		}
		$zaehlung['siege']       += (int) $teilnahme['siege'];
		$zaehlung['niederlagen'] += (int) $teilnahme['niederlagen'];
		return $zaehlung;
	}

	/**
	 * Saison einer Teilnahme.
	 *
	 * @param array<string, mixed> $teilnahme Datenbankzeile mit beginn (JJJJ-MM-TT).
	 * @return int
	 */
	private static function jahr( array $teilnahme ): int {
		return (int) substr( (string) $teilnahme['beginn'], 0, 4 );
	}

	/**
	 * Gewertete Teilnahmen (nicht abgesagt, Beginn spätestens heute), nach Termin, Turnier, Platz und Name.
	 *
	 * @param int $saison    Kalenderjahr, 0 = alle.
	 * @param int $judoka_id Judoka, 0 = alle.
	 * @return array<int, array<string, mixed>>
	 */
	public function teilnahmen( int $saison = 0, int $judoka_id = 0 ): array {
		global $wpdb;
		$heute = wp_date( 'Y-m-d' );
		$von   = $saison > 0 ? sprintf( '%04d-01-01', $saison ) : '1000-01-01';
		$bis   = $saison > 0 ? min( $heute, sprintf( '%04d-12-31', $saison ) ) : $heute;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT t.judoka_id, t.platz, t.siege, t.niederlagen, t.altersklasse, t.gewichtsklasse,
				u.titel, u.beginn, u.ende, u.ort, j.vorname, j.nachname, j.jahrgang
				FROM %i t INNER JOIN %i u ON u.id = t.turnier_id INNER JOIN %i j ON j.id = t.judoka_id
				WHERE u.status <> %s AND u.beginn >= %s AND u.beginn <= %s AND ( %d = 0 OR t.judoka_id = %d )
				ORDER BY u.beginn, u.id, CASE WHEN t.platz = 0 THEN 1 ELSE 0 END, t.platz, j.nachname, j.vorname',
				Schema::tabelle( 'teilnahmen' ),
				Schema::tabelle( 'turniere' ),
				Schema::tabelle( 'judoka' ),
				'abgesagt',
				$von,
				$bis,
				$judoka_id,
				$judoka_id
			),
			ARRAY_A
		);
	}
}
