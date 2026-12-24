<?php
require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Ical;
use Hbaes\FcsJudo\Plugin;

$p = Plugin::instanz();

/**
 * Entfaltet den Kalender und liefert den VEVENT-Block eines Turniers.
 *
 * @param string $ics Kalender.
 * @param int    $id  Turnier-ID.
 * @return string Leer, wenn nicht enthalten.
 */
function tk_vevent( string $ics, int $id ): string {
	foreach ( explode( 'BEGIN:VEVENT', str_replace( "\r\n ", '', $ics ) ) as $block ) {
		if ( str_contains( $block, 'UID:turnier-' . $id . '@' ) ) {
			return $block;
		}
	}
	return '';
}

// Zeitzone für diesen Lauf festlegen, damit die UTC-Umrechnung prüfbar ist.
add_filter( 'pre_option_timezone_string', static fn() => 'Europe/Berlin' );

$jahr   = (int) wp_date( 'Y' ) + 1;
$sommer = tk_turnier(
	'Sommer; A, B \\ C',
	$jahr . '-07-10',
	array(
		'uhrzeit'      => '09:30',
		'ort'          => 'Halle Süd, Pfaffenhofen',
		'adresse'      => 'Geheimstraße 1',
		'veranstalter' => 'Ausrichterverein',
		'notiz'        => 'Interne Notiz',
		'link'         => 'https://example.test/ausschreibung',
	)
);
$winter = tk_turnier( 'Winter', $jahr . '-01-10', array( 'uhrzeit' => '09:30' ) );
$ganz   = tk_turnier( 'Ganztags', $jahr . '-03-14' );
$mehr   = tk_turnier(
	'Mehrtägig',
	$jahr . '-12-30',
	array(
		'ende'    => ( $jahr + 1 ) . '-01-01',
		'uhrzeit' => '10:00',
	)
);
$ab     = tk_turnier( 'Abgesagtes', $jahr . '-04-01', array( 'status' => 'abgesagt' ) );
$lang   = tk_turnier( str_repeat( 'Ä', 120 ), $jahr . '-05-01' );
$kurz   = tk_turnier( 'Letzter Monat', wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ) );
$alt    = tk_turnier( 'Uralt', wp_date( 'Y-m-d', time() - 500 * DAY_IN_SECONDS ) );

$anna = tk_benutzer( 'anna', 'Annatrainerin', 'Geheimnachname' );
$p->turniere->trainer_setzen( $sommer, array( $anna ) );
$p->turniere->fotoeltern_setzen( $sommer, array( array( 'name' => 'Fotomama Fiona' ) ) );
$lea = tk_judoka( 'Leajudoka', 'Kindername' );
$p->ergebnisse->setzen(
	$sommer,
	array(
		array(
			'judoka_id' => $lea,
			'platz'     => 1,
		),
	)
);

wp_set_current_user( 0 );
$ics = $p->ical->kalender();

// Aufbau.
tk_pruefen( str_starts_with( $ics, "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n" ) && str_ends_with( $ics, "END:VCALENDAR\r\n" ), 'Rahmen des Kalenders' );
tk_pruefen( ! preg_match( '/(?<!\r)\n/', $ics ), 'Zeilenenden sind CRLF' );
tk_pruefen( max( array_map( 'strlen', explode( "\r\n", $ics ) ) ) <= 75, 'Keine Zeile über 75 Bytes' );
tk_pruefen( ! in_array( false, array_map( static fn( $z ) => mb_check_encoding( $z, 'UTF-8' ), explode( "\r\n", $ics ) ), true ), 'Umbruch trennt keine UTF-8-Zeichen' );
tk_pruefen( str_contains( tk_vevent( $ics, $lang ), 'SUMMARY:' . TK_PRAEFIX . str_repeat( 'Ä', 120 ) . "\r\n" ), 'Langer Titel bleibt vollständig' );

// Termine.
$v = tk_vevent( $ics, $sommer );
tk_pruefen( str_contains( $v, 'DTSTART:' . $jahr . "0710T073000Z\r\n" ) && ! str_contains( $v, 'DTEND' ), 'Uhrzeit im Sommer in UTC, ohne Ende', $v );
tk_pruefen( str_contains( tk_vevent( $ics, $winter ), 'DTSTART:' . $jahr . "0110T083000Z\r\n" ), 'Uhrzeit im Winter in UTC' );
$g = tk_vevent( $ics, $ganz );
tk_pruefen( str_contains( $g, 'DTSTART;VALUE=DATE:' . $jahr . "0314\r\n" ) && str_contains( $g, 'DTEND;VALUE=DATE:' . $jahr . "0315\r\n" ), 'Ohne Uhrzeit ganztägig', $g );
$m = tk_vevent( $ics, $mehr );
tk_pruefen( str_contains( $m, 'DTSTART;VALUE=DATE:' . $jahr . "1230\r\n" ) && str_contains( $m, 'DTEND;VALUE=DATE:' . ( $jahr + 1 ) . "0102\r\n" ), 'Mehrtägig: Ende ist der Folgetag', $m );
$a = tk_vevent( $ics, $ab );
tk_pruefen( str_contains( $a, "STATUS:CANCELLED\r\n" ) && str_contains( $a, 'SUMMARY:Abgesagt: ' . TK_PRAEFIX ), 'Absage gekennzeichnet', $a );
tk_pruefen( '' !== tk_vevent( $ics, $kurz ) && '' === tk_vevent( $ics, $alt ), 'Nur die letzten 12 Monate' );

// Texte und Datenschutz.
tk_pruefen( str_contains( $v, 'SUMMARY:' . TK_PRAEFIX . 'Sommer\\; A\\, B \\\\ C' . "\r\n" ), 'Sonderzeichen maskiert', $v );
tk_pruefen( str_contains( $v, "LOCATION:Halle Süd\\, Pfaffenhofen\r\n" ), 'Ort enthalten' );
$flach  = str_replace( "\r\n ", '', $ics );
$geheim = array( 'Annatrainerin', 'Geheimnachname', 'Fotomama', 'Leajudoka', 'Kindername', 'Geheimstraße', 'Ausrichterverein', 'Interne Notiz', 'ausschreibung' );
foreach ( $geheim as $wort ) {
	tk_pruefen( ! str_contains( $flach, $wort ), 'Nicht im Feed: ' . $wort );
}
wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
tk_pruefen( $ics === $p->ical->kalender(), 'Für Administratoren derselbe Inhalt' );
wp_set_current_user( 0 );

// Adressen und Links auf der Website.
tk_pruefen( str_contains( Ical::url(), Ical::PARAM . '=1' ) && str_starts_with( Ical::url( true ), 'webcal://' ), 'Adressen des Feeds', Ical::url( true ) );
foreach ( array( 'liste', 'monat' ) as $ansicht ) {
	$html = $p->frontend->html( array( 'ansicht' => $ansicht ) );
	tk_pruefen( str_contains( $html, 'href="webcal://' ) && str_contains( $html, esc_url( Ical::url() ) ), 'Abo-Links in der Ansicht ' . $ansicht );
}
tk_pruefen( ! str_contains( $p->frontend->html( array( 'abo' => false ) ), Ical::PARAM ), 'Attribut blendet die Abo-Links aus' );
tk_pruefen( ! str_contains( do_shortcode( '[fcs_judo_kalender abo="nein"]' ), Ical::PARAM ), 'Shortcode blendet die Abo-Links aus' );

tk_ende();
