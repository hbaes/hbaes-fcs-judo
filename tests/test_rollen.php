<?php
require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Einstellungen;
use Hbaes\FcsJudo\Plugin;
use Hbaes\FcsJudo\Rechte;
use Hbaes\FcsJudo\Rollen;

$p = Plugin::instanz();

// Rollen sind angelegt (init-Hook) und die Version ist gemerkt.
tk_pruefen( Rollen::VERSION === (int) get_option( Rollen::OPTION ), 'Rollenversion gespeichert' );
foreach ( Rollen::alle() as $slug => $rolle ) {
	tk_pruefen( null !== get_role( $slug ), 'Rolle vorhanden: ' . $rolle['name'] );
}

// Rechte je Rolle mit echten Benutzern: lesen, bearbeiten, verwalten.
// Geprüft wird die Vorgabe des Plugins über eine Kopie der Rolle, weil die echte in Members angepasst sein kann.
$soll = array(
	Rollen::TRAINER    => array( true, true, false ),
	Rollen::PRESSEWART => array( true, false, false ),
	Rollen::ADMIN      => array( true, true, true ),
);
foreach ( $soll as $slug => $erwartet ) {
	$uid      = tk_benutzer( $slug, 'Test', 'Rolle', '' );
	$benutzer = new WP_User( $uid );
	foreach ( Rollen::alle()[ $slug ]['rechte'] as $recht ) {
		$benutzer->add_cap( $recht );
	}
	wp_set_current_user( $uid );
	$ist = array( Rechte::darf_lesen(), Rechte::darf_bearbeiten(), current_user_can( Rechte::VERWALTEN ) );
	tk_pruefen( $erwartet === $ist, 'Rechte von ' . $slug, $ist );
	tk_pruefen( current_user_can( 'read' ) && ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_posts' ) && ! current_user_can( 'list_users' ), 'Keine weiteren WordPress-Rechte: ' . $slug );
}

// Administratoren und andere Rollen mit manage_options behalten die Einstellungen.
tk_pruefen( get_role( 'administrator' )->has_cap( Rechte::VERWALTEN ), 'Administratoren haben das Recht für Einstellungen' );
$andere   = tk_benutzer( 'andere', 'Test', 'Andere', 'subscriber' );
$benutzer = new WP_User( $andere );
wp_set_current_user( $andere );
tk_pruefen( ! current_user_can( Rechte::VERWALTEN ), 'Abonnenten dürfen nichts verwalten' );
$benutzer->add_cap( 'manage_options' );
wp_set_current_user( 0 );
wp_set_current_user( $andere );
tk_pruefen( current_user_can( Rechte::VERWALTEN ) && ! Rechte::darf_lesen(), 'manage_options schließt nur das Verwalten ein' );
$benutzer->add_cap( Rechte::VERWALTEN, false );
wp_set_current_user( 0 );
wp_set_current_user( $andere );
tk_pruefen( ! current_user_can( Rechte::VERWALTEN ), 'Ausdrücklich verweigertes Recht bleibt verweigert' );
wp_set_current_user( 0 );

// Vorhandene Rollen werden nicht geändert (nur im Speicher verändert, nicht in der Datenbank).
$rolle  = get_role( Rollen::PRESSEWART );
$vorher = $rolle->capabilities;

$rolle->capabilities['tktest_recht'] = true;
$p->rollen->anlegen();
tk_pruefen( isset( get_role( Rollen::PRESSEWART )->capabilities['tktest_recht'] ), 'Angepasste Rolle bleibt beim Anlegen erhalten' );
$rolle->capabilities = $vorher;

// Trainerrolle ist Standard für die Trainerauswahl.
tk_pruefen( array( Rollen::TRAINER ) === Einstellungen::STANDARD['trainer_rollen'], 'Trainerrolle ist Standard' );
$GLOBALS['tk_einstellungen']['trainer_rollen'] = array( Rollen::TRAINER );

$trainer = tk_benutzer( 'trainer', 'Anna', 'Geheimnachname', Rollen::TRAINER );
tk_pruefen( $p->trainer->ist_trainer( $trainer ), 'Benutzer mit der Trainerrolle ist als Trainer wählbar' );
$GLOBALS['tk_einstellungen']['trainer_rollen'] = array();
tk_pruefen( ! $p->trainer->ist_trainer( $trainer ), 'Bewusst leere Trainerrollen bleiben leer' );

tk_ende();
