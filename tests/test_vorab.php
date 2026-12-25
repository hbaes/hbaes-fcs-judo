<?php
require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Einstellungen;
use Hbaes\FcsJudo\Erinnerung;
use Hbaes\FcsJudo\Plugin;
use Hbaes\FcsJudo\Rollen;
use Hbaes\FcsJudo\Turniere;

$p    = Plugin::instanz();
$mail = $p->pressemail;
$in   = static fn( int $tage ): string => current_datetime()->modify( $tage . ' days' )->format( 'Y-m-d' );
tk_benutzer( 'paula', 'Paula', 'Presse', Rollen::PRESSEWART );
$lea  = tk_judoka( 'Lea', 'Alpha', 2014 );
$max  = tk_judoka( 'Max', 'Beta', 2013 );

$t = tk_turnier(
	'Pokal "Nord"',
	$in( 3 ),
	array(
		'ort'     => 'Pfaffenhofen',
		'adresse' => 'Hallenweg 1',
		'notiz'   => 'Interne Notiz',
	)
);
$p->turniere->fotoeltern_setzen(
	$t,
	array(
		array(
			'name'    => 'Fiona Foto',
			'telefon' => '0170 1234567',
			'email'   => 'fiona@example.test',
			'notiz'   => 'Elternnotiz',
		),
	)
);
$p->ergebnisse->setzen(
	$t,
	array(
		array(
			'judoka_id'      => $lea,
			'altersklasse'   => 'U13',
			'gewichtsklasse' => '-40 kg',
			'bemerkung'      => 'Geheime Bemerkung',
		),
	)
);
$p->ergebnisse->mannschaften_setzen(
	$t,
	array(
		array(
			'name'   => 'FCS Eins',
			'judoka' => array( array( 'judoka_id' => $max ) ),
		),
	)
);
$leer    = tk_turnier( 'Heute leer', $in( 0 ) );
$spaeter = tk_turnier( 'Später', $in( 4 ) );
tk_turnier( 'Läuft schon', $in( -1 ), array( 'ende' => $in( 1 ) ) );
tk_turnier( 'Abgesagt', $in( 2 ), array( 'status' => 'abgesagt' ) );

/**
 * Verschickt die E-Mails vor den Turnieren und liefert die Texte der Testturniere.
 *
 * @return array<string, string> Betreff => Text, nur an die Testempfängerin.
 */
function tk_vorab(): array {
	$GLOBALS['tk_mails'] = array();
	Plugin::instanz()->pressemail->vorab_senden();
	$mails = array_filter( $GLOBALS['tk_mails'], static fn( $m ) => TK_PRAEFIX . 'paula@example.test' === $m['to'] && str_contains( $m['subject'], TK_PRAEFIX ) );
	return array_column( $mails, 'message', 'subject' );
}

$GLOBALS['tk_einstellungen']['mail_vorab'] = false;
tk_pruefen( array() === tk_vorab() && array() === $GLOBALS['tk_mails'], 'E-Mail vor dem Turnier abschaltbar' );
$GLOBALS['tk_einstellungen']['mail_vorab'] = true;
$GLOBALS['tk_mail_ok']                     = false;
tk_vorab();
$GLOBALS['tk_mail_ok'] = true;
$mails                 = tk_vorab();
tk_pruefen( 2 === count( $mails ), 'Nach Fehler erneut, nur geplante im Vorlauf (heute bis 3 Tage)', array_keys( $mails ) );
$text = implode( '', array_filter( $mails, static fn( $m ) => str_contains( $m, 'Pokal "Nord"' ) ) );
tk_pruefen( str_contains( $text, 'Ort: Pfaffenhofen, Hallenweg 1' ), 'Ort mit Adresse', $text );
tk_pruefen( str_contains( $text, '- Fiona Foto, 0170 1234567, fiona@example.test' ), 'Kontaktdaten der Eltern vor Ort', $text );
tk_pruefen( str_contains( $text, '- Lea ' . TK_PRAEFIX . 'Alpha, U13 -40 kg' ), 'Teilnehmende Judoka', $text );
tk_pruefen( str_contains( $text, "Mannschaft FCS Eins\n- Max " . TK_PRAEFIX . 'Beta' ), 'Kämpfer der Mannschaft', $text );
foreach ( array( 'Interne Notiz', 'Elternnotiz', 'Geheime Bemerkung', '2014' ) as $wort ) {
	tk_pruefen( ! str_contains( $text, $wort ), 'Nicht in der E-Mail: ' . $wort );
}
$text = implode( '', array_filter( $mails, static fn( $m ) => str_contains( $m, 'Heute leer' ) ) );
tk_pruefen( 2 === substr_count( $text, 'noch niemand eingetragen' ), 'Ohne Eltern und Judoka deutlich vermerkt', $text );

tk_pruefen( array() === tk_vorab(), 'Nur einmal je Termin' );
$p->turniere->speichern( $t, array( 'ort' => 'Neuburg' ) + $p->turniere->holen( $t ) );
tk_pruefen( array() === tk_vorab(), 'Andere Änderungen lösen nichts aus' );
$p->turniere->speichern( $t, array( 'beginn' => $in( 2 ) ) + $p->turniere->holen( $t ) );
tk_pruefen( 1 === count( tk_vorab() ), 'Nach Verschiebung erneut' );
$GLOBALS['tk_einstellungen']['vorab_tage'] = 4;
tk_pruefen( 1 === count( tk_vorab() ), 'Vorlauf ist einstellbar' );
tk_pruefen( false !== has_action( Erinnerung::HOOK, array( $mail, 'vorab_senden' ) ), 'Cron-Hook ist verbunden' );

// Einstellungen.
$e = Einstellungen::bereinigen( array( 'vorab_tage' => '99' ) );
tk_pruefen( Einstellungen::MAX_VORAB_TAGE === $e['vorab_tage'] && false === $e['mail_vorab'] && false === $e['mail_ergebnisse'] && false === $e['mail_erinnerung'], 'Einstellungen: Häkchen weg = aus, Vorlauf begrenzt', $e );
tk_pruefen( Einstellungen::STANDARD['mail_vorab'] && 3 === Einstellungen::bereinigen( array() )['vorab_tage'], 'Standardwerte' );

// Status „Ohne Teilnahme“: nur im Backend.
$ohne = tk_turnier( 'Ohne uns', $in( -3 ), array( 'status' => 'ohne_teilnahme' ) );
tk_pruefen( 'Ohne Teilnahme' === Turniere::status_text( $p->turniere->holen( $ohne )['status'] ), 'Status gespeichert' );
$p->ergebnisse->setzen( $ohne, array( array( 'judoka_id' => $lea ) ) );
tk_pruefen( array() === $p->auswertung->je_saison( $lea ), 'Zählt nicht in der Auswertung' );
$_GET['fcsjudo_monat'] = substr( $in( -3 ), 0, 7 );

$liste = $p->frontend->html(
	array(
		'zeitraum' => 'alle',
		'anzahl'   => 100,
	)
);
$monat = $p->frontend->html( array( 'ansicht' => 'monat' ) );
unset( $_GET['fcsjudo_monat'] );
tk_pruefen( str_contains( $liste, TK_PRAEFIX . 'Abgesagt' ) && ! str_contains( $liste . $monat, 'Ohne uns' ), 'Nicht auf der Website' );
tk_pruefen( str_contains( $p->ical->kalender(), TK_PRAEFIX . 'Abgesagt' ) && ! str_contains( $p->ical->kalender(), 'Ohne uns' ), 'Nicht im iCal-Feed' );
tk_pruefen( in_array( $ohne, array_column( $p->turniere->liste(), 'id' ), true ), 'Im Backend sichtbar' );

tk_ende();
