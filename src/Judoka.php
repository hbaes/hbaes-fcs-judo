<?php
/**
 * Stammliste der Judoka.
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
 * Zugriff auf die Tabelle judoka. Judoka sind keine WordPress-Benutzer.
 */
final class Judoka {

	/** Erlaubte Werte für geschlecht ('' = keine Angabe). */
	public const GESCHLECHTER = array( '', 'm', 'w', 'd' );

	/**
	 * Lesbare Bezeichnung des Geschlechts.
	 *
	 * @param string $geschlecht m, w, d oder ''.
	 * @return string
	 */
	public static function geschlecht_text( string $geschlecht ): string {
		return match ( $geschlecht ) {
			'm'     => __( 'männlich', 'hbaes-fcs-judo' ),
			'w'     => __( 'weiblich', 'hbaes-fcs-judo' ),
			'd'     => __( 'divers', 'hbaes-fcs-judo' ),
			default => '',
		};
	}

	/**
	 * Ist der Jahrgang zulässig (0 = unbekannt, sonst 1920 bis zum aktuellen Jahr)?
	 *
	 * @param int $jahrgang Jahrgang.
	 * @return bool
	 */
	public static function jahrgang_gueltig( int $jahrgang ): bool {
		return 0 === $jahrgang || ( $jahrgang >= 1920 && $jahrgang <= (int) wp_date( 'Y' ) );
	}

	/**
	 * Alle Judoka, sortiert nach Nachname und Vorname.
	 *
	 * @param bool $nur_aktive Nur aktive Judoka.
	 * @return array<int, array<string, mixed>>
	 */
	public function liste( bool $nur_aktive = false ): array {
		global $wpdb;
		$sql = 'SELECT * FROM %i' . ( $nur_aktive ? ' WHERE aktiv = 1' : '' ) . ' ORDER BY nachname, vorname, id';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$zeilen = $wpdb->get_results( $wpdb->prepare( $sql, Schema::tabelle( 'judoka' ) ), ARRAY_A );
		return array_map( array( self::class, 'typisieren' ), (array) $zeilen );
	}

	/**
	 * Ein Judoka.
	 *
	 * @param int $id ID.
	 * @return array<string, mixed>|null
	 */
	public function holen( int $id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$zeile = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::tabelle( 'judoka' ), $id ), ARRAY_A );
		return $zeile ? self::typisieren( $zeile ) : null;
	}

	/**
	 * Legt einen Judoka an oder ändert ihn.
	 *
	 * @param int                  $id      0 = neu.
	 * @param array<string, mixed> $eingabe vorname, nachname, jahrgang, geschlecht, aktiv, notiz.
	 * @return int|WP_Error ID.
	 */
	public function speichern( int $id, array $eingabe ): int|WP_Error {
		global $wpdb;
		$vorname    = mb_substr( sanitize_text_field( (string) ( $eingabe['vorname'] ?? '' ) ), 0, 100 );
		$nachname   = mb_substr( sanitize_text_field( (string) ( $eingabe['nachname'] ?? '' ) ), 0, 100 );
		$jahrgang   = (int) ( $eingabe['jahrgang'] ?? 0 );
		$geschlecht = (string) ( $eingabe['geschlecht'] ?? '' );
		if ( '' === $vorname || '' === $nachname ) {
			return new WP_Error( 'name', __( 'Bitte Vor- und Nachname angeben.', 'hbaes-fcs-judo' ) );
		}
		if ( ! self::jahrgang_gueltig( $jahrgang ) ) {
			return new WP_Error( 'jahrgang', __( 'Bitte einen gültigen Jahrgang angeben (oder leer lassen).', 'hbaes-fcs-judo' ) );
		}
		$daten  = array(
			'vorname'    => $vorname,
			'nachname'   => $nachname,
			'jahrgang'   => $jahrgang,
			'geschlecht' => in_array( $geschlecht, self::GESCHLECHTER, true ) ? $geschlecht : '',
			'aktiv'      => empty( $eingabe['aktiv'] ) ? 0 : 1,
			'notiz'      => mb_substr( sanitize_text_field( (string) ( $eingabe['notiz'] ?? '' ) ), 0, 255 ),
		);
		$format = array( '%s', '%s', '%d', '%s', '%d', '%s' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $id > 0 ) {
			if ( ! $this->holen( $id ) ) {
				return new WP_Error( 'unbekannt', __( 'Den Judoka gibt es nicht.', 'hbaes-fcs-judo' ) );
			}
			$ok = $wpdb->update( Schema::tabelle( 'judoka' ), $daten, array( 'id' => $id ), $format, array( '%d' ) );
			return false === $ok ? new WP_Error( 'db', __( 'Speichern fehlgeschlagen.', 'hbaes-fcs-judo' ) ) : $id;
		}
		$ok = $wpdb->insert( Schema::tabelle( 'judoka' ), $daten, $format );
		// phpcs:enable
		return $ok ? (int) $wpdb->insert_id : new WP_Error( 'db', __( 'Speichern fehlgeschlagen.', 'hbaes-fcs-judo' ) );
	}

	/**
	 * Löscht einen Judoka, aber nur ohne Turnierergebnisse im Einzel oder in einer Mannschaft (sonst deaktivieren).
	 *
	 * @param int $id ID.
	 * @return true|WP_Error
	 */
	public function loeschen( int $id ): bool|WP_Error {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$anzahl  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE judoka_id = %d', Schema::tabelle( 'teilnahmen' ), $id ) );
		$anzahl += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE judoka_id = %d', Schema::tabelle( 'mannschaft_judoka' ), $id ) );
		if ( $anzahl > 0 ) {
			return new WP_Error( 'ergebnisse', __( 'Der Judoka hat Turnierergebnisse und kann nur deaktiviert werden.', 'hbaes-fcs-judo' ) );
		}
		$ok = $wpdb->delete( Schema::tabelle( 'judoka' ), array( 'id' => $id ), array( '%d' ) );
		// phpcs:enable
		return $ok ? true : new WP_Error( 'db', __( 'Löschen fehlgeschlagen.', 'hbaes-fcs-judo' ) );
	}

	/**
	 * Name für die Anzeige.
	 *
	 * @param array<string, mixed> $judoka Zeile mit vorname, nachname.
	 * @param string               $format vorname, vorname_initial oder voll.
	 * @return string
	 */
	public static function name( array $judoka, string $format = 'voll' ): string {
		$vorname  = (string) ( $judoka['vorname'] ?? '' );
		$nachname = (string) ( $judoka['nachname'] ?? '' );
		return match ( $format ) {
			'vorname'         => $vorname,
			'vorname_initial' => trim( $vorname . ( '' !== $nachname ? ' ' . mb_substr( $nachname, 0, 1 ) . '.' : '' ) ),
			default           => trim( $vorname . ' ' . $nachname ),
		};
	}

	/**
	 * Wandelt Zahlenspalten in int um.
	 *
	 * @param array<string, mixed> $zeile Datenbankzeile.
	 * @return array<string, mixed>
	 */
	private static function typisieren( array $zeile ): array {
		$zeile['id']       = (int) $zeile['id'];
		$zeile['jahrgang'] = (int) $zeile['jahrgang'];
		$zeile['aktiv']    = (int) $zeile['aktiv'];
		return $zeile;
	}
}
