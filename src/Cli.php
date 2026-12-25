<?php
/**
 * WP-CLI-Befehle von FCS Judo.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

use WP_CLI;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turniere, Ergebnisse und Judoka anzeigen, Judoka exportieren und importieren.
 */
final class Cli {

	/**
	 * Konstruktor.
	 *
	 * @param Turniere        $turniere   Turniere.
	 * @param Ergebnisse      $ergebnisse Ergebnisse.
	 * @param Judoka          $judoka     Judoka.
	 * @param JudokaAustausch $austausch  Export und Import.
	 * @param Auswertung      $auswertung Auswertung je Saison.
	 * @param ErgebnisExport  $export     Export der Ergebnisse.
	 * @param Veranstaltungen $veranstaltungen Abgleich mit Events Manager.
	 */
	public function __construct(
		private readonly Turniere $turniere,
		private readonly Ergebnisse $ergebnisse,
		private readonly Judoka $judoka,
		private readonly JudokaAustausch $austausch,
		private readonly Auswertung $auswertung,
		private readonly ErgebnisExport $export,
		private readonly Veranstaltungen $veranstaltungen
	) {
	}

	/**
	 * Exportiert die Judoka.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : csv, xlsx, json oder xml.
	 * ---
	 * default: csv
	 * ---
	 *
	 * [--datei=<pfad>]
	 * : Zieldatei. Ohne Angabe Ausgabe auf stdout (nicht bei xlsx).
	 *
	 * [--aktiv]
	 * : Nur aktive Judoka.
	 *
	 * ## EXAMPLES
	 *
	 *     studio wp fcs-judo judoka-export --format=xlsx --datei=judoka.xlsx
	 *
	 * @subcommand judoka-export
	 * @param string[]              $args  Positionsargumente.
	 * @param array<string, string> $assoc Optionen.
	 * @return void
	 */
	public function judoka_export( array $args, array $assoc ): void {
		$format = (string) ( $assoc['format'] ?? 'csv' );
		self::ausgeben( $this->austausch->exportieren( $format, ! empty( $assoc['aktiv'] ) ), $format, (string) ( $assoc['datei'] ?? '' ) );
	}

	/**
	 * Exportiert die Ergebnisse, eine Zeile je Teilnahme.
	 *
	 * ## OPTIONS
	 *
	 * [<jahr>]
	 * : Kalenderjahr. Ohne Angabe alle Saisons.
	 *
	 * [--art=<art>]
	 * : Nur Turniere dieser Art (Bezeichnung oder Kürzel).
	 *
	 * [--format=<format>]
	 * : csv oder xlsx.
	 * ---
	 * default: csv
	 * ---
	 *
	 * [--datei=<pfad>]
	 * : Zieldatei. Ohne Angabe Ausgabe auf stdout (nicht bei xlsx).
	 *
	 * ## EXAMPLES
	 *
	 *     studio wp fcs-judo ergebnisse-export 2026 --format=xlsx --datei=ergebnisse.xlsx
	 *
	 * @subcommand ergebnisse-export
	 * @param string[]              $args  Positionsargumente.
	 * @param array<string, string> $assoc Optionen.
	 * @return void
	 */
	public function ergebnisse_export( array $args, array $assoc ): void {
		$format = (string) ( $assoc['format'] ?? 'csv' );
		self::ausgeben( $this->export->exportieren( $format, self::jahr( $args ), self::art( $assoc ) ), $format, (string) ( $assoc['datei'] ?? '' ) );
	}

	/**
	 * Optionale Turnierart aus --art.
	 *
	 * @param array<string, string> $assoc Optionen.
	 * @return string Kürzel, leer ohne Angabe.
	 */
	private static function art( array $assoc ): string {
		$art = Arten::kuerzel( (string) ( $assoc['art'] ?? '' ) );
		if ( '' !== $art && '' === Arten::text( $art ) ) {
			WP_CLI::error( 'Unbekannte Art. Vorhanden: ' . implode( ', ', Arten::alle() ) );
		}
		return $art;
	}

	/**
	 * Optionales Kalenderjahr aus dem ersten Argument.
	 *
	 * @param string[] $args Positionsargumente.
	 * @return int 0 ohne Angabe.
	 */
	private static function jahr( array $args ): int {
		$jahr = (string) ( $args[0] ?? '' );
		if ( '' !== $jahr && ! preg_match( '/^[1-9]\d{3}$/', $jahr ) ) {
			WP_CLI::error( 'Bitte das Jahr vierstellig angeben, z. B. 2026.' );
		}
		return (int) $jahr;
	}

	/**
	 * Schreibt eine Exportdatei bzw. gibt sie auf stdout aus.
	 *
	 * @param array{inhalt:string, mime:string, dateiname:string}|\WP_Error $datei  Export.
	 * @param string                                                        $format Format.
	 * @param string                                                        $ziel   Zieldatei, '' = stdout.
	 * @return void
	 */
	private static function ausgeben( array|\WP_Error $datei, string $format, string $ziel ): void {
		if ( is_wp_error( $datei ) ) {
			WP_CLI::error( $datei->get_error_message() );
		}
		if ( '' === $ziel ) {
			if ( 'xlsx' === $format ) {
				WP_CLI::error( 'Für xlsx bitte --datei angeben.' );
			}
			WP_CLI::line( $datei['inhalt'] );
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- WP-CLI schreibt eine lokale Datei.
		if ( false === file_put_contents( $ziel, $datei['inhalt'] ) ) {
			WP_CLI::error( 'Datei konnte nicht geschrieben werden: ' . $ziel );
		}
		WP_CLI::success( 'Exportiert nach ' . $ziel );
	}

	/**
	 * Importiert Judoka aus einer Datei (Format über die Endung bzw. den Inhalt).
	 *
	 * ## OPTIONS
	 *
	 * <datei>
	 * : CSV-, XLSX-, JSON- oder XML-Datei.
	 *
	 * [--probelauf]
	 * : Nur prüfen, nichts speichern.
	 *
	 * ## EXAMPLES
	 *
	 *     studio wp fcs-judo judoka-import judoka.xlsx --probelauf
	 *
	 * @subcommand judoka-import
	 * @param string[]              $args  Positionsargumente.
	 * @param array<string, string> $assoc Optionen.
	 * @return void
	 */
	public function judoka_import( array $args, array $assoc ): void {
		$pfad = (string) ( $args[0] ?? '' );
		if ( ! is_readable( $pfad ) ) {
			WP_CLI::error( 'Datei nicht lesbar: ' . $pfad );
		}
		$inhalt = (string) file_get_contents( $pfad ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei.
		$saetze = JudokaAustausch::lesen( $inhalt, JudokaAustausch::format_erkennen( $pfad, $inhalt ) );
		if ( is_wp_error( $saetze ) ) {
			WP_CLI::error( $saetze->get_error_message() );
		}
		$probelauf = ! empty( $assoc['probelauf'] );
		$ergebnis  = $this->austausch->importieren( $saetze, $probelauf );
		foreach ( $ergebnis['fehler'] as $text ) {
			WP_CLI::warning( $text );
		}
		$zusammenfassung = sprintf(
			'%s: %d neu, %d aktualisiert, %d unverändert, %d fehlerhaft.',
			$probelauf ? 'Probelauf (nichts gespeichert)' : 'Import abgeschlossen',
			$ergebnis['neu'],
			$ergebnis['aktualisiert'],
			$ergebnis['unveraendert'],
			count( $ergebnis['fehler'] )
		);
		if ( $ergebnis['fehler'] ) {
			WP_CLI::warning( $zusammenfassung );
		} else {
			WP_CLI::success( $zusammenfassung );
		}
	}

	/**
	 * Listet Turniere.
	 *
	 * ## OPTIONS
	 *
	 * [--von=<datum>]
	 * : Ab Datum (JJJJ-MM-TT).
	 *
	 * [--bis=<datum>]
	 * : Bis Datum (JJJJ-MM-TT).
	 *
	 * [--art=<art>]
	 * : Nur Turniere dieser Art (Bezeichnung oder Kürzel).
	 *
	 * [--format=<format>]
	 * : table, csv oder json.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     studio wp fcs-judo liste --von=2026-01-01
	 *
	 * @param string[]              $args  Positionsargumente.
	 * @param array<string, string> $assoc Optionen.
	 * @return void
	 */
	public function liste( array $args, array $assoc ): void {
		$turniere  = $this->turniere->liste(
			array(
				'von' => $assoc['von'] ?? '',
				'bis' => $assoc['bis'] ?? '',
				'art' => self::art( $assoc ),
			)
		);
		$ids       = array_column( $turniere, 'id' );
		$trainer   = $this->turniere->trainer_fuer( $ids );
		$medaillen = $this->ergebnisse->medaillen( $ids );
		$zeilen    = array();
		foreach ( $turniere as $t ) {
			$zeilen[] = array(
				'id'         => $t['id'],
				'beginn'     => $t['beginn'],
				'ende'       => (string) $t['ende'],
				'titel'      => $t['titel'],
				'art'        => Turniere::art_text( $t['art'] ),
				'ort'        => $t['ort'],
				'trainer'    => Turniere::trainer_namen( $trainer[ $t['id'] ] ?? array() ),
				'status'     => $t['status'],
				'ergebnisse' => Ergebnisse::medaillen_text( $medaillen[ $t['id'] ] ?? null ),
			);
		}
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $zeilen, array( 'id', 'beginn', 'ende', 'titel', 'art', 'ort', 'trainer', 'status', 'ergebnisse' ) );
	}

	/**
	 * Zeigt die Ergebnisse eines Turniers.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : ID des Turniers.
	 *
	 * [--format=<format>]
	 * : table, csv oder json.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param string[]              $args  Positionsargumente.
	 * @param array<string, string> $assoc Optionen.
	 * @return void
	 */
	public function ergebnisse( array $args, array $assoc ): void {
		$id = (int) ( $args[0] ?? 0 );
		if ( ! $this->turniere->holen( $id ) ) {
			WP_CLI::error( 'Das Turnier gibt es nicht.' );
		}
		$zeilen = array();
		foreach ( $this->ergebnisse->teilnahmen( $id ) as $z ) {
			$zeilen[] = array(
				'platz'          => $z['platz'] > 0 ? $z['platz'] : '',
				'name'           => Judoka::name( $z ),
				'altersklasse'   => $z['altersklasse'],
				'gewichtsklasse' => $z['gewichtsklasse'],
				'siege'          => $z['siege'],
				'niederlagen'    => $z['niederlagen'],
				'mannschaft'     => '',
			);
		}
		// Kämpfer der Mannschaften: Platz der Mannschaft, eigene Siege und Niederlagen.
		foreach ( $this->ergebnisse->mannschaften( $id ) as $m ) {
			foreach ( $m['judoka'] ? $m['judoka'] : array( array() ) as $k ) {
				$zeilen[] = array(
					'platz'          => $m['platz'] > 0 ? $m['platz'] : '',
					'name'           => Judoka::name( $k ),
					'altersklasse'   => $m['altersklasse'],
					'gewichtsklasse' => $k['gewichtsklasse'] ?? '',
					'siege'          => $k['siege'] ?? '',
					'niederlagen'    => $k['niederlagen'] ?? '',
					'mannschaft'     => $m['name'],
				);
			}
		}
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $zeilen, array( 'platz', 'name', 'altersklasse', 'gewichtsklasse', 'siege', 'niederlagen', 'mannschaft' ) );
	}

	/**
	 * Medaillen und Kampfbilanz je Judoka in einer Saison (Kalenderjahr).
	 *
	 * ## OPTIONS
	 *
	 * [<jahr>]
	 * : Kalenderjahr. Ohne Angabe alle Saisons zusammen.
	 *
	 * [--art=<art>]
	 * : Nur Turniere dieser Art (Bezeichnung oder Kürzel).
	 *
	 * [--format=<format>]
	 * : table, csv oder json.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     studio wp fcs-judo auswertung 2026 --format=csv
	 *
	 * @param string[]              $args  Positionsargumente.
	 * @param array<string, string> $assoc Optionen.
	 * @return void
	 */
	public function auswertung( array $args, array $assoc ): void {
		$jahr   = self::jahr( $args );
		$zeilen = array();
		foreach ( $this->auswertung->je_judoka( $jahr, self::art( $assoc ) ) as $z ) {
			$z['jahrgang']  = $z['jahrgang'] > 0 ? $z['jahrgang'] : '';
			$z['siegquote'] = Auswertung::siegquote( $z ) ?? '';
			$zeilen[]       = $z;
		}
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $zeilen, array( 'nachname', 'vorname', 'jahrgang', 'teilnahmen', 'gold', 'silber', 'bronze', 'team_medaillen', 'siege', 'niederlagen', 'siegquote' ) );
	}

	/**
	 * Überträgt alle Turniere nach Events Manager (nur bei eingeschaltetem Abgleich).
	 *
	 * @return void
	 */
	public function veranstaltungen(): void {
		if ( ! $this->veranstaltungen->aktiv() ) {
			WP_CLI::error( 'Der Abgleich ist ausgeschaltet oder Events Manager ist nicht aktiv.' );
		}
		$e = $this->veranstaltungen->alle_abgleichen();
		foreach ( $e['fehler'] as $fehler ) {
			WP_CLI::warning( $fehler );
		}
		WP_CLI::success( sprintf( 'Übertragen: %d, entfernt: %d.', $e['abgeglichen'], $e['entfernt'] ) );
	}

	/**
	 * Listet die Judoka.
	 *
	 * ## OPTIONS
	 *
	 * [--aktiv]
	 * : Nur aktive Judoka.
	 *
	 * [--format=<format>]
	 * : table, csv oder json.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param string[]              $args  Positionsargumente.
	 * @param array<string, string> $assoc Optionen.
	 * @return void
	 */
	public function judoka( array $args, array $assoc ): void {
		$zeilen = array_map(
			static fn( $j ) => array(
				'id'         => $j['id'],
				'nachname'   => $j['nachname'],
				'vorname'    => $j['vorname'],
				'jahrgang'   => $j['jahrgang'] > 0 ? $j['jahrgang'] : '',
				'geschlecht' => $j['geschlecht'],
				'aktiv'      => $j['aktiv'] ? 'ja' : 'nein',
			),
			$this->judoka->liste( ! empty( $assoc['aktiv'] ) )
		);
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $zeilen, array( 'id', 'nachname', 'vorname', 'jahrgang', 'geschlecht', 'aktiv' ) );
	}
}
