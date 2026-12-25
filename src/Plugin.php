<?php
/**
 * Einstiegspunkt: baut die Dienste und registriert alle Hooks.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Singleton mit den gemeinsam genutzten Diensten.
 */
final class Plugin {

	/**
	 * Einzige Instanz.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instanz = null;

	/**
	 * Datenbankschema.
	 *
	 * @var Schema
	 */
	public readonly Schema $schema;

	/**
	 * Einstellungen.
	 *
	 * @var Einstellungen
	 */
	public readonly Einstellungen $einstellungen;

	/**
	 * Rechte.
	 *
	 * @var Rechte
	 */
	public readonly Rechte $rechte;

	/**
	 * Eigene Rollen.
	 *
	 * @var Rollen
	 */
	public readonly Rollen $rollen;

	/**
	 * Trainerauswahl.
	 *
	 * @var Trainer
	 */
	public readonly Trainer $trainer;

	/**
	 * Turniere mit Trainern und Fotoeltern.
	 *
	 * @var Turniere
	 */
	public readonly Turniere $turniere;

	/**
	 * Arten der Turniere.
	 *
	 * @var Arten
	 */
	public readonly Arten $arten;

	/**
	 * Judoka-Stammliste.
	 *
	 * @var Judoka
	 */
	public readonly Judoka $judoka;

	/**
	 * Teilnahmen und Ergebnisse.
	 *
	 * @var Ergebnisse
	 */
	public readonly Ergebnisse $ergebnisse;

	/**
	 * Auswertung je Judoka und Saison.
	 *
	 * @var Auswertung
	 */
	public readonly Auswertung $auswertung;

	/**
	 * Export der Ergebnisse.
	 *
	 * @var ErgebnisExport
	 */
	public readonly ErgebnisExport $ergebnis_export;

	/**
	 * E-Mails an die Pressewarte vor und nach dem Turnier.
	 *
	 * @var Pressemail
	 */
	public readonly Pressemail $pressemail;

	/**
	 * Erinnerung an fehlende Ergebnisse.
	 *
	 * @var Erinnerung
	 */
	public readonly Erinnerung $erinnerung;

	/**
	 * Ausgabe auf der Website (Block, Shortcode).
	 *
	 * @var Frontend
	 */
	public readonly Frontend $frontend;

	/**
	 * Öffentlicher iCal-Feed.
	 *
	 * @var Ical
	 */
	public readonly Ical $ical;

	/**
	 * Export und Import der Judoka.
	 *
	 * @var JudokaAustausch
	 */
	public readonly JudokaAustausch $judoka_austausch;

	/**
	 * Beitragsbilder für Veranstaltungen.
	 *
	 * @var Turnierbilder
	 */
	public readonly Turnierbilder $turnierbilder;

	/**
	 * Abgleich mit Events Manager.
	 *
	 * @var Veranstaltungen
	 */
	public readonly Veranstaltungen $veranstaltungen;

	/**
	 * Erzeugt die Dienste (keine Hooks, keine Datenbankzugriffe).
	 */
	private function __construct() {
		$this->schema           = new Schema();
		$this->einstellungen    = new Einstellungen();
		$this->rechte           = new Rechte();
		$this->rollen           = new Rollen();
		$this->trainer          = new Trainer( $this->einstellungen );
		$this->turniere         = new Turniere( $this->trainer );
		$this->arten            = new Arten();
		$this->judoka           = new Judoka();
		$this->ergebnisse       = new Ergebnisse( $this->judoka );
		$this->auswertung       = new Auswertung();
		$this->ergebnis_export  = new ErgebnisExport( $this->auswertung );
		$this->pressemail       = new Pressemail( $this->einstellungen, $this->turniere, $this->ergebnisse );
		$this->erinnerung       = new Erinnerung( $this->einstellungen, $this->turniere, $this->ergebnisse, $this->trainer );
		$this->frontend         = new Frontend( $this->einstellungen, $this->turniere, $this->ergebnisse );
		$this->ical             = new Ical( $this->turniere );
		$this->judoka_austausch = new JudokaAustausch( $this->judoka );
		$this->turnierbilder    = new Turnierbilder();
		$this->veranstaltungen  = new Veranstaltungen( $this->turniere, $this->turnierbilder, new Ortsdaten() );
	}

	/**
	 * Liefert die einzige Instanz.
	 *
	 * @return self
	 */
	public static function instanz(): self {
		return self::$instanz ??= new self();
	}

	/**
	 * Registriert alle Hooks.
	 *
	 * @return void
	 */
	public function starten(): void {
		// Der Aktivierungs-Hook läuft bei Updates nicht, deshalb das Schema hier nachziehen.
		add_action( 'plugins_loaded', array( $this->schema, 'bei_bedarf' ) );
		$this->rechte->registrieren();
		$this->rollen->registrieren();
		$this->frontend->registrieren();
		$this->ical->registrieren();
		$this->erinnerung->registrieren();
		$this->pressemail->registrieren();
		$this->veranstaltungen->registrieren();

		// Übersetzungen aus languages/ lädt WordPress ab 6.8 selbst über „Domain Path“ (Quellsprache ist Deutsch).

		if ( is_admin() ) {
			$auswertungsseite = new Admin\Auswertungsseite( $this->auswertung, $this->ergebnis_export );
			( new Admin\Menue(
				new Admin\Uebersicht( $this->turniere, $this->ergebnisse ),
				new Admin\Turnierseite( $this->turniere, $this->trainer, $this->judoka, $this->ergebnisse, $this->pressemail ),
				new Admin\Judokaseite( $this->judoka, $this->ergebnisse, $this->judoka_austausch, $auswertungsseite ),
				new Admin\Artenseite( $this->arten ),
				$auswertungsseite,
				new Admin\Einstellungsseite( $this->einstellungen, new Admin\Veranstaltungsseite( $this->veranstaltungen, $this->turnierbilder ) ),
				new Admin\Ueberseite()
			) )->registrieren();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'fcs-judo', new Cli( $this->turniere, $this->ergebnisse, $this->judoka, $this->judoka_austausch, $this->auswertung, $this->ergebnis_export, $this->veranstaltungen ) );
		}
	}

	/**
	 * Aktivierung: Tabellen anlegen, Option ohne Autoload, Rollen und Rechte.
	 *
	 * @return void
	 */
	public function aktivieren(): void {
		$this->schema->anlegen();
		add_option( Einstellungen::OPTION, array(), '', false );
		$this->rollen->anlegen();
	}

	/**
	 * Deaktivierung: geplanten Lauf entfernen.
	 *
	 * @return void
	 */
	public function deaktivieren(): void {
		Erinnerung::abplanen();
		Ortsdaten::abplanen();
	}

	/**
	 * Deinstallation: Tabellen, Optionen, Transients und Rechte entfernen.
	 *
	 * @return void
	 */
	public function deinstallieren(): void {
		global $wpdb;
		Erinnerung::abplanen();
		Ortsdaten::abplanen();
		$this->schema->loeschen();
		delete_option( Einstellungen::OPTION );
		delete_option( Veranstaltungen::OPTION );
		delete_option( Arten::OPTION );
		Rollen::entfernen();
		Rechte::entfernen();
		// Kurzlebige Meldungen je Benutzer (Admin\Meldungen).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_hbaes_fcsjudo_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_hbaes_fcsjudo_' ) . '%'
			)
		);
	}
}
