<?php
/**
 * Teilnahmen und Ergebnisse der Judoka an Turnieren.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Einzelstarter (Tabelle teilnahmen) und Mannschaften mit ihren Kämpfern (mannschaften, mannschaft_judoka)
 * und Begegnungen (begegnungen).
 * Platz 0 = ohne Platzierung (teilgenommen).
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
	 * Teilnahmen eines Judoka (Einzel und Mannschaft) mit Turnierdaten, neueste zuerst.
	 *
	 * @param int $judoka_id Judoka.
	 * @return array<int, array<string, mixed>> Feld mannschaft: Name der Mannschaft, im Einzel ''.
	 */
	public function fuer_judoka( int $judoka_id ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$einzel = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT t.*, u.titel, u.beginn, u.ende, u.ort FROM %i t INNER JOIN %i u ON u.id = t.turnier_id
				WHERE t.judoka_id = %d ORDER BY u.beginn DESC',
				Schema::tabelle( 'teilnahmen' ),
				Schema::tabelle( 'turniere' ),
				$judoka_id
			),
			ARRAY_A
		);
		$team   = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT m.turnier_id, m.name AS mannschaft, m.altersklasse, m.platz, k.judoka_id, k.gewichtsklasse, k.siege,
				k.niederlagen, u.titel, u.beginn, u.ende, u.ort
				FROM %i k INNER JOIN %i m ON m.id = k.mannschaft_id INNER JOIN %i u ON u.id = m.turnier_id
				WHERE k.judoka_id = %d',
				Schema::tabelle( 'mannschaft_judoka' ),
				Schema::tabelle( 'mannschaften' ),
				Schema::tabelle( 'turniere' ),
				$judoka_id
			),
			ARRAY_A
		);
		// phpcs:enable
		$zeilen = array();
		foreach ( array_merge( (array) $einzel, (array) $team ) as $z ) {
			$zeilen[] = self::typisieren( $z ) + array( 'mannschaft' => '' );
		}
		usort( $zeilen, static fn( array $a, array $b ): int => $b['beginn'] <=> $a['beginn'] );
		return $zeilen;
	}

	/**
	 * Mannschaften eines Turniers mit ihren Kämpfern, sortiert nach Platz (ohne Platz zuletzt) und Name.
	 *
	 * @param int $turnier_id Turnier.
	 * @return array<int, array<string, mixed>> Feld judoka: Kämpfer mit Judoka-Daten, gewichtsklasse, siege, niederlagen.
	 *                                          Feld begegnungen: gegner, punkte, punkte_gegner (null = noch offen).
	 */
	public function mannschaften( int $turnier_id ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$teams    = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE turnier_id = %d ORDER BY CASE WHEN platz = 0 THEN 1 ELSE 0 END, platz, name, id',
				Schema::tabelle( 'mannschaften' ),
				$turnier_id
			),
			ARRAY_A
		);
		$kaempfer = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT k.*, j.vorname, j.nachname, j.jahrgang, j.geschlecht
				FROM %i k INNER JOIN %i m ON m.id = k.mannschaft_id INNER JOIN %i j ON j.id = k.judoka_id
				WHERE m.turnier_id = %d ORDER BY j.nachname, j.vorname, k.id',
				Schema::tabelle( 'mannschaft_judoka' ),
				Schema::tabelle( 'mannschaften' ),
				Schema::tabelle( 'judoka' ),
				$turnier_id
			),
			ARRAY_A
		);
		$kaempfe  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT b.* FROM %i b INNER JOIN %i m ON m.id = b.mannschaft_id WHERE m.turnier_id = %d ORDER BY b.id',
				Schema::tabelle( 'begegnungen' ),
				Schema::tabelle( 'mannschaften' ),
				$turnier_id
			),
			ARRAY_A
		);
		// phpcs:enable
		$ergebnis = array();
		foreach ( (array) $teams as $m ) {
			$ergebnis[ (int) $m['id'] ] = self::typisieren( $m ) + array(
				'judoka'      => array(),
				'begegnungen' => array(),
			);
		}
		foreach ( (array) $kaempfe as $b ) {
			$ergebnis[ (int) $b['mannschaft_id'] ]['begegnungen'][] = self::typisieren( $b );
		}
		foreach ( (array) $kaempfer as $k ) {
			$ergebnis[ (int) $k['mannschaft_id'] ]['judoka'][] = self::typisieren( $k );
		}
		return array_values( $ergebnis );
	}

	/**
	 * Ersetzt die Mannschaften eines Turniers. Ganz leere Mannschaften werden übersprungen, ohne Namen heißen sie
	 * „Mannschaft“. Ein Judoka steht je Mannschaft nur einmal (die erste Zeile zählt), aber auch in mehreren
	 * Mannschaften oder zusätzlich im Einzel. Hat eine Begegnung ein Ergebnis, zählt das Plugin Siege, Unentschieden und
	 * Niederlagen der Mannschaft selbst, sonst gelten die eingegebenen Summen.
	 *
	 * @param int                              $turnier_id Turnier.
	 * @param array<int, array<string, mixed>> $zeilen     Je Mannschaft name, altersklasse, platz, siege, niederlagen
	 *                                                     unentschieden (Begegnungen), bemerkung, judoka (Liste mit
	 *                                                     judoka_id, gewichtsklasse, siege, niederlagen) und begegnungen
	 *                                                     (Liste mit gegner, punkte, punkte_gegner).
	 * @return int Anzahl gespeicherter Mannschaften.
	 */
	public function mannschaften_setzen( int $turnier_id, array $zeilen ): int {
		global $wpdb;
		$daten = array();
		foreach ( $zeilen as $z ) {
			$kaempfer = array();
			foreach ( is_array( $z['judoka'] ?? null ) ? $z['judoka'] : array() as $k ) {
				$jid = is_array( $k ) ? (int) ( $k['judoka_id'] ?? 0 ) : 0;
				if ( $jid <= 0 || isset( $kaempfer[ $jid ] ) || ! $this->judoka->holen( $jid ) ) {
					continue;
				}
				$kaempfer[ $jid ] = array(
					'judoka_id'      => $jid,
					'gewichtsklasse' => self::text( $k['gewichtsklasse'] ?? '', 30 ),
					'siege'          => self::zahl( $k['siege'] ?? 0, 99 ),
					'niederlagen'    => self::zahl( $k['niederlagen'] ?? 0, 99 ),
				);
			}
			$begegnungen = self::begegnungen_bereinigen( $z['begegnungen'] ?? null );
			$team        = array_merge(
				array(
					'name'          => self::text( $z['name'] ?? '', 100 ),
					'altersklasse'  => self::text( $z['altersklasse'] ?? '', 30 ),
					'platz'         => self::zahl( $z['platz'] ?? 0, self::MAX_PLATZ ),
					'siege'         => self::zahl( $z['siege'] ?? 0, 99 ),
					'niederlagen'   => self::zahl( $z['niederlagen'] ?? 0, 99 ),
					'unentschieden' => self::zahl( $z['unentschieden'] ?? 0, 99 ),
					'bemerkung'     => self::text( $z['bemerkung'] ?? '', 255 ),
				),
				self::bilanz( $begegnungen )
			);
			if ( ! $kaempfer && ! $begegnungen && ! array_filter( $team ) ) {
				continue;
			}
			if ( '' === $team['name'] ) {
				$team['name'] = __( 'Mannschaft', 'hbaes-fcs-judo' );
			}
			$daten[] = array( $team, $kaempfer, $begegnungen );
		}
		self::mannschaften_loeschen( $turnier_id );
		$anzahl = 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( $daten as [ $team, $kaempfer, $begegnungen ] ) {
			if ( ! $wpdb->insert( Schema::tabelle( 'mannschaften' ), array( 'turnier_id' => $turnier_id ) + $team, array( '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%s' ) ) ) {
				continue;
			}
			$mannschaft_id = (int) $wpdb->insert_id;
			++$anzahl;
			foreach ( $kaempfer as $k ) {
				$wpdb->insert( Schema::tabelle( 'mannschaft_judoka' ), array( 'mannschaft_id' => $mannschaft_id ) + $k, array( '%d', '%d', '%s', '%d', '%d' ) );
			}
			foreach ( $begegnungen as $b ) {
				$wpdb->insert( Schema::tabelle( 'begegnungen' ), array( 'mannschaft_id' => $mannschaft_id ) + $b, array( '%d', '%s', '%d', '%d' ) );
			}
		}
		// phpcs:enable
		return $anzahl;
	}

	/**
	 * Bereinigt Begegnungen. Leere Zeilen fallen weg, ohne beide Zahlen ist die Begegnung noch offen, eine einzelne
	 * fehlende Zahl gilt als 0.
	 *
	 * @param mixed $zeilen Rohwerte.
	 * @return array<int, array{gegner:string, punkte:?int, punkte_gegner:?int}>
	 */
	private static function begegnungen_bereinigen( mixed $zeilen ): array {
		$ergebnis = array();
		$leer     = static fn( mixed $wert ): bool => ! is_scalar( $wert ) || '' === trim( (string) $wert );
		foreach ( is_array( $zeilen ) ? $zeilen : array() as $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$gegner = self::text( $b['gegner'] ?? '', 100 );
			$eigene = $b['punkte'] ?? '';
			$fremde = $b['punkte_gegner'] ?? '';
			$offen  = $leer( $eigene ) && $leer( $fremde );
			if ( '' === $gegner && $offen ) {
				continue;
			}
			$ergebnis[] = array(
				'gegner'        => '' !== $gegner ? $gegner : __( 'Unbekannt', 'hbaes-fcs-judo' ),
				'punkte'        => $offen ? null : self::zahl( $leer( $eigene ) ? 0 : $eigene, 99 ),
				'punkte_gegner' => $offen ? null : self::zahl( $leer( $fremde ) ? 0 : $fremde, 99 ),
			);
		}
		return $ergebnis;
	}

	/**
	 * Zählt Siege, Unentschieden und Niederlagen aus Begegnungen mit Ergebnis.
	 *
	 * @param array<int, array<string, mixed>> $begegnungen Begegnungen.
	 * @return array<string, int> Leer, wenn keine Begegnung ein Ergebnis hat.
	 */
	public static function bilanz( array $begegnungen ): array {
		$gespielt = array_filter( $begegnungen, static fn( array $b ): bool => null !== $b['punkte'] );
		if ( ! $gespielt ) {
			return array();
		}
		$vergleiche = array_map( static fn( array $b ): int => $b['punkte'] <=> $b['punkte_gegner'], $gespielt );
		return array(
			'siege'         => count( array_keys( $vergleiche, 1, true ) ),
			'niederlagen'   => count( array_keys( $vergleiche, -1, true ) ),
			'unentschieden' => count( array_keys( $vergleiche, 0, true ) ),
		);
	}

	/**
	 * Bilanz einer Mannschaft als Text („Begegnungen 3:1“, mit Unentschieden ausgeschrieben).
	 *
	 * @param array<string, mixed> $m Mannschaft.
	 * @return string '' ohne Begegnungen.
	 */
	public static function bilanz_text( array $m ): string {
		if ( $m['unentschieden'] > 0 ) {
			/* translators: 1: gewonnene, 2: unentschiedene, 3: verlorene Begegnungen */
			return sprintf( __( 'Begegnungen: %1$d gewonnen, %2$d unentschieden, %3$d verloren', 'hbaes-fcs-judo' ), $m['siege'], $m['unentschieden'], $m['niederlagen'] );
		}
		/* translators: 1: gewonnene, 2: verlorene Begegnungen */
		return $m['siege'] + $m['niederlagen'] > 0 ? sprintf( __( 'Begegnungen %1$d:%2$d', 'hbaes-fcs-judo' ), $m['siege'], $m['niederlagen'] ) : '';
	}

	/**
	 * Begegnung als Text („gegen JC Musterstadt 5:2“).
	 *
	 * @param array<string, mixed> $b Begegnung.
	 * @return string
	 */
	public static function begegnung_text( array $b ): string {
		/* translators: %s: Gegner */
		$text = sprintf( __( 'gegen %s', 'hbaes-fcs-judo' ), $b['gegner'] );
		return null === $b['punkte'] ? $text : $text . ' ' . $b['punkte'] . ':' . $b['punkte_gegner'];
	}

	/**
	 * Löscht alle Mannschaften eines Turniers samt Kämpfern und Begegnungen.
	 *
	 * @param int $turnier_id Turnier.
	 * @return void
	 */
	public static function mannschaften_loeschen( int $turnier_id ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE turnier_id = %d', Schema::tabelle( 'mannschaften' ), $turnier_id ) );
		foreach ( $ids as $id ) {
			$wpdb->delete( Schema::tabelle( 'mannschaft_judoka' ), array( 'mannschaft_id' => (int) $id ), array( '%d' ) );
			$wpdb->delete( Schema::tabelle( 'begegnungen' ), array( 'mannschaft_id' => (int) $id ), array( '%d' ) );
		}
		$wpdb->delete( Schema::tabelle( 'mannschaften' ), array( 'turnier_id' => $turnier_id ), array( '%d' ) );
		// phpcs:enable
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
				'altersklasse'   => self::text( $z['altersklasse'] ?? '', 30 ),
				'gewichtsklasse' => self::text( $z['gewichtsklasse'] ?? '', 30 ),
				'platz'          => self::zahl( $z['platz'] ?? 0, self::MAX_PLATZ ),
				'siege'          => self::zahl( $z['siege'] ?? 0, 99 ),
				'niederlagen'    => self::zahl( $z['niederlagen'] ?? 0, 99 ),
				'bemerkung'      => self::text( $z['bemerkung'] ?? '', 255 ),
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
	 * Ist mindestens ein Platz oder Kampf eingetragen (Einzel oder Mannschaft, nicht nur gemeldet)?
	 *
	 * @param int $turnier_id Turnier.
	 * @return bool
	 */
	public function hat_ergebnis( int $turnier_id ): bool {
		$mannschaften = $this->mannschaften( $turnier_id );
		$zeilen       = array_merge( $this->teilnahmen( $turnier_id ), $mannschaften, ...array_column( $mannschaften, 'judoka' ) );
		foreach ( $zeilen as $z ) {
			if ( ( $z['platz'] ?? 0 ) + ( $z['unentschieden'] ?? 0 ) + $z['siege'] + $z['niederlagen'] > 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Medaillenspiegel mehrerer Turniere, Einzel und Mannschaften getrennt.
	 *
	 * @param int[] $turnier_ids Turniere.
	 * @return array<int, array<string, int>> Turnier-ID => teilnehmer, gold, silber, bronze, mannschaften, team_gold,
	 *                                        team_silber, team_bronze.
	 */
	public function medaillen( array $turnier_ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $turnier_ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$platzhalter = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Platzhalter je ID.
		$einzel = $wpdb->get_results( $wpdb->prepare( "SELECT turnier_id, platz FROM %i WHERE turnier_id IN ({$platzhalter})", Schema::tabelle( 'teilnahmen' ), ...$ids ), ARRAY_A );
		$teams  = $wpdb->get_results( $wpdb->prepare( "SELECT turnier_id, platz FROM %i WHERE turnier_id IN ({$platzhalter})", Schema::tabelle( 'mannschaften' ), ...$ids ), ARRAY_A );
		// phpcs:enable
		$ergebnis = array();
		foreach ( array( array( (array) $einzel, 'teilnehmer', '' ), array( (array) $teams, 'mannschaften', 'team_' ) ) as [ $zeilen, $anzahl, $praefix ] ) {
			foreach ( $zeilen as $z ) {
				$tid                = (int) $z['turnier_id'];
				$ergebnis[ $tid ] ??= array(
					'teilnehmer'   => 0,
					'gold'         => 0,
					'silber'       => 0,
					'bronze'       => 0,
					'mannschaften' => 0,
					'team_gold'    => 0,
					'team_silber'  => 0,
					'team_bronze'  => 0,
				);
				++$ergebnis[ $tid ][ $anzahl ];
				$medaille = self::medaille( (int) $z['platz'] );
				if ( '' !== $medaille ) {
					++$ergebnis[ $tid ][ $praefix . $medaille ];
				}
			}
		}
		return $ergebnis;
	}

	/**
	 * Medaille zu einem Platz.
	 *
	 * @param int $platz Platz.
	 * @return string gold, silber, bronze oder ''.
	 */
	public static function medaille( int $platz ): string {
		return match ( $platz ) {
			1       => 'gold',
			2       => 'silber',
			3       => 'bronze',
			default => '',
		};
	}

	/**
	 * Medaillenspiegel als kurzer Text, z. B. „5 Teilnehmer · 1× Gold · 2× Bronze · 1 Mannschaft (1× Silber)“.
	 *
	 * @param array<string, int>|null $zaehlung Zählung aus medaillen().
	 * @return string '' ohne Teilnehmer und Mannschaften.
	 */
	public static function medaillen_text( ?array $zaehlung ): string {
		if ( ! $zaehlung ) {
			return '';
		}
		$teile = array();
		if ( $zaehlung['teilnehmer'] > 0 ) {
			/* translators: %d: Anzahl Teilnehmer */
			$teile[] = sprintf( _n( '%d Teilnehmer', '%d Teilnehmer', $zaehlung['teilnehmer'], 'hbaes-fcs-judo' ), $zaehlung['teilnehmer'] );
			$teile   = array_merge( $teile, self::medaillen_teile( $zaehlung, '' ) );
		}
		if ( $zaehlung['mannschaften'] > 0 ) {
			/* translators: %d: Anzahl Mannschaften */
			$text    = sprintf( _n( '%d Mannschaft', '%d Mannschaften', $zaehlung['mannschaften'], 'hbaes-fcs-judo' ), $zaehlung['mannschaften'] );
			$team    = self::medaillen_teile( $zaehlung, 'team_' );
			$teile[] = $text . ( $team ? ' (' . implode( ', ', $team ) . ')' : '' );
		}
		return implode( ' · ', $teile );
	}

	/**
	 * Vorhandene Medaillen als Texte („2× Gold“).
	 *
	 * @param array<string, int> $zaehlung Zählung aus medaillen().
	 * @param string             $praefix  '' (Einzel) oder team_.
	 * @return string[]
	 */
	private static function medaillen_teile( array $zaehlung, string $praefix ): array {
		$teile = array();
		$namen = array(
			'gold'   => __( 'Gold', 'hbaes-fcs-judo' ),
			'silber' => __( 'Silber', 'hbaes-fcs-judo' ),
			'bronze' => __( 'Bronze', 'hbaes-fcs-judo' ),
		);
		foreach ( $namen as $schluessel => $name ) {
			if ( $zaehlung[ $praefix . $schluessel ] > 0 ) {
				$teile[] = $zaehlung[ $praefix . $schluessel ] . '× ' . $name;
			}
		}
		return $teile;
	}

	/**
	 * Platz als Text („1. Platz“, ohne Platz „teilgenommen“).
	 *
	 * @param int $platz Platz.
	 * @return string
	 */
	public static function platz_text( int $platz ): string {
		/* translators: %d: Platzierung */
		return $platz > 0 ? sprintf( __( '%d. Platz', 'hbaes-fcs-judo' ), $platz ) : __( 'teilgenommen', 'hbaes-fcs-judo' );
	}

	/**
	 * Platz einer Teilnahme als Text, vor dem Turnier „gemeldet“.
	 *
	 * @param int    $platz  Platz.
	 * @param string $beginn Beginn des Turniers (JJJJ-MM-TT).
	 * @return string
	 */
	public static function teilnahme_text( int $platz, string $beginn ): string {
		return 0 === $platz && $beginn > wp_date( 'Y-m-d' ) ? __( 'gemeldet', 'hbaes-fcs-judo' ) : self::platz_text( $platz );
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
	 * Bereinigter Text mit Höchstlänge.
	 *
	 * @param mixed $wert Rohwert.
	 * @param int   $max  Höchstlänge.
	 * @return string
	 */
	private static function text( mixed $wert, int $max ): string {
		return mb_substr( sanitize_text_field( is_scalar( $wert ) ? (string) $wert : '' ), 0, $max );
	}

	/**
	 * Wandelt Zahlenspalten in int um.
	 *
	 * @param array<string, mixed> $zeile Datenbankzeile.
	 * @return array<string, mixed>
	 */
	private static function typisieren( array $zeile ): array {
		foreach ( array( 'id', 'turnier_id', 'mannschaft_id', 'judoka_id', 'platz', 'siege', 'niederlagen', 'unentschieden', 'punkte', 'punkte_gegner', 'jahrgang' ) as $spalte ) {
			if ( isset( $zeile[ $spalte ] ) ) {
				$zeile[ $spalte ] = (int) $zeile[ $spalte ];
			}
		}
		return $zeile;
	}
}
