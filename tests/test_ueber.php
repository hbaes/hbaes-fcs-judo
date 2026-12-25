<?php
require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Admin\Ueberseite;
use Hbaes\FcsJudo\Rechte;

/**
 * HTML der Seite für einen neuen Testbenutzer.
 *
 * @param string $name  Teil des Logins.
 * @param string $recht Zusätzliches Recht.
 * @return string
 */
function tk_ueber( string $name, string $recht ): string {
	$id = tk_benutzer( $name, 'Test', 'Über', 'subscriber' );
	if ( '' !== $recht ) {
		( new WP_User( $id ) )->add_cap( $recht );
	}
	wp_set_current_user( $id );
	ob_start();
	try {
		( new Ueberseite() )->anzeigen();
	} catch ( RuntimeException $e ) {
		echo 'GESPERRT';
	}
	return (string) ob_get_clean();
}

$abbruch = static function (): never {
	throw new RuntimeException( 'wp_die' );
};
add_filter( 'wp_die_handler', static fn() => $abbruch, 999 );

$html = tk_ueber( 'presse', Rechte::LESEN );
tk_pruefen( str_contains( $html, 'Über FCS Judo' ) && str_contains( $html, HBAES_FCSJUDO_VERSION ), 'Seite mit Leserecht, Version sichtbar' );
tk_pruefen( 1 === substr_count( $html, 'class="erlaubt"' ) && 2 === substr_count( $html, 'class="verboten"' ), 'Leserecht: ein Recht erlaubt' );
tk_pruefen( str_contains( $html, 'Neu in Version ' . HBAES_FCSJUDO_VERSION ), 'Changelog passt zur Version' );
$html = tk_ueber( 'bearb', Rechte::BEARBEITEN );
tk_pruefen( 2 === substr_count( $html, 'class="erlaubt"' ), 'Bearbeitungsrecht: zwei Rechte erlaubt' );
tk_pruefen( 'GESPERRT' === tk_ueber( 'fremd', '' ), 'Ohne Leserecht gesperrt' );
wp_set_current_user( 0 );

// Changelog lesen.
$pfad = wp_tempnam( 'tktest_readme.txt' );
file_put_contents( $pfad, "== Changelog ==\r\n\r\n= 9.1 =\r\n* Eins\r\n* Zwei <b>\r\n\r\n= 9.0 =\r\n* Alt\r\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$neu = Ueberseite::neuigkeiten( $pfad );
tk_pruefen(
	array(
		'version' => '9.1',
		'punkte'  => array( 'Eins', 'Zwei <b>' ),
	) === $neu,
	'Nur der oberste Eintrag',
	$neu
);
file_put_contents( $pfad, 'ohne' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
tk_pruefen( array() === Ueberseite::neuigkeiten( $pfad ), 'Ohne Changelog leer' );
wp_delete_file( $pfad );
tk_pruefen( array() === Ueberseite::neuigkeiten( $pfad ), 'Fehlende Datei leer' );

tk_ende();
