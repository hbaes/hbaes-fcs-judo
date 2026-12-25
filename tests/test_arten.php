<?php
/**
 * Pflegbare Arten der Turniere.
 *
 * Die echte Option bleibt unberührt: bootstrap.php liest und schreibt nur $GLOBALS['tk_arten'].
 *
 * @package HbaesFcsJudo
 */

require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Admin\Artenseite;
use Hbaes\FcsJudo\Arten;
use Hbaes\FcsJudo\Plugin;

$p     = Plugin::instanz();
$arten = $p->arten;
$code  = static fn( $e ) => is_wp_error( $e ) ? $e->get_error_code() : $e;

$GLOBALS['tk_arten'] = false;
tk_pruefen( Arten::standard() === Arten::alle(), 'Ohne gespeicherte Liste gelten die mitgelieferten Arten' );

$GLOBALS['tk_arten'] = array(
	'pokal' => 'Pokalturnier',
	'liga'  => 'Ligakampf',
	'alt'   => 'Alte Art',
);
$id                  = tk_turnier( 'arten', '2031-03-01', array( 'art' => 'pokal' ) );
tk_pruefen( 'pokal' === $p->turniere->holen( $id )['art'], 'Turnier mit Art gespeichert' );
tk_pruefen( ( $arten->verwendung()['pokal'] ?? 0 ) >= 1, 'Verwendung gezählt', $arten->verwendung() );

// Umbenennen, sortieren, löschen und anlegen in einem Schritt.
$e = $arten->speichern(
	array(
		'pokal' => array(
			'name'  => ' Pokal <b>neu</b> ',
			'platz' => '3',
		),
		'liga'  => array(
			'name'  => 'Ligakampf',
			'platz' => '1',
		),
		'alt'   => array(
			'name'     => 'Alte Art',
			'loeschen' => '1',
		),
	),
	array(
		array(
			'name'  => 'Übungsturnier für Anfänger und Kinder',
			'platz' => '2',
		),
		array( 'name' => '2027' ),
		array( 'name' => '  ' ),
	)
);
tk_pruefen( true === $e, 'Gespeichert', $code( $e ) );
tk_pruefen( array( 'Ligakampf', 'Übungsturnier für Anfänger und Kinder', 'Pokal neu', '2027' ) === array_values( Arten::alle() ), 'Reihenfolge, Umbenennung, Löschen, Anlegen', Arten::alle() );
$kuerzel = array_keys( Arten::alle() );
tk_pruefen( 'pokal' === $kuerzel[2] && ! array_filter( $kuerzel, static fn( $k ) => ! is_string( $k ) || strlen( $k ) > 20 ), 'Kürzel bleibt, neue sind höchstens 20 Zeichen lang', $kuerzel );
$id2 = tk_turnier( 'neue_art', '2031-03-02', array( 'art' => $kuerzel[1] ) );
tk_pruefen( $kuerzel[1] === $p->turniere->holen( $id2 )['art'], 'Neue Art beim Turnier wählbar' );
$html = $p->frontend->tabelle_html(
	array(
		'zeitraum' => 'alle',
		'anzahl'   => 100,
	)
);
tk_pruefen( str_contains( $html, 'Pokal neu' ) && str_contains( $html, 'Übungsturnier für Anfänger' ), 'Neue Bezeichnungen in der Turniertabelle' );

// Fehler ändern nichts.
$vorher = Arten::alle();
tk_pruefen( 'verwendet' === $code( $arten->speichern( array( 'pokal' => array( 'loeschen' => '1' ) ) ) ), 'Verwendete Art lässt sich nicht löschen' );
tk_pruefen( 'name' === $code( $arten->speichern( array( 'pokal' => array( 'name' => ' ' ) ) ) ), 'Leere Bezeichnung abgelehnt' );
tk_pruefen( 'doppelt' === $code( $arten->speichern( array(), array( array( 'name' => 'LIGAKAMPF' ) ) ) ), 'Doppelte Bezeichnung abgelehnt' );
tk_pruefen( Arten::alle() === $vorher, 'Nach Fehlern unverändert' );
tk_pruefen( true === $arten->speichern( array() ) && Arten::alle() === $vorher, 'Fehlende Arten bleiben erhalten', Arten::alle() );

// Vergebene Nummer: Die verschobene Art steht genau dort.
$GLOBALS['tk_arten'] = array(
	'a' => 'A',
	'b' => 'B',
	'c' => 'C',
);
$verschieben         = static function ( string $k, int $platz ) use ( $arten ): string {
	$arten->speichern(
		array(
			$k => array(
				'name'  => strtoupper( $k ),
				'platz' => $platz,
			),
		)
	);
	return implode( Arten::alle() );
};
tk_pruefen( 'CAB' === $verschieben( 'c', 1 ), 'Letzte Art an die erste Stelle', Arten::alle() );
tk_pruefen( 'ABC' === $verschieben( 'c', 3 ), 'Und zurück ans Ende', Arten::alle() );
$GLOBALS['tk_arten'] = $vorher;

// Gleiches Kürzel wird nummeriert.
$arten->speichern( array(), array( array( 'name' => 'Pokal' ) ) );
tk_pruefen( 'Pokal' === Arten::text( 'pokal_2' ) && 'Pokal neu' === Arten::text( 'pokal' ), 'Belegtes Kürzel wird nummeriert', Arten::alle() );

// Seite und Rechte.
$seite = new Artenseite( $arten );
add_filter(
	'wp_redirect',
	static function () {
		throw new RuntimeException( 'weiter' );
	},
	1
);
add_filter(
	'wp_die_handler',
	static fn() => static function () {
		throw new RuntimeException( 'verboten' );
	}
);
$absenden = static function ( array $felder, bool $nonce = true ) use ( $seite ): string {
	$_POST                = $felder;
	$_REQUEST['_wpnonce'] = $nonce ? wp_create_nonce( Artenseite::AKTION ) : 'falsch';
	try {
		$seite->speichern();
	} catch ( RuntimeException $e ) {
		return $e->getMessage();
	}
};
$neu      = array( 'neue' => array( array( 'name' => 'Lehrgang' ) ) );
wp_set_current_user( tk_benutzer( 'presse', 'Pia', 'Presse', 'hbaes_fcsjudo_pressewart' ) );
tk_pruefen( 'verboten' === $absenden( $neu ) && '' === Arten::text( 'lehrgang' ), 'Pressewart darf Arten nicht ändern' );
wp_set_current_user( tk_benutzer( 'trainer', 'Toni', 'Trainer', 'hbaes_fcsjudo_trainer' ) );
tk_pruefen( 'verboten' === $absenden( $neu, false ) && '' === Arten::text( 'lehrgang' ), 'Ohne gültige Nonce abgelehnt' );
tk_pruefen( 'weiter' === $absenden( $neu ) && 'Lehrgang' === Arten::text( 'lehrgang' ), 'Trainer legt eine Art an' );
ob_start();
$seite->anzeigen();
$html = (string) ob_get_clean();
tk_pruefen( str_contains( $html, 'arten[lehrgang][loeschen]' ) && ! str_contains( $html, 'arten[pokal][loeschen]' ), 'Löschen nur bei unbenutzten Arten angeboten' );
wp_set_current_user( 0 );

tk_ende();
