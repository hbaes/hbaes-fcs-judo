<?php
/**
 * E-Mail mit den Ergebnissen an die Pressewarte.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

use WP_User;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Empfänger sind alle Benutzer mit der Rolle „FCS Judo: Pressewart“, jeder bekommt eine eigene E-Mail.
 *
 * Verschickt wird, wenn ein Turnier meldereif wird (abgeschlossen und Ergebnisse eingetragen). Das vergleicht der
 * Aufrufer vor und nach dem Speichern, spätere Korrekturen lösen deshalb keine weitere E-Mail aus. Enthält volle Namen,
 * aber keine Jahrgänge, Bemerkungen, Notizen und Kontaktdaten.
 */
final class Pressemail {

	/**
	 * Konstruktor.
	 *
	 * @param Turniere   $turniere   Turniere.
	 * @param Ergebnisse $ergebnisse Ergebnisse.
	 */
	public function __construct(
		private readonly Turniere $turniere,
		private readonly Ergebnisse $ergebnisse
	) {
	}

	/**
	 * E-Mail-Adressen aller Pressewarte.
	 *
	 * @return string[]
	 */
	public function empfaenger(): array {
		$adressen = array_map(
			static fn( WP_User $b ): string => strtolower( (string) $b->user_email ),
			get_users( array( 'role' => Rollen::PRESSEWART ) )
		);
		return array_values( array_unique( array_filter( $adressen, 'is_email' ) ) );
	}

	/**
	 * Ist das Turnier abgeschlossen und mindestens ein Platz oder Kampf eingetragen (nicht nur gemeldet)?
	 *
	 * @param int $turnier_id Turnier.
	 * @return bool
	 */
	public function meldereif( int $turnier_id ): bool {
		$turnier = $this->turniere->holen( $turnier_id );
		if ( ! $turnier || 'abgeschlossen' !== $turnier['status'] ) {
			return false;
		}
		return $this->ergebnisse->hat_ergebnis( $turnier_id );
	}

	/**
	 * Verschickt die Ergebnisse eines Turniers an alle Pressewarte.
	 *
	 * @param int $turnier_id Turnier.
	 * @return array{gesendet:int, fehler:int}
	 */
	public function senden( int $turnier_id ): array {
		$zaehlung = array(
			'gesendet' => 0,
			'fehler'   => 0,
		);
		$turnier  = $this->turniere->holen( $turnier_id );
		if ( ! $turnier ) {
			return $zaehlung;
		}
		/* translators: 1: Turnier, 2: Termin */
		$betreff = self::klartext( sprintf( __( 'Judo-Ergebnisse: %1$s (%2$s)', 'hbaes-fcs-judo' ), $turnier['titel'], Turniere::termin_text( $turnier ) ) );
		$text    = $this->text( $turnier );
		foreach ( $this->empfaenger() as $adresse ) {
			++$zaehlung[ wp_mail( $adresse, $betreff, $text ) ? 'gesendet' : 'fehler' ];
		}
		return $zaehlung;
	}

	/**
	 * Text der E-Mail (reiner Text).
	 *
	 * @param array<string, mixed> $turnier Turnier.
	 * @return string
	 */
	private function text( array $turnier ): string {
		$id      = (int) $turnier['id'];
		$angaben = array(
			__( 'Turnier', 'hbaes-fcs-judo' )    => $turnier['titel'],
			__( 'Termin', 'hbaes-fcs-judo' )     => Turniere::termin_text( $turnier ),
			__( 'Ort', 'hbaes-fcs-judo' )        => $turnier['ort'],
			__( 'Ausrichter', 'hbaes-fcs-judo' ) => $turnier['veranstalter'],
			__( 'Trainer', 'hbaes-fcs-judo' )    => Turniere::trainer_namen( $this->turniere->trainer( $id ) ),
			__( 'Eltern vor Ort (Fotos)', 'hbaes-fcs-judo' ) => implode( ', ', array_column( $this->turniere->fotoeltern( $id ), 'name' ) ),
			__( 'Ergebnisse', 'hbaes-fcs-judo' ) => Ergebnisse::medaillen_text( $this->ergebnisse->medaillen( array( $id ) )[ $id ] ?? null ),
		);
		$zeilen  = array();
		foreach ( array_filter( $angaben ) as $name => $wert ) {
			$zeilen[] = $name . ': ' . $wert;
		}

		$einzel = $this->ergebnisse->teilnahmen( $id );
		if ( $einzel ) {
			array_push( $zeilen, '', __( 'Einzel', 'hbaes-fcs-judo' ) );
			foreach ( $einzel as $z ) {
				$zeilen[] = '- ' . self::aufzaehlung( Ergebnisse::platz_text( $z['platz'] ), Judoka::name( $z ), trim( $z['altersklasse'] . ' ' . $z['gewichtsklasse'] ), self::kaempfe( $z ) );
			}
		}
		$mannschaften = $this->ergebnisse->mannschaften( $id );
		if ( $mannschaften ) {
			array_push( $zeilen, '', __( 'Mannschaften', 'hbaes-fcs-judo' ) );
			foreach ( $mannschaften as $m ) {
				$begegnungen = $m['siege'] + $m['niederlagen'] > 0
					/* translators: 1: gewonnene, 2: verlorene Begegnungen */
					? sprintf( __( 'Begegnungen %1$d:%2$d', 'hbaes-fcs-judo' ), $m['siege'], $m['niederlagen'] )
					: '';
				$zeilen[] = '- ' . self::aufzaehlung( Ergebnisse::platz_text( $m['platz'] ), $m['name'], $m['altersklasse'], $begegnungen );
				foreach ( $m['judoka'] as $k ) {
					$zeilen[] = '  - ' . self::aufzaehlung( Judoka::name( $k ), $k['gewichtsklasse'], self::kaempfe( $k ) );
				}
			}
		}

		$url = add_query_arg(
			array(
				'page'     => 'hbaes-fcsjudo',
				'zeitraum' => 'alle',
				's'        => rawurlencode( self::klartext( $turnier['titel'] ) ),
			),
			admin_url( 'admin.php' )
		);
		array_push(
			$zeilen,
			'',
			__( 'Kontaktdaten der Eltern vor Ort stehen im Turnierkalender:', 'hbaes-fcs-judo' ),
			$url,
			'',
			__( 'Diese E-Mail enthält volle Namen, auch von Kindern. Bitte vor einer Veröffentlichung die Einwilligung klären.', 'hbaes-fcs-judo' )
		);
		return self::klartext( implode( "\n", $zeilen ) );
	}

	/**
	 * Eigene Kämpfe als Text („3 Siege, 1 Niederlage“), ohne Kämpfe ''.
	 *
	 * @param array<string, mixed> $z Zeile mit siege und niederlagen.
	 * @return string
	 */
	private static function kaempfe( array $z ): string {
		if ( $z['siege'] + $z['niederlagen'] < 1 ) {
			return '';
		}
		/* translators: %d: Anzahl Siege */
		return sprintf( _n( '%d Sieg', '%d Siege', $z['siege'], 'hbaes-fcs-judo' ), $z['siege'] ) . ', '
			/* translators: %d: Anzahl Niederlagen */
			. sprintf( _n( '%d Niederlage', '%d Niederlagen', $z['niederlagen'], 'hbaes-fcs-judo' ), $z['niederlagen'] );
	}

	/**
	 * Verbindet die nicht leeren Teile mit Komma.
	 *
	 * @param string ...$teile Teile.
	 * @return string
	 */
	private static function aufzaehlung( string ...$teile ): string {
		return implode( ', ', array_filter( $teile, static fn( string $t ): bool => '' !== $t ) );
	}

	/**
	 * Macht Entitäten rückgängig (sanitize_text_field() speichert z. B. „<“ als Entität).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function klartext( string $text ): string {
		return wp_specialchars_decode( $text, ENT_QUOTES );
	}
}
