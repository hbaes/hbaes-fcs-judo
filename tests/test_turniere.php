<?php
require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Kalender;
use Hbaes\FcsJudo\Plugin;
use Hbaes\FcsJudo\Trainer;
use Hbaes\FcsJudo\Turniere;

$p = Plugin::instanz();

// Prüfung der Eingaben.
tk_pruefen(
	is_wp_error(
		Turniere::bereinigen(
			array(
				'titel'  => '',
				'beginn' => '2026-05-01',
			)
		)
	),
	'Titel ist Pflicht'
);
tk_pruefen(
	is_wp_error(
		Turniere::bereinigen(
			array(
				'titel'  => 'x',
				'beginn' => '2026-02-30',
			)
		)
	),
	'Ungültiges Datum wird abgelehnt'
);
tk_pruefen(
	is_wp_error(
		Turniere::bereinigen(
			array(
				'titel'  => 'x',
				'beginn' => '2026-05-02',
				'ende'   => '2026-05-01',
			)
		)
	),
	'Ende vor Beginn wird abgelehnt'
);
tk_pruefen(
	is_wp_error(
		Turniere::bereinigen(
			array(
				'titel'   => 'x',
				'beginn'  => '2026-05-02',
				'uhrzeit' => '25:00',
			)
		)
	),
	'Ungültige Uhrzeit wird abgelehnt'
);
$b = Turniere::bereinigen(
	array(
		'titel'  => ' <b>Kreis</b> ',
		'beginn' => '2026-05-02',
		'ende'   => '2026-05-02',
		'status' => 'quatsch',
		'link'   => 'javascript:alert(1)',
	)
);
tk_pruefen( ! is_wp_error( $b ) && 'Kreis' === $b['titel'], 'Titel wird bereinigt', $b );
tk_pruefen( ! is_wp_error( $b ) && null === $b['ende'], 'Ende gleich Beginn wird zu null' );
tk_pruefen( ! is_wp_error( $b ) && 'geplant' === $b['status'], 'Unbekannter Status wird zu geplant' );
$art = static fn( string $wert ) => Turniere::bereinigen(
	array(
		'titel'  => 'x',
		'beginn' => '2026-05-02',
		'art'    => $wert,
	)
)['art'];
tk_pruefen( 'pokal' === $art( 'pokal' ) && '' === $art( 'quatsch' ), 'Art: nur bekannte Werte' );
tk_pruefen( 'Pokalturnier' === Turniere::art_text( 'pokal' ) && '' === Turniere::art_text( 'quatsch' ), 'Bezeichnung der Art' );
tk_pruefen( ! is_wp_error( $b ) && '' === $b['link'], 'javascript:-Link wird verworfen', $b['link'] ?? null );

// Anlegen und Lesen.
$t1 = tk_turnier(
	'Bezirk',
	'2031-03-14',
	array(
		'ort'          => 'Pfaffenhofen',
		'uhrzeit'      => '09:30',
		'veranstalter' => 'TSV',
	)
);
$t2 = tk_turnier( 'Bayern', '2031-03-20', array( 'ende' => '2031-03-22' ) );
$t3 = tk_turnier( 'Kreis', '2031-04-02', array( 'status' => 'abgesagt' ) );
tk_pruefen( $t1 > 0 && $t2 > 0 && $t3 > 0, 'Turniere angelegt' );
$geholt = $p->turniere->holen( $t1 );
tk_pruefen( 'Pfaffenhofen' === ( $geholt['ort'] ?? '' ) && '09:30' === $geholt['uhrzeit'] && null === $geholt['ende'], 'Turnier gelesen', $geholt );
tk_pruefen( ! is_wp_error( $p->turniere->speichern( $t1, array_merge( $geholt, array( 'ort' => 'Wolnzach' ) ) ) ) && 'Wolnzach' === $p->turniere->holen( $t1 )['ort'], 'Turnier geändert' );
tk_pruefen(
	is_wp_error(
		$p->turniere->speichern(
			99999999,
			array(
				'titel'  => TK_PRAEFIX . 'x',
				'beginn' => '2031-01-01',
			)
		)
	),
	'Ändern eines unbekannten Turniers scheitert'
);

// Zeiträume: mehrtägiges Turnier berührt den Zeitraum.
$ids = array_column(
	$p->turniere->liste(
		array(
			'von' => '2031-03-21',
			'bis' => '2031-03-21',
		)
	),
	'id'
);
tk_pruefen( array( $t2 ) === $ids, 'Mehrtägiges Turnier wird an einem mittleren Tag gefunden', $ids );
$ids = array_column(
	$p->turniere->liste(
		array(
			'von'   => '2031-03-01',
			'bis'   => '2031-04-30',
			'suche' => TK_PRAEFIX,
		)
	),
	'id'
);
tk_pruefen( array( $t1, $t2, $t3 ) === $ids, 'Liste aufsteigend nach Datum', $ids );
$ids = array_column(
	$p->turniere->liste(
		array(
			'von'        => '2031-03-01',
			'suche'      => TK_PRAEFIX,
			'absteigend' => true,
			'anzahl'     => 2,
		)
	),
	'id'
);
tk_pruefen( array( $t3, $t2 ) === $ids, 'Absteigend mit Anzahl', $ids );
$ids = array_column(
	$p->turniere->liste(
		array(
			'von'    => '2031-03-01',
			'suche'  => TK_PRAEFIX,
			'status' => array( 'abgesagt' ),
		)
	),
	'id'
);
tk_pruefen( array( $t3 ) === $ids, 'Filter nach Status', $ids );
$ids = array_column( $p->turniere->liste( array( 'suche' => "Wolnzach' OR 1=1 --" ) ), 'id' );
tk_pruefen( array() === $ids, 'Suche ist gegen SQL-Injection geschützt', $ids );

// Trainer: nur aus der Trainerrolle, Anzeige nur Vorname.
$anna  = tk_benutzer( 'anna', 'Anna', 'Trainerin' );
$bernd = tk_benutzer( 'bernd', '', 'Bernd Beispiel' );
$fremd = tk_benutzer( 'fremd', 'Fritz', 'Fremd', 'subscriber' );
wp_update_user(
	array(
		'ID'           => $bernd,
		'display_name' => 'Bernd Beispiel',
	)
);
tk_pruefen( $anna && $bernd && $fremd, 'Testbenutzer angelegt' );
$auswahl = $p->trainer->auswahl();
tk_pruefen( isset( $auswahl[ $anna ], $auswahl[ $bernd ] ) && ! isset( $auswahl[ $fremd ] ), 'Auswahl enthält nur die Trainerrolle', $auswahl );
tk_pruefen( 'Anna' === Trainer::vorname( $anna ), 'Vorname aus Profilfeld' );
tk_pruefen( 'Bernd' === Trainer::vorname( $bernd ), 'Vorname aus Anzeigename, wenn das Profilfeld fehlt', Trainer::vorname( $bernd ) );
$gesetzt = $p->turniere->trainer_setzen( $t1, array( $anna, $bernd, $fremd, $anna ) );
sort( $gesetzt );
$erwartet = array( $anna, $bernd );
sort( $erwartet );
tk_pruefen( $erwartet === $gesetzt, 'Fremde Benutzer und Doppelte werden nicht zugeordnet', $gesetzt );
tk_pruefen( 'Anna, Bernd' === Turniere::trainer_namen( $p->turniere->trainer( $t1 ) ), 'Trainernamen nur Vornamen, sortiert', Turniere::trainer_namen( $p->turniere->trainer( $t1 ) ) );
// Rolle verloren: bleibt beim Turnier, kann aber nicht neu zugeordnet werden.
( new WP_User( $bernd ) )->set_role( 'subscriber' );
$gesetzt = $p->turniere->trainer_setzen( $t1, array( $anna, $bernd ) );
tk_pruefen( in_array( $bernd, $gesetzt, true ), 'Bisheriger Trainer ohne Rolle bleibt zugeordnet' );
$gesetzt = $p->turniere->trainer_setzen( $t2, array( $bernd ) );
tk_pruefen( array() === $gesetzt, 'Benutzer ohne Trainerrolle kann nicht neu zugeordnet werden', $gesetzt );

// Fotoeltern.
$anzahl = $p->turniere->fotoeltern_setzen(
	$t1,
	array(
		array(
			'name'    => 'Maria Muster',
			'telefon' => '+49 (170) 123-456<script>',
			'email'   => 'maria@example.test',
		),
		array(
			'name'    => '',
			'telefon' => '123',
		),
		array(
			'name'  => 'Paul',
			'email' => 'keine-mail',
		),
	)
);
$fotos  = $p->turniere->fotoeltern( $t1 );
tk_pruefen( 2 === $anzahl && 2 === count( $fotos ), 'Zeilen ohne Namen werden übersprungen', $fotos );
tk_pruefen( '+49 (170) 123-456' === $fotos[0]['telefon'], 'Telefon wird bereinigt', $fotos[0]['telefon'] ?? null );
tk_pruefen( '' === $fotos[1]['email'], 'Ungültige E-Mail wird verworfen' );
$viele = array_fill( 0, 15, array( 'name' => 'X' ) );
tk_pruefen( Turniere::MAX_FOTOELTERN === $p->turniere->fotoeltern_setzen( $t2, $viele ), 'Höchstzahl Fotoeltern' );

// Termintext.
tk_pruefen( str_contains( Turniere::termin_text( $p->turniere->holen( $t1 ) ), '14.03.2031' ) && str_contains( Turniere::termin_text( $p->turniere->holen( $t1 ) ), '09:30' ), 'Termintext eintägig', Turniere::termin_text( $p->turniere->holen( $t1 ) ) );
tk_pruefen( '20.03.–22.03.2031' === Turniere::termin_text( $p->turniere->holen( $t2 ) ), 'Termintext mehrtägig', Turniere::termin_text( $p->turniere->holen( $t2 ) ) );

// Kalenderraster.
$monat  = Kalender::monat( '2031-03' );
$wochen = Kalender::wochen(
	$monat,
	$p->turniere->liste(
		array(
			'von'   => '2031-03-01',
			'bis'   => '2031-03-31',
			'suche' => TK_PRAEFIX,
		)
	)
);
$tage   = array_merge( ...$wochen );
tk_pruefen( 0 === count( $tage ) % 7 && '1' === ( new DateTimeImmutable( $tage[0]['datum'] ) )->format( 'N' ), 'Raster beginnt am Montag mit vollen Wochen' );
$belegt = array_values( array_map( static fn( $t ) => $t['datum'], array_filter( $tage, static fn( $t ) => (bool) $t['turniere'] ) ) );
tk_pruefen( array( '2031-03-14', '2031-03-20', '2031-03-21', '2031-03-22' ) === $belegt, 'Turniere an den richtigen Tagen', $belegt );
tk_pruefen( Kalender::monat( 'quatsch' )->format( 'Y-m' ) === wp_date( 'Y-m' ), 'Ungültiger Monat fällt auf aktuellen Monat zurück' );

// Löschen entfernt abhängige Daten.
global $wpdb;
tk_pruefen( $p->turniere->loeschen( $t1 ), 'Turnier gelöscht' );
$rest = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE turnier_id = %d', \Hbaes\FcsJudo\Schema::tabelle( 'fotoeltern' ), $t1 ) )
	+ (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE turnier_id = %d', \Hbaes\FcsJudo\Schema::tabelle( 'turnier_trainer' ), $t1 ) );
tk_pruefen( 0 === $rest, 'Trainer und Fotoeltern mitgelöscht', $rest );

// Filter nach Art.
$pokal = tk_turnier( 'Artfilter', '2031-07-01', array( 'art' => 'pokal' ) );
tk_turnier( 'Artfilter 2', '2031-07-02', array( 'art' => 'liga' ) );
$gefunden = $p->turniere->liste(
	array(
		'art'   => 'pokal',
		'suche' => TK_PRAEFIX . 'Artfilter',
	)
);
tk_pruefen( array( $pokal ) === array_column( $gefunden, 'id' ), 'Liste nach Art gefiltert', $gefunden );

tk_ende();
