<?php
/**
 * Export und Import der Judoka-Stammliste (CSV, XLSX, JSON, XML).
 *
 * @package HbaesFcsTurnierkalender
 */

namespace Hbaes\FcsTurnierkalender;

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
		'csv'  => 'text/csv; charset=utf-8',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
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
			return new WP_Error( 'format', __( 'Unbekanntes Format.', 'hbaes-fcs-turnierkalender' ) );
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
		$inhalt = match ( $format ) {
			'csv'  => self::csv_schreiben( $zeilen ),
			'xlsx' => self::xlsx_schreiben( $zeilen ),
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
	 * CSV mit Semikolon und UTF-8-BOM (öffnet in deutschem Excel direkt richtig).
	 *
	 * @param array<int, array<string, mixed>> $zeilen Zeilen.
	 * @return string
	 */
	private static function csv_schreiben( array $zeilen ): string {
		$puffer = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Speicherpuffer, keine Datei.
		fputcsv( $puffer, array_map( array( self::class, 'kopf_text' ), self::SPALTEN ), ';', '"', '' );
		foreach ( $zeilen as $z ) {
			fputcsv( $puffer, array_map( array( self::class, 'formel_entschaerfen' ), array_values( $z ) ), ';', '"', '' );
		}
		rewind( $puffer );
		$inhalt = (string) stream_get_contents( $puffer );
		fclose( $puffer ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://temp.
		return "\xEF\xBB\xBF" . $inhalt;
	}

	/**
	 * Verhindert, dass Tabellenprogramme Zellen als Formel ausführen (CSV-Injection).
	 *
	 * @param mixed $wert Zellwert.
	 * @return string
	 */
	private static function formel_entschaerfen( mixed $wert ): string {
		$text = (string) $wert;
		return ( '' !== $text && in_array( $text[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) ? "'" . $text : $text;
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
				'quelle'     => 'hbaes-fcs-turnierkalender',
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
	 * Minimale XLSX-Datei (ein Blatt, Inline-Strings, fette Kopfzeile, fixierte erste Zeile).
	 *
	 * @param array<int, array<string, mixed>> $zeilen Zeilen.
	 * @return string|WP_Error
	 */
	private static function xlsx_schreiben( array $zeilen ): string|WP_Error {
		$esc   = static fn( $t ) => htmlspecialchars( (string) $t, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
		$zelle = static function ( int $spalte, int $zeile, mixed $wert, bool $kopf = false ) use ( $esc ): string {
			$ref  = self::spaltenname( $spalte ) . $zeile;
			$stil = $kopf ? ' s="1"' : '';
			$zahl = ! $kopf && is_int( $wert );
			$text = (string) $wert;
			if ( '' === $text ) {
				return '';
			}
			return $zahl
				? '<c r="' . $ref . '"' . $stil . '><v>' . $text . '</v></c>'
				: '<c r="' . $ref . '" t="inlineStr"' . $stil . '><is><t xml:space="preserve">' . $esc( self::xml_saeubern( $text ) ) . '</t></is></c>';
		};

		$blatt = '';
		$kopf  = '';
		foreach ( self::SPALTEN as $i => $spalte ) {
			$kopf .= $zelle( $i, 1, self::kopf_text( $spalte ), true );
		}
		$blatt .= '<row r="1">' . $kopf . '</row>';
		foreach ( $zeilen as $n => $z ) {
			$nr     = $n + 2;
			$blatt .= '<row r="' . $nr . '">';
			foreach ( array_values( $z ) as $i => $wert ) {
				$blatt .= $zelle( $i, $nr, $wert );
			}
			$blatt .= '</row>';
		}

		$dateien = array(
			'[Content_Types].xml'        => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
				. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
				. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
				. '<Default Extension="xml" ContentType="application/xml"/>'
				. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
				. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
				. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
				. '</Types>',
			'_rels/.rels'                => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
				. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
				. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
				. '</Relationships>',
			'xl/workbook.xml'            => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
				. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
				. '<sheets><sheet name="Judoka" sheetId="1" r:id="rId1"/></sheets></workbook>',
			'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
				. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
				. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
				. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
				. '</Relationships>',
			'xl/styles.xml'              => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
				. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
				. '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
				. '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
				. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
				. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
				. '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
				. '</styleSheet>',
			'xl/worksheets/sheet1.xml'   => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
				. '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
				. '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
				. '<cols><col min="1" max="1" width="6" customWidth="1"/><col min="2" max="3" width="18" customWidth="1"/><col min="4" max="6" width="11" customWidth="1"/><col min="7" max="7" width="30" customWidth="1"/></cols>'
				. '<sheetData>' . $blatt . '</sheetData></worksheet>',
		);

		$pfad = wp_tempnam( 'hbaes-fcstk-export.xlsx' );
		$zip  = new ZipArchive();
		if ( true !== $zip->open( $pfad, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $pfad );
			return new WP_Error( 'xlsx', __( 'Die XLSX-Datei konnte nicht erzeugt werden.', 'hbaes-fcs-turnierkalender' ) );
		}
		foreach ( $dateien as $name => $inhalt ) {
			$zip->addFromString( $name, $inhalt );
		}
		$zip->close();
		$inhalt = (string) file_get_contents( $pfad ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Temp-Datei.
		wp_delete_file( $pfad );
		return $inhalt;
	}

	/**
	 * Spaltenbuchstaben aus 0-basiertem Index (0 = A, 26 = AA).
	 *
	 * @param int $index Index.
	 * @return string
	 */
	private static function spaltenname( int $index ): string {
		$name = '';
		for ( $n = $index + 1; $n > 0; $n = intdiv( $n - 1, 26 ) ) {
			$name = chr( 65 + ( $n - 1 ) % 26 ) . $name;
		}
		return $name;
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

	/**
	 * Entfernt in XML unzulässige Steuerzeichen.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function xml_saeubern( string $text ): string {
		return (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $text );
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
			return new WP_Error( 'groesse', __( 'Die Datei ist zu groß (höchstens 2 MB).', 'hbaes-fcs-turnierkalender' ) );
		}
		if ( '' === trim( $inhalt ) ) {
			return new WP_Error( 'leer', __( 'Die Datei ist leer.', 'hbaes-fcs-turnierkalender' ) );
		}
		$saetze = match ( $format ) {
			'csv'   => self::tabelle_zu_saetzen( self::csv_lesen( $inhalt ) ),
			'xlsx'  => self::xlsx_lesen( $inhalt ),
			'json'  => self::json_lesen( $inhalt ),
			'xml'   => self::xml_lesen( $inhalt ),
			default => new WP_Error( 'format', __( 'Unbekanntes Format. Erlaubt sind CSV, XLSX, JSON und XML.', 'hbaes-fcs-turnierkalender' ) ),
		};
		if ( is_wp_error( $saetze ) ) {
			return $saetze;
		}
		if ( count( $saetze ) > self::MAX_ZEILEN ) {
			/* translators: %d: Höchstzahl Zeilen */
			return new WP_Error( 'zeilen', sprintf( __( 'Die Datei hat zu viele Zeilen (höchstens %d).', 'hbaes-fcs-turnierkalender' ), self::MAX_ZEILEN ) );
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
		$fehler = new WP_Error( 'xlsx', __( 'Die XLSX-Datei konnte nicht gelesen werden.', 'hbaes-fcs-turnierkalender' ) );
		$pfad   = wp_tempnam( 'hbaes-fcstk-import.xlsx' );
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
					return new WP_Error( 'kopf', __( 'Die erste Zeile muss die Spalten „Vorname“ und „Nachname“ enthalten.', 'hbaes-fcs-turnierkalender' ) );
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
			return new WP_Error( 'leer', __( 'Die Datei enthält keine Daten.', 'hbaes-fcs-turnierkalender' ) );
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
			return new WP_Error( 'json', __( 'Die JSON-Datei muss eine Liste oder ein Objekt mit „judoka“ enthalten.', 'hbaes-fcs-turnierkalender' ) );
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
			return new WP_Error( 'xml', __( 'XML-Dateien mit DOCTYPE oder Entities werden nicht angenommen.', 'hbaes-fcs-turnierkalender' ) );
		}
		$xml = simplexml_load_string( $inhalt, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		if ( false === $xml ) {
			return new WP_Error( 'xml', __( 'Die XML-Datei ist nicht gültig.', 'hbaes-fcs-turnierkalender' ) );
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
				$ergebnis['fehler'][ $nr ] = sprintf( __( 'Zeile %1$d: %2$s', 'hbaes-fcs-turnierkalender' ), $nr, $daten->get_error_message() );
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
					$ergebnis['fehler'][ $nr ] = sprintf( __( 'Zeile %1$d: %2$s', 'hbaes-fcs-turnierkalender' ), $nr, $id->get_error_message() );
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
				$ergebnis['fehler'][ $nr ] = sprintf( __( 'Zeile %1$d: %2$s', 'hbaes-fcs-turnierkalender' ), $nr, $id->get_error_message() );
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
			return new WP_Error( 'name', __( 'Vor- und Nachname fehlen.', 'hbaes-fcs-turnierkalender' ) );
		}
		$jahrgang_text = trim( (string) ( $satz['jahrgang'] ?? '' ) );
		if ( '' !== $jahrgang_text && ( ! preg_match( '/^\d{4}$/', $jahrgang_text ) || ! Judoka::jahrgang_gueltig( (int) $jahrgang_text ) ) ) {
			/* translators: %s: Wert aus der Datei */
			return new WP_Error( 'jahrgang', sprintf( __( 'Ungültiger Jahrgang „%s“.', 'hbaes-fcs-turnierkalender' ), $jahrgang_text ) );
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
				return new WP_Error( 'geschlecht', sprintf( __( 'Unbekanntes Geschlecht „%s“ (erlaubt: w, m, d).', 'hbaes-fcs-turnierkalender' ), $satz['geschlecht'] ) );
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
				return new WP_Error( 'aktiv', sprintf( __( 'Unbekannter Wert für „Aktiv“: „%s“ (erlaubt: ja/nein, 1/0).', 'hbaes-fcs-turnierkalender' ), $satz['aktiv'] ) );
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
