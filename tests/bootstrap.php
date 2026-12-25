<?php
/**
 * Gemeinsamer Start aller Testskripte: Schutzabfrage, Testeinstellungen, Sicherheitsnetz und Hilfsfunktionen.
 *
 * Ausführen nur über WP-CLI (`studio wp eval-file …` bzw. tests/alle-tests.ps1) und nur in einer lokalen oder
 * Entwicklungsumgebung. Die Einstellungen kommen per pre_option-Filter aus $GLOBALS['tk_einstellungen'], die echte
 * Option bleibt unangetastet.
 *
 * Sicherheitsnetz am Skriptanfang und -ende: löscht Turniere mit Titel „tktest_…“ (samt Trainern, Fotoeltern,
 * Ergebnissen), Judoka mit Nachname „tktest_…“, Benutzer „tktest_…“ und die Testrolle „tktest_trainer“. Nie mehr.
 *
 * @package HbaesFcsJudo
 */

use Hbaes\FcsJudo\Einstellungen;
use Hbaes\FcsJudo\Plugin;
use Hbaes\FcsJudo\Schema;

// Nur im WordPress-Kontext über WP-CLI.
if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

if ( ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
	echo 'Abbruch: Die Tests laufen nur in einer lokalen oder Entwicklungsumgebung, nicht in „' . wp_get_environment_type() . '“.' . PHP_EOL;
	exit( 1 );
}

if ( ! class_exists( Plugin::class ) ) {
	echo 'Abbruch: Plugin hbaes-fcs-judo ist nicht aktiv.' . PHP_EOL;
	exit( 1 );
}

require_once ABSPATH . 'wp-admin/includes/user.php';

/** Präfix aller Testdaten. */
const TK_PRAEFIX = 'tktest_';

/** Rolle für Testtrainer. */
const TK_ROLLE = 'tktest_trainer';

/**
 * Entfernt alle Testdaten (siehe Dateikommentar).
 *
 * @return void
 */
function tk_testdaten_entfernen(): void {
	global $wpdb;
	$muster = $wpdb->esc_like( TK_PRAEFIX ) . '%';
	$ids    = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE titel LIKE %s', Schema::tabelle( 'turniere' ), $muster ) );
	foreach ( $ids as $id ) {
		Plugin::instanz()->turniere->loeschen( (int) $id );
	}
	$jids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE nachname LIKE %s', Schema::tabelle( 'judoka' ), $muster ) );
	foreach ( $jids as $jid ) {
		$wpdb->delete( Schema::tabelle( 'teilnahmen' ), array( 'judoka_id' => (int) $jid ), array( '%d' ) );
		$wpdb->delete( Schema::tabelle( 'mannschaft_judoka' ), array( 'judoka_id' => (int) $jid ), array( '%d' ) );
		$wpdb->delete( Schema::tabelle( 'judoka' ), array( 'id' => (int) $jid ), array( '%d' ) );
	}
	$uids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE user_login LIKE %s", $muster ) );
	foreach ( $uids as $uid ) {
		wp_delete_user( (int) $uid );
	}
	remove_role( TK_ROLLE );
	tk_veranstaltungen_entfernen();
}

/**
 * Löscht Veranstaltungen, Orte und Medien mit „tktest_“ im Titel sowie FileBird-Ordner „tktest_…“.
 *
 * @return void
 */
function tk_veranstaltungen_entfernen(): void {
	global $wpdb;
	$muster = '%' . $wpdb->esc_like( TK_PRAEFIX ) . '%';
	$posts  = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type FROM {$wpdb->posts} WHERE post_type IN ('event', 'location', 'attachment') AND post_title LIKE %s ORDER BY post_type", $muster ) );
	add_filter( 'em_object_can_manage', '__return_true' );
	foreach ( $posts as $post ) {
		if ( 'event' === $post->post_type && class_exists( 'EM_Event' ) ) {
			( new EM_Event( (int) $post->ID, 'post_id' ) )->delete( true );
		} elseif ( 'location' === $post->post_type && class_exists( 'EM_Location' ) ) {
			( new EM_Location( (int) $post->ID, 'post_id' ) )->delete( true );
		} else {
			wp_delete_post( (int) $post->ID, true );
		}
	}
	remove_filter( 'em_object_can_manage', '__return_true' );
	// Events Manager lässt beim Löschen Zeilen in den eigenen Tabellen zurück.
	if ( defined( 'EM_EVENTS_TABLE' ) && defined( 'EM_LOCATIONS_TABLE' ) ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE event_name LIKE %s', EM_EVENTS_TABLE, $muster ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE location_name LIKE %s', EM_LOCATIONS_TABLE, $muster ) );
	}
	if ( class_exists( '\FileBird\Model\Folder' ) ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE name LIKE %s', $wpdb->prefix . 'fbv', $wpdb->esc_like( TK_PRAEFIX ) . '%' ) );
	}
}
tk_testdaten_entfernen();
register_shutdown_function( 'tk_testdaten_entfernen' );

// Einstellungen nur für diesen Lauf.
$GLOBALS['tk_einstellungen'] = array(
	'trainer_rollen'         => array( TK_ROLLE ),
	'namensformat'           => 'vorname_initial',
	'ergebnisse_oeffentlich' => false,
);
add_filter( 'pre_option_' . Einstellungen::OPTION, static fn() => $GLOBALS['tk_einstellungen'] );

// Abgleich mit Events Manager: in Tests aus, solange ein Test ihn nicht einschaltet.
$GLOBALS['tk_veranstaltungen'] = array( 'aktiv' => false );
add_filter( 'pre_option_' . \Hbaes\FcsJudo\Veranstaltungen::OPTION, static fn() => $GLOBALS['tk_veranstaltungen'] + array( 'ortsdaten' => false ) );

// Turnierarten: lesen und schreiben nur in $GLOBALS['tk_arten'] (false = nichts gespeichert).
$GLOBALS['tk_arten'] = false;
add_filter( 'pre_option_' . \Hbaes\FcsJudo\Arten::OPTION, static fn() => $GLOBALS['tk_arten'] ? $GLOBALS['tk_arten'] : \Hbaes\FcsJudo\Arten::standard() );
add_filter(
	'pre_update_option_' . \Hbaes\FcsJudo\Arten::OPTION,
	static function ( $neu, $alt ) {
		$GLOBALS['tk_arten'] = $neu;
		return $alt;
	},
	10,
	2
);

add_role( TK_ROLLE, 'Testtrainer', array( 'read' => true ) );

// Tests verschicken nie echte E-Mails: wp_mail() endet hier und merkt sich die Nachricht. $GLOBALS['tk_mail_ok']
// = false simuliert einen Versandfehler.
$GLOBALS['tk_mails']   = array();
$GLOBALS['tk_mail_ok'] = true;
add_filter(
	'pre_wp_mail',
	static function ( $vorher, $mail ) {
		$GLOBALS['tk_mails'][] = $mail;
		return $GLOBALS['tk_mail_ok'];
	},
	PHP_INT_MAX,
	2
);

$GLOBALS['tk_ok']     = 0;
$GLOBALS['tk_fehler'] = 0;

/**
 * Gibt „OK …“ oder „FEHLER …“ aus.
 *
 * @param bool   $bedingung Erwartung erfüllt.
 * @param string $text      Beschreibung.
 * @param mixed  $ist       Tatsächlicher Wert (nur bei Fehlern ausgegeben).
 * @return void
 */
function tk_pruefen( bool $bedingung, string $text, mixed $ist = null ): void {
	if ( $bedingung ) {
		++$GLOBALS['tk_ok'];
		echo 'OK ' . $text . PHP_EOL;
		return;
	}
	++$GLOBALS['tk_fehler'];
	echo 'FEHLER ' . $text . ( null === $ist ? '' : ' (ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ) . ')' ) . PHP_EOL;
}

/**
 * Legt einen Testbenutzer an.
 *
 * @param string $name    Teil des Logins.
 * @param string $vorname Vorname.
 * @param string $nachname Nachname.
 * @param string $rolle   Rolle.
 * @return int Benutzer-ID.
 */
function tk_benutzer( string $name, string $vorname, string $nachname, string $rolle = TK_ROLLE ): int {
	$id = wp_insert_user(
		array(
			'user_login'   => TK_PRAEFIX . $name,
			'user_email'   => TK_PRAEFIX . $name . '@example.test',
			'user_pass'    => wp_generate_password(),
			'first_name'   => $vorname,
			'last_name'    => $nachname,
			'display_name' => trim( $vorname . ' ' . $nachname ),
			'role'         => $rolle,
		)
	);
	return is_wp_error( $id ) ? 0 : (int) $id;
}

/**
 * Legt ein Testturnier an.
 *
 * @param string               $titel Titel ohne Präfix.
 * @param string               $beginn JJJJ-MM-TT.
 * @param array<string, mixed> $weitere Weitere Felder.
 * @return int Turnier-ID (0 bei Fehler).
 */
function tk_turnier( string $titel, string $beginn, array $weitere = array() ): int {
	$id = Plugin::instanz()->turniere->speichern(
		0,
		array_merge(
			array(
				'titel'  => TK_PRAEFIX . $titel,
				'beginn' => $beginn,
			),
			$weitere
		)
	);
	return is_wp_error( $id ) ? 0 : $id;
}

/**
 * Legt einen Testjudoka an.
 *
 * @param string $vorname  Vorname.
 * @param string $nachname Nachname ohne Präfix.
 * @param int    $jahrgang Jahrgang.
 * @return int Judoka-ID (0 bei Fehler).
 */
function tk_judoka( string $vorname, string $nachname, int $jahrgang = 2014 ): int {
	$id = Plugin::instanz()->judoka->speichern(
		0,
		array(
			'vorname'  => $vorname,
			'nachname' => TK_PRAEFIX . $nachname,
			'jahrgang' => $jahrgang,
			'aktiv'    => 1,
		)
	);
	return is_wp_error( $id ) ? 0 : $id;
}

/**
 * Zusammenfassung am Ende.
 *
 * @return void
 */
function tk_ende(): void {
	echo 'Prüfungen: ' . $GLOBALS['tk_ok'] . ' OK, ' . $GLOBALS['tk_fehler'] . ' FEHLER' . PHP_EOL;
}
