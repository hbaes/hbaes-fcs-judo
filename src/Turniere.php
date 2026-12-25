<?php
/**
 * Turniere mit Trainern und Fotoeltern.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

use WP_Error;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zugriff auf die Tabellen turniere, turnier_trainer und fotoeltern.
 *
 * Prüft keine Rechte, das machen die Aufrufer (Admin-Seiten, CLI).
 */
final class Turniere {

	/** Erlaubte Status. */
	public const STATUS = array( 'geplant', 'abgeschlossen', 'abgesagt', 'ohne_teilnahme' );

	/** Status, die auf der Website und im iCal-Feed erscheinen (ohne Teilnahme: nur im Backend). */
	public const OEFFENTLICH = array( 'geplant', 'abgeschlossen', 'abgesagt' );

	/** Arten eines Turniers ('' = keine Angabe). */
	public const ARTEN = array( 'meisterschaft', 'pokal', 'liga', 'freundschaft', 'randori', 'sonstiges' );

	/** Höchstzahl Fotoeltern je Turnier. */
	public const MAX_FOTOELTERN = 10;

	/**
	 * Konstruktor.
	 *
	 * @param Trainer $trainer Trainerauswahl.
	 */
	public function __construct( private readonly Trainer $trainer ) {
	}

	/**
	 * Lesbare Bezeichnung eines Status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_text( string $status ): string {
		return match ( $status ) {
			'abgeschlossen'  => __( 'Abgeschlossen', 'hbaes-fcs-judo' ),
			'abgesagt'       => __( 'Abgesagt', 'hbaes-fcs-judo' ),
			'ohne_teilnahme' => __( 'Ohne Teilnahme', 'hbaes-fcs-judo' ),
			default          => __( 'Geplant', 'hbaes-fcs-judo' ),
		};
	}

	/**
	 * Lesbare Bezeichnung der Art.
	 *
	 * @param string $art Art aus ARTEN.
	 * @return string Leer ohne Angabe.
	 */
	public static function art_text( string $art ): string {
		return match ( $art ) {
			'meisterschaft' => __( 'Meisterschaft', 'hbaes-fcs-judo' ),
			'pokal'         => __( 'Pokalturnier', 'hbaes-fcs-judo' ),
			'liga'          => __( 'Ligakampf', 'hbaes-fcs-judo' ),
			'freundschaft'  => __( 'Freundschaftsturnier', 'hbaes-fcs-judo' ),
			'randori'       => __( 'Randori', 'hbaes-fcs-judo' ),
			'sonstiges'     => __( 'Sonstiges', 'hbaes-fcs-judo' ),
			default         => '',
		};
	}

	/**
	 * Ist der Text ein gültiges Datum im Format JJJJ-MM-TT?
	 *
	 * @param string $datum Datum.
	 * @return bool
	 */
	public static function datum_gueltig( string $datum ): bool {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $datum, $t ) ) {
			return false;
		}
		return checkdate( (int) $t[2], (int) $t[3], (int) $t[1] );
	}

	/**
	 * Prüft und bereinigt die Stammdaten eines Turniers.
	 *
	 * @param array<string, mixed> $eingabe Rohwerte (ohne Slashes).
	 * @return array<string, mixed>|WP_Error Bereinigte Spaltenwerte.
	 */
	public static function bereinigen( array $eingabe ): array|WP_Error {
		$titel  = sanitize_text_field( (string) ( $eingabe['titel'] ?? '' ) );
		$beginn = trim( (string) ( $eingabe['beginn'] ?? '' ) );
		$ende   = trim( (string) ( $eingabe['ende'] ?? '' ) );
		$zeit   = trim( (string) ( $eingabe['uhrzeit'] ?? '' ) );
		$status = (string) ( $eingabe['status'] ?? 'geplant' );
		$art    = (string) ( $eingabe['art'] ?? '' );

		if ( '' === $titel ) {
			return new WP_Error( 'titel', __( 'Bitte einen Turniernamen angeben.', 'hbaes-fcs-judo' ) );
		}
		if ( ! self::datum_gueltig( $beginn ) ) {
			return new WP_Error( 'beginn', __( 'Bitte ein gültiges Datum angeben.', 'hbaes-fcs-judo' ) );
		}
		if ( '' !== $ende && ( ! self::datum_gueltig( $ende ) || $ende < $beginn ) ) {
			return new WP_Error( 'ende', __( 'Das Enddatum muss gültig sein und darf nicht vor dem Beginn liegen.', 'hbaes-fcs-judo' ) );
		}
		if ( '' !== $zeit && ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $zeit ) ) {
			return new WP_Error( 'uhrzeit', __( 'Bitte die Uhrzeit als HH:MM angeben.', 'hbaes-fcs-judo' ) );
		}

		return array(
			'titel'        => mb_substr( $titel, 0, 200 ),
			'art'          => in_array( $art, self::ARTEN, true ) ? $art : '',
			'veranstalter' => mb_substr( sanitize_text_field( (string) ( $eingabe['veranstalter'] ?? '' ) ), 0, 200 ),
			'beginn'       => $beginn,
			'ende'         => ( '' === $ende || $ende === $beginn ) ? null : $ende,
			'uhrzeit'      => $zeit,
			'ort'          => mb_substr( sanitize_text_field( (string) ( $eingabe['ort'] ?? '' ) ), 0, 200 ),
			'adresse'      => mb_substr( sanitize_text_field( (string) ( $eingabe['adresse'] ?? '' ) ), 0, 255 ),
			'link'         => mb_substr( esc_url_raw( (string) ( $eingabe['link'] ?? '' ), array( 'http', 'https' ) ), 0, 255 ),
			'status'       => in_array( $status, self::STATUS, true ) ? $status : 'geplant',
			'notiz'        => sanitize_textarea_field( (string) ( $eingabe['notiz'] ?? '' ) ),
		);
	}

	/**
	 * Legt ein Turnier an oder ändert es.
	 *
	 * @param int                  $id      0 = neu.
	 * @param array<string, mixed> $eingabe Rohwerte.
	 * @return int|WP_Error ID des Turniers.
	 */
	public function speichern( int $id, array $eingabe ): int|WP_Error {
		global $wpdb;
		$daten = self::bereinigen( $eingabe );
		if ( is_wp_error( $daten ) ) {
			return $daten;
		}
		$jetzt                 = current_time( 'mysql', true );
		$daten['geaendert_am'] = $jetzt;

		if ( $id > 0 ) {
			if ( ! $this->holen( $id ) ) {
				return new WP_Error( 'unbekannt', __( 'Das Turnier gibt es nicht.', 'hbaes-fcs-judo' ) );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ok = $wpdb->update( Schema::tabelle( 'turniere' ), $daten, array( 'id' => $id ) );
			return false === $ok ? new WP_Error( 'db', __( 'Speichern fehlgeschlagen.', 'hbaes-fcs-judo' ) ) : $id;
		}

		$daten['erstellt_von'] = get_current_user_id();
		$daten['erstellt_am']  = $jetzt;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert( Schema::tabelle( 'turniere' ), $daten );
		return $ok ? (int) $wpdb->insert_id : new WP_Error( 'db', __( 'Speichern fehlgeschlagen.', 'hbaes-fcs-judo' ) );
	}

	/**
	 * Ein Turnier.
	 *
	 * @param int $id ID.
	 * @return array<string, mixed>|null
	 */
	public function holen( int $id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$zeile = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::tabelle( 'turniere' ), $id ), ARRAY_A );
		return $zeile ? self::typisieren( $zeile ) : null;
	}

	/**
	 * Turniere, die den Zeitraum berühren (mehrtägige Turniere zählen an jedem Tag).
	 *
	 * @param array<string, mixed> $filter von, bis (JJJJ-MM-TT, optional), status (string[]), absteigend (bool),
	 *                                     anzahl (int, 0 = alle), suche (string).
	 * @return array<int, array<string, mixed>>
	 */
	public function liste( array $filter = array() ): array {
		global $wpdb;
		$tabelle = Schema::tabelle( 'turniere' );
		$sql     = 'SELECT * FROM %i WHERE 1=1';
		$werte   = array( $tabelle );

		$von = (string) ( $filter['von'] ?? '' );
		$bis = (string) ( $filter['bis'] ?? '' );
		if ( self::datum_gueltig( $von ) ) {
			$sql    .= ' AND COALESCE(ende, beginn) >= %s';
			$werte[] = $von;
		}
		if ( self::datum_gueltig( $bis ) ) {
			$sql    .= ' AND beginn <= %s';
			$werte[] = $bis;
		}
		$status = array_values( array_intersect( (array) ( $filter['status'] ?? array() ), self::STATUS ) );
		if ( $status ) {
			$sql  .= ' AND status IN (' . implode( ',', array_fill( 0, count( $status ), '%s' ) ) . ')';
			$werte = array_merge( $werte, $status );
		}
		$suche = trim( (string) ( $filter['suche'] ?? '' ) );
		if ( '' !== $suche ) {
			$muster  = '%' . $wpdb->esc_like( $suche ) . '%';
			$sql    .= ' AND (titel LIKE %s OR ort LIKE %s OR veranstalter LIKE %s)';
			$werte[] = $muster;
			$werte[] = $muster;
			$werte[] = $muster;
		}
		$richtung = empty( $filter['absteigend'] ) ? 'ASC' : 'DESC';
		$sql     .= " ORDER BY beginn {$richtung}, uhrzeit {$richtung}, id {$richtung}";
		$anzahl   = (int) ( $filter['anzahl'] ?? 0 );
		if ( $anzahl > 0 ) {
			$sql    .= ' LIMIT %d';
			$werte[] = $anzahl;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Platzhalter oben zusammengesetzt.
		$zeilen = $wpdb->get_results( $wpdb->prepare( $sql, $werte ), ARRAY_A );
		return array_map( array( self::class, 'typisieren' ), (array) $zeilen );
	}

	/**
	 * Löscht ein Turnier mit Trainerzuordnung, Fotoeltern, Ergebnissen und Mannschaften.
	 *
	 * @param int $id ID.
	 * @return bool
	 */
	public function loeschen( int $id ): bool {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( Schema::tabelle( 'turnier_trainer' ), array( 'turnier_id' => $id ), array( '%d' ) );
		$wpdb->delete( Schema::tabelle( 'fotoeltern' ), array( 'turnier_id' => $id ), array( '%d' ) );
		$wpdb->delete( Schema::tabelle( 'teilnahmen' ), array( 'turnier_id' => $id ), array( '%d' ) );
		Ergebnisse::mannschaften_loeschen( $id );
		$ok = $wpdb->delete( Schema::tabelle( 'turniere' ), array( 'id' => $id ), array( '%d' ) );
		// phpcs:enable
		if ( $ok ) {
			do_action( 'hbaes_fcsjudo_turnier_geloescht', $id );
		}
		return (bool) $ok;
	}

	/**
	 * Setzt die Trainer eines Turniers. Erlaubt sind Benutzer aus den Trainerrollen und bereits zugeordnete Trainer
	 * (die z. B. inzwischen die Rolle verloren haben, damit vergangene Turniere stimmen).
	 *
	 * @param int   $turnier_id  Turnier.
	 * @param int[] $benutzer_ids Benutzer-IDs.
	 * @return int[] Tatsächlich gespeicherte IDs.
	 */
	public function trainer_setzen( int $turnier_id, array $benutzer_ids ): array {
		global $wpdb;
		$bisher = $this->trainer( $turnier_id );
		$neu    = array();
		foreach ( array_unique( array_map( 'intval', $benutzer_ids ) ) as $bid ) {
			if ( $bid > 0 && ( in_array( $bid, $bisher, true ) || $this->trainer->ist_trainer( $bid ) ) ) {
				$neu[] = $bid;
			}
		}
		$tabelle = Schema::tabelle( 'turnier_trainer' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $tabelle, array( 'turnier_id' => $turnier_id ), array( '%d' ) );
		foreach ( $neu as $bid ) {
			$wpdb->insert(
				$tabelle,
				array(
					'turnier_id'  => $turnier_id,
					'benutzer_id' => $bid,
				),
				array( '%d', '%d' )
			);
		}
		// phpcs:enable
		return $neu;
	}

	/**
	 * Trainer eines Turniers.
	 *
	 * @param int $turnier_id Turnier.
	 * @return int[]
	 */
	public function trainer( int $turnier_id ): array {
		return $this->trainer_fuer( array( $turnier_id ) )[ $turnier_id ] ?? array();
	}

	/**
	 * Trainer mehrerer Turniere in einer Abfrage.
	 *
	 * @param int[] $turnier_ids Turniere.
	 * @return array<int, int[]> Turnier-ID => Benutzer-IDs.
	 */
	public function trainer_fuer( array $turnier_ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $turnier_ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$platzhalter = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Platzhalter je ID.
		$zeilen   = $wpdb->get_results( $wpdb->prepare( "SELECT turnier_id, benutzer_id FROM %i WHERE turnier_id IN ({$platzhalter})", Schema::tabelle( 'turnier_trainer' ), ...$ids ), ARRAY_A );
		$ergebnis = array();
		foreach ( (array) $zeilen as $z ) {
			$ergebnis[ (int) $z['turnier_id'] ][] = (int) $z['benutzer_id'];
		}
		return $ergebnis;
	}

	/**
	 * Vornamen der Trainer, kommagetrennt und sortiert.
	 *
	 * @param int[] $benutzer_ids Benutzer-IDs.
	 * @return string
	 */
	public static function trainer_namen( array $benutzer_ids ): string {
		$namen = array_filter( array_map( array( Trainer::class, 'vorname' ), $benutzer_ids ) );
		natcasesort( $namen );
		return implode( ', ', $namen );
	}

	/**
	 * Ersetzt die Fotoeltern eines Turniers. Zeilen ohne Namen werden übersprungen.
	 *
	 * @param int                               $turnier_id Turnier.
	 * @param array<int, array<string, string>> $zeilen     Je Zeile name, telefon, email, notiz.
	 * @return int Anzahl gespeicherter Einträge.
	 */
	public function fotoeltern_setzen( int $turnier_id, array $zeilen ): int {
		global $wpdb;
		$tabelle = Schema::tabelle( 'fotoeltern' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $tabelle, array( 'turnier_id' => $turnier_id ), array( '%d' ) );
		$anzahl = 0;
		foreach ( $zeilen as $z ) {
			$name = mb_substr( sanitize_text_field( (string) ( $z['name'] ?? '' ) ), 0, 150 );
			if ( '' === $name || $anzahl >= self::MAX_FOTOELTERN ) {
				continue;
			}
			$email = sanitize_email( (string) ( $z['email'] ?? '' ) );
			$wpdb->insert(
				$tabelle,
				array(
					'turnier_id' => $turnier_id,
					'name'       => $name,
					'telefon'    => mb_substr( preg_replace( '/[^0-9+\/ ()-]/', '', (string) ( $z['telefon'] ?? '' ) ), 0, 50 ),
					'email'      => is_email( $email ) ? mb_substr( $email, 0, 150 ) : '',
					'notiz'      => mb_substr( sanitize_text_field( (string) ( $z['notiz'] ?? '' ) ), 0, 255 ),
				),
				array( '%d', '%s', '%s', '%s', '%s' )
			);
			++$anzahl;
		}
		// phpcs:enable
		return $anzahl;
	}

	/**
	 * Fotoeltern eines Turniers.
	 *
	 * @param int $turnier_id Turnier.
	 * @return array<int, array<string, mixed>>
	 */
	public function fotoeltern( int $turnier_id ): array {
		return $this->fotoeltern_fuer( array( $turnier_id ) )[ $turnier_id ] ?? array();
	}

	/**
	 * Fotoeltern mehrerer Turniere in einer Abfrage.
	 *
	 * @param int[] $turnier_ids Turniere.
	 * @return array<int, array<int, array<string, mixed>>> Turnier-ID => Einträge.
	 */
	public function fotoeltern_fuer( array $turnier_ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $turnier_ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$platzhalter = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Platzhalter je ID.
		$zeilen   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE turnier_id IN ({$platzhalter}) ORDER BY id", Schema::tabelle( 'fotoeltern' ), ...$ids ), ARRAY_A );
		$ergebnis = array();
		foreach ( (array) $zeilen as $z ) {
			$z['id']                        = (int) $z['id'];
			$z['turnier_id']                = (int) $z['turnier_id'];
			$ergebnis[ $z['turnier_id'] ][] = $z;
		}
		return $ergebnis;
	}

	/**
	 * Merkt, für welchen Termin die E-Mail vor dem Turnier verschickt wurde.
	 *
	 * @param int    $id     Turnier.
	 * @param string $beginn Beginn (JJJJ-MM-TT).
	 * @return void
	 */
	public function vorab_merken( int $id, string $beginn ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( Schema::tabelle( 'turniere' ), array( 'vorab_fuer' => $beginn ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Datumsangabe für die Anzeige, z. B. „Sa., 14.03.2026“ oder „14.03.–15.03.2026“.
	 *
	 * @param array<string, mixed> $turnier Turnier.
	 * @return string
	 */
	public static function termin_text( array $turnier ): string {
		$tz     = wp_timezone();
		$beginn = date_create_immutable( (string) $turnier['beginn'], $tz );
		if ( ! $beginn ) {
			return '';
		}
		$ende = $turnier['ende'] ? date_create_immutable( (string) $turnier['ende'], $tz ) : null;
		if ( $ende ) {
			$format_beginn = $beginn->format( 'Y' ) === $ende->format( 'Y' ) ? 'd.m.' : 'd.m.Y';
			return wp_date( $format_beginn, $beginn->getTimestamp(), $tz ) . '–' . wp_date( 'd.m.Y', $ende->getTimestamp(), $tz );
		}
		$text = wp_date( 'D, d.m.Y', $beginn->getTimestamp(), $tz );
		if ( '' !== (string) $turnier['uhrzeit'] ) {
			/* translators: %s: Uhrzeit HH:MM */
			$text .= ', ' . sprintf( __( '%s Uhr', 'hbaes-fcs-judo' ), $turnier['uhrzeit'] );
		}
		return $text;
	}

	/**
	 * Wandelt Zahlenspalten in int um.
	 *
	 * @param array<string, mixed> $zeile Datenbankzeile.
	 * @return array<string, mixed>
	 */
	private static function typisieren( array $zeile ): array {
		$zeile['id']           = (int) $zeile['id'];
		$zeile['erstellt_von'] = (int) $zeile['erstellt_von'];
		$zeile['ende']         = ( null === $zeile['ende'] || '' === $zeile['ende'] || str_starts_with( (string) $zeile['ende'], '0000' ) ) ? null : (string) $zeile['ende'];
		return $zeile;
	}
}
