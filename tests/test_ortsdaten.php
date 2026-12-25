<?php
/**
 * Veranstaltungsorte: Suche nach vorhandenen und Ergänzung aus OpenStreetMap und Wikipedia.
 *
 * Keine echten Anfragen: pre_http_request beantwortet alles. Auch der echte Cron-Plan bleibt unberührt.
 *
 * @package HbaesFcsJudo
 */

require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Ortsdaten;
use Hbaes\FcsJudo\Plugin;
use Hbaes\FcsJudo\Turnierbilder;
use Hbaes\FcsJudo\Veranstaltungen;

if ( ! Veranstaltungen::verfuegbar() ) {
	tk_pruefen( false, 'Events Manager ist aktiv' );
	tk_ende();
	return;
}

// Suche nach vorhandenen Orten.
$zeile = static fn( int $id, string $name, string $strasse, string $plz, string $stadt ) => (object) array(
	'location_id'       => $id,
	'location_name'     => $name,
	'location_address'  => $strasse,
	'location_postcode' => $plz,
	'location_town'     => $stadt,
);
$orte  = array(
	$zeile( 1, 'Schulturnhalle', 'Schulstraße 5', '85301', 'Schweitenkirchen' ),
	$zeile( 2, 'Jahnhalle', 'Münchener Straße 12', '', 'Musterstadt' ),
	$zeile( 3, 'Stadion', 'Am Sportplatz', '85301', 'Schweitenkirchen' ),
);
$suche = static fn( string $name, string $adresse ): int => (int) ( Veranstaltungen::passender_ort( $orte, $name, Veranstaltungen::adresse_zerlegen( $adresse, $name ) )->location_id ?? 0 );
foreach (
	array(
		array( 1, 'Dreifachhalle', 'Schulstr. 5, 85301 Schweitenkirchen', 'Gleiche Adresse, anderer Name' ),
		array( 0, 'Dreifachhalle', 'Schulstr. 5a, 85301 Schweitenkirchen', 'Andere Hausnummer: kein Treffer' ),
		array( 0, 'Dreifachhalle', 'Schulstr. 5, 80331 München', 'Andere PLZ: kein Treffer' ),
		array( 0, 'Schulturnhalle', 'Schulstr. 5, 80331 München', 'Gleicher Name und Straße, andere PLZ: kein Treffer' ),
		array( 2, 'Halle Süd', 'Muenchener Strasse 12, 99999 Musterstadt', 'Ohne PLZ zählt die Stadt, Umlaut als ue' ),
		array( 2, 'Jahn-Halle', 'Münchner Straße 12, 99999 Musterstadt', 'Tippfehler in der Straße bei gleichem Namen' ),
		array( 0, 'Eishalle', 'Münchner Straße 12, 99999 Musterstadt', 'Tippfehler und anderer Name: kein Treffer' ),
		array( 0, 'Schulturnhalle', 'Schillstr. 5, 85301 Schweitenkirchen', 'Kurzer, ähnlicher Straßenname: kein Treffer' ),
		array( 0, 'Eishalle', 'Am Sportplatz, 85301 Schweitenkirchen', 'Straße ohne Hausnummer und anderer Name: kein Treffer' ),
		array( 1, 'schulturnhalle', '', 'Nur der Name' ),
	) as $f
) {
	tk_pruefen( $suche( $f[1], $f[2] ) === $f[0], $f[3], $suche( $f[1], $f[2] ) );
}

// Cron nur mitschreiben.
$geplant = array();
add_filter( 'pre_get_scheduled_event', static fn( $v, $hook ) => Ortsdaten::HOOK === $hook ? false : $v, 10, 2 );
add_filter(
	'pre_schedule_event',
	static function ( $v, $ereignis ) use ( &$geplant ) {
		if ( Ortsdaten::HOOK !== $ereignis->hook ) {
			return $v;
		}
		$geplant[] = $ereignis->timestamp - time();
		return true;
	},
	10,
	2
);
// Der Lauf darf nur Testorte finden, nie echte vorgemerkte.
add_action(
	'pre_get_posts',
	static function ( $q ) {
		if ( Ortsdaten::META === $q->get( 'meta_key' ) ) {
			global $wpdb;
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'location' AND post_title LIKE %s", $wpdb->esc_like( TK_PRAEFIX ) . '%' ) );
			$q->set( 'post__in', $ids ? $ids : array( 0 ) );
		}
	}
);

// Antworten der Dienste.
$anfragen = array();
$ausfall  = false;
$haus     = array(
	'lat'     => '48.50812345',
	'lon'     => '11.6',
	'name'    => '',
	'address' => array(
		'road'     => 'Schulstraße',
		'postcode' => '85301',
		'state'    => 'Bayern',
	),
);
$gemeinde = array(
	'lat'       => '48.5',
	'lon'       => '11.5',
	'name'      => 'Schweitenkirchen',
	'address'   => array( 'state' => 'Bayern' ),
	'extratags' => array( 'wikipedia' => 'de:Schweitenkirchen' ),
);
add_filter(
	'pre_http_request',
	static function ( $v, $args, $url ) use ( &$anfragen, &$ausfall, &$haus, $gemeinde ) {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $p );
		$anfragen[] = array(
			'p'   => $p,
			'ua'  => $args['user-agent'],
			'url' => $url,
		);
		if ( str_contains( $url, 'wikipedia.org' ) ) {
			$daten = array(
				'query' => array(
					'pages' => array(
						array(
							'title'   => $p['titles'],
							'extract' => "Schweitenkirchen (sprich [ˈʃvaɪ̯(t)n̩]) ist eine <b>Gemeinde</b> (Oberbayern).\n\n",
							'fullurl' => 'https://de.wikipedia.org/wiki/Schweitenkirchen',
						),
					),
				),
			);
		} else {
			$treffer = isset( $p['street'] ) ? $haus : $gemeinde;
			$daten   = $treffer ? array( $treffer ) : array();
		}
		return array(
			'headers'  => array(),
			'cookies'  => array(),
			'filename' => null,
			'body'     => wp_json_encode( $daten ),
			'response' => array(
				'code'    => $ausfall ? 503 : 200,
				'message' => '',
			),
		);
	},
	10,
	3
);

$GLOBALS['tk_veranstaltungen'] = array(
	'aktiv'     => true,
	'ortsdaten' => true,
);
$p                             = Plugin::instanz();
$v                             = new Veranstaltungen( $p->turniere, new Turnierbilder( array( 'tktest_leer' ), get_temp_dir() . 'tktest_fehlt/' ), new Ortsdaten( 0 ) );
$ort_von                       = static fn( int $turnier ): EM_Location => new EM_Location( (int) ( new EM_Event( $v->veranstaltung( $turnier ), 'post_id' ) )->location_id );
$anlegen                       = static function ( string $name, string $ort, string $adresse ) use ( $v ): int {
	$id = tk_turnier(
		$name,
		'2031-05-10',
		array(
			'ort'     => $ort,
			'adresse' => $adresse,
		)
	);
	$v->bei_speichern( $id );
	return $id;
};

// Neuer Ort: erst vormerken, Anfragen nur im Hintergrund.
$id  = $anlegen( 'eins', 'tktest_Halle', 'Schulstraße 5, 85301 Schweitenkirchen' );
$ort = $ort_von( $id );
tk_pruefen( 'offen' === get_post_meta( $ort->post_id, Ortsdaten::META, true ) && 1 === count( $geplant ), 'Neuer Ort vorgemerkt, Lauf geplant', $geplant );
tk_pruefen( ! $anfragen, 'Beim Speichern keine Anfrage' );
$id2 = $anlegen( 'zwei', 'tktest_Andere Halle', 'Schulstr. 5, 85301 Schweitenkirchen' );
tk_pruefen( (int) $ort_von( $id2 )->location_id === (int) $ort->location_id, 'Gleiche Adresse: vorhandener Ort' );

tk_pruefen( 1 === $v->orte_ergaenzen(), 'Ein Ort ergänzt' );
$ort = $ort_von( $id );
tk_pruefen( abs( (float) $ort->location_latitude - 48.508123 ) < 0.00001 && abs( (float) $ort->location_longitude - 11.6 ) < 0.00001, 'Koordinaten der Straße', $ort->location_latitude );
tk_pruefen( 'Bayern' === $ort->location_state && 'tktest_Halle' === $ort->location_name, 'Bundesland ergänzt, Name unverändert', $ort->location_state );
$text = (string) get_post_field( 'post_content', $ort->post_id, 'raw' );
tk_pruefen( str_contains( $text, 'Schweitenkirchen ist eine' ) && str_contains( $text, '(Oberbayern)' ) && ! str_contains( $text, '<b>' ), 'Wikipedia-Text, ohne fremdes HTML und Lautschrift', $text );
tk_pruefen( str_contains( $text, 'CC BY-SA 4.0' ) && str_contains( $text, 'https://de.wikipedia.org/wiki/Schweitenkirchen' ) && str_contains( $text, 'openstreetmap.org/copyright' ), 'Quellen und Lizenz genannt', $text );
tk_pruefen( 3 === count( $anfragen ), 'Drei Anfragen', count( $anfragen ) );
tk_pruefen( ! str_contains( wp_json_encode( $anfragen ), 'tktest' ), 'Weder Turnier noch Name des Ortes werden übertragen' );
$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
tk_pruefen( ! array_filter( $anfragen, static fn( $a ) => str_contains( $a['ua'], $host ) || ! str_starts_with( $a['ua'], 'WordPress-Turnierkalender/' ) ), 'Allgemeine Kennung ohne Adresse der Website' );

// Jeder Ort nur einmal.
$anfragen = array();
$v->bei_speichern( $id );
tk_pruefen( 0 === $v->orte_ergaenzen() && ! $anfragen, 'Kein zweites Mal' );

// Eigene Beschreibung: nichts abfragen, nichts ändern.
$id3 = $anlegen( 'drei', 'tktest_Eigen', 'Ringweg 7, 85301 Schweitenkirchen' );
$o3  = $ort_von( $id3 );
wp_update_post(
	array(
		'ID'           => $o3->post_id,
		'post_content' => 'Eigener Text',
	)
);
$anfragen = array();
tk_pruefen( 0 === $v->orte_ergaenzen() && ! $anfragen && 'Eigener Text' === get_post_field( 'post_content', $o3->post_id, 'raw' ), 'Eigene Beschreibung bleibt, keine Anfrage' );

// Straße unbekannt: keine Koordinaten der Stadtmitte.
$haus = null;
$id4  = $anlegen( 'vier', 'tktest_Unbekannt', 'Nirgendweg 9, 85301 Schweitenkirchen' );
$v->orte_ergaenzen();
$o4 = $ort_von( $id4 );
tk_pruefen( ! (float) $o4->location_latitude && 'Bayern' === $o4->location_state, 'Unbekannte Straße: keine Koordinaten, aber Bundesland', $o4->location_latitude );

// Ausfall: dreimal versuchen, dann aufgeben.
$ausfall = true;
$id5     = $anlegen( 'fuenf', 'tktest_Ausfall', 'Bergweg 3, 85301 Schweitenkirchen' );
$o5      = $ort_von( $id5 );
$geplant = array();
$v->orte_ergaenzen();
tk_pruefen( 'offen' === get_post_meta( $o5->post_id, Ortsdaten::META, true ) && $geplant && $geplant[0] > 3000, 'Ausfall: später erneut', $geplant );
$v->orte_ergaenzen();
$v->orte_ergaenzen();
$anfragen = array();
$v->orte_ergaenzen();
tk_pruefen( 'erledigt' === get_post_meta( $o5->post_id, Ortsdaten::META, true ) && ! $anfragen, 'Nach drei Versuchen Schluss' );
$ausfall = false;

// Ausgeschaltet.
$GLOBALS['tk_veranstaltungen']['ortsdaten'] = false;
$id6                                        = $anlegen( 'sechs', 'tktest_Aus', 'Talweg 4, 85301 Schweitenkirchen' );
tk_pruefen( '' === get_post_meta( $ort_von( $id6 )->post_id, Ortsdaten::META, true ) && 0 === $v->orte_ergaenzen(), 'Ausgeschaltet: nichts vorgemerkt' );

// Schlüssel für Google Maps nur mit Bearbeitungsrecht.
add_filter( 'pre_option_dbem_google_maps_browser_key', static fn() => 'tktest-schluessel' );
wp_set_current_user( tk_benutzer( 'presse', 'Pia', 'Presse', 'hbaes_fcsjudo_pressewart' ) );
tk_pruefen( '' === \Hbaes\FcsJudo\Admin\Menue::maps_schluessel(), 'Pressewart bekommt keinen Maps-Schlüssel' );
wp_set_current_user( tk_benutzer( 'admin', 'Ada', 'Admin', 'hbaes_fcsjudo_admin' ) );
tk_pruefen( 'tktest-schluessel' === \Hbaes\FcsJudo\Admin\Menue::maps_schluessel(), 'Mit Bearbeitungsrecht schon' );
wp_set_current_user( 0 );

tk_ende();
