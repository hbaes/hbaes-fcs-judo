<?php
/**
 * Tabs der Einstellungen: Jeder Tab speichert nur seine eigenen Felder.
 *
 * @package HbaesFcsJudo
 */

require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Admin\Einstellungsseite;
use Hbaes\FcsJudo\Admin\Veranstaltungsseite;
use Hbaes\FcsJudo\Einstellungen;
use Hbaes\FcsJudo\Plugin;

$p     = Plugin::instanz();
$seite = new Einstellungsseite( $p->einstellungen, new Veranstaltungsseite( $p->veranstaltungen, $p->turnierbilder ) );

// Speichern abfangen: Wert merken und den alten zurückgeben, dann schreibt update_option() nichts.
$gemerkt = null;
add_filter(
	'pre_update_option_' . Einstellungen::OPTION,
	static function ( $neu, $alt ) use ( &$gemerkt ) {
		$gemerkt = $neu;
		return $alt;
	},
	10,
	2
);
add_filter(
	'wp_redirect',
	static function ( $ziel ) {
		throw new RuntimeException( $ziel ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	},
	1
);
wp_set_current_user( tk_benutzer( 'admin', 'Ada', 'Admin', 'hbaes_fcsjudo_admin' ) );

$absenden = static function ( array $felder ) use ( $seite ): string {
	$_POST                = $felder;
	$_REQUEST['_wpnonce'] = wp_create_nonce( Einstellungsseite::AKTION );
	try {
		$seite->speichern();
	} catch ( RuntimeException $e ) {
		return $e->getMessage();
	}
};

$GLOBALS['tk_einstellungen'] = array(
	'trainer_rollen'         => array( TK_ROLLE ),
	'namensformat'           => 'voll',
	'ergebnisse_oeffentlich' => true,
	'mail_ergebnisse'        => true,
	'mail_erinnerung'        => false,
	'mail_vorab'             => true,
	'vorab_tage'             => 7,
);

$ziel = $absenden(
	array(
		'tab'           => 'mails',
		'einstellungen' => array(
			'mail_erinnerung' => '1',
			'vorab_tage'      => '5',
			'namensformat'    => 'vorname',
		),
	)
);
tk_pruefen( str_contains( $ziel, 'tab=mails' ), 'Zurück zum Tab „E-Mails“', $ziel );
tk_pruefen( true === $gemerkt['mail_erinnerung'] && false === $gemerkt['mail_vorab'] && false === $gemerkt['mail_ergebnisse'] && 5 === $gemerkt['vorab_tage'], 'E-Mail-Felder gespeichert', $gemerkt );
tk_pruefen( array( TK_ROLLE ) === $gemerkt['trainer_rollen'] && 'voll' === $gemerkt['namensformat'] && true === $gemerkt['ergebnisse_oeffentlich'], 'Allgemeine Felder unverändert', $gemerkt );

$ziel = $absenden( array( 'einstellungen' => array( 'namensformat' => 'vorname' ) ) );
tk_pruefen( ! str_contains( $ziel, 'tab=' ), 'Zurück zum Tab „Allgemein“', $ziel );
tk_pruefen( 'vorname' === $gemerkt['namensformat'] && false === $gemerkt['ergebnisse_oeffentlich'] && array() === $gemerkt['trainer_rollen'], 'Allgemeine Felder gespeichert', $gemerkt );
tk_pruefen( true === $gemerkt['mail_ergebnisse'] && false === $gemerkt['mail_erinnerung'] && true === $gemerkt['mail_vorab'] && 7 === $gemerkt['vorab_tage'], 'E-Mail-Felder unverändert', $gemerkt );

// Google-Maps-Schlüssel: eigener, sonst aus Events Manager.
add_filter( 'pre_option_dbem_google_maps_browser_key', static fn() => 'tktest-em-wxyz' );
$absenden( array( 'einstellungen' => array( 'maps_schluessel' => ' AIza_Test-1"> ' ) ) );
tk_pruefen( 'AIza_Test-1' === $gemerkt['maps_schluessel'], 'Schlüssel bereinigt gespeichert', $gemerkt['maps_schluessel'] );
$GLOBALS['tk_einstellungen']['maps_schluessel'] = 'eigener';
$absenden( array( 'tab' => 'mails' ) );
tk_pruefen( 'eigener' === $gemerkt['maps_schluessel'] && 'eigener' === $p->einstellungen->maps_schluessel(), 'Eigener Schlüssel gilt, Tab „E-Mails“ ändert ihn nicht' );
unset( $GLOBALS['tk_einstellungen']['maps_schluessel'] );
tk_pruefen( 'tktest-em-wxyz' === $p->einstellungen->maps_schluessel(), 'Ohne eigenen der aus Events Manager' );

$html      = static function ( string $tab ) use ( $seite ): string {
	$_GET['tab'] = $tab;
	ob_start();
	$seite->anzeigen();
	return (string) ob_get_clean();
};
$mails     = $html( 'mails' );
$allgemein = $html( '' );
tk_pruefen( str_contains( $mails, 'einstellungen[mail_vorab]' ) && ! str_contains( $mails, 'einstellungen[namensformat]' ), 'Tab „E-Mails“ zeigt nur E-Mail-Felder' );
tk_pruefen( str_contains( $allgemein, 'einstellungen[namensformat]' ) && ! str_contains( $allgemein, 'einstellungen[mail_vorab]' ), 'Tab „Allgemein“ ohne E-Mail-Felder' );
tk_pruefen( str_contains( $allgemein, 'endet auf „wxyz“' ) && ! str_contains( $allgemein, 'tktest-em' ), 'Übernommener Schlüssel nur mit den letzten Zeichen' );

tk_ende();
