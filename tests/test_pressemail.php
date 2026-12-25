<?php
require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Admin\Turnierseite;
use Hbaes\FcsJudo\Plugin;
use Hbaes\FcsJudo\Rechte;
use Hbaes\FcsJudo\Rollen;

$p    = Plugin::instanz();
$mail = $p->pressemail;

$paula = tk_benutzer( 'paula', 'Paula', 'Presse', Rollen::PRESSEWART );
$tina  = tk_benutzer( 'tina', 'Tina', 'Trainerin', Rollen::TRAINER );
$beide = tk_benutzer( 'beide', 'Bert', 'Beides', Rollen::TRAINER );
( new WP_User( $beide ) )->add_role( Rollen::PRESSEWART );
tk_benutzer( 'admin', 'Adam', 'Admin', Rollen::ADMIN );

$test = array_values( array_filter( $mail->empfaenger(), static fn( $a ) => str_starts_with( $a, TK_PRAEFIX ) ) );
sort( $test );
tk_pruefen( array( TK_PRAEFIX . 'beide@example.test', TK_PRAEFIX . 'paula@example.test' ) === $test, 'Empfänger: nur Pressewarte, auch als Zusatzrolle', $test );
$anzahl = count( $mail->empfaenger() );

$lea = tk_judoka( 'Lea', 'Alpha', 2014 );
$max = tk_judoka( 'Max', 'Beta', 2013 );
$t   = tk_turnier(
	'Pokal "Nord" & Süd',
	'2001-04-04',
	array(
		'ort'   => 'Pfaffenhofen',
		'notiz' => 'Interne Notiz',
	)
);

// Formular wie im Backend abschicken.
add_filter(
	'wp_redirect',
	static function () {
		throw new RuntimeException( 'weiter' );
	},
	1
);
$bearb = tk_benutzer( 'bearb', 'Bea', 'B', 'subscriber' );
( new WP_User( $bearb ) )->add_cap( Rechte::BEARBEITEN );
wp_set_current_user( $bearb );
$seite = new Turnierseite( $p->turniere, $p->trainer, $p->judoka, $p->ergebnisse, $mail );

/**
 * Schickt ein Formular ab.
 *
 * @param string               $methode Methode der Turnierseite.
 * @param string               $aktion  Aktion (Nonce).
 * @param array<string, mixed> $post    Felder.
 * @return array{mails:array<int, array<string, mixed>>, meldung:array<string, mixed>}
 */
function tk_formular( string $methode, string $aktion, array $post ): array {
	$GLOBALS['tk_mails']  = array();
	$_POST                = wp_slash( $post );
	$_REQUEST['_wpnonce'] = wp_create_nonce( $aktion );
	try {
		$GLOBALS['seite']->$methode();
	} catch ( RuntimeException $x ) {
		unset( $x );
	}
	return array(
		'mails'   => $GLOBALS['tk_mails'],
		'meldung' => (array) get_transient( 'hbaes_fcsjudo_meldung_' . get_current_user_id() ),
	);
}
$GLOBALS['seite'] = $seite;

$ergebnis = static fn( array $post ): array => tk_formular( 'ergebnisse_speichern', Turnierseite::AKTION_ERGEBNISSE, $post + array( 'id' => (string) $t ) );
$stamm    = static fn( string $status ): array => tk_formular(
	'speichern',
	Turnierseite::AKTION_SPEICHERN,
	array(
		'id'         => (string) $t,
		'turnier'    => array( 'status' => $status ) + $p->turniere->holen( $t ),
		'trainer'    => array(),
		'fotoeltern' => array(
			array(
				'name'    => 'Fotomama Fiona',
				'telefon' => '0170 1234567',
			),
		),
	)
);
$gemeldet = array( 'teilnahmen' => array( array( 'judoka_id' => $lea ) ) );
$fertig   = array(
	'teilnahmen'   => array(
		array(
			'judoka_id'      => $lea,
			'altersklasse'   => 'U13',
			'gewichtsklasse' => '-40 kg',
			'platz'          => 1,
			'siege'          => 3,
			'niederlagen'    => 1,
			'bemerkung'      => 'Geheime Bemerkung',
		),
	),
	'mannschaften' => array(
		array(
			'name'        => 'FCS Eins',
			'platz'       => 2,
			'siege'       => 2,
			'niederlagen' => 1,
			'judoka'      => array(
				array(
					'judoka_id' => $max,
					'siege'     => 1,
				),
			),
		),
	),
);

tk_pruefen( array() === $ergebnis( $fertig )['mails'], 'Ergebnisse ohne Abschluss: keine E-Mail' );
$ergebnis( $gemeldet );
$r = $stamm( 'abgeschlossen' );
tk_pruefen( array() === $r['mails'], 'Abschluss nur mit Meldungen: keine E-Mail' );

$r = $ergebnis( $fertig );
tk_pruefen( count( $r['mails'] ) === $anzahl, 'Ergebnisse nach dem Abschluss: je Pressewart eine E-Mail', count( $r['mails'] ) );
tk_pruefen( str_contains( (string) $r['meldung']['details'][0], (string) $anzahl ) && $r['meldung']['erfolg'], 'Meldung nennt die Anzahl', $r['meldung'] );
tk_pruefen( array() === array_filter( $r['mails'], static fn( $m ) => ! is_string( $m['to'] ) || str_contains( $m['to'], ',' ) ), 'Jede E-Mail hat nur einen Empfänger' );
$text = $r['mails'][0]['message'];
tk_pruefen( str_contains( $r['mails'][0]['subject'], 'Pokal "Nord" & Süd' ), 'Betreff ohne Entitäten', $r['mails'][0]['subject'] );
tk_pruefen( str_contains( $text, '- 1. Platz, Lea ' . TK_PRAEFIX . 'Alpha, U13 -40 kg, 3 Siege, 1 Niederlage' ), 'Einzelergebnis im Text', $text );
tk_pruefen( str_contains( $text, '- 2. Platz, FCS Eins, Begegnungen 2:1' . "\n" . '  - Max ' . TK_PRAEFIX . 'Beta, 1 Sieg, 0 Niederlagen' ), 'Mannschaft im Text', $text );
tk_pruefen( str_contains( $text, 'Eltern vor Ort (Fotos): Fotomama Fiona' ) && str_contains( $text, 'page=hbaes-fcsjudo&zeitraum=alle&s=' ), 'Eltern vor Ort und Link', $text );
foreach ( array( '0170', 'Geheime Bemerkung', 'Interne Notiz', '2014' ) as $wort ) {
	tk_pruefen( ! str_contains( $text, $wort ), 'Nicht in der E-Mail: ' . $wort );
}

tk_pruefen( array() === $ergebnis( $fertig )['mails'] && array() === $stamm( 'abgeschlossen' )['mails'], 'Korrekturen lösen keine weitere E-Mail aus' );
$stamm( 'geplant' );
tk_pruefen( count( $ergebnis( $fertig + array( 'abschliessen' => '1' ) )['mails'] ) === $anzahl, 'Erneutes Abschließen über die Ergebnisse sendet wieder' );

// Fehler beim Versand: gespeichert, aber deutliche Meldung.
$stamm( 'geplant' );
$GLOBALS['tk_mail_ok'] = false;
$r                     = $stamm( 'abgeschlossen' );
tk_pruefen( ! $r['meldung']['erfolg'] && 'abgeschlossen' === $p->turniere->holen( $t )['status'], 'Versandfehler wird gemeldet, Turnier bleibt gespeichert', $r['meldung'] );
$GLOBALS['tk_mail_ok'] = true;

// Abschaltbar.
$stamm( 'geplant' );
$GLOBALS['tk_einstellungen']['mail_ergebnisse'] = false;
tk_pruefen( array() === $stamm( 'abgeschlossen' )['mails'], 'Ergebnis-E-Mail abschaltbar' );
$GLOBALS['tk_einstellungen']['mail_ergebnisse'] = true;

// Hinweis im Formular.
$stamm( 'geplant' );
$_POST = array();
$_GET  = array(
	'id'  => (string) $t,
	'tab' => 'ergebnisse',
);
ob_start();
$seite->anzeigen();
tk_pruefen( str_contains( ob_get_clean(), 'Pressewart' ), 'Formular weist auf die E-Mail hin' );
$_GET = array();
wp_set_current_user( 0 );

tk_ende();
