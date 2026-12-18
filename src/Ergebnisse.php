<?php
/**
 * Teilnahmen und Ergebnisse der Judoka an Turnieren.
 *
 * @package HbaesFcsTurnierkalender
 */

namespace Hbaes\FcsTurnierkalender;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zugriff auf die Tabelle teilnahmen. Platz 0 = ohne Platzierung (teilgenommen).
 */
final class Ergebnisse {

	/** Höchster speicherbarer Platz. */
	public const MAX_PLATZ = 99;

	/**
	 * Konstruktor.
	 *
	 * @param Judoka $judoka Judoka-Stammliste.
	 */
	public function __construct( private readonly Judoka $judoka ) {
	}

	/**
	 * Teilnahmen eines Turniers mit Judoka-Daten, sortiert nach Platz (ohne Platz zuletzt) und Name.
	 *
	 * @param int $turnier_id Turnier.
	 * @return array<int, array<string, mixed>>
	 */
	public function teilnahmen( int $turnier_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$zeilen = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT t.*, j.vorname, j.nachname, j.jahrgang, j.geschlecht FROM %i t INNER JOIN %i j ON j.id = t.judoka_id
				WHERE t.turnier_id = %d ORDER BY CASE WHEN t.platz = 0 THEN 1 ELSE 0 END, t.platz, j.nachname, j.vorname',
				Schema::tabelle( 'teilnahmen' ),
				Schema::tabelle( 'judoka' ),
				$turnier_id
			),
			ARRAY_A
		);
		return array_map( array( self::class, 'typisieren' ), (array) $zeilen );
	}

	/**
	 * Teilnahmen eines Judoka mit Turnierdaten, neueste zuerst.
	 *
	 * @param int $judoka_id Judoka.
	 * @return array<int, array<string, mixed>>
	 */
	public function fuer_judoka( int $judoka_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$zeilen = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT t.*, u.titel, u.beginn, u.ende, u.ort FROM %i t INNER JOIN %i u ON u.id = t.turnier_id
				WHERE t.judoka_id = %d ORDER BY u.beginn DESC',
				Schema::tabelle( 'teilnahmen' ),
				Schema::tabelle( 'turniere' ),
				$judoka_id
			),
			ARRAY_A
		);
		return array_map( array( self::class, 'typisieren' ), (array) $zeilen );
	}

	/**
	 * Ersetzt die Teilnahmen eines Turniers. Zeilen ohne (gültigen) Judoka werden übersprungen, doppelte Judoka nur
	 * einmal gespeichert (die erste Zeile zählt).
	 *
	 * @param int                              $turnier_id Turnier.
	 * @param array<int, array<string, mixed>> $zeilen     Je Zeile judoka_id, altersklasse, gewichtsklasse, platz,
	 *                                                     siege, niederlagen, bemerkung.
	 * @return int Anzahl gespeicherter Teilnahmen.
	 */
	public function setzen( int $turnier_id, array $zeilen ): int {
		global $wpdb;
		$tabelle = Schema::tabelle( 'teilnahmen' );
		$gesehen = array();
		$daten   = array();
		foreach ( $zeilen as $z ) {
			$jid = (int) ( $z['judoka_id'] ?? 0 );
			if ( $jid <= 0 || isset( $gesehen[ $jid ] ) || ! $this->judoka->holen( $jid ) ) {
				continue;
			}
			$gesehen[ $jid ] = true;
			$daten[]         = array(
				'turnier_id'     => $turnier_id,
				'judoka_id'      => $jid,
				'altersklasse'   => mb_substr( sanitize_text_field( (string) ( $z['altersklasse'] ?? '' ) ), 0, 30 ),
				'gewichtsklasse' => mb_substr( sanitize_text_field( (string) ( $z['gewichtsklasse'] ?? '' ) ), 0, 30 ),
				'platz'          => self::zahl( $z['platz'] ?? 0, self::MAX_PLATZ ),
				'siege'          => self::zahl( $z['siege'] ?? 0, 99 ),
				'niederlagen'    => self::zahl( $z['niederlagen'] ?? 0, 99 ),
				'bemerkung'      => mb_substr( sanitize_text_field( (string) ( $z['bemerkung'] ?? '' ) ), 0, 255 ),
			);
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $tabelle, array( 'turnier_id' => $turnier_id ), array( '%d' ) );
		foreach ( $daten as $zeile ) {
			$wpdb->insert( $tabelle, $zeile, array( '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%s' ) );
		}
		// phpcs:enable
		return count( $daten );
	}

	/**
	 * Medaillenspiegel mehrerer Turniere.
	 *
	 * @param int[] $turnier_ids Turniere.
	 * @return array<int, array{teilnehmer:int, gold:int, silber:int, bronze:int}> Turnier-ID => Zählung.
	 */
	public function medaillen( array $turnier_ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $turnier_ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$platzhalter = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Platzhalter je ID.
		$zeilen   = $wpdb->get_results( $wpdb->prepare( "SELECT turnier_id, platz FROM %i WHERE turnier_id IN ({$platzhalter})", Schema::tabelle( 'teilnahmen' ), ...$ids ), ARRAY_A );
		$ergebnis = array();
		foreach ( (array) $zeilen as $z ) {
			$tid                = (int) $z['turnier_id'];
			$ergebnis[ $tid ] ??= array(
				'teilnehmer' => 0,
				'gold'       => 0,
				'silber'     => 0,
				'bronze'     => 0,
			);
			++$ergebnis[ $tid ]['teilnehmer'];
			$schluessel = match ( (int) $z['platz'] ) {
				1       => 'gold',
				2       => 'silber',
				3       => 'bronze',
				default => '',
			};
			if ( '' !== $schluessel ) {
				++$ergebnis[ $tid ][ $schluessel ];
			}
		}
		return $ergebnis;
	}

	/**
	 * Medaillenspiegel als kurzer Text, z. B. „5 Teilnehmer · 1× Gold · 2× Bronze“.
	 *
	 * @param array{teilnehmer:int, gold:int, silber:int, bronze:int}|null $zaehlung Zählung aus medaillen().
	 * @return string '' ohne Teilnehmer.
	 */
	public static function medaillen_text( ?array $zaehlung ): string {
		if ( ! $zaehlung || $zaehlung['teilnehmer'] < 1 ) {
			return '';
		}
		/* translators: %d: Anzahl Teilnehmer */
		$teile = array( sprintf( _n( '%d Teilnehmer', '%d Teilnehmer', $zaehlung['teilnehmer'], 'hbaes-fcs-turnierkalender' ), $zaehlung['teilnehmer'] ) );
		$namen = array(
			'gold'   => __( 'Gold', 'hbaes-fcs-turnierkalender' ),
			'silber' => __( 'Silber', 'hbaes-fcs-turnierkalender' ),
			'bronze' => __( 'Bronze', 'hbaes-fcs-turnierkalender' ),
		);
		foreach ( $namen as $schluessel => $name ) {
			if ( $zaehlung[ $schluessel ] > 0 ) {
				$teile[] = $zaehlung[ $schluessel ] . '× ' . $name;
			}
		}
		return implode( ' · ', $teile );
	}

	/**
	 * Platz als Text („1. Platz“, ohne Platz „teilgenommen“).
	 *
	 * @param int $platz Platz.
	 * @return string
	 */
	public static function platz_text( int $platz ): string {
		/* translators: %d: Platzierung */
		return $platz > 0 ? sprintf( __( '%d. Platz', 'hbaes-fcs-turnierkalender' ), $platz ) : __( 'teilgenommen', 'hbaes-fcs-turnierkalender' );
	}

	/**
	 * Ganzzahl zwischen 0 und $max.
	 *
	 * @param mixed $wert Rohwert.
	 * @param int   $max  Obergrenze.
	 * @return int
	 */
	private static function zahl( mixed $wert, int $max ): int {
		return max( 0, min( $max, (int) $wert ) );
	}

	/**
	 * Wandelt Zahlenspalten in int um.
	 *
	 * @param array<string, mixed> $zeile Datenbankzeile.
	 * @return array<string, mixed>
	 */
	private static function typisieren( array $zeile ): array {
		foreach ( array( 'id', 'turnier_id', 'judoka_id', 'platz', 'siege', 'niederlagen', 'jahrgang' ) as $spalte ) {
			if ( isset( $zeile[ $spalte ] ) ) {
				$zeile[ $spalte ] = (int) $zeile[ $spalte ];
			}
		}
		return $zeile;
	}
}
