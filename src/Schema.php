<?php
/**
 * Datenbankschema von FCS Judo.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tabellennamen und Anlage per dbDelta() (INT statt BIGINT, kein UNSIGNED, deutsche Feldnamen).
 */
final class Schema {

	/** Bei jeder Schemaänderung erhöhen (wird bei plugins_loaded nachgezogen). */
	public const VERSION = 5;

	/** Option mit der angelegten Schemaversion. */
	public const OPTION = 'hbaes_fcsjudo_schema_version';

	/** Kurznamen der Tabellen (ohne Präfix). */
	public const TABELLEN = array( 'turniere', 'turnier_trainer', 'fotoeltern', 'judoka', 'teilnahmen', 'mannschaften', 'mannschaft_judoka', 'begegnungen' );

	/**
	 * Vollständiger Tabellenname mit Präfix.
	 *
	 * @param string $kurz Kurzname aus TABELLEN.
	 * @return string
	 */
	public static function tabelle( string $kurz ): string {
		global $wpdb;
		return $wpdb->prefix . 'hbaes_fcsjudo_' . $kurz;
	}

	/**
	 * Legt die Tabellen an, wenn sich VERSION geändert hat.
	 *
	 * @return void
	 */
	public function bei_bedarf(): void {
		if ( (int) get_option( self::OPTION ) !== self::VERSION ) {
			$this->anlegen();
		}
	}

	/**
	 * Legt alle Tabellen an bzw. passt sie an.
	 *
	 * Datumswerte (beginn, ende) sind Kalendertage in der Zeitzone der Site, Zeitstempel (erstellt_am, geaendert_am)
	 * in UTC.
	 *
	 * @return void
	 */
	public function anlegen(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$zeichensatz = $wpdb->get_charset_collate();

		$turniere   = self::tabelle( 'turniere' );
		$trainer    = self::tabelle( 'turnier_trainer' );
		$fotoeltern = self::tabelle( 'fotoeltern' );
		$judoka     = self::tabelle( 'judoka' );
		$teilnahmen = self::tabelle( 'teilnahmen' );
		$teams      = self::tabelle( 'mannschaften' );
		$kaempfer   = self::tabelle( 'mannschaft_judoka' );
		$kaempfe    = self::tabelle( 'begegnungen' );

		dbDelta(
			"CREATE TABLE {$turniere} (
			id INT NOT NULL AUTO_INCREMENT,
			titel VARCHAR(200) NOT NULL DEFAULT '',
			art VARCHAR(20) NOT NULL DEFAULT '',
			veranstalter VARCHAR(200) NOT NULL DEFAULT '',
			beginn DATE NOT NULL,
			ende DATE NULL,
			uhrzeit VARCHAR(5) NOT NULL DEFAULT '',
			ort VARCHAR(200) NOT NULL DEFAULT '',
			adresse VARCHAR(255) NOT NULL DEFAULT '',
			link VARCHAR(255) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'geplant',
			notiz TEXT NULL,
			vorab_fuer DATE NULL,
			erstellt_von INT NOT NULL DEFAULT 0,
			erstellt_am DATETIME NOT NULL,
			geaendert_am DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY beginn (beginn)
		) {$zeichensatz};"
		);

		dbDelta(
			"CREATE TABLE {$trainer} (
			turnier_id INT NOT NULL,
			benutzer_id INT NOT NULL,
			PRIMARY KEY  (turnier_id,benutzer_id),
			KEY benutzer_id (benutzer_id)
		) {$zeichensatz};"
		);

		dbDelta(
			"CREATE TABLE {$fotoeltern} (
			id INT NOT NULL AUTO_INCREMENT,
			turnier_id INT NOT NULL,
			name VARCHAR(150) NOT NULL DEFAULT '',
			telefon VARCHAR(50) NOT NULL DEFAULT '',
			email VARCHAR(150) NOT NULL DEFAULT '',
			notiz VARCHAR(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY turnier_id (turnier_id)
		) {$zeichensatz};"
		);

		dbDelta(
			"CREATE TABLE {$judoka} (
			id INT NOT NULL AUTO_INCREMENT,
			vorname VARCHAR(100) NOT NULL DEFAULT '',
			nachname VARCHAR(100) NOT NULL DEFAULT '',
			jahrgang INT NOT NULL DEFAULT 0,
			geschlecht VARCHAR(1) NOT NULL DEFAULT '',
			aktiv TINYINT NOT NULL DEFAULT 1,
			notiz VARCHAR(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY nachname (nachname)
		) {$zeichensatz};"
		);

		dbDelta(
			"CREATE TABLE {$teilnahmen} (
			id INT NOT NULL AUTO_INCREMENT,
			turnier_id INT NOT NULL,
			judoka_id INT NOT NULL,
			altersklasse VARCHAR(30) NOT NULL DEFAULT '',
			gewichtsklasse VARCHAR(30) NOT NULL DEFAULT '',
			platz INT NOT NULL DEFAULT 0,
			siege INT NOT NULL DEFAULT 0,
			niederlagen INT NOT NULL DEFAULT 0,
			bemerkung VARCHAR(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY turnier_judoka (turnier_id,judoka_id),
			KEY judoka_id (judoka_id)
		) {$zeichensatz};"
		);

		dbDelta(
			"CREATE TABLE {$teams} (
			id INT NOT NULL AUTO_INCREMENT,
			turnier_id INT NOT NULL,
			name VARCHAR(100) NOT NULL DEFAULT '',
			altersklasse VARCHAR(30) NOT NULL DEFAULT '',
			platz INT NOT NULL DEFAULT 0,
			siege INT NOT NULL DEFAULT 0,
			niederlagen INT NOT NULL DEFAULT 0,
			unentschieden INT NOT NULL DEFAULT 0,
			bemerkung VARCHAR(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY turnier_id (turnier_id)
		) {$zeichensatz};"
		);

		dbDelta(
			"CREATE TABLE {$kaempfer} (
			id INT NOT NULL AUTO_INCREMENT,
			mannschaft_id INT NOT NULL,
			judoka_id INT NOT NULL,
			gewichtsklasse VARCHAR(30) NOT NULL DEFAULT '',
			siege INT NOT NULL DEFAULT 0,
			niederlagen INT NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY mannschaft_judoka (mannschaft_id,judoka_id),
			KEY judoka_id (judoka_id)
		) {$zeichensatz};"
		);

		dbDelta(
			"CREATE TABLE {$kaempfe} (
			id INT NOT NULL AUTO_INCREMENT,
			mannschaft_id INT NOT NULL,
			gegner VARCHAR(100) NOT NULL DEFAULT '',
			punkte INT NULL,
			punkte_gegner INT NULL,
			PRIMARY KEY  (id),
			KEY mannschaft_id (mannschaft_id)
		) {$zeichensatz};"
		);

		update_option( self::OPTION, self::VERSION, false );
	}

	/**
	 * Löscht alle Tabellen (Deinstallation).
	 *
	 * @return void
	 */
	public function loeschen(): void {
		global $wpdb;
		foreach ( self::TABELLEN as $kurz ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::tabelle( $kurz ) ) );
		}
		delete_option( self::OPTION );
	}
}
