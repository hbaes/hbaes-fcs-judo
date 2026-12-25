<?php
require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Einstellungen;
use Hbaes\FcsJudo\Frontend;
use Hbaes\FcsJudo\Plugin;
use Hbaes\FcsJudo\Rechte;

$p = Plugin::instanz();

// Ein kommendes Turnier (morgen) mit Trainer, Fotoeltern und Ergebnis.
$morgen = wp_date( 'Y-m-d', time() + DAY_IN_SECONDS );
$t      = tk_turnier( 'Sichtbar <i>', $morgen, array( 'ort' => 'Halle Süd' ) );
$anna   = tk_benutzer( 'anna', 'Anna', 'Geheimnachname' );
$p->turniere->trainer_setzen( $t, array( $anna ) );
$p->turniere->fotoeltern_setzen(
	$t,
	array(
		array(
			'name'    => 'Fotomama Fiona',
			'telefon' => '0170 1',
		),
	)
);
$lea = tk_judoka( 'Lea', 'Kindername' );
$p->ergebnisse->setzen(
	$t,
	array(
		array(
			'judoka_id'    => $lea,
			'platz'        => 1,
			'altersklasse' => 'U11',
		),
	)
);

// Besucher ohne Anmeldung.
wp_set_current_user( 0 );
$html = $p->frontend->html( array( 'anzahl' => 100 ) );
tk_pruefen( str_contains( $html, TK_PRAEFIX . 'Sichtbar' ), 'Turnier in der Liste' );
tk_pruefen( ! str_contains( $html, '<i>' ), 'Titel ist escaped' );
tk_pruefen( str_contains( $html, 'Halle Süd' ), 'Ort sichtbar' );
tk_pruefen( str_contains( $html, 'Trainer: Anna' ) && ! str_contains( $html, 'Geheimnachname' ), 'Trainer nur mit Vorname' );
tk_pruefen( ! str_contains( $html, 'Fotomama' ), 'Fotoeltern für Besucher unsichtbar' );
tk_pruefen( ! str_contains( $html, 'Kindername' ) && ! str_contains( $html, 'hbaes-fcsjudo-ergebnisse' ), 'Ergebnisse ohne Freigabe unsichtbar' );

// Mit Freigabe: Ergebnisse mit Namensformat.
$GLOBALS['tk_einstellungen']['ergebnisse_oeffentlich'] = true;
$html = $p->frontend->html( array( 'anzahl' => 100 ) );
// Nachname ist „tktest_Kindername“, die Initiale also „t.“.
tk_pruefen( str_contains( $html, 'Lea t.' ) && ! str_contains( $html, 'Kindername' ), 'Ergebnisse öffentlich im Format Vorname + Initial' );
$html = $p->frontend->html(
	array(
		'anzahl'     => 100,
		'ergebnisse' => false,
		'trainer'    => false,
	)
);
tk_pruefen( ! str_contains( $html, 'hbaes-fcsjudo-ergebnisse' ) && ! str_contains( $html, 'Trainer:' ), 'Attribute blenden Ergebnisse und Trainer aus' );
$GLOBALS['tk_einstellungen']['ergebnisse_oeffentlich'] = false;

// Angemeldet mit Leserecht.
$presse = tk_benutzer( 'presse', 'Paula', 'Presse', 'subscriber' );
( new WP_User( $presse ) )->add_cap( Rechte::LESEN );
wp_set_current_user( $presse );
$html = $p->frontend->html( array( 'anzahl' => 100 ) );
tk_pruefen( ! str_contains( $html, 'Fotomama' ), 'Fotoeltern auch mit Leserecht nicht auf der Website' );
tk_pruefen( str_contains( $html, 'hbaes-fcsjudo-ergebnisse' ), 'Ergebnisse mit Leserecht sichtbar' );
tk_pruefen( ! str_contains( $html, '0170' ), 'Telefon erscheint nicht auf der Website' );

// Rechte: Bearbeiten schließt Lesen ein.
$bearb = tk_benutzer( 'bearb', 'Bea', 'Bearbeiterin', 'subscriber' );
( new WP_User( $bearb ) )->add_cap( Rechte::BEARBEITEN );
wp_set_current_user( $bearb );
tk_pruefen( Rechte::darf_lesen() && Rechte::darf_bearbeiten(), 'Bearbeiten schließt Lesen ein' );
wp_set_current_user( $presse );
tk_pruefen( Rechte::darf_lesen() && ! Rechte::darf_bearbeiten(), 'Leserecht allein erlaubt kein Bearbeiten' );
wp_set_current_user( 0 );
tk_pruefen( ! Rechte::darf_lesen(), 'Besucher haben kein Leserecht' );
tk_pruefen( get_role( 'administrator' )->has_cap( Rechte::BEARBEITEN ), 'Administratoren haben das Bearbeitungsrecht' );

// Monatsansicht.
$_GET[ Frontend::PARAM_MONAT ] = substr( $morgen, 0, 7 );
$html                          = $p->frontend->html( array( 'ansicht' => 'monat' ) );
tk_pruefen( str_contains( $html, 'hbaes-fcsjudo-monat-tabelle' ) && str_contains( $html, TK_PRAEFIX . 'Sichtbar' ), 'Monatsansicht enthält das Turnier' );
tk_pruefen( str_contains( $html, Frontend::PARAM_MONAT . '=' ), 'Monatsnavigation vorhanden' );
$_GET[ Frontend::PARAM_MONAT ] = '2099-01';
$html                          = $p->frontend->html( array( 'ansicht' => 'monat' ) );
tk_pruefen( ! str_contains( $html, TK_PRAEFIX . 'Sichtbar' ), 'Anderer Monat zeigt das Turnier nicht' );
unset( $_GET[ Frontend::PARAM_MONAT ] );

// Attribute und Shortcode.
$a = Frontend::attribute(
	array(
		'ansicht'  => 'x',
		'zeitraum' => 'y',
		'anzahl'   => 5000,
	)
);
tk_pruefen( 'liste' === $a['ansicht'] && 'kommende' === $a['zeitraum'] && 100 === $a['anzahl'], 'Ungültige Attribute werden korrigiert', $a );
$html = do_shortcode( '[fcs_judo_kalender anzahl="100" trainer="nein"]' );
tk_pruefen( str_contains( $html, TK_PRAEFIX . 'Sichtbar' ) && ! str_contains( $html, 'Trainer:' ), 'Shortcode mit Attributen' );
$html = do_shortcode( '[fcs_judo_kalender zeitraum="vergangene" anzahl="100"]' );
tk_pruefen( ! str_contains( $html, TK_PRAEFIX . 'Sichtbar' ), 'Kommendes Turnier nicht unter vergangene' );

// Block registriert und rendert.
tk_pruefen( WP_Block_Type_Registry::get_instance()->is_registered( 'hbaes-fcs-judo/kalender' ), 'Block registriert' );
$html = render_block(
	array(
		'blockName'    => 'hbaes-fcs-judo/kalender',
		'attrs'        => array( 'anzahl' => 100 ),
		'innerBlocks'  => array(),
		'innerHTML'    => '',
		'innerContent' => array(),
	)
);
tk_pruefen( str_contains( $html, 'wp-block-hbaes-fcs-judo-kalender' ) && str_contains( $html, TK_PRAEFIX . 'Sichtbar' ), 'Block rendert' );

// Absage auch in der Liste unter dem Monatskalender.
tk_turnier( 'Ausfall', '2031-03-08', array( 'status' => 'abgesagt' ) );
$_GET['fcsjudo_monat'] = '2031-03';

$html = $p->frontend->html( array( 'ansicht' => 'monat' ) );
unset( $_GET['fcsjudo_monat'] );
tk_pruefen( str_contains( $html, 'Ausfall</strong> <span class="hbaes-fcsjudo-abgesagt">abgesagt' ), 'Monatsliste zeigt Absage', $html );

// Block „Judo-Turniere“.
$block = static fn( array $attrs ): string => render_block(
	array(
		'blockName'    => 'hbaes-fcs-judo/turniere',
		'attrs'        => $attrs,
		'innerBlocks'  => array(),
		'innerHTML'    => '',
		'innerContent' => array(),
	)
);
$t2    = tk_turnier(
	'Pokal <b>',
	$morgen,
	array(
		'art'     => 'pokal',
		'ende'    => wp_date( 'Y-m-d', time() + 2 * DAY_IN_SECONDS ),
		'uhrzeit' => '09:30',
		'ort'     => 'Halle Nord',
		'notiz'   => 'GEHEIM',
	)
);
$p->turniere->trainer_setzen( $t2, array( $anna ) );
tk_turnier( 'Unsichtbar', $morgen, array( 'status' => 'ohne_teilnahme' ) );
$html = $block( array( 'anzahl' => 100 ) );
tk_pruefen( str_contains( $html, 'wp-block-hbaes-fcs-judo-turniere' ) && 5 === substr_count( $html, 'scope="col"' ), 'Tabelle mit fünf Spalten', $html );
tk_pruefen( str_contains( $html, 'Pokalturnier' ) && str_contains( $html, 'Halle Nord' ) && str_contains( $html, 'ab 09:30 Uhr' ), 'Art, Ort und Uhrzeit (auch mehrtägig)' );
tk_pruefen( str_contains( $html, '>Anna</td>' ) && ! preg_match( '/Geheimnachname|GEHEIM|Fotomama|Kindername/', $html ), 'Trainer nur mit Vorname, keine internen Angaben' );
tk_pruefen( str_contains( $html, 'Ausfall</span> <span class="hbaes-fcsjudo-abgesagt">' ), 'Absage erkennbar' );
tk_pruefen( ! str_contains( $html, 'Unsichtbar' ) && ! str_contains( $html, '<b>' ), 'Ohne Teilnahme fehlt, Titel ist escaped' );
tk_pruefen(
	! str_contains(
		$block(
			array(
				'zeitraum' => 'vergangene',
				'anzahl'   => 100,
			)
		),
		'Halle Nord'
	),
	'Zeitraum wirkt'
);
// Filter nach Art: Block, Kalender (Liste und Monat) und Shortcode.
$alle = array( 'anzahl' => 100 );
tk_pruefen( str_contains( $block( $alle + array( 'art' => 'pokal' ) ), 'Halle Nord' ) && ! str_contains( $block( $alle + array( 'art' => 'liga' ) ), 'Halle Nord' ), 'Block „Judo-Turniere“ filtert nach Art' );
tk_pruefen( str_contains( $p->frontend->html( $alle ), '<span class="hbaes-fcsjudo-art">Pokalturnier</span>' ), 'Kalenderliste zeigt die Art' );
tk_pruefen( ! str_contains( $p->frontend->html( $alle + array( 'art' => 'liga' ) ), 'Halle Nord' ), 'Kalenderliste filtert nach Art' );
$_GET['fcsjudo_monat'] = substr( $morgen, 0, 7 );
$monat                 = $p->frontend->html( array( 'ansicht' => 'monat' ) );
$monat_liga            = $p->frontend->html(
	array(
		'ansicht' => 'monat',
		'art'     => 'liga',
	)
);
unset( $_GET['fcsjudo_monat'] );
tk_pruefen( str_contains( $monat, 'Pokalturnier · Halle Nord' ) && ! str_contains( $monat_liga, 'Halle Nord' ), 'Monatsansicht zeigt und filtert die Art' );
tk_pruefen( str_contains( do_shortcode( '[fcs_judo_kalender anzahl="100" art="POKALturnier"]' ), 'Halle Nord' ) && ! str_contains( do_shortcode( '[fcs_judo_kalender anzahl="100" art="Quatsch"]' ), 'Halle Nord' ), 'Shortcode nimmt die Bezeichnung, Unbekanntes findet nichts' );
do_action( 'enqueue_block_editor_assets' );
$skript = implode( '', (array) wp_scripts()->get_data( 'hbaes-fcs-judo-turniere-editor-script', 'before' ) );
tk_pruefen( str_contains( $skript, 'hbaesFcsjudoArten' ) && str_contains( $skript, 'Pokalturnier' ), 'Arten im Editor verfügbar', $skript );

$kategorien = apply_filters( 'block_categories_all', array(), null );
$kategorien = Frontend::kategorie_registrieren( $kategorien );
tk_pruefen( 1 === count( array_keys( array_column( $kategorien, 'title' ), 'FC Schweitenkirchen', true ) ), 'Kategorie „FC Schweitenkirchen“ genau einmal', $kategorien );
$typen = WP_Block_Type_Registry::get_instance();
tk_pruefen( Frontend::KATEGORIE === $typen->get_registered( 'hbaes-fcs-judo/turniere' )->category && Frontend::KATEGORIE === $typen->get_registered( 'hbaes-fcs-judo/kalender' )->category, 'Beide Blöcke in der Kategorie' );

// Einstellungen bereinigen.
$e = Einstellungen::bereinigen(
	array(
		'trainer_rollen'         => array( 'administrator', 'gibtsnicht' ),
		'namensformat'           => 'x',
		'ergebnisse_oeffentlich' => '1',
	)
);
tk_pruefen( array( 'administrator' ) === $e['trainer_rollen'] && 'vorname_initial' === $e['namensformat'] && true === $e['ergebnisse_oeffentlich'], 'Einstellungen werden bereinigt', $e );

tk_ende();
