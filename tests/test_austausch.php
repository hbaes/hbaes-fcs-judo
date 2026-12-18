<?php
require __DIR__ . '/bootstrap.php';

use Hbaes\FcsTurnierkalender\JudokaAustausch;
use Hbaes\FcsTurnierkalender\Plugin;

$p = Plugin::instanz();
$a = $p->judoka_austausch;

/**
 * Nur Testdatensätze (Nachname tktest_…) aus gelesenen Sätzen.
 *
 * @param array<int, array<string, string>> $saetze Sätze.
 * @return array<int, array<string, string>>
 */
function tk_nur_test( array $saetze ): array {
	return array_filter( $saetze, static fn( $s ) => str_starts_with( (string) ( $s['nachname'] ?? '' ), TK_PRAEFIX ) );
}

/**
 * Sucht einen Testjudoka nach Vorname.
 *
 * @param string $vorname Vorname.
 * @return array<string, mixed>|null
 */
function tk_judoka_nach_vorname( string $vorname ): ?array {
	foreach ( Plugin::instanz()->judoka->liste() as $j ) {
		if ( $vorname === $j['vorname'] && str_starts_with( $j['nachname'], TK_PRAEFIX ) ) {
			return $j;
		}
	}
	return null;
}

// Ausgangsdaten.
$lea = tk_judoka( 'Lea', 'Alpha', 2014 );
$max = tk_judoka( 'Max', 'Müller', 2013 );
$ida = tk_judoka( 'Ida', 'Ö-Test', 2012 );
$p->judoka->speichern(
	$lea,
	array_merge(
		$p->judoka->holen( $lea ),
		array(
			'geschlecht' => 'w',
			'notiz'      => '=SUMME(1;2)',
		)
	)
);
$p->judoka->speichern(
	$ida,
	array_merge(
		$p->judoka->holen( $ida ),
		array(
			'aktiv' => 0,
			'notiz' => 'Zeile mit "Anführungszeichen"; und Semikolon',
		)
	)
);

// Rundlauf je Format: exportieren, lesen, unverändert wieder importieren.
foreach ( JudokaAustausch::FORMATE as $format ) {
	$datei = $a->exportieren( $format );
	tk_pruefen( ! is_wp_error( $datei ) && str_ends_with( $datei['dateiname'], '.' . $format ), "Export $format erzeugt" );
	tk_pruefen( JudokaAustausch::format_erkennen( 'x.bin', $datei['inhalt'] ) === $format || 'csv' === $format, "Format $format am Inhalt erkannt" );
	$saetze = JudokaAustausch::lesen( $datei['inhalt'], $format );
	tk_pruefen( ! is_wp_error( $saetze ), "Export $format wieder lesbar", is_wp_error( $saetze ) ? $saetze->get_error_message() : null );
	if ( is_wp_error( $saetze ) ) {
		continue;
	}
	$test = array_values( tk_nur_test( $saetze ) );
	tk_pruefen( 3 === count( $test ), "$format enthält die 3 Testjudoka", count( $test ) );
	$nach = array_column( $test, null, 'vorname' );
	tk_pruefen( '=SUMME(1;2)' === ( $nach['Lea']['notiz'] ?? '' ) && 'w' === ( $nach['Lea']['geschlecht'] ?? '' ) && '2014' === ( $nach['Lea']['jahrgang'] ?? '' ), "$format: Werte von Lea", $nach['Lea'] ?? null );
	tk_pruefen( TK_PRAEFIX . 'Ö-Test' === ( $nach['Ida']['nachname'] ?? '' ) && '0' === ( $nach['Ida']['aktiv'] ?? '' ) && str_contains( $nach['Ida']['notiz'] ?? '', '"Anführungszeichen"; und' ), "$format: Umlaute, Anführungszeichen, inaktiv", $nach['Ida'] ?? null );
	$e = $a->importieren( $test, true );
	tk_pruefen( 0 === $e['neu'] && 0 === $e['aktualisiert'] && 3 === $e['unveraendert'] && ! $e['fehler'], "$format: erneuter Import ändert nichts", $e );
}

// CSV-Details: BOM, Semikolon, Formel entschärft; nur aktive.
$csv = $a->exportieren( 'csv' )['inhalt'];
tk_pruefen( str_starts_with( $csv, "\xEF\xBB\xBF" ) && str_starts_with( substr( $csv, 3 ), 'ID;Vorname;Nachname' ), 'CSV mit BOM und Semikolon-Kopf' );
tk_pruefen( str_contains( $csv, "'=SUMME(1;2)" ), 'CSV entschärft Formeln mit vorangestelltem Apostroph' );
$aktive = array_column( tk_nur_test( JudokaAustausch::lesen( $a->exportieren( 'json', true )['inhalt'], 'json' ) ), 'vorname' );
tk_pruefen( ! in_array( 'Ida', $aktive, true ) && in_array( 'Lea', $aktive, true ), 'Export nur aktive' );
tk_pruefen( is_wp_error( $a->exportieren( 'pdf' ) ), 'Unbekanntes Exportformat wird abgelehnt' );

// CSV mit Komma, Windows-1252, anderen Spaltennamen und Reihenfolge; Probelauf speichert nichts.
$fremd  = mb_convert_encoding( "Name,Vorname,Geburtsjahr,Gender,Status,Bemerkung\r\n" . TK_PRAEFIX . "Jäger,Jan,2015,männlich,ja,neu\r\n\r\n" . TK_PRAEFIX . 'Alpha,Lea,2014,,,geändert' . "\r\n", 'Windows-1252', 'UTF-8' );
$saetze = JudokaAustausch::lesen( $fremd, 'csv' );
tk_pruefen( ! is_wp_error( $saetze ) && 2 === count( $saetze ), 'Fremde CSV (Komma, Windows-1252, Aliasnamen) gelesen', $saetze );
$e = $a->importieren( $saetze, true );
tk_pruefen( 1 === $e['neu'] && 1 === $e['aktualisiert'], 'Probelauf zählt neu und aktualisiert', $e );
tk_pruefen( null === tk_judoka_nach_vorname( 'Jan' ) && '=SUMME(1;2)' === $p->judoka->holen( $lea )['notiz'], 'Probelauf speichert nichts' );
$e   = $a->importieren( $saetze );
$jan = tk_judoka_nach_vorname( 'Jan' );
tk_pruefen( 1 === $e['neu'] && 1 === $e['aktualisiert'] && $jan && TK_PRAEFIX . 'Jäger' === $jan['nachname'] && 'm' === $jan['geschlecht'] && 2015 === $jan['jahrgang'], 'Import legt an (Umlaut aus Windows-1252)', $jan );
$lea_neu = $p->judoka->holen( $lea );
tk_pruefen( 'geändert' === $lea_neu['notiz'] && 'w' === $lea_neu['geschlecht'] && 1 === $lea_neu['aktiv'], 'Import aktualisiert, leere Zellen ändern nichts', $lea_neu );

// Abgleich ohne Jahrgang (eindeutiger Name), doppelte Zeilen, Groß-/Kleinschreibung.
$json = wp_json_encode(
	array(
		array(
			'vorname'  => 'max',
			'nachname' => TK_PRAEFIX . 'MÜLLER',
			'aktiv'    => false,
		),
		array(
			'Vorname'  => 'Neo',
			'Nachname' => TK_PRAEFIX . 'Neu',
			'Jahrgang' => 2016,
		),
		array(
			'Vorname'  => 'Neo',
			'Nachname' => TK_PRAEFIX . 'Neu',
			'Jahrgang' => 2016,
		),
	)
);
$e    = $a->importieren( JudokaAustausch::lesen( $json, 'json' ) );
tk_pruefen( 1 === $e['neu'] && 1 === $e['aktualisiert'] && 1 === $e['unveraendert'], 'Abgleich ohne Jahrgang, doppelte Zeile nur einmal', $e );
$max_neu = $p->judoka->holen( $max );
tk_pruefen( 0 === $max_neu['aktiv'] && 2013 === $max_neu['jahrgang'], 'Treffer über Namen behält Jahrgang, setzt inaktiv', $max_neu );

// Fehlerhafte Zeilen mit Zeilennummer.
$csv = "Vorname;Nachname;Jahrgang;Geschlecht;Aktiv\nOhne;;2014;;\nJo;" . TK_PRAEFIX . "J;abc;;\nKai;" . TK_PRAEFIX . "K;2014;q;\nUli;" . TK_PRAEFIX . "U;2014;;vielleicht\nGut;" . TK_PRAEFIX . "G;1800;;\n";
$e   = $a->importieren( JudokaAustausch::lesen( $csv, 'csv' ), true );
tk_pruefen( 5 === count( $e['fehler'] ) && 0 === $e['neu'], 'Fünf fehlerhafte Zeilen', $e );
tk_pruefen( str_starts_with( $e['fehler'][2] ?? '', 'Zeile 2:' ) && str_starts_with( $e['fehler'][6] ?? '', 'Zeile 6:' ), 'Fehler mit Zeilennummer der Datei', $e['fehler'] );
tk_pruefen( is_wp_error( JudokaAustausch::lesen( "Name;Jahrgang\nx;2014", 'csv' ) ), 'Kopfzeile ohne Vorname wird abgelehnt' );
tk_pruefen( is_wp_error( JudokaAustausch::lesen( '', 'csv' ) ), 'Leere Datei wird abgelehnt' );
tk_pruefen( is_wp_error( JudokaAustausch::lesen( str_repeat( 'x', JudokaAustausch::MAX_BYTES + 1 ), 'csv' ) ), 'Zu große Datei wird abgelehnt' );
tk_pruefen( is_wp_error( JudokaAustausch::lesen( '{"a":1}', 'json' ) ), 'JSON ohne Liste wird abgelehnt' );
tk_pruefen( is_wp_error( JudokaAustausch::lesen( 'kein json', 'json' ) ), 'Ungültiges JSON wird abgelehnt' );
tk_pruefen( is_wp_error( JudokaAustausch::lesen( "a;b\n1;2", 'pdf' ) ), 'Unbekanntes Importformat wird abgelehnt' );

// XML: Schutz gegen DOCTYPE/Entities, freie Element- und Wurzelnamen.
$boese = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "aaaa">]><liste><judoka><vorname>&a;</vorname><nachname>x</nachname></judoka></liste>';
tk_pruefen( is_wp_error( JudokaAustausch::lesen( $boese, 'xml' ) ), 'XML mit DOCTYPE wird abgelehnt' );
tk_pruefen( is_wp_error( JudokaAustausch::lesen( '<a><b>', 'xml' ) ), 'Ungültiges XML wird abgelehnt' );
$xml    = '<?xml version="1.0"?><daten><eintrag><Vorname>Eva</Vorname><Nachname>' . TK_PRAEFIX . 'Xml</Nachname><Geschlecht>weiblich</Geschlecht><Aktiv>nein</Aktiv></eintrag></daten>';
$saetze = JudokaAustausch::lesen( $xml, 'xml' );
tk_pruefen(
	! is_wp_error( $saetze ) && 'w' === ( function () use ( $a, $saetze ) {
		$a->importieren( $saetze );
		return tk_judoka_nach_vorname( 'Eva' )['geschlecht'] ?? '';
	} )(),
	'XML mit anderen Element- und Wurzelnamen importiert'
);

// XLSX wie aus Excel: shared strings, Zahlen als 2014.0, übersprungene Zellen, Blatt mit anderem Namen.
$geteilt = array( 'Vorname', 'Nachname', 'Jahrgang', 'Notiz', 'Tom', TK_PRAEFIX . 'Excel' );
$si      = implode( '', array_map( static fn( $t ) => '<si><t>' . htmlspecialchars( $t, ENT_XML1 ) . '</t></si>', $geteilt ) );
$teile   = array(
	'[Content_Types].xml'        => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
	'xl/workbook.xml'            => '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Tabelle1" sheetId="1" r:id="rId7"/></sheets></workbook>',
	'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId7" Type="worksheet" Target="worksheets/blatt.xml"/></Relationships>',
	'xl/sharedStrings.xml'       => '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><r><t>Vor</t></r><r><t>name</t></r></si>' . substr( $si, strlen( '<si><t>Vorname</t></si>' ) ) . '</sst>',
	'xl/worksheets/blatt.xml'    => '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
		. '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="E1" t="s"><v>3</v></c></row>'
		. '<row r="3"><c r="A3" t="s"><v>4</v></c><c r="B3" t="s"><v>5</v></c><c r="C3"><v>2014.0</v></c><c r="E3" t="inlineStr"><is><t>Excel-Notiz</t></is></c></row>'
		. '</sheetData></worksheet>',
);
$pfad    = wp_tempnam( 'tk.xlsx' );
$zip     = new ZipArchive();
$zip->open( $pfad, ZipArchive::CREATE | ZipArchive::OVERWRITE );
foreach ( $teile as $name => $inhalt ) {
	$zip->addFromString( $name, $inhalt );
}
$zip->close();
$roh = file_get_contents( $pfad ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Temp-Datei.
wp_delete_file( $pfad );
tk_pruefen( 'xlsx' === JudokaAustausch::format_erkennen( 'Liste.XLSX', $roh ), 'XLSX an der Endung erkannt' );
$saetze = JudokaAustausch::lesen( $roh, 'xlsx' );
tk_pruefen( ! is_wp_error( $saetze ) && array( 3 ) === array_keys( $saetze ), 'Excel-XLSX gelesen, Zeilennummer 3', $saetze );
$s = is_array( $saetze ) ? ( $saetze[3] ?? array() ) : array();
tk_pruefen( 'Tom' === ( $s['vorname'] ?? '' ) && '2014' === ( $s['jahrgang'] ?? '' ) && 'Excel-Notiz' === ( $s['notiz'] ?? '' ), 'Formatierter Kopf, Zahl 2014.0, Lücke in Spalte D', $s );
tk_pruefen( is_wp_error( JudokaAustausch::lesen( "PK\x03\x04kaputt", 'xlsx' ) ), 'Kaputte XLSX wird abgelehnt' );

tk_ende();
