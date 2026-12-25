<?php
/**
 * Abgleich mit Events Manager, Orte, Kategorie und Beitragsbilder aus FileBird.
 *
 * @package HbaesFcsJudo
 */

require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Plugin;
use Hbaes\FcsJudo\Turnierbilder;
use Hbaes\FcsJudo\Veranstaltungen;

global $wpdb;
$p = Plugin::instanz();

tk_pruefen( Veranstaltungen::verfuegbar(), 'Events Manager ist aktiv' );
tk_pruefen( Turnierbilder::verfuegbar(), 'FileBird ist aktiv' );
if ( ! Veranstaltungen::verfuegbar() || ! Turnierbilder::verfuegbar() ) {
	tk_ende();
	return;
}

// Adresse.
$a = Veranstaltungen::adresse_zerlegen( 'Hauptstraße 1, 85301 Schweitenkirchen', 'Halle' );
tk_pruefen( array( 'Hauptstraße 1', '85301', 'Schweitenkirchen' ) === array_values( $a ), 'Adresse mit PLZ zerlegt', $a );
$a = Veranstaltungen::adresse_zerlegen( 'Am Sportplatz', 'Musterstadt' );
tk_pruefen( array( 'Am Sportplatz', '', 'Musterstadt' ) === array_values( $a ), 'Adresse ohne PLZ: Ort als Stadt', $a );

// Bilder: eigener Testordner und eigene Testdateien, nie der echte Ordner.
$quelle = trailingslashit( get_temp_dir() ) . 'tktest_bilder/';
wp_mkdir_p( $quelle );
foreach ( array( 'tktest_a.png', 'tktest_b.png' ) as $datei ) {
	$bild = imagecreatetruecolor( 40, 30 );
	imagepng( $bild, $quelle . $datei );
}
$titel_filter = static function ( $daten ) {
	$daten['post_title'] = 'tktest_bild';
	return $daten;
};
add_filter( 'wp_insert_attachment_data', $titel_filter );
$bilder = new Turnierbilder( array( 'tktest_Abteilungen', 'tktest_Judo' ), $quelle );
tk_pruefen( 0 === $bilder->zufaellig(), 'Ohne Ordner kein Bild' );
$e = $bilder->importieren();
tk_pruefen( 2 === $e['neu'] && ! $e['fehler'], 'Zwei Bilder importiert', $e );
tk_pruefen( 2 === count( $bilder->bilder() ), 'Beide Bilder liegen im Ordner', $bilder->bilder() );
tk_pruefen( 0 === $bilder->importieren()['neu'], 'Zweiter Import legt nichts doppelt an' );
remove_filter( 'wp_insert_attachment_data', $titel_filter );
array_map( 'unlink', glob( $quelle . '*' ) );
rmdir( $quelle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

$v = new Veranstaltungen( $p->turniere, $bilder );

// Eigene Testart, damit eine Umbenennung nur Testturniere trifft.
$GLOBALS['tk_arten'] = array( 'tktestart' => 'Testart' );

// Ausgeschaltet passiert nichts.
$id = tk_turnier(
	'pokal',
	'2031-05-10',
	array(
		'art'          => 'tktestart',
		'uhrzeit'      => '09:30',
		'ort'          => 'tktest_Halle',
		'adresse'      => 'Hauptstraße 1, 85301 Schweitenkirchen',
		'veranstalter' => 'Testverein',
		'link'         => 'https://example.test/info',
		'notiz'        => 'GEHEIM',
	)
);
$v->bei_speichern( $id );
tk_pruefen( 0 === $v->veranstaltung( $id ), 'Ausgeschaltet: keine Veranstaltung' );

$GLOBALS['tk_veranstaltungen'] = array( 'aktiv' => true );

// Schlagwörter, die erst dieser Test anlegt, am Ende wieder löschen.
$tags_neu = array_filter( Veranstaltungen::SCHLAGWOERTER, static fn( $name ) => ! get_term_by( 'name', $name, EM_TAXONOMY_TAG ) );

// Ein Trainer ohne Rechte an Veranstaltungen löst den Abgleich aus.
$trainer = tk_benutzer( 'trainer', 'Tina', 'Test' );
$p->turniere->trainer_setzen( $id, array( $trainer ) );
$p->turniere->fotoeltern_setzen(
	$id,
	array(
		array(
			'name'    => 'Erika Eltern',
			'telefon' => '0815',
			'email'   => '',
			'notiz'   => '',
		),
	)
);
wp_set_current_user( $trainer );
$v->bei_speichern( $id );
wp_set_current_user( 0 );
$post = $v->veranstaltung( $id );
tk_pruefen( $post > 0 && 'publish' === get_post_status( $post ), 'Veranstaltung angelegt und veröffentlicht', $post );
$event = new EM_Event( $post, 'post_id' );
tk_pruefen( 'tktest_pokal' === $event->event_name, 'Titel', $event->event_name );
tk_pruefen( '2031-05-10' === $event->event_start_date && '09:30:00' === $event->event_start_time && ! $event->event_all_day, 'Termin mit Uhrzeit', array( $event->event_start_date, $event->event_start_time ) );
tk_pruefen( 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT event_status FROM %i WHERE post_id = %d', EM_EVENTS_TABLE, $post ) ), 'In Events Manager veröffentlicht' );
$ort = $event->get_location();
tk_pruefen( 'tktest_Halle' === $ort->location_name && 'Schweitenkirchen' === $ort->location_town && '85301' === (string) $ort->location_postcode && 'publish' === get_post_status( $ort->post_id ), 'Veranstaltungsort angelegt', array( $ort->location_name, $ort->location_town, $ort->location_postcode ) );
$inhalt = get_post_field( 'post_content', $post );
tk_pruefen( str_contains( $inhalt, 'Testverein' ) && str_contains( $inhalt, 'https://example.test/info' ), 'Ausrichter und Ausschreibung im Text', $inhalt );
tk_pruefen( ! preg_match( '/GEHEIM|Tina|Erika|0815/', $inhalt . wp_json_encode( get_post_meta( $post ) ) ), 'Keine Notiz, Trainer oder Eltern' );
tk_pruefen( str_contains( $inhalt, '<p>Art: Testart</p>' ), 'Art im Text', $inhalt );
$p->arten->speichern( array( 'tktestart' => array( 'name' => 'Umbenannt' ) ) );
clean_post_cache( $post );
tk_pruefen( str_contains( get_post_field( 'post_content', $post ), '<p>Art: Umbenannt</p>' ), 'Umbenannte Art kommt in der Veranstaltung an', get_post_field( 'post_content', $post ) );
$terme = wp_get_object_terms( $post, EM_TAXONOMY_CATEGORY, array( 'fields' => 'names' ) );
tk_pruefen( array( 'Judo' ) === $terme, 'Kategorie „Judo“', $terme );
$tags = wp_get_object_terms( $post, EM_TAXONOMY_TAG, array( 'fields' => 'names' ) );
tk_pruefen( array( 'Judo', 'Turnier' ) === $tags, 'Schlagwörter „Judo“ und „Turnier“', $tags );
wp_set_object_terms( $post, 'tktest_eigen', EM_TAXONOMY_TAG, true );
$bild = (int) get_post_thumbnail_id( $post );
tk_pruefen( in_array( $bild, $bilder->bilder(), true ), 'Beitragsbild aus dem Ordner', $bild );

// Zweiter Abgleich ändert dieselbe Veranstaltung.
$t            = $p->turniere->holen( $id );
$t['ende']    = '2031-05-11';
$t['status']  = 'abgesagt';
$t['adresse'] = 'Hauptstr. 1, 85301 Schweitenkirchen';
$p->turniere->speichern( $id, $t );
$v->bei_speichern( $id );
$event = new EM_Event( $post, 'post_id' );
tk_pruefen( $v->veranstaltung( $id ) === $post && 'Abgesagt: tktest_pokal' === $event->event_name, 'Absage im Titel derselben Veranstaltung', $event->event_name );
tk_pruefen( '2031-05-11' === $event->event_end_date && $event->event_all_day, 'Mehrtägig ist ganztägig' );
tk_pruefen( str_contains( get_post_field( 'post_content', $post ), '09:30' ), 'Uhrzeit bei mehrtägigen Turnieren im Text' );
tk_pruefen( (int) $event->location_id === (int) $ort->location_id, '„Hauptstr.“ findet den Ort „Hauptstraße“' );
tk_pruefen( (int) get_post_thumbnail_id( $post ) === $bild, 'Bild bleibt' );
$tags = wp_get_object_terms( $post, EM_TAXONOMY_TAG, array( 'fields' => 'names' ) );
tk_pruefen( 3 === count( $tags ) && ! array_diff( array( 'Judo', 'Turnier', 'tktest_eigen' ), $tags ), 'Eigenes Schlagwort bleibt, keine doppelten', $tags );

// Text von Hand geändert.
$wpdb->update( $wpdb->posts, array( 'post_content' => 'Eigener Text' ), array( 'ID' => $post ) );
clean_post_cache( $post );
wp_cache_flush();
$t['status'] = 'geplant';
$p->turniere->speichern( $id, $t );
$v->bei_speichern( $id );
tk_pruefen( 'Eigener Text' === get_post_field( 'post_content', $post ), 'Eigener Text bleibt', get_post_field( 'post_content', $post ) );
tk_pruefen( 'tktest_pokal' === get_the_title( $post ), 'Absage zurückgenommen', get_the_title( $post ) );

// Gleicher Name, andere Straße: neuer Ort. Ohne Adresse: vorhandener Ort.
$id2 = tk_turnier(
	'zwei',
	'2031-06-01',
	array(
		'ort'     => 'tktest_Halle',
		'adresse' => 'Ringweg 5, 80331 München',
	)
);
$id3 = tk_turnier( 'drei', '2031-06-02', array( 'ort' => 'TKTEST_halle' ) );
$id4 = tk_turnier( 'vier', '2031-06-03' );
foreach ( array( $id2, $id3, $id4 ) as $i ) {
	$v->bei_speichern( $i );
}
$ort_von = static fn( $i ) => (int) ( new EM_Event( $v->veranstaltung( $i ), 'post_id' ) )->location_id;
tk_pruefen( $ort_von( $id2 ) > 0 && $ort_von( $id2 ) !== (int) $ort->location_id, 'Andere Straße: eigener Ort' );
tk_pruefen( $ort_von( $id3 ) === (int) $ort->location_id, 'Ohne Adresse: vorhandener Ort', $ort_von( $id3 ) );
tk_pruefen( $v->veranstaltung( $id4 ) > 0 && 0 === $ort_von( $id4 ), 'Turnier ohne Ort', $ort_von( $id4 ) );

// Ohne Teilnahme verschwindet, wieder geplant kommt zurück.
$t['status'] = 'ohne_teilnahme';
$p->turniere->speichern( $id, $t );
$v->bei_speichern( $id );
tk_pruefen( 'trash' === get_post_status( $post ), 'Ohne Teilnahme: im Papierkorb', get_post_status( $post ) );
$t['status'] = 'geplant';
$p->turniere->speichern( $id, $t );
$v->bei_speichern( $id );
tk_pruefen( $v->veranstaltung( $id ) === $post && 'publish' === get_post_status( $post ), 'Wieder geplant: dieselbe Veranstaltung', get_post_status( $post ) );
tk_pruefen( 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT event_status FROM %i WHERE post_id = %d', EM_EVENTS_TABLE, $post ) ), 'Auch in Events Manager wieder veröffentlicht' );

// Löschen über den Haken in Turniere::loeschen() (registrierte Instanz).
$p->turniere->loeschen( $id );
tk_pruefen( 'trash' === get_post_status( $post ), 'Turnier gelöscht: Veranstaltung im Papierkorb' );

// Verwaister Ort (Zeile ohne Beitrag) wird nicht wiederverwendet.
$wpdb->insert(
	EM_LOCATIONS_TABLE,
	array(
		'post_id'         => 0,
		'location_name'   => 'tktest_Waise',
		'location_status' => 1,
	)
);
$waise = (int) $wpdb->insert_id;
$id5   = tk_turnier( 'waise', '2031-07-01', array( 'ort' => 'tktest_Waise' ) );
$v->bei_speichern( $id5 );
tk_pruefen( $waise > 0 && $ort_von( $id5 ) > 0 && $ort_von( $id5 ) !== $waise, 'Verwaister Ort wird nicht verwendet', $ort_von( $id5 ) );

// Formular: alle entfernen, mit Rechten und Nonce.
$seite    = new Hbaes\FcsJudo\Admin\Veranstaltungsseite( $v, $bilder );
$absenden = static function ( string $schritt ) use ( $seite ): string {
	$_POST                = array( 'schritt' => $schritt );
	$_REQUEST['_wpnonce'] = wp_create_nonce( Hbaes\FcsJudo\Admin\Veranstaltungsseite::AKTION );
	try {
		$seite->ausfuehren();
	} catch ( RuntimeException $e ) {
		return $e->getMessage();
	}
};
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
wp_set_current_user( $trainer );
tk_pruefen( 'verboten' === $absenden( 'entfernen' ) && 'publish' === get_post_status( $v->veranstaltung( $id2 ) ), 'Trainer darf den Abgleich nicht verwalten' );
wp_set_current_user( tk_benutzer( 'admin', 'Ada', 'Admin', 'hbaes_fcsjudo_admin' ) );
tk_pruefen( 'weiter' === $absenden( 'entfernen' ) && 'trash' === get_post_status( $v->veranstaltung( $id2 ) ), 'FCS Judo: Admin entfernt alle Veranstaltungen' );

// Tabs der Einstellungen.
$einstellungsseite = new Hbaes\FcsJudo\Admin\Einstellungsseite( $p->einstellungen, $seite );
$html              = static function ( string $tab ) use ( $einstellungsseite ): string {
	$_GET['tab'] = $tab;
	ob_start();
	$einstellungsseite->anzeigen();
	return (string) ob_get_clean();
};
tk_pruefen( str_contains( $html( 'veranstaltungen' ), 'veranstaltungen[kategorie]' ) && ! str_contains( $html( 'veranstaltungen' ), 'einstellungen[namensformat]' ), 'Tab „Veranstaltungen“' );
tk_pruefen( str_contains( $html( 'x' ), 'einstellungen[namensformat]' ) && ! str_contains( $html( 'x' ), 'veranstaltungen[kategorie]' ), 'Sonst Tab „Allgemein“' );
unset( $_GET['tab'] );
wp_set_current_user( 0 );

// Einstellungen.
$e = Veranstaltungen::bereinigen(
	array(
		'aktiv'     => '1',
		'kategorie' => '-7x',
	)
);
tk_pruefen(
	array(
		'aktiv'     => true,
		'kategorie' => 7,
		'ortsdaten' => false,
	) === $e,
	'Einstellungen bereinigt',
	$e
);
$GLOBALS['tk_veranstaltungen'] = array(
	'aktiv'     => true,
	'kategorie' => 99999999,
);
tk_pruefen( $v->kategorie_id() === (int) get_term_by( 'name', 'Judo', EM_TAXONOMY_CATEGORY )->term_id, 'Gelöschte Kategorie: zurück auf „Judo“' );
tk_pruefen( false === has_filter( 'em_object_can_manage', '__return_true' ), 'Rechteprüfung von Events Manager wieder aktiv' );

// Hinweis, wenn Events Manager Absagen ausblendet (Optionen nur per Filter).
$em_status  = '1';
$em_absagen = '0';
add_filter(
	'pre_option_dbem_event_status_enabled',
	static function () use ( &$em_status ) {
		return $em_status;
	}
);
add_filter(
	'pre_option_dbem_events_include_status_cancelled',
	static function () use ( &$em_absagen ) {
		return $em_absagen;
	}
);
$tab = static function (): string {
	ob_start();
	( new \Hbaes\FcsJudo\Admin\Veranstaltungsseite( Plugin::instanz()->veranstaltungen, Plugin::instanz()->turnierbilder ) )->inhalt();
	return (string) ob_get_clean();
};
tk_pruefen( str_contains( $tab(), 'Abgesagte Veranstaltungen einbeziehen' ), 'Hinweis bei ausgeblendeten Absagen' );
$GLOBALS['tk_veranstaltungen']['aktiv'] = false;
tk_pruefen( ! str_contains( $tab(), 'Abgesagte Veranstaltungen einbeziehen' ), 'Kein Hinweis bei ausgeschaltetem Abgleich' );
$GLOBALS['tk_veranstaltungen']['aktiv'] = true;
$em_absagen                             = '1';
tk_pruefen( ! str_contains( $tab(), 'Abgesagte Veranstaltungen einbeziehen' ), 'Kein Hinweis, wenn Absagen sichtbar sind' );
$em_absagen = '0';
$em_status  = '0';
tk_pruefen( ! Veranstaltungen::absagen_ausgeblendet(), 'Ohne Status in Events Manager bleiben Absagen sichtbar' );

foreach ( array_merge( $tags_neu, array( 'tktest_eigen' ) ) as $name ) {
	$tag = get_term_by( 'name', $name, EM_TAXONOMY_TAG );
	if ( $tag ) {
		wp_delete_term( $tag->term_id, EM_TAXONOMY_TAG );
	}
}

// Verwaiste Orte: nach einer Adressänderung bleibt der alte Ort übrig.
$adresse = static fn( $strasse ) => array(
	'ort'     => 'tktest_Umzug ' . $strasse,
	'adresse' => $strasse . ', 85301 Schweitenkirchen',
);
$umzug   = tk_turnier( 'umzug', '2031-08-08', $adresse( 'Lindenallee 1' ) );
$beitrag = $v->abgleichen( $umzug );
$alt     = (int) ( new EM_Event( $beitrag, 'post_id' ) )->get_location()->post_id;
tk_pruefen( $alt > 0 && ! isset( Veranstaltungen::verwaiste_orte()[ $alt ] ), 'Verwendeter Ort ist nicht verwaist' );
$p->turniere->speichern( $umzug, array_merge( $p->turniere->holen( $umzug ), $adresse( 'Gewerbepark 77' ) ) );
$v->abgleichen( $umzug );
$neu_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT l.post_id FROM %i l INNER JOIN %i e ON e.location_id = l.location_id WHERE e.post_id = %d', EM_LOCATIONS_TABLE, EM_EVENTS_TABLE, $beitrag ) );
$waisen = Veranstaltungen::verwaiste_orte();
tk_pruefen( $neu_id > 0 && $neu_id !== $alt && isset( $waisen[ $alt ] ) && ! isset( $waisen[ $neu_id ] ), 'Alter Ort nach Adressänderung verwaist', $waisen );
tk_pruefen( ( $waisen[ $alt ]['angelegt'] ?? false ) && 'Lindenallee 1, 85301 Schweitenkirchen' === ( $waisen[ $alt ]['adresse'] ?? '' ), 'Verwaister Ort mit Adresse und Herkunft', $waisen[ $alt ] ?? null );

// Von Hand angelegte Orte ohne Veranstaltung gehören nicht dazu.
add_filter( 'em_object_can_manage', '__return_true' );
$hand                   = new EM_Location();
$hand->location_name    = 'tktest_Handort';
$hand->location_address = 'Handweg 3';
$hand->location_town    = 'Schweitenkirchen';
$hand->location_country = 'DE';
$hand->post_content     = '';
$hand->save();
remove_filter( 'em_object_can_manage', '__return_true' );
tk_pruefen( $hand->post_id > 0 && ! isset( Veranstaltungen::verwaiste_orte()[ (int) $hand->post_id ] ), 'Fremder Ort wird nicht angeboten' );

// Veranstaltung im Papierkorb hält ihren Ort.
$v->entfernen( $umzug );
tk_pruefen( ! isset( Veranstaltungen::verwaiste_orte()[ $neu_id ] ), 'Veranstaltung im Papierkorb hält ihren Ort' );
tk_pruefen( 1 === $v->orte_entfernen( array( $alt, $neu_id, (int) $hand->post_id ) ), 'Nur der verwaiste Ort wird entfernt' );
tk_pruefen( array( 'trash', 'publish', 'publish' ) === array( get_post_status( $alt ), get_post_status( $neu_id ), get_post_status( (int) $hand->post_id ) ), 'Entfernter Ort liegt im Papierkorb' );
tk_pruefen( ! isset( Veranstaltungen::verwaiste_orte()[ $alt ] ), 'Ort im Papierkorb steht nicht mehr in der Liste' );

tk_ende();
