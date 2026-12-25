<?php
require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Admin\Auswertungsseite;
use Hbaes\FcsJudo\Admin\Judokaseite;
use Hbaes\FcsJudo\Auswertung;
use Hbaes\FcsJudo\Plugin;
use Hbaes\FcsJudo\Rechte;

$p = Plugin::instanz();
$a = $p->auswertung;

/**
 * Nur die Zeilen der Testjudoka (auf der Site kann es weitere geben).
 *
 * @param array<int, array<string, mixed>> $zeilen Auswertung.
 * @return array<int, array<string, mixed>>
 */
function tk_nur_test( array $zeilen ): array {
	return array_values( array_filter( $zeilen, static fn( $z ) => str_starts_with( $z['nachname'], TK_PRAEFIX ) ) );
}

/**
 * Kurzform einer Teilnahme.
 *
 * @param int $judoka      Judoka.
 * @param int $platz       Platz.
 * @param int $siege       Siege.
 * @param int $niederlagen Niederlagen.
 * @return array<string, int>
 */
function tk_start( int $judoka, int $platz, int $siege = 0, int $niederlagen = 0 ): array {
	return array(
		'judoka_id'   => $judoka,
		'platz'       => $platz,
		'siege'       => $siege,
		'niederlagen' => $niederlagen,
	);
}

$lea = tk_judoka( 'Lea', 'Alpha & "X"' );
$max = tk_judoka( 'Max', 'Beta' );
$tim = tk_judoka( 'Tim', 'Gamma' );
$ida = tk_judoka( 'Ida', 'Delta' );

// Saison 2001: Jahresgrenzen, Turnier über den Jahreswechsel zählt zum Beginn.
$p->ergebnisse->setzen( tk_turnier( 'Neujahr', '2001-01-01' ), array( tk_start( $lea, 1, 3, 1 ), tk_start( $max, 2, 2, 1 ), tk_start( $tim, 0 ) ) );
$p->ergebnisse->setzen( tk_turnier( 'Silvester', '2001-12-31', array( 'ende' => '2002-01-01' ) ), array( tk_start( $lea, 3, 1, 1 ), tk_start( $max, 1, 4 ), tk_start( $tim, 5, 0, 2 ) ) );
// Saison 2002.
$p->ergebnisse->setzen( tk_turnier( 'Folgejahr', '2002-01-01' ), array( tk_start( $lea, 2, 1, 1 ) ) );
// Zählt nicht: abgesagt oder künftig. Heute zählt.
$p->ergebnisse->setzen( tk_turnier( 'Abgesagt', '2001-05-05', array( 'status' => 'abgesagt' ) ), array( tk_start( $lea, 1, 9 ), tk_start( $ida, 1 ) ) );
$p->ergebnisse->setzen( tk_turnier( 'Morgen', wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ) ), array( tk_start( $ida, 0 ) ) );
tk_pruefen( array() === $a->je_saison( $ida ), 'Abgesagte und künftige Turniere zählen nicht', $a->je_saison( $ida ) );
$p->ergebnisse->setzen( tk_turnier( 'Heute', wp_date( 'Y-m-d' ) ), array( tk_start( $ida, 1, 1 ) ) );
tk_pruefen( array( (int) wp_date( 'Y' ) ) === array_keys( $a->je_saison( $ida ) ), 'Turnier von heute zählt' );

$saisons  = $a->saisons();
$sortiert = $saisons;
rsort( $sortiert );
tk_pruefen( in_array( 2001, $saisons, true ) && in_array( 2002, $saisons, true ) && $sortiert === $saisons, 'Saisons, neueste zuerst', $saisons );

// Nach Art, Einzel und Mannschaft.
$art = tk_turnier( 'Ligatag', '2003-02-01', array( 'art' => 'liga' ) );
$p->ergebnisse->setzen( $art, array( tk_start( $max, 1, 2 ) ) );
$p->ergebnisse->mannschaften_setzen(
	$art,
	array(
		array(
			'name'   => 'FCS',
			'platz'  => 1,
			'judoka' => array( array( 'judoka_id' => $tim ) ),
		),
	)
);
$p->ergebnisse->setzen( tk_turnier( 'Randoritag', '2003-02-02', array( 'art' => 'randori' ) ), array( tk_start( $lea, 1 ) ) );
tk_pruefen( array( $max, $tim ) === array_column( tk_nur_test( $a->je_judoka( 2003, 'liga' ) ), 'judoka_id' ), 'Filter nach Art, Einzel und Mannschaft', $a->je_judoka( 2003, 'liga' ) );
tk_pruefen( 3 === count( tk_nur_test( $a->je_judoka( 2003 ) ) ) && array() === $a->je_judoka( 2003, 'gibtsnicht' ), 'Ohne Art alle, unbekannte Art nichts' );
// Wieder entfernen, die folgenden Prüfungen zählen alle Saisons.
foreach ( $p->turniere->liste(
	array(
		'von' => '2003-02-01',
		'bis' => '2003-02-28',
	)
) as $t ) {
	if ( str_starts_with( $t['titel'], TK_PRAEFIX ) ) {
		$p->turniere->loeschen( $t['id'] );
	}
}

$z = tk_nur_test( $a->je_judoka( 2001 ) );
tk_pruefen( array( $max, $lea, $tim ) === array_column( $z, 'judoka_id' ), 'Sortierung nach Medaillen (Silber vor Bronze)', array_column( $z, 'vorname' ) );
$soll = array(
	'teilnahmen'     => 2,
	'gold'           => 1,
	'silber'         => 0,
	'bronze'         => 1,
	'team_medaillen' => 0,
	'siege'          => 4,
	'niederlagen'    => 2,
);
tk_pruefen( array_intersect_key( $z[1], $soll ) === $soll, 'Zählung in der Saison', $z[1] );
tk_pruefen( array( $lea ) === array_column( tk_nur_test( $a->je_judoka( 2002 ) ), 'judoka_id' ), 'Saison 2002 getrennt' );
tk_pruefen( array() === $a->je_judoka( 1999 ), 'Saison ohne Ergebnisse ist leer' );

$je_saison = $a->je_saison( $lea );
tk_pruefen( array( 2002, 2001 ) === array_keys( $je_saison ) && $soll === $je_saison[2001], 'Saisons eines Judoka', $je_saison );
$summe = Auswertung::summe( $je_saison );
tk_pruefen( 3 === $summe['teilnahmen'] && 1 === $summe['silber'] && 5 === $summe['siege'] && 3 === $summe['niederlagen'], 'Summe über alle Saisons', $summe );
$alle = array_column( tk_nur_test( $a->je_judoka() ), null, 'judoka_id' );
tk_pruefen( array_intersect_key( $alle[ $lea ], $summe ) === $summe, 'Alle Saisons je Judoka gleich der Summe' );
tk_pruefen( array() === $a->je_saison( 0 ), 'Ohne Judoka keine Saisons' );

// Siegquote.
tk_pruefen( 67 === Auswertung::siegquote( $soll ) && '67 %' === Auswertung::siegquote_text( $soll ), 'Siegquote gerundet' );
tk_pruefen( '–' === Auswertung::siegquote_text( Auswertung::summe( array() ) ), 'Siegquote ohne Kämpfe' );

// Backend-Seite.
$seite = new Auswertungsseite( $a, $p->ergebnis_export );
$bearb = tk_benutzer( 'bearb', 'Bea', 'Bearbeiterin', 'subscriber' );
( new WP_User( $bearb ) )->add_cap( Rechte::BEARBEITEN );
wp_set_current_user( $bearb );
$_GET['saison'] = '2001';
ob_start();
$seite->anzeigen();
$html = ob_get_clean();
tk_pruefen( str_contains( $html, 'page=hbaes-fcsjudo-judoka' ), 'Links zur Stammliste mit Bearbeitungsrecht' );
tk_pruefen( str_contains( $html, Auswertungsseite::AKTION_EXPORT ), 'Exportformular mit Bearbeitungsrecht' );
tk_pruefen( str_contains( $html, 'Beta, Max' ) && str_contains( $html, 'Gesamt (3 Judoka)' ), 'Seite zeigt Saison mit Summe' );
tk_pruefen( str_contains( $html, 'Alpha &amp; &quot;X&quot;, Lea' ) && ! str_contains( $html, '"X"' ), 'Namen sind escaped' );
tk_pruefen( (bool) preg_match( '/value="2001"\s+selected/', $html ), 'Saison ist ausgewählt' );
$_GET['saison'] = '1999';
ob_start();
$seite->anzeigen();
tk_pruefen( (bool) preg_match( '/value="' . $saisons[0] . '"\s+selected/', ob_get_clean() ), 'Unbekannte Saison zeigt die neueste' );
unset( $_GET['saison'] );
ob_start();
$seite->saisontabelle( $lea );
$html = ob_get_clean();
tk_pruefen( str_contains( $html, '2002' ) && str_contains( $html, 'Gesamt' ), 'Saisontabelle eines Judoka' );

$_GET['id'] = (string) $lea;
ob_start();
( new Judokaseite( $p->judoka, $p->ergebnisse, $p->judoka_austausch, $seite ) )->anzeigen();
$html = ob_get_clean();
unset( $_GET['id'] );
tk_pruefen( str_contains( $html, 'hbaes-fcsjudo-auswertung' ) && str_contains( $html, TK_PRAEFIX . 'Folgejahr' ), 'Judoka-Seite zeigt Saisons und Turniere' );

// Pressewart (Leserecht): volle Namen, aber keine Links zur Stammliste.
$presse = tk_benutzer( 'presse', 'Paula', 'Presse', 'subscriber' );
( new WP_User( $presse ) )->add_cap( Rechte::LESEN );
wp_set_current_user( $presse );
$_GET['saison'] = '2001';
ob_start();
$seite->anzeigen();
$html = ob_get_clean();
unset( $_GET['saison'] );
tk_pruefen( str_contains( $html, 'Beta, Max' ) && ! str_contains( $html, 'page=hbaes-fcsjudo-judoka' ), 'Leserecht: volle Namen ohne Links' );
tk_pruefen( ! str_contains( $html, Auswertungsseite::AKTION_EXPORT ), 'Leserecht: kein Exportformular' );

// Ohne Leserecht gesperrt.
wp_set_current_user( tk_benutzer( 'fremd', 'Fritz', 'Fremd', 'subscriber' ) );
$abbruch = static function (): never {
	throw new RuntimeException( 'wp_die' );
};
add_filter( 'wp_die_handler', static fn() => $abbruch, 999 );
$gesperrt = false;
ob_start();
try {
	$seite->anzeigen();
} catch ( RuntimeException $e ) {
	$gesperrt = 'wp_die' === $e->getMessage();
}
tk_pruefen( '' === ob_get_clean() && $gesperrt, 'Seite ohne Leserecht gesperrt' );
wp_set_current_user( 0 );

tk_ende();
