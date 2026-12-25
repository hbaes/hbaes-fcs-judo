<?php
require __DIR__ . '/bootstrap.php';

use Hbaes\FcsJudo\Ergebnisse;
use Hbaes\FcsJudo\Judoka;
use Hbaes\FcsJudo\Plugin;

$p = Plugin::instanz();

// Judoka.
tk_pruefen(
	is_wp_error(
		$p->judoka->speichern(
			0,
			array(
				'vorname'  => 'Lea',
				'nachname' => '',
			)
		)
	),
	'Nachname ist Pflicht'
);
tk_pruefen(
	is_wp_error(
		$p->judoka->speichern(
			0,
			array(
				'vorname'  => 'Lea',
				'nachname' => TK_PRAEFIX . 'x',
				'jahrgang' => 1800,
			)
		)
	),
	'Ungültiger Jahrgang wird abgelehnt'
);
$lea = tk_judoka( 'Lea', 'Alpha', 2014 );
$max = tk_judoka( 'Max', 'Beta', 2013 );
$tim = tk_judoka( 'Tim', 'Gamma', 2015 );
$ida = tk_judoka( 'Ida', 'Delta', 2012 );
tk_pruefen( $lea && $max && $tim && $ida, 'Judoka angelegt' );
$j = $p->judoka->holen( $lea );
tk_pruefen( 2014 === $j['jahrgang'] && 1 === $j['aktiv'], 'Judoka gelesen', $j );
tk_pruefen(
	! is_wp_error(
		$p->judoka->speichern(
			$ida,
			array_merge(
				$p->judoka->holen( $ida ),
				array(
					'aktiv'      => 0,
					'geschlecht' => 'x',
				)
			)
		)
	),
	'Judoka geändert'
);
$ida_neu = $p->judoka->holen( $ida );
tk_pruefen( 0 === $ida_neu['aktiv'] && '' === $ida_neu['geschlecht'], 'Deaktiviert, ungültiges Geschlecht verworfen', $ida_neu );
$aktive = array_column( $p->judoka->liste( true ), 'id' );
tk_pruefen( in_array( $lea, $aktive, true ) && ! in_array( $ida, $aktive, true ), 'Liste der aktiven Judoka' );

// Namensformate.
$zeile = array(
	'vorname'  => 'Lea',
	'nachname' => 'Ähnlich',
);
tk_pruefen( 'Lea' === Judoka::name( $zeile, 'vorname' ), 'Format nur Vorname' );
tk_pruefen( 'Lea Ä.' === Judoka::name( $zeile, 'vorname_initial' ), 'Format Vorname + Initial (Umlaut)', Judoka::name( $zeile, 'vorname_initial' ) );
tk_pruefen( 'Lea Ähnlich' === Judoka::name( $zeile, 'voll' ), 'Format voll' );

// Ergebnisse.
$t      = tk_turnier( 'Ergebnis', '2031-06-06' );
$anzahl = $p->ergebnisse->setzen(
	$t,
	array(
		array(
			'judoka_id'      => $max,
			'altersklasse'   => 'U13',
			'gewichtsklasse' => '-40 kg',
			'platz'          => 3,
			'siege'          => 2,
			'niederlagen'    => 1,
		),
		array(
			'judoka_id'      => $lea,
			'altersklasse'   => 'U13',
			'gewichtsklasse' => '-36 kg',
			'platz'          => 1,
			'siege'          => 4,
		),
		array(
			'judoka_id' => $tim,
			'platz'     => '',
		),
		array(
			'judoka_id' => $lea,
			'platz'     => 5,
		),            // Doppelt: ignoriert.
		array(
			'judoka_id' => 0,
			'platz'     => 1,
		),               // Leer: ignoriert.
		array(
			'judoka_id' => 99999999,
			'platz'     => 1,
		),        // Unbekannt: ignoriert.
		array(
			'judoka_id' => $ida,
			'platz'     => 3,
			'siege'     => 500,
		), // Inaktiv, aber vorhanden: erlaubt, Siege begrenzt.
	)
);
tk_pruefen( 4 === $anzahl, 'Gültige Teilnahmen gespeichert, Doppelte/Leere/Unbekannte übersprungen', $anzahl );
$liste = $p->ergebnisse->teilnahmen( $t );
tk_pruefen( array( $lea, $max, $ida, $tim ) === array_column( $liste, 'judoka_id' ) || array( $lea, $ida, $max, $tim ) === array_column( $liste, 'judoka_id' ), 'Sortierung nach Platz, ohne Platz zuletzt', array_column( $liste, 'judoka_id' ) );
tk_pruefen( 1 === $liste[0]['platz'] && 'Lea' === $liste[0]['vorname'], 'Judoka-Daten in der Liste' );
$ida_zeile = array_values( array_filter( $liste, static fn( $z ) => $z['judoka_id'] === $ida ) )[0];
tk_pruefen( 99 === $ida_zeile['siege'], 'Siege auf 99 begrenzt', $ida_zeile['siege'] );

$m = $p->ergebnisse->medaillen( array( $t ) )[ $t ] ?? null;
tk_pruefen(
	array(
		'teilnehmer'   => 4,
		'gold'         => 1,
		'silber'       => 0,
		'bronze'       => 2,
		'mannschaften' => 0,
		'team_gold'    => 0,
		'team_silber'  => 0,
		'team_bronze'  => 0,
	) === $m,
	'Medaillenspiegel',
	$m
);
tk_pruefen( '4 Teilnehmer · 1× Gold · 2× Bronze' === Ergebnisse::medaillen_text( $m ), 'Medaillentext', Ergebnisse::medaillen_text( $m ) );
tk_pruefen( '' === Ergebnisse::medaillen_text( null ), 'Kein Text ohne Teilnehmer' );
tk_pruefen( 'gemeldet' === Ergebnisse::teilnahme_text( 0, '2999-01-01' ) && 'teilgenommen' === Ergebnisse::teilnahme_text( 0, wp_date( 'Y-m-d' ) ) && '1. Platz' === Ergebnisse::teilnahme_text( 1, '2999-01-01' ), 'Vor dem Turnier gemeldet' );
tk_pruefen( '1. Platz' === Ergebnisse::platz_text( 1 ) && 'teilgenommen' === Ergebnisse::platz_text( 0 ), 'Platztext' );

$historie = $p->ergebnisse->fuer_judoka( $lea );
tk_pruefen( 1 === count( $historie ) && TK_PRAEFIX . 'Ergebnis' === $historie[0]['titel'], 'Turniere eines Judoka', $historie );

// Erneutes Speichern ersetzt.
tk_pruefen(
	1 === $p->ergebnisse->setzen(
		$t,
		array(
			array(
				'judoka_id' => $tim,
				'platz'     => 2,
			),
		)
	) && 1 === count( $p->ergebnisse->teilnahmen( $t ) ),
	'Speichern ersetzt die Teilnahmen'
);

// Judoka mit Ergebnis kann nicht gelöscht werden, ohne schon.
tk_pruefen( is_wp_error( $p->judoka->loeschen( $tim ) ), 'Judoka mit Ergebnis wird nicht gelöscht' );
tk_pruefen( true === $p->judoka->loeschen( $lea ), 'Judoka ohne Ergebnis wird gelöscht' );

// Turnier löschen entfernt Ergebnisse.
$p->turniere->loeschen( $t );
tk_pruefen( array() === $p->ergebnisse->fuer_judoka( $tim ), 'Ergebnisse mit dem Turnier gelöscht' );

tk_ende();
