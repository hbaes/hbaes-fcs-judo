<?php
/**
 * Schreibt Tabellen als CSV oder XLSX.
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
 * Gemeinsamer Schreiber für den Export der Judoka und der Ergebnisse (ohne Bibliotheken).
 */
final class Tabellendatei {

	/** MIME-Typen der Formate. */
	public const MIME = array(
		'csv'  => 'text/csv; charset=utf-8',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
	);

	/**
	 * CSV mit Semikolon und UTF-8-BOM (öffnet in deutschem Excel direkt richtig).
	 *
	 * @param string[]                 $kopf   Überschriften.
	 * @param array<int, array<mixed>> $zeilen Zeilen.
	 * @return string
	 */
	public static function csv( array $kopf, array $zeilen ): string {
		$puffer = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Speicherpuffer, keine Datei.
		fputcsv( $puffer, $kopf, ';', '"', '' );
		foreach ( $zeilen as $z ) {
			fputcsv( $puffer, array_map( array( self::class, 'formel_entschaerfen' ), array_values( $z ) ), ';', '"', '' );
		}
		rewind( $puffer );
		$inhalt = (string) stream_get_contents( $puffer );
		fclose( $puffer ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://temp.
		return "\xEF\xBB\xBF" . $inhalt;
	}

	/**
	 * Verhindert, dass Tabellenprogramme Zellen als Formel ausführen (CSV-Injection). Gewichtsklassen wie „-40 kg“ sind
	 * harmlos und bleiben unverändert.
	 *
	 * @param mixed $wert Zellwert.
	 * @return string
	 */
	private static function formel_entschaerfen( mixed $wert ): string {
		$text = $wert instanceof \DateTimeInterface ? $wert->format( 'Y-m-d' ) : (string) $wert;
		if ( preg_match( '/^[+-]\d{1,3}([.,]\d)? ?kg$/Di', $text ) ) {
			return $text;
		}
		return ( '' !== $text && in_array( $text[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) ? "'" . $text : $text;
	}

	/**
	 * Minimale XLSX-Datei (ein Blatt, Inline-Strings, fette und fixierte Kopfzeile mit Filtern). Ganzzahlen und
	 * DateTimeInterface werden als Zahl bzw. Datum gespeichert, alles andere als Text.
	 *
	 * @param string[]                 $kopfzeile Überschriften.
	 * @param array<int, array<mixed>> $zeilen    Zeilen.
	 * @param string                   $blattname Name des Blatts (ohne Sonderzeichen).
	 * @param int[]                    $breiten   Spaltenbreiten.
	 * @return string|WP_Error
	 */
	public static function xlsx( array $kopfzeile, array $zeilen, string $blattname, array $breiten ): string|WP_Error {
		$esc   = static fn( $t ) => htmlspecialchars( (string) $t, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
		$zelle = static function ( int $spalte, int $zeile, mixed $wert, bool $kopf = false ) use ( $esc ): string {
			$ref = self::spaltenname( $spalte ) . $zeile;
			if ( $wert instanceof \DateTimeInterface ) {
				// Excel zählt Tage ab dem 30.12.1899.
				$tage = (int) round( ( gmmktime( 0, 0, 0, (int) $wert->format( 'n' ), (int) $wert->format( 'j' ), (int) $wert->format( 'Y' ) ) - gmmktime( 0, 0, 0, 12, 30, 1899 ) ) / DAY_IN_SECONDS );
				return '<c r="' . $ref . '" s="2"><v>' . $tage . '</v></c>';
			}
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
		foreach ( array_values( $kopfzeile ) as $i => $spalte ) {
			$kopf .= $zelle( $i, 1, $spalte, true );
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

		$spalten = '';
		foreach ( array_values( $breiten ) as $i => $breite ) {
			$spalten .= '<col min="' . ( $i + 1 ) . '" max="' . ( $i + 1 ) . '" width="' . (int) $breite . '" customWidth="1"/>';
		}
		$bereich = 'A1:' . self::spaltenname( count( $kopfzeile ) - 1 ) . ( count( $zeilen ) + 1 );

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
				. '<sheets><sheet name="' . $esc( $blattname ) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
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
				. '<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="14" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
				. '</styleSheet>',
			'xl/worksheets/sheet1.xml'   => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
				. '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
				. '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
				. '<cols>' . $spalten . '</cols>'
				. '<sheetData>' . $blatt . '</sheetData><autoFilter ref="' . $bereich . '"/></worksheet>',
		);

		$pfad = wp_tempnam( 'hbaes-fcsjudo-export.xlsx' );
		$zip  = new ZipArchive();
		if ( true !== $zip->open( $pfad, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $pfad );
			return new WP_Error( 'xlsx', __( 'Die XLSX-Datei konnte nicht erzeugt werden.', 'hbaes-fcs-judo' ) );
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
	 * Entfernt in XML unzulässige Steuerzeichen.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function xml_saeubern( string $text ): string {
		return (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $text );
	}
}
