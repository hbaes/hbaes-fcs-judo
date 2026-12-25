<?php
require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Admin\Turnierseite;
use Hbaes\FcsJudo\Erinnerung;
use Hbaes\FcsJudo\Plugin;
use Hbaes\FcsJudo\Rechte;

$p = Plugin::instanz();
$e = $p->erinnerung;

$tag   = static fn( int $vor ): string => current_datetime()->modify( '-' . $vor . ' days' )->format( 'Y-m-d' );
$lea   = tk_judoka( 'Lea', 'Alpha' );
$start = array( array( 'judoka_id' => $lea ) );
$platz = array(
	array(
		'judoka_id' => $lea,
		'platz'     => 1,
	),
);

$offen     = tk_turnier( 'Offen "A" & B', $tag( 2 ), array( 'ort' => 'Pfaffenhofen' ) );
$gestern   = tk_turnier( 'Gestern', $tag( 1 ) );
$mehrtage  = tk_turnier( 'Mehrtägig', $tag( 5 ), array( 'ende' => $tag( 1 ) ) );
$abgesagt  = tk_turnier( 'Abgesagt', $tag( 5 ), array( 'status' => 'abgesagt' ) );
$gemeldet  = tk_turnier( 'Gemeldet', $tag( 4 ) );
$fertig    = tk_turnier( 'Fertig', $tag( 5 ) );
$ohneplatz = tk_turnier( 'Ohne Platz', $tag( 5 ), array( 'status' => 'abgeschlossen' ) );
$leer      = tk_turnier( 'Leer abgeschlossen', $tag( 3 ), array( 'status' => 'abgeschlossen' ) );
$team      = tk_turnier( 'Team', $tag( 5 ) );
$p->ergebnisse->setzen( $gemeldet, $start );
$p->ergebnisse->setzen( $fertig, $platz );
$p->ergebnisse->setzen( $ohneplatz, $start );
$p->ergebnisse->mannschaften_setzen(
	$team,
	array(
		array(
			'name'  => 'FCS',
			'platz' => 2,
		),
	)
);

$ids = array_column( array_filter( $e->offene(), static fn( $t ) => str_starts_with( $t['titel'], TK_PRAEFIX ) ), 'id' );
tk_pruefen( array( $gemeldet, $leer, $offen ) === $ids, 'Offen: ab 24 h nach dem letzten Tag, ohne Ergebnis, nicht abgesagt', array_column( $e->offene(), 'titel' ) );

// Empfänger: zugeordnete Trainer, ohne Zuordnung alle wählbaren.
$anna  = tk_benutzer( 'anna', 'Anna', 'Geheimnachname' );
$bernd = tk_benutzer( 'bernd', 'Bernd', 'Beispiel' );
$ex    = tk_benutzer( 'ex', 'Emil', 'Ehemalig' );
$p->turniere->trainer_setzen( $offen, array( $anna ) );
$p->turniere->trainer_setzen( $gemeldet, array( $ex ) );
$p->turniere->trainer_setzen( $leer, array( $anna, $bernd ) );
( new WP_User( $ex ) )->set_role( 'subscriber' );

/**
 * Verschickt die Erinnerungen und liefert die Texte je Testempfänger.
 *
 * @return array<string, array<string, mixed>>
 */
function tk_erinnern(): array {
	$GLOBALS['tk_mails'] = array();
	Plugin::instanz()->erinnerung->senden();
	return array_filter( array_column( $GLOBALS['tk_mails'], null, 'to' ), static fn( $an ) => str_starts_with( $an, TK_PRAEFIX ), ARRAY_FILTER_USE_KEY );
}
$mails = tk_erinnern();
$a     = $mails[ TK_PRAEFIX . 'anna@example.test' ]['message'] ?? '';
$b     = $mails[ TK_PRAEFIX . 'bernd@example.test' ]['message'] ?? '';
tk_pruefen( 2 === count( $mails ) && count( $GLOBALS['tk_mails'] ) >= 2, 'Je Trainer eine E-Mail, Ehemalige keine', array_keys( $mails ) );
tk_pruefen( str_contains( $a, 'Hallo Anna,' ) && str_contains( $a, 'Offen "A" & B' ) && str_contains( $a, 'Leer abgeschlossen' ), 'Alle offenen Turniere in einer E-Mail', $a );
tk_pruefen( str_contains( $a, 'page=hbaes-fcsjudo-turnier&id=' . $offen . '&tab=ergebnisse' ), 'Link zur Ergebnisseite' );
tk_pruefen( ! str_contains( $b, 'Offen "A"' ) && str_contains( $b, 'Gemeldet' ), 'Nur eigene Turniere, ohne gültigen Trainer an alle', $b );
tk_pruefen( ! str_contains( $a, 'Alpha' ), 'Keine Judoka in der E-Mail' );
tk_pruefen( count( tk_erinnern() ) === 2, 'Kommt beim nächsten Lauf wieder' );
$GLOBALS['tk_einstellungen']['mail_erinnerung'] = false;
tk_pruefen( array() === tk_erinnern() && array() === $GLOBALS['tk_mails'], 'Erinnerung abschaltbar' );
$GLOBALS['tk_einstellungen']['mail_erinnerung'] = true;

// Cron.
tk_pruefen( false !== wp_next_scheduled( Erinnerung::HOOK ) && 'daily' === wp_get_schedule( Erinnerung::HOOK ), 'Täglicher Lauf ist geplant' );
tk_pruefen( false !== has_action( Erinnerung::HOOK, array( $e, 'senden' ) ), 'Cron-Hook ist verbunden' );

// Als abgesagt schließen.
$ziel = '';
add_filter(
	'wp_redirect',
	static function () {
		throw new RuntimeException( 'weiter' );
	},
	1
);
$abbruch = static function (): never {
	throw new RuntimeException( 'gesperrt' );
};
add_filter( 'wp_die_handler', static fn() => $abbruch, 999 );
$seite = new Turnierseite( $p->turniere, $p->trainer, $p->judoka, $p->ergebnisse, $p->pressemail );

/**
 * Schließt ein Turnier über das Formular.
 *
 * @param Turnierseite $seite  Seite.
 * @param int          $id     Turnier.
 * @param string       $nonce  Nonce, '' = gültige.
 * @param string       $status Status.
 * @return string Ausgang (weiter oder gesperrt).
 */
function tk_schliessen( Turnierseite $seite, int $id, string $nonce = '', string $status = 'abgesagt' ): string {
	$_POST = array(
		'id'     => (string) $id,
		'status' => $status,
	);

	$_REQUEST['_wpnonce'] = '' !== $nonce ? $nonce : wp_create_nonce( Turnierseite::AKTION_SCHLIESSEN . '_' . $id );
	try {
		$seite->schliessen();
	} catch ( RuntimeException $x ) {
		return $x->getMessage();
	}
}
$status = static fn( int $id ): string => $p->turniere->holen( $id )['status'];

wp_set_current_user( $anna );
tk_pruefen( 'gesperrt' === tk_schliessen( $seite, $offen ) && 'geplant' === $status( $offen ), 'Absagen nur mit Bearbeitungsrecht' );
( new WP_User( $anna ) )->add_cap( Rechte::BEARBEITEN );
wp_set_current_user( 0 );
wp_set_current_user( $anna );
tk_pruefen( 'gesperrt' === tk_schliessen( $seite, $offen, 'falsch' ) && 'geplant' === $status( $offen ), 'Absagen nur mit Nonce' );

$formular = static function ( int $id ) use ( $seite ): string {
	$_GET = array(
		'id'  => (string) $id,
		'tab' => 'ergebnisse',
	);
	ob_start();
	$seite->anzeigen();
	$_GET = array();
	return ob_get_clean();
};
tk_pruefen( str_contains( $formular( $offen ), Turnierseite::AKTION_SCHLIESSEN ), 'Knopf bei vergangenem Turnier ohne Ergebnis' );
tk_pruefen( ! str_contains( $formular( $fertig ), Turnierseite::AKTION_SCHLIESSEN ), 'Kein Knopf mit Ergebnis' );
tk_pruefen( ! str_contains( $formular( tk_turnier( 'Künftig', '2031-01-01' ) ), Turnierseite::AKTION_SCHLIESSEN ), 'Kein Knopf vor dem Turnier' );

$GLOBALS['tk_mails'] = array();
tk_pruefen( 'weiter' === tk_schliessen( $seite, $offen ) && 'abgesagt' === $status( $offen ), 'Trainer schließt als abgesagt' );
tk_pruefen( array() === $GLOBALS['tk_mails'], 'Absage löst keine E-Mail an den Pressewart aus' );
tk_schliessen( $seite, $leer, '', 'ohne_teilnahme' );
tk_pruefen( 'ohne_teilnahme' === $status( $leer ) && ! in_array( $leer, array_column( $e->offene(), 'id' ), true ), 'Trainer schließt ohne Teilnahme' );
$t = $p->turniere->holen( $offen );
tk_pruefen( 'Pfaffenhofen' === $t['ort'] && array( $anna ) === $p->turniere->trainer( $offen ), 'Übrige Angaben bleiben erhalten', $t );
tk_pruefen( ! in_array( $offen, array_column( $e->offene(), 'id' ), true ), 'Danach keine Erinnerung mehr' );
tk_schliessen( $seite, $fertig );
tk_pruefen( 'geplant' === $status( $fertig ), 'Mit Ergebnis nicht als abgesagt schließbar' );
tk_pruefen( ! preg_match( '/name="abschliessen" value="1"\s+checked/', $formular( $offen ) ), 'Abgesagtes Turnier wird nicht versehentlich abgeschlossen' );
$_POST = array();
wp_set_current_user( 0 );

tk_ende();
