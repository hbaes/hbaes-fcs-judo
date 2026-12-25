<?php
/**
 * Export und Import der Judoka-Stammliste (CSV, XLSX, JSON, XML).
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

use WP_Error;
use ZipArchive;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wandelt die Stammliste in Dateien um und liest Dateien wieder ein.
 *
 * Import gleicht über Vorname + Nachname + Jahrgang ab (ohne Groß-/Kleinschreibung): Vorhandene werden aktualisiert,
 * neue angelegt, gelöscht wird nie. Eine Spalte id wird beim Import ignoriert (IDs unterscheiden sich je System).
 * Prüft keine Rechte, das machen die Aufrufer.
 */
final class JudokaAustausch {

	/** Unterstützte Formate. */
	public const FORMATE = array( 'csv', 'xlsx', 'json', 'xml' );

	/** Spalten in Export-Reihenfolge. */
	public const SPALTEN = array( 'id', 'vorname', 'nachname', 'jahrgang', 'geschlecht', 'aktiv', 'notiz' );

	/** Höchste Dateigröße beim Import in Bytes. */
	public const MAX_BYTES = 2 * MB_IN_BYTES;

	/** Höchste Zeilenzahl beim Import. */
	public const MAX_ZEILEN = 5000;

	/** MIME-Typen der Formate. */
	private const MIME = array(
		'csv'  => Tabellendatei::MIME['csv'],
		'xlsx' => Tabellendatei::MIME['xlsx'],
		'json' => 'application/json; charset=utf-8',
		'xml'  => 'application/xml; charset=utf-8',
	);

	/** Erkannte Spaltenüberschriften (klein, ohne Leerzeichen) => Spalte. */
	private const KOPF = array(
		'id'           => 'id',
		'vorname'      => 'vorname',
		'firstname'    => 'vorname',
		'nachname'     => 'nachname',
		'name'         => 'nachname',
		'familienname' => 'nachname',
		'lastname'     => 'nachname',
		'jahrgang'     => 'jahrgang',
		'geburtsjahr'  => 'jahrgang',
		'jahr'         => 'jahrgang',
		'geschlecht'   => 'geschlecht',
		'gender'       => 'geschlecht',
		'aktiv'        => 'aktiv',
		'active'       => 'aktiv',
		'status'       => 'aktiv',
		'notiz'        => 'notiz',
		'bemerkung'    => 'notiz',
		'notes'        => 'notiz',
	);

	/**
	 * Konstruktor.
	 *
	 * @param Judoka $judoka Judoka-Stammliste.
	 */
	public function __construct( private readonly Judoka $judoka ) {
	}

	/* ------------------------------------------------------------------ Export */

	/**
	 * Erzeugt die Exportdatei.
	 *
	 * @param string $format     csv, xlsx, json oder xml.
	 * @param bool   $nur_aktive Nur aktive Judoka.
	 * @return array{inhalt:string, mime:string, dateiname:string}|WP_Error
	 */
	public function exportieren( string $format, bool $nur_aktive = false ): array|WP_Error {
		if ( ! in_array( $format, self::FORMATE, true ) ) {
			return new WP_Error( 'format', __( 'Unbekanntes Format.', 'hbaes-fcs-judo' ) );
		}
		$zeilen = array();
		foreach ( $this->judoka->liste( $nur_aktive ) as $j ) {
			$zeile = array();
			foreach ( self::SPALTEN as $spalte ) {
				$zeile[ $spalte ] = $j[ $spalte ] ?? '';
			}
			$zeile['jahrgang'] = (int) $zeile['jahrgang'] > 0 ? (int) $zeile['jahrgang'] : '';
			$zeile['aktiv']    = (int) $zeile['aktiv'];
			$zeilen[]          = $zeile;
		}
		$kopf   = array_map( array( self::class, 'kopf_text' ), self::SPALTEN );
		$inhalt = match ( $format ) {
			'csv'  => Tabellendatei::csv( $kopf, $zeilen ),
			'xlsx' => Tabellendatei::xlsx( $kopf, $zeilen, 'Judoka', array( 6, 18, 18, 11, 11, 11, 30 ) ),
			'json' => self::json_schreiben( $zeilen ),
			'xml'  => self::xml_schreiben( $zeilen ),
		};
		if ( is_wp_error( $inhalt ) ) {
			return $inhalt;
		}
		return array(
			'inhalt'    => $inhalt,
			'mime'      => self::MIME[ $format ],
			'dateiname' => 'judoka-' . wp_date( 'Y-m-d' ) . '.' . $format,
		);
	}

	/**
	 * Überschrift einer Spalte im Export.
	 *
	 * @param string $spalte Spalte.
	 * @return string
	 */
	private static function kopf_text( string $spalte ): string {
		return 'id' === $spalte ? 'ID' : ucfirst( $spalte );
	}

	/**
	 * JSON mit Metadaten.
	 *
	 * @param array<int, array<string, mixed>> $zeilen Zeilen.
	 * @return string
	 */
	private static function json_schreiben( array $zeilen ): string {
		return (string) wp_json_encode(
			array(
				'quelle'     => 'hbaes-fcs-judo',
				'version'    => 1,
				'exportiert' => gmdate( 'c' ),
				'judoka'     => $zeilen,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * XML <judokaliste><judoka>…</judoka></judokaliste>.
	 *
	 * @param array<int, array<string, mixed>> $zeilen Zeilen.
	 * @return string
	 */
	private static function xml_schreiben( array $zeilen ): string {
		$x = new \XMLWriter();
		$x->openMemory();
		$x->setIndent( true );
		$x->startDocument( '1.0', 'UTF-8' );
		$x->startElement( 'judokaliste' );
		$x->writeAttribute( 'version', '1' );
		$x->writeAttribute( 'exportiert', gmdate( 'c' ) );
		foreach ( $zeilen as $z ) {
			$x->startElement( 'judoka' );
			foreach ( $z as $spalte => $wert ) {
				$x->writeElement( $spalte, (string) $wert );
			}
			$x->endElement();
		}
		$x->endElement();
		$x->endDocument();
		return $x->outputMemory();
	}

	/**
	 * Index aus Spaltenbuchstaben („AA“ = 26).
	 *
	 * @param string $name Buchstaben.
	 * @return int
	 */
	private static function spaltenindex( string $name ): int {
		$n = 0;
		foreach ( str_split( strtoupper( $name ) ) as $buchstabe ) {
			$n = $n * 26 + ( ord( $buchstabe ) - 64 );
		}
		return $n - 1;
	}

	/* ------------------------------------------------------------------ Import */

	/**
	 * Format aus Dateiname bzw. Inhalt.
	 *
	 * @param string $dateiname Ursprünglicher Dateiname.
	 * @param string $inhalt    Dateiinhalt.
	 * @return string '' wenn unbekannt.
	 */
	public static function format_erkennen( string $dateiname, string $inhalt ): string {
		$endung = strtolower( pathinfo( $dateiname, PATHINFO_EXTENSION ) );
		if ( in_array( $endung, self::FORMATE, true ) ) {
			return $endung;
		}
		if ( 'txt' === $endung ) {
			return 'csv';
		}
		$anfang = ltrim( substr( $inhalt, 0, 200 ), "\xEF\xBB\xBF \t\r\n" );
		return match ( true ) {
			str_starts_with( $inhalt, "PK\x03\x04" ) => 'xlsx',
			str_starts_with( $anfang, '{' ), str_starts_with( $anfang, '[' ) => 'json',
			str_starts_with( $anfang, '<' ) => 'xml',
			default => '',
		};
	}

	/**
	 * Liest eine Datei in Datensätze (Schlüssel = Spalten aus SPALTEN, unbekannte Spalten entfallen).
	 *
	 * @param string $inhalt Dateiinhalt.
	 * @param string $format csv, xlsx, json oder xml.
	 * @return array<int, array<string, string>>|WP_Error Zeilennummer (wie in der Datei) => Datensatz.
	 */
	public static function lesen( string $inhalt, string $format ): array|WP_Error {
		if ( strlen( $inhalt ) > self::MAX_BYTES ) {
			return new WP_Error( 'groesse', __( 'Die Datei ist zu groß (höchstens 2 MB).', 'hbaes-fcs-judo' ) );
		}
		if ( '' === trim( $inhalt ) ) {
			return new WP_Error( 'leer', __( 'Die Datei ist leer.', 'hbaes-fcs-judo' ) );
		}
		$saetze = match ( $format ) {
			'csv'   => self::tabelle_zu_saetzen( self::csv_lesen( $inhalt ) ),
			'xlsx'  => self::xlsx_lesen( $inhalt ),
			'json'  => self::json_lesen( $inhalt ),
			'xml'   => self::xml_lesen( $inhalt ),
			default => new WP_Error( 'format', __( 'Unbekanntes Format. Erlaubt sind CSV, XLSX, JSON und XML.', 'hbaes-fcs-judo' ) ),
		};
		if ( is_wp_error( $saetze ) ) {
			return $saetze;
		}
		if ( count( $saetze ) > self::MAX_ZEILEN ) {
			/* translators: %d: Höchstzahl Zeilen */
			return new WP_Error( 'zeilen', sprintf( __( 'Die Datei hat zu viele Zeilen (höchstens %d).', 'hbaes-fcs-judo' ), self::MAX_ZEILEN ) );
		}
		return $saetze;
	}

	/**
	 * CSV in Zeilen (Trennzeichen ; , oder Tab automatisch, BOM wird entfernt, Windows-1252 wird umgewandelt).
	 *
	 * @param string $inhalt CSV-Text.
	 * @return array<int, array<int, string>>
	 */
	private static function csv_lesen( string $inhalt ): array {
		if ( str_starts_with( $inhalt, "\xEF\xBB\xBF" ) ) {
			$inhalt = substr( $inhalt, 3 );
		} elseif ( ! mb_check_encoding( $inhalt, 'UTF-8' ) ) {
			$inhalt = (string) mb_convert_encoding( $inhalt, 'UTF-8', 'Windows-1252' );
		}
		$erste    = strtok( $inhalt, "\r\n" );
		$trenner  = ';';
		$haeufigk = 0;
		foreach ( array( ';', ',', "\t" ) as $kandidat ) {
			$n = substr_count( (string) $erste, $kandidat );
			if ( $n > $haeufigk ) {
				$haeufigk = $n;
				$trenner  = $kandidat;
			}
		}
		$puffer = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Speicherpuffer, keine Datei.
		fwrite( $puffer, $inhalt ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- php://temp.
		rewind( $puffer );
		$zeilen = array();
		$nr     = 0;
		while ( false !== ( $zeile = fgetcsv( $puffer, 0, $trenner, '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			++$nr;
			$zeilen[ $nr ] = array_map( static fn( $z ) => (string) $z, $zeile );
		}
		fclose( $puffer ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://temp.
		return $zeilen;
	}

	/**
	 * Erstes Tabellenblatt einer XLSX-Datei in Zeilen (shared strings, Inline-Strings, Zahlen, Lücken).
	 *
	 * @param string $inhalt Dateiinhalt.
	 * @return array<int, array<string, string>>|WP_Error
	 */
	private static function xlsx_lesen( string $inhalt ): array|WP_Error {
		$fehler = new WP_Error( 'xlsx', __( 'Die XLSX-Datei konnte nicht gelesen werden.', 'hbaes-fcs-judo' ) );
		$pfad   = wp_tempnam( 'hbaes-fcsjudo-import.xlsx' );
		file_put_contents( $pfad, $inhalt ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Lokale Temp-Datei.
		$zip = new ZipArchive();
		if ( true !== $zip->open( $pfad, ZipArchive::RDONLY ) ) {
			wp_delete_file( $pfad );
			return $fehler;
		}
		$teil = static function ( string $name ) use ( $zip ): ?\SimpleXMLElement {
			$xml = $zip->getFromName( $name );
			// Schutz vor sehr großen entpackten Teilen und DTDs.
			if ( false === $xml || strlen( $xml ) > 50 * MB_IN_BYTES || str_contains( $xml, '<!DOCTYPE' ) ) {
				return null;
			}
			$element = simplexml_load_string( $xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
			return false === $element ? null : $element;
		};

		// Pfad des ersten Blatts über workbook.xml und dessen Beziehungen.
		$blattpfad = 'xl/worksheets/sheet1.xml';
		$mappe     = $teil( 'xl/workbook.xml' );
		$bez       = $teil( 'xl/_rels/workbook.xml.rels' );
		if ( $mappe && $bez && isset( $mappe->sheets->sheet[0] ) ) {
			$rid = (string) $mappe->sheets->sheet[0]->attributes( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' )['id'];
			foreach ( $bez->Relationship as $r ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				if ( (string) $r['Id'] === $rid ) {
					$ziel      = ltrim( (string) $r['Target'], '/' );
					$blattpfad = str_starts_with( $ziel, 'xl/' ) ? $ziel : 'xl/' . $ziel;
				}
			}
		}

		$texte   = array();
		$geteilt = $teil( 'xl/sharedStrings.xml' );
		if ( $geteilt ) {
			foreach ( $geteilt->si as $si ) {
				// Text mit Formatierung (r/t) zusammensetzen.
				$texte[] = self::xml_text( $si );
			}
		}

		$blatt = $teil( $blattpfad );
		$zip->close();
		wp_delete_file( $pfad );
		if ( ! $blatt || ! isset( $blatt->sheetData ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			return $fehler;
		}

		$zeilen = array();
		foreach ( $blatt->sheetData->row as $row ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$nr    = (int) $row['r'] > 0 ? (int) $row['r'] : count( $zeilen ) + 1;
			$werte = array();
			$pos   = 0;
			foreach ( $row->c as $c ) {
				$ref = (string) $c['r'];
				if ( preg_match( '/^([A-Z]+)\d+$/i', $ref, $t ) ) {
					$pos = self::spaltenindex( $t[1] );
				}
				$typ  = (string) $c['t'];
				$wert = match ( $typ ) {
					's'         => $texte[ (int) $c->v ] ?? '',
					'inlineStr' => isset( $c->is ) ? self::xml_text( $c->is ) : '',
					'b'         => '1' === (string) $c->v ? '1' : '0',
					default     => (string) $c->v,
				};
				// Zahlen wie 2014.0 aus Excel als ganze Zahl.
				if ( '' === $typ && preg_match( '/^-?\d+\.0+$/', $wert ) ) {
					$wert = (string) (int) $wert;
				}
				$werte[ $pos ] = $wert;
				++$pos;
			}
			if ( $werte ) {
				$voll = array_fill( 0, max( array_keys( $werte ) ) + 1, '' );
				foreach ( $werte as $i => $w ) {
					$voll[ $i ] = $w;
				}
				$zeilen[ $nr ] = $voll;
			}
		}
		return self::tabelle_zu_saetzen( $zeilen );
	}

	/**
	 * Text eines XLSX-Textelements (si bzw. is): direktes t oder alle t der formatierten Abschnitte (r/t).
	 *
	 * @param \SimpleXMLElement $element Element.
	 * @return string
	 */
	private static function xml_text( \SimpleXMLElement $element ): string {
		if ( isset( $element->t ) ) {
			return (string) $element->t;
		}
		$teile = $element->xpath( './/*[local-name()="t"]' );
		return is_array( $teile ) ? implode( '', array_map( 'strval', $teile ) ) : '';
	}

	/**
	 * Tabelle mit Kopfzeile in Datensätze. Die erste nicht leere Zeile ist die Kopfzeile.
	 *
	 * @param array<int, array<int, string>> $zeilen Zeilennummer => Zellen.
	 * @return array<int, array<string, string>>|WP_Error
	 */
	private static function tabelle_zu_saetzen( array $zeilen ): array|WP_Error {
		$kopf   = null;
		$saetze = array();
		foreach ( $zeilen as $nr => $zellen ) {
			if ( '' === trim( implode( '', $zellen ) ) ) {
				continue;
			}
			if ( null === $kopf ) {
				$kopf = array_map( array( self::class, 'spalte_erkennen' ), $zellen );
				if ( ! in_array( 'vorname', $kopf, true ) || ! in_array( 'nachname', $kopf, true ) ) {
					return new WP_Error( 'kopf', __( 'Die erste Zeile muss die Spalten „Vorname“ und „Nachname“ enthalten.', 'hbaes-fcs-judo' ) );
				}
				continue;
			}
			$satz = array();
			foreach ( $kopf as $i => $spalte ) {
				if ( '' !== $spalte && ! isset( $satz[ $spalte ] ) ) {
					$satz[ $spalte ] = self::zelle_zurueck( (string) ( $zellen[ $i ] ?? '' ) );
				}
			}
			$saetze[ $nr ] = $satz;
		}
		if ( null === $kopf ) {
			return new WP_Error( 'leer', __( 'Die Datei enthält keine Daten.', 'hbaes-fcs-judo' ) );
		}
		return $saetze;
	}

	/**
	 * Entfernt das beim Export vorangestellte ' vor = + - @.
	 *
	 * @param string $text Zellwert.
	 * @return string
	 */
	private static function zelle_zurueck( string $text ): string {
		$text = trim( $text );
		return ( strlen( $text ) > 1 && "'" === $text[0] && in_array( $text[1], array( '=', '+', '-', '@' ), true ) ) ? substr( $text, 1 ) : $text;
	}

	/**
	 * Spalte aus einer Überschrift (oder einem Schlüssel), '' wenn unbekannt.
	 *
	 * @param mixed $kopf Überschrift.
	 * @return string
	 */
	private static function spalte_erkennen( mixed $kopf ): string {
		$schluessel = strtolower( (string) preg_replace( '/[\s_\-.]+/u', '', (string) $kopf ) );
		return self::KOPF[ $schluessel ] ?? '';
	}

	/**
	 * Datensätze aus einer Liste von Objekten (JSON bzw. XML).
	 *
	 * @param array<int, mixed> $liste Einträge.
	 * @return array<int, array<string, string>>
	 */
	private static function objekte_zu_saetzen( array $liste ): array {
		$saetze = array();
		foreach ( array_values( $liste ) as $i => $eintrag ) {
			if ( ! is_array( $eintrag ) ) {
				$saetze[ $i + 1 ] = array();
				continue;
			}
			$satz = array();
			foreach ( $eintrag as $schluessel => $wert ) {
				$spalte = self::spalte_erkennen( $schluessel );
				if ( '' !== $spalte && ! isset( $satz[ $spalte ] ) && ( is_scalar( $wert ) || null === $wert ) ) {
					$satz[ $spalte ] = is_bool( $wert ) ? ( $wert ? '1' : '0' ) : trim( (string) $wert );
				}
			}
			$saetze[ $i + 1 ] = $satz;
		}
		return $saetze;
	}

	/**
	 * JSON: Liste oder Objekt mit Schlüssel „judoka“.
	 *
	 * @param string $inhalt JSON.
	 * @return array<int, array<string, string>>|WP_Error
	 */
	private static function json_lesen( string $inhalt ): array|WP_Error {
		$daten = json_decode( ltrim( $inhalt, "\xEF\xBB\xBF" ), true, 32 );
		if ( is_array( $daten ) && isset( $daten['judoka'] ) && is_array( $daten['judoka'] ) ) {
			$daten = $daten['judoka'];
		}
		if ( ! is_array( $daten ) || ! array_is_list( $daten ) ) {
			return new WP_Error( 'json', __( 'Die JSON-Datei muss eine Liste oder ein Objekt mit „judoka“ enthalten.', 'hbaes-fcs-judo' ) );
		}
		return self::objekte_zu_saetzen( $daten );
	}

	/**
	 * XML: Wurzel mit Kindelementen je Judoka, Felder als Kindelemente.
	 *
	 * @param string $inhalt XML.
	 * @return array<int, array<string, string>>|WP_Error
	 */
	private static function xml_lesen( string $inhalt ): array|WP_Error {
		if ( stripos( $inhalt, '<!DOCTYPE' ) !== false || stripos( $inhalt, '<!ENTITY' ) !== false ) {
			return new WP_Error( 'xml', __( 'XML-Dateien mit DOCTYPE oder Entities werden nicht angenommen.', 'hbaes-fcs-judo' ) );
		}
		$xml = simplexml_load_string( $inhalt, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		if ( false === $xml ) {
			return new WP_Error( 'xml', __( 'Die XML-Datei ist nicht gültig.', 'hbaes-fcs-judo' ) );
		}
		$liste = array();
		foreach ( $xml->children() as $eintrag ) {
			$felder = array();
			foreach ( $eintrag->children() as $feld ) {
				$felder[ $feld->getName() ] = (string) $feld;
			}
			$liste[] = $felder;
		}
		return self::objekte_zu_saetzen( $liste );
	}

	/**
	 * Übernimmt gelesene Datensätze in die Stammliste.
	 *
	 * @param array<int, array<string, string>> $saetze    Zeilennummer => Datensatz (aus lesen()).
	 * @param bool                              $probelauf Nur prüfen, nichts speichern.
	 * @return array{neu:int, aktualisiert:int, unveraendert:int, fehler:array<int, string>}
	 */
	public function importieren( array $saetze, bool $probelauf = false ): array {
		$ergebnis = array(
			'neu'          => 0,
			'aktualisiert' => 0,
			'unveraendert' => 0,
			'fehler'       => array(),
		);

		// Vorhandene Judoka nach Schlüssel; Treffer nur über Namen für Zeilen ohne Jahrgang.
		$index     = array();
		$nach_name = array();
		foreach ( $this->judoka->liste() as $j ) {
			$index[ self::schluessel( $j['vorname'], $j['nachname'], (int) $j['jahrgang'] ) ] = $j;
			$nach_name[ self::schluessel( $j['vorname'], $j['nachname'], 0 ) ][]              = $j;
		}

		foreach ( $saetze as $nr => $satz ) {
			$daten = self::normalisieren( $satz );
			if ( is_wp_error( $daten ) ) {
				/* translators: 1: Zeilennummer, 2: Fehlermeldung */
				$ergebnis['fehler'][ $nr ] = sprintf( __( 'Zeile %1$d: %2$s', 'hbaes-fcs-judo' ), $nr, $daten->get_error_message() );
				continue;
			}
			$schluessel = self::schluessel( $daten['vorname'], $daten['nachname'], $daten['jahrgang'] );
			$vorhanden  = $index[ $schluessel ] ?? null;
			if ( ! $vorhanden && 0 === $daten['jahrgang'] && 1 === count( $nach_name[ $schluessel ] ?? array() ) ) {
				$vorhanden         = $nach_name[ $schluessel ][0];
				$daten['jahrgang'] = (int) $vorhanden['jahrgang'];
			}
			if ( $vorhanden ) {
				// Nicht angegebene Felder behalten ihren Wert.
				$neu = array_merge( $vorhanden, array_filter( $daten, static fn( $w ) => null !== $w ) );
				if ( self::gleich( $vorhanden, $neu ) ) {
					++$ergebnis['unveraendert'];
					continue;
				}
				$id = $probelauf ? $vorhanden['id'] : $this->judoka->speichern( $vorhanden['id'], $neu );
				if ( is_wp_error( $id ) ) {
					/* translators: 1: Zeilennummer, 2: Fehlermeldung */
					$ergebnis['fehler'][ $nr ] = sprintf( __( 'Zeile %1$d: %2$s', 'hbaes-fcs-judo' ), $nr, $id->get_error_message() );
					continue;
				}
				$index[ $schluessel ] = $neu;
				++$ergebnis['aktualisiert'];
				continue;
			}
			$neu = array_merge(
				array(
					'geschlecht' => '',
					'aktiv'      => 1,
					'notiz'      => '',
				),
				array_filter( $daten, static fn( $w ) => null !== $w )
			);
			$id  = $probelauf ? 0 : $this->judoka->speichern( 0, $neu );
			if ( is_wp_error( $id ) ) {
				/* translators: 1: Zeilennummer, 2: Fehlermeldung */
				$ergebnis['fehler'][ $nr ] = sprintf( __( 'Zeile %1$d: %2$s', 'hbaes-fcs-judo' ), $nr, $id->get_error_message() );
				continue;
			}
			// Doppelte Zeilen in derselben Datei nicht zweimal anlegen.
			$index[ $schluessel ] = array_merge( $neu, array( 'id' => $id ) );
			++$ergebnis['neu'];
		}
		return $ergebnis;
	}

	/**
	 * Prüft und vereinheitlicht einen Datensatz. Fehlende optionale Felder sind null (= nicht ändern).
	 *
	 * @param array<string, string> $satz Datensatz.
	 * @return array{vorname:string, nachname:string, jahrgang:int, geschlecht:?string, aktiv:?int, notiz:?string}|WP_Error
	 */
	private static function normalisieren( array $satz ): array|WP_Error {
		$vorname  = sanitize_text_field( (string) ( $satz['vorname'] ?? '' ) );
		$nachname = sanitize_text_field( (string) ( $satz['nachname'] ?? '' ) );
		if ( '' === $vorname || '' === $nachname ) {
			return new WP_Error( 'name', __( 'Vor- und Nachname fehlen.', 'hbaes-fcs-judo' ) );
		}
		$jahrgang_text = trim( (string) ( $satz['jahrgang'] ?? '' ) );
		if ( '' !== $jahrgang_text && ( ! preg_match( '/^\d{4}$/', $jahrgang_text ) || ! Judoka::jahrgang_gueltig( (int) $jahrgang_text ) ) ) {
			/* translators: %s: Wert aus der Datei */
			return new WP_Error( 'jahrgang', sprintf( __( 'Ungültiger Jahrgang „%s“.', 'hbaes-fcs-judo' ), $jahrgang_text ) );
		}

		// Leere Zellen bedeuten „nicht ändern“ (null), bei neuen Judoka gelten die Standardwerte.
		$geschlecht = null;
		if ( isset( $satz['geschlecht'] ) && '' !== trim( $satz['geschlecht'] ) ) {
			$g          = mb_strtolower( trim( $satz['geschlecht'] ) );
			$geschlecht = match ( true ) {
				in_array( $g, array( 'w', 'weiblich', 'f', 'female', 'mädchen', 'frau' ), true ) => 'w',
				in_array( $g, array( 'm', 'männlich', 'maennlich', 'male', 'junge', 'mann' ), true ) => 'm',
				in_array( $g, array( 'd', 'divers', 'diverse', 'x' ), true ) => 'd',
				default                                                     => false,
			};
			if ( false === $geschlecht ) {
				/* translators: %s: Wert aus der Datei */
				return new WP_Error( 'geschlecht', sprintf( __( 'Unbekanntes Geschlecht „%s“ (erlaubt: w, m, d).', 'hbaes-fcs-judo' ), $satz['geschlecht'] ) );
			}
		}

		$aktiv = null;
		if ( isset( $satz['aktiv'] ) && '' !== trim( $satz['aktiv'] ) ) {
			$a     = mb_strtolower( trim( $satz['aktiv'] ) );
			$aktiv = match ( true ) {
				in_array( $a, array( '1', 'ja', 'j', 'x', 'true', 'wahr', 'yes', 'y', 'aktiv' ), true )            => 1,
				in_array( $a, array( '0', 'nein', 'n', 'false', 'falsch', 'no', 'inaktiv', '-' ), true )           => 0,
				default                                                                                           => -1,
			};
			if ( -1 === $aktiv ) {
				/* translators: %s: Wert aus der Datei */
				return new WP_Error( 'aktiv', sprintf( __( 'Unbekannter Wert für „Aktiv“: „%s“ (erlaubt: ja/nein, 1/0).', 'hbaes-fcs-judo' ), $satz['aktiv'] ) );
			}
		}

		return array(
			'vorname'    => $vorname,
			'nachname'   => $nachname,
			'jahrgang'   => (int) $jahrgang_text,
			'geschlecht' => $geschlecht,
			'aktiv'      => $aktiv,
			'notiz'      => isset( $satz['notiz'] ) && '' !== trim( $satz['notiz'] ) ? sanitize_text_field( $satz['notiz'] ) : null,
		);
	}

	/**
	 * Abgleichsschlüssel (ohne Groß-/Kleinschreibung und Leerzeichen am Rand).
	 *
	 * @param string $vorname  Vorname.
	 * @param string $nachname Nachname.
	 * @param int    $jahrgang Jahrgang.
	 * @return string
	 */
	private static function schluessel( string $vorname, string $nachname, int $jahrgang ): string {
		return mb_strtolower( trim( $vorname ) ) . '|' . mb_strtolower( trim( $nachname ) ) . '|' . $jahrgang;
	}

	/**
	 * Haben zwei Datensätze dieselben Werte?
	 *
	 * @param array<string, mixed> $a Alt.
	 * @param array<string, mixed> $b Neu.
	 * @return bool
	 */
	private static function gleich( array $a, array $b ): bool {
		foreach ( array( 'vorname', 'nachname', 'jahrgang', 'geschlecht', 'aktiv', 'notiz' ) as $feld ) {
			if ( (string) ( $a[ $feld ] ?? '' ) !== (string) ( $b[ $feld ] ?? '' ) ) {
				return false;
			}
		}
		return true;
	}
}
