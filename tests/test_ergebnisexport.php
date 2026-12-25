<?php
require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\ErgebnisExport;
use Hbaes\FcsJudo\Plugin;
use Hbaes\FcsJudo\Tabellendatei;

$p = Plugin::instanz();
$x = $p->ergebnis_export;

/**
 * Liest eine Export-CSV als Liste von Zeilen (Spaltenname => Wert).
 *
 * @param string $inhalt CSV mit BOM.
 * @return array<int, array<string, string>>
 */
function tk_csv( string $inhalt ): array {
	$zeilen = array_map( static fn( $z ) => str_getcsv( $z, ';', '"', '' ), explode( "\n", trim( substr( $inhalt, 3 ) ) ) );
	$kopf   = array_shift( $zeilen );
	return array_map( static fn( $z ) => array_combine( $kopf, $z ), $zeilen );
}

$lea = tk_judoka( 'Lea', 'Alpha', 2014 );
$max = tk_judoka( 'Max', '=1+1', 0 );
$t1  = tk_turnier(
	'Pokal; "Nord" & Süd',
	'2001-03-14',
	array(
		'art'   => 'pokal',
		'ende'  => '2001-03-15',
		'ort'   => 'Pfaffenhofen',
		'notiz' => 'Interne Notiz',
	)
);
$p->ergebnisse->setzen(
	$t1,
	array(
		array(
			'judoka_id'      => $max,
			'gewichtsklasse' => '+66 kg',
			'platz'          => 0,
			'niederlagen'    => 2,
		),
		array(
			'judoka_id'      => $lea,
			'altersklasse'   => 'U13',
			'gewichtsklasse' => '-40 kg',
			'platz'          => 1,
			'siege'          => 3,
			'bemerkung'      => 'Geheime Bemerkung',
		),
	)
);
$p->turniere->fotoeltern_setzen( $t1, array( array( 'name' => 'Fotomama Fiona' ) ) );
$p->turniere->trainer_setzen( $t1, array( tk_benutzer( 'anna', 'Annatrainerin', 'Geheimnachname' ) ) );
$start = array( array( 'judoka_id' => $lea ) );
$p->ergebnisse->setzen( tk_turnier( 'Folgejahr', '2002-01-01' ), $start );
$p->ergebnisse->setzen( tk_turnier( 'Abgesagt', '2001-05-05', array( 'status' => 'abgesagt' ) ), $start );

// CSV einer Saison.
$datei = $x->exportieren( 'csv', 2001 );
tk_pruefen( ! is_wp_error( $datei ) && 'judo-ergebnisse-2001.csv' === $datei['dateiname'], 'CSV erzeugt' );
$zeilen = tk_csv( $datei['inhalt'] );
tk_pruefen( str_starts_with( $datei['inhalt'], "\xEF\xBB\xBF" ) && array_keys( ErgebnisExport::SPALTEN ) === array_keys( $zeilen[0] ), 'BOM und Spalten' );
tk_pruefen( 2 === count( $zeilen ), 'Eine Zeile je Teilnahme, ohne abgesagte und andere Saisons', count( $zeilen ) );
$soll = array(
	'Saison'         => '2001',
	'Beginn'         => '2001-03-14',
	'Ende'           => '2001-03-15',
	'Turnier'        => TK_PRAEFIX . 'Pokal; "Nord" & Süd',
	'Art'            => 'Pokalturnier',
	'Ort'            => 'Pfaffenhofen',
	'Nachname'       => TK_PRAEFIX . 'Alpha',
	'Vorname'        => 'Lea',
	'Jahrgang'       => '2014',
	'Altersklasse'   => 'U13',
	'Gewichtsklasse' => '-40 kg',
	'Platz'          => '1',
	'Siege'          => '3',
	'Niederlagen'    => '0',
	'Wettbewerb'     => 'Einzel',
	'Mannschaft'     => '',
);
tk_pruefen( $soll === $zeilen[0], 'Werte der Zeile, Platzierte zuerst', $zeilen[0] );
tk_pruefen( '' === $zeilen[1]['Platz'] && '' === $zeilen[1]['Jahrgang'] && '+66 kg' === $zeilen[1]['Gewichtsklasse'], 'Ohne Platz und Jahrgang leer', $zeilen[1] );
foreach ( array( 'Interne Notiz', 'Geheime Bemerkung', 'Fotomama', 'Annatrainerin' ) as $wort ) {
	tk_pruefen( ! str_contains( $datei['inhalt'], $wort ), 'Nicht im Export: ' . $wort );
}

// Formeln im CSV.
$csv = Tabellendatei::csv( array( 'A' ), array( array( '=1+1' ), array( '-40 kg' ), array( '-2+3' ), array( "-40 kg\n=1" ), array( '@x' ) ) );
tk_pruefen( str_contains( $csv, "'=1+1" ) && str_contains( $csv, "'-2+3" ) && str_contains( $csv, "'@x" ) && str_contains( $csv, "'-40 kg\n=1" ), 'Formeln entschärft', $csv );

// Alle Saisons.
$alle = array_filter( tk_csv( $x->exportieren( 'csv' )['inhalt'] ), static fn( $z ) => str_starts_with( $z['Turnier'], TK_PRAEFIX ) );
tk_pruefen( array( '2001', '2001', '2002' ) === array_column( $alle, 'Saison' ), 'Alle Saisons, nach Termin sortiert', array_column( $alle, 'Saison' ) );

// XLSX: gültiges XML, Datum und Zahlen als Zahl, Filter über alle Zeilen.
$datei = $x->exportieren( 'xlsx', 2001 );
tk_pruefen( ! is_wp_error( $datei ) && 'judo-ergebnisse-2001.xlsx' === $datei['dateiname'], 'XLSX erzeugt' );
$pfad = wp_tempnam( 'tktest.xlsx' );
file_put_contents( $pfad, $datei['inhalt'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$zip = new ZipArchive();
$zip->open( $pfad );
$gueltig = true;
for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	$gueltig = $gueltig && false !== simplexml_load_string( $zip->getFromIndex( $i ) );
}
$blatt = $zip->getFromName( 'xl/worksheets/sheet1.xml' );
$mappe = $zip->getFromName( 'xl/workbook.xml' );
$zip->close();
wp_delete_file( $pfad );
tk_pruefen( $gueltig, 'Alle Teile sind gültiges XML' );
tk_pruefen( str_contains( $mappe, 'name="Ergebnisse"' ) && str_contains( $blatt, '<autoFilter ref="A1:P3"/>' ), 'Blattname und Filter' );
// 14.03.2001 ist in Excel der Tag 36964.
tk_pruefen( str_contains( $blatt, '<c r="B2" s="2"><v>36964</v></c>' ) && str_contains( $blatt, '<c r="C2" s="2"><v>36965</v></c>' ), 'Datum als Datumswert' );
tk_pruefen( str_contains( $blatt, '<c r="L2"><v>1</v></c>' ) && ! str_contains( $blatt, 'r="L3"' ), 'Platz als Zahl, sonst leer' );
tk_pruefen( str_contains( $blatt, '&quot;Nord&quot; &amp; Süd' ) && ! str_contains( $blatt, '&amp;amp;' ), 'Sonderzeichen einmal maskiert' );

// Nach Art.
$datei = $x->exportieren( 'csv', 0, 'pokal' );
$namen = array_column( tk_csv( $datei['inhalt'] ), 'Turnier' );
tk_pruefen( 'judo-ergebnisse-alle-pokal.csv' === $datei['dateiname'] && in_array( TK_PRAEFIX . 'Pokal; "Nord" & Süd', $namen, true ) && ! in_array( TK_PRAEFIX . 'Folgejahr', $namen, true ), 'Export nur einer Art', $namen );
tk_pruefen( 'leer' === $x->exportieren( 'csv', 2001, 'liga' )->get_error_code(), 'Art ohne Ergebnisse' );

// Fehler.
tk_pruefen( 'leer' === $x->exportieren( 'csv', 1999 )->get_error_code(), 'Saison ohne Ergebnisse' );
tk_pruefen( 'format' === $x->exportieren( 'pdf', 2001 )->get_error_code(), 'Unbekanntes Format' );

tk_ende();
