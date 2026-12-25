<?php
require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Admin\Turnierseite;
use Hbaes\FcsJudo\Ergebnisse;
use Hbaes\FcsJudo\Plugin;
use Hbaes\FcsJudo\Rechte;
use Hbaes\FcsJudo\Schema;

$p = Plugin::instanz();
$e = $p->ergebnisse;

tk_pruefen( Schema::VERSION === (int) get_option( Schema::OPTION ), 'Schema ist nachgezogen' );

$lea = tk_judoka( 'Lea', 'Alpha' );
$max = tk_judoka( 'Max', 'Beta' );
$ida = tk_judoka( 'Ida', 'Delta' );
$t   = tk_turnier( 'Teamtag', '2001-04-04' );

/**
 * Eingabezeile eines Kämpfers.
 *
 * @param int $judoka      Judoka.
 * @param int $siege       Siege.
 * @param int $niederlagen Niederlagen.
 * @return array<string, mixed>
 */
function tk_kaempfer( int $judoka, int $siege = 0, int $niederlagen = 0 ): array {
	return array(
		'judoka_id'      => $judoka,
		'gewichtsklasse' => '-40 kg',
		'siege'          => $siege,
		'niederlagen'    => $niederlagen,
	);
}

$teams = array(
	array(
		'name'         => 'FCS "Zwei" & Co',
		'altersklasse' => 'U15',
		'judoka'       => array( tk_kaempfer( $ida, 0, 2 ) ),
	),
	array(
		'name'         => 'FCS Eins',
		'altersklasse' => 'U13',
		'platz'        => 1,
		'siege'        => 3,
		'niederlagen'  => 1,
		// Doppelt, leer und unbekannt werden übersprungen.
		'judoka'       => array( tk_kaempfer( $max, 2, 1 ), tk_kaempfer( $lea, 3 ), tk_kaempfer( $lea, 9 ), tk_kaempfer( 0 ), tk_kaempfer( 99999999 ), 'kaputt' ),
	),
	array(
		'name'   => '',
		'judoka' => array( tk_kaempfer( 0 ) ),
	),
	array( 'judoka' => array( tk_kaempfer( $lea ) ) ),
	array(
		'name'   => 'Ohne Kämpfer',
		'platz'  => 500,
		'judoka' => 'kaputt',
	),
);
tk_pruefen( 4 === $e->mannschaften_setzen( $t, $teams ), 'Leere Mannschaft übersprungen' );
$liste = $e->mannschaften( $t );
tk_pruefen( 'FCS Eins' === $liste[0]['name'] && 1 === $liste[0]['platz'] && 3 === $liste[0]['siege'] && 1 === $liste[0]['niederlagen'], 'Mannschaft gelesen, Platzierte zuerst', $liste[0] );
tk_pruefen( array( $lea, $max ) === array_column( $liste[0]['judoka'], 'judoka_id' ) && 3 === $liste[0]['judoka'][0]['siege'], 'Kämpfer nur einmal, nach Name', $liste[0]['judoka'] );
tk_pruefen( 99 === $liste[1]['platz'] && array() === $liste[1]['judoka'], 'Platz begrenzt, Mannschaft ohne Kämpfer erlaubt', $liste[1] );
tk_pruefen( in_array( 'Mannschaft', array_column( $liste, 'name' ), true ), 'Ohne Namen heißt sie „Mannschaft“' );

// Begegnungen: Bilanz wird gezählt, offene und leere Zeilen, 0:0 ist ein Unentschieden und ein Ergebnis.
$tb      = tk_turnier( 'Liga', '2001-05-05', array( 'status' => 'abgeschlossen' ) );
$paarung = static fn( $gegner, $a = '', $b = '' ) => array(
	'gegner'        => $gegner,
	'punkte'        => $a,
	'punkte_gegner' => $b,
);
$liga    = array(
	'name'          => 'Ligateam',
	'siege'         => 9,
	'niederlagen'   => 9,
	'unentschieden' => 9,
	'begegnungen'   => array( $paarung( 'JC "Süd" & Co', '5', '2' ), $paarung( 'TSV', '3', '3' ), $paarung( 'SV', '', '4' ), $paarung( 'Offen' ), $paarung( '' ), 'kaputt', $paarung( '', '1', '0' ) ),
);
$e->mannschaften_setzen( $tb, array( $liga ) );
$m = $e->mannschaften( $tb )[0];
tk_pruefen( array( 2, 1, 1 ) === array( $m['siege'], $m['unentschieden'], $m['niederlagen'] ), 'Bilanz aus Begegnungen statt Handeingabe', $m );
tk_pruefen( 5 === count( $m['begegnungen'] ) && null === $m['begegnungen'][3]['punkte'] && 0 === $m['begegnungen'][2]['punkte'] && 'Unbekannt' === $m['begegnungen'][4]['gegner'], 'Begegnungen gelesen, offene ohne Ergebnis', $m['begegnungen'] );
tk_pruefen( 'Begegnungen: 2 gewonnen, 1 unentschieden, 1 verloren' === Ergebnisse::bilanz_text( $m ), 'Bilanz als Text', Ergebnisse::bilanz_text( $m ) );
$mail = new ReflectionMethod( $p->pressemail, 'text' );
$text = $mail->invoke( $p->pressemail, $p->turniere->holen( $tb ) );
tk_pruefen( str_contains( $text, "\n  - gegen TSV 3:3\n" ) && str_contains( $text, "\n  - gegen Offen\n" ), 'E-Mail nennt Begegnungen', $text );
$GLOBALS['tk_einstellungen']['ergebnisse_oeffentlich'] = true;
$html = $p->frontend->html(
	array(
		'zeitraum' => 'alle',
		'anzahl'   => 100,
	)
);
$GLOBALS['tk_einstellungen']['ergebnisse_oeffentlich'] = false;
tk_pruefen( str_contains( $html, 'gegen JC &quot;Süd&quot; &amp; Co 5:2 · gegen TSV 3:3' ), 'Website nennt Begegnungen, escaped' );
$e->mannschaften_setzen( $tb, array( array( 'begegnungen' => array( $paarung( 'Nur Gegner' ) ) ) ) );
tk_pruefen( 1 === count( $e->mannschaften( $tb ) ) && ! $e->hat_ergebnis( $tb ), 'Offene Begegnung ist noch kein Ergebnis' );
$e->mannschaften_setzen( $tb, array( array( 'begegnungen' => array( $paarung( 'Null', '0', '0' ) ) ) ) );
tk_pruefen( $e->hat_ergebnis( $tb ), '0:0 ist ein Ergebnis' );
$e->mannschaften_setzen(
	$tb,
	array(
		array(
			'name'          => 'Hand',
			'siege'         => 1,
			'unentschieden' => 2,
			'begegnungen'   => array( $paarung( 'Offen' ) ),
		),
	)
);
$m = $e->mannschaften( $tb )[0];
tk_pruefen( array( 1, 2 ) === array( $m['siege'], $m['unentschieden'] ), 'Ohne Ergebnisse gelten die Summen von Hand', $m );
$e->mannschaften_setzen( $tb, array( $liga ) );

// Nur noch die beiden echten Mannschaften, dazu Einzel im selben Turnier.
$e->mannschaften_setzen( $t, array_slice( $teams, 0, 2 ) );
global $wpdb;
$waisen = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE mannschaft_id NOT IN ( SELECT id FROM %i )', Schema::tabelle( 'mannschaft_judoka' ), Schema::tabelle( 'mannschaften' ) ) );
tk_pruefen( 2 === count( $e->mannschaften( $t ) ) && 0 === $waisen, 'Speichern ersetzt, keine verwaisten Kämpfer', $waisen );
$einzel = tk_kaempfer( $lea, 1, 1 ) + array( 'platz' => 2 );
$e->setzen( $t, array( $einzel ) );
tk_pruefen( 2 === count( $e->mannschaften( $t ) ), 'Einzel speichern lässt Mannschaften stehen' );

$text = Ergebnisse::medaillen_text( $e->medaillen( array( $t ) )[ $t ] );
tk_pruefen( '1 Teilnehmer · 1× Silber · 2 Mannschaften (1× Gold)' === $text, 'Medaillentext mit Mannschaften', $text );
$t2 = tk_turnier( 'Nur Team', '2001-04-05' );
$e->mannschaften_setzen( $t2, array( array( 'name' => 'X' ) ) );
$text = Ergebnisse::medaillen_text( $e->medaillen( array( $t2 ) )[ $t2 ] );
tk_pruefen( '1 Mannschaft' === $text, 'Medaillentext nur Mannschaft', $text );

$historie = $e->fuer_judoka( $lea );
tk_pruefen( array( '', 'FCS Eins' ) === array_column( $historie, 'mannschaft' ) && 1 === $historie[1]['platz'], 'Turniere eines Judoka mit Mannschaft', $historie );

// Auswertung: Team-Medaille getrennt, eigene Kämpfe zählen, zwei Teilnahmen.
$z    = $p->auswertung->je_saison( $lea )[2001];
$soll = array(
	'teilnahmen'     => 2,
	'gold'           => 0,
	'silber'         => 1,
	'bronze'         => 0,
	'team_medaillen' => 1,
	'siege'          => 4,
	'niederlagen'    => 1,
);
tk_pruefen( $soll === $z, 'Auswertung mit Team-Medaille', $z );
tk_pruefen( 0 === $p->auswertung->je_saison( $ida )[2001]['team_medaillen'], 'Ohne Platz keine Team-Medaille' );

// Export.
$csv = $p->ergebnis_export->exportieren( 'csv', 2001 )['inhalt'];
tk_pruefen( str_contains( $csv, ';Mannschaft;"FCS Eins"' ) || str_contains( $csv, ';Mannschaft;FCS Eins' ), 'Export mit Wettbewerb und Mannschaft', $csv );
tk_pruefen( 4 === substr_count( $csv, TK_PRAEFIX . 'Teamtag' ), 'Export: eine Zeile je Kämpfer und Einzelstart', $csv );

// Website: nur bei öffentlichen Ergebnissen, Namen gekürzt.
$attribute = array(
	'zeitraum' => 'alle',
	'anzahl'   => 100,
);
tk_pruefen( ! str_contains( $p->frontend->html( $attribute ), 'FCS Eins' ), 'Website: ohne Freigabe keine Mannschaften' );
$GLOBALS['tk_einstellungen']['ergebnisse_oeffentlich'] = true;
$html = $p->frontend->html( $attribute );
tk_pruefen( str_contains( $html, 'FCS Eins<br><small>Lea ' ) && ! str_contains( $html, TK_PRAEFIX . 'Alpha' ), 'Website: Mannschaft mit gekürzten Namen' );
tk_pruefen( str_contains( $html, 'FCS &quot;Zwei&quot; &amp; Co' ), 'Website: Name escaped' );

// Formular: inaktive Kämpfer bleiben wählbar, Vorlagen vorhanden.
$p->judoka->speichern( $ida, array( 'aktiv' => 0 ) + $p->judoka->holen( $ida ) );
$bearb = tk_benutzer( 'bearb', 'Bea', 'B', 'subscriber' );
( new WP_User( $bearb ) )->add_cap( Rechte::BEARBEITEN );
wp_set_current_user( $bearb );
$seite = new Turnierseite( $p->turniere, $p->trainer, $p->judoka, $e, $p->pressemail );
$_GET  = array(
	'id'  => (string) $t,
	'tab' => 'ergebnisse',
);
ob_start();
$seite->anzeigen();
$html = ob_get_clean();
tk_pruefen( (bool) preg_match( '/value="' . $ida . '"\s+selected/', $html ), 'Inaktiver Kämpfer bleibt gewählt' );
tk_pruefen( str_contains( $html, 'mannschaften[__i__][judoka][__k__][judoka_id]' ) && str_contains( $html, 'mannschaften[0][judoka][1][siege]' ), 'Formularfelder und Vorlage' );

// Speichern über admin-post.
$_GET['id'] = (string) $tb;
ob_start();
$seite->anzeigen();
$html = ob_get_clean();
tk_pruefen( str_contains( $html, 'mannschaften[__i__][begegnungen][__k__][gegner]' ) && str_contains( $html, 'mannschaften[0][begegnungen][5][punkte]' ), 'Formular mit Begegnungen und Leerzeile' );
tk_pruefen( 3 === preg_match_all( '/name="mannschaften\[0\]\[(siege|unentschieden|niederlagen)\]"[^>]*disabled/', $html ), 'Gezählte Summen sind gesperrt' );
$ziel = '';
add_filter(
	'wp_redirect',
	static function ( $url ) use ( &$ziel ) {
		$ziel = $url;
		throw new RuntimeException( 'weiter' );
	},
	1 // Vor dem Filter von WP-CLI, der bei Weiterleitungen warnt.
);
$mannschaften = 0;
add_action(
	'hbaes_fcsjudo_ergebnisse_gespeichert',
	static function ( $id, $anzahl, $teams ) use ( &$mannschaften ) {
		$mannschaften = $teams;
	},
	10,
	3
);
$_POST = wp_slash(
	array(
		'id'           => (string) $t,
		'mannschaften' => array( '1766' => $teams[0] ),
	)
);

$_REQUEST['_wpnonce'] = wp_create_nonce( Turnierseite::AKTION_ERGEBNISSE );
try {
	$seite->ergebnisse_speichern();
} catch ( RuntimeException $x ) {
	unset( $x );
}
$liste = $e->mannschaften( $t );
tk_pruefen( 1 === $mannschaften && 1 === count( $liste ) && 'FCS "Zwei" & Co' === wp_specialchars_decode( $liste[0]['name'], ENT_QUOTES ) && str_contains( $ziel, 'tab=ergebnisse' ), 'Speichern über das Formular', $liste );
$_GET  = array();
$_POST = array();
wp_set_current_user( 0 );

// Löschen.
tk_pruefen( is_wp_error( $p->judoka->loeschen( $ida ) ), 'Kämpfer einer Mannschaft wird nicht gelöscht' );
$p->turniere->loeschen( $t );
tk_pruefen( array() === $e->mannschaften( $t ) && array() === $e->fuer_judoka( $ida ) && true === $p->judoka->loeschen( $ida ), 'Turnier löschen entfernt Mannschaften' );

$p->turniere->loeschen( $tb );
$waisen = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE mannschaft_id NOT IN ( SELECT id FROM %i )', Schema::tabelle( 'begegnungen' ), Schema::tabelle( 'mannschaften' ) ) );
tk_pruefen( 0 === $waisen, 'Keine verwaisten Begegnungen', $waisen );

tk_ende();
