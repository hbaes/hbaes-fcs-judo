<?php
/**
 * E-Mails an die Pressewarte vor und nach einem Turnier.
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
 * Vor dem Turnier (täglicher Cron-Lauf): einmal je Termin gemeldete Judoka und Kontaktdaten der Eltern vor Ort.
 *
 * Ergebnisse werden verschickt, wenn ein Turnier meldereif wird (abgeschlossen und Ergebnisse eingetragen). Das vergleicht der
 * Aufrufer vor und nach dem Speichern, spätere Korrekturen lösen deshalb keine weitere E-Mail aus.
 * Enthält volle Namen, aber keine Jahrgänge, Bemerkungen, Notizen und Kontaktdaten.
 */
final class Pressemail {

	/**
	 * Konstruktor.
	 *
	 * @param Einstellungen $einstellungen Einstellungen.
	 * @param Turniere      $turniere      Turniere.
	 * @param Ergebnisse    $ergebnisse    Ergebnisse.
	 */
	public function __construct(
		private readonly Einstellungen $einstellungen,
		private readonly Turniere $turniere,
		private readonly Ergebnisse $ergebnisse
	) {
	}

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		add_action( Erinnerung::HOOK, array( $this, 'vorab_senden' ) );
	}

	/**
	 * Ist die E-Mail mit den Ergebnissen eingeschaltet?
	 *
	 * @return bool
	 */
	public function ergebnisse_aktiv(): bool {
		return (bool) $this->einstellungen->wert( 'mail_ergebnisse' );
	}

	/**
	 * Geplante Turniere im eingestellten Vorlauf, für deren Termin noch keine E-Mail verschickt wurde.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function vorab_faellige(): array {
		$heute    = wp_date( 'Y-m-d' );
		$turniere = $this->turniere->liste(
			array(
				'von'    => $heute,
				'bis'    => current_datetime()->modify( '+' . (int) $this->einstellungen->wert( 'vorab_tage' ) . ' days' )->format( 'Y-m-d' ),
				'status' => array( 'geplant' ),
			)
		);
		return array_values( array_filter( $turniere, static fn( array $t ): bool => $t['beginn'] >= $heute && (string) $t['vorab_fuer'] !== $t['beginn'] ) );
	}

	/**
	 * Verschickt die E-Mails vor den Turnieren (Cron), wenn sie eingeschaltet sind. Scheitern alle E-Mails eines
	 * Turniers, versucht es der nächste Lauf erneut.
	 *
	 * @return int Anzahl erfolgreich übergebener E-Mails.
	 */
	public function vorab_senden(): int {
		$adressen = $this->einstellungen->wert( 'mail_vorab' ) ? $this->empfaenger() : array();
		if ( ! $adressen ) {
			return 0;
		}
		$anzahl = 0;
		foreach ( $this->vorab_faellige() as $t ) {
			/* translators: 1: Turnier, 2: Termin */
			$betreff  = sprintf( __( 'Judo-Turnier: %1$s (%2$s)', 'hbaes-fcs-judo' ), $t['titel'], Turniere::termin_text( $t ) );
			$zaehlung = self::verschicken( $adressen, $betreff, $this->vorab_text( $t ) );
			if ( $zaehlung['gesendet'] > 0 ) {
				$this->turniere->vorab_merken( $t['id'], $t['beginn'] );
			}
			$anzahl += $zaehlung['gesendet'];
		}
		return $anzahl;
	}

	/**
	 * E-Mail-Adressen aller Pressewarte.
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
		$turnier = $this->turniere->holen( $turnier_id );
		if ( ! $turnier ) {
			return self::verschicken( array(), '', '' );
		}
		/* translators: 1: Turnier, 2: Termin */
		$betreff = sprintf( __( 'Judo-Ergebnisse: %1$s (%2$s)', 'hbaes-fcs-judo' ), $turnier['titel'], Turniere::termin_text( $turnier ) );
		return self::verschicken( $this->empfaenger(), $betreff, $this->text( $turnier ) );
	}

	/**
	 * Verschickt eine E-Mail einzeln an jede Adresse.
	 *
	 * @param string[] $adressen Empfänger.
	 * @param string   $betreff  Betreff.
	 * @param string   $text     Text.
	 * @return array{gesendet:int, fehler:int}
	 */
	private static function verschicken( array $adressen, string $betreff, string $text ): array {
		$zaehlung = array(
			'gesendet' => 0,
			'fehler'   => 0,
		);
		foreach ( $adressen as $adresse ) {
			++$zaehlung[ wp_mail( $adresse, self::klartext( $betreff ), self::klartext( $text ) ) ? 'gesendet' : 'fehler' ];
		}
		return $zaehlung;
	}

	/**
	 * Text der E-Mail vor dem Turnier: gemeldete Judoka und Kontaktdaten der Eltern vor Ort.
	 *
	 * @param array<string, mixed> $turnier Turnier.
	 * @return string
	 */
	private function vorab_text( array $turnier ): string {
		$id      = (int) $turnier['id'];
		$zeilen  = self::angaben(
			array(
				__( 'Turnier', 'hbaes-fcs-judo' )       => $turnier['titel'],
				__( 'Termin', 'hbaes-fcs-judo' )        => Turniere::termin_text( $turnier ),
				__( 'Ort', 'hbaes-fcs-judo' )           => self::aufzaehlung( $turnier['ort'], $turnier['adresse'] ),
				__( 'Ausrichter', 'hbaes-fcs-judo' )    => $turnier['veranstalter'],
				__( 'Ausschreibung', 'hbaes-fcs-judo' ) => $turnier['link'],
				__( 'Trainer', 'hbaes-fcs-judo' )       => Turniere::trainer_namen( $this->turniere->trainer( $id ) ),
			)
		);
		$eltern  = $this->turniere->fotoeltern( $id );
		$einzel  = $this->ergebnisse->teilnahmen( $id );
		$teams   = $this->ergebnisse->mannschaften( $id );
		$niemand = '- ' . __( 'noch niemand eingetragen', 'hbaes-fcs-judo' );

		array_push( $zeilen, '', __( 'Eltern vor Ort (Fotos)', 'hbaes-fcs-judo' ) );
		foreach ( $eltern as $f ) {
			$zeilen[] = '- ' . self::aufzaehlung( $f['name'], $f['telefon'], $f['email'] );
		}
		if ( ! $eltern ) {
			$zeilen[] = $niemand;
		}
		if ( $einzel || ! $teams ) {
			array_push( $zeilen, '', __( 'Teilnehmende Judoka', 'hbaes-fcs-judo' ) );
			foreach ( $einzel as $z ) {
				$zeilen[] = '- ' . self::aufzaehlung( Judoka::name( $z ), trim( $z['altersklasse'] . ' ' . $z['gewichtsklasse'] ) );
			}
			if ( ! $einzel ) {
				$zeilen[] = $niemand;
			}
		}
		foreach ( $teams as $m ) {
			/* translators: %s: Name der Mannschaft */
			array_push( $zeilen, '', self::aufzaehlung( sprintf( __( 'Mannschaft %s', 'hbaes-fcs-judo' ), $m['name'] ), $m['altersklasse'] ) );
			if ( $m['begegnungen'] ) {
				$zeilen[] = __( 'Gegner', 'hbaes-fcs-judo' ) . ': ' . implode( ', ', array_column( $m['begegnungen'], 'gegner' ) );
			}
			foreach ( $m['judoka'] as $k ) {
				$zeilen[] = '- ' . self::aufzaehlung( Judoka::name( $k ), $k['gewichtsklasse'] );
			}
			if ( ! $m['judoka'] ) {
				$zeilen[] = $niemand;
			}
		}
		array_push(
			$zeilen,
			'',
			__( 'Stand beim Versand. Spätere Änderungen stehen im Turnierkalender:', 'hbaes-fcs-judo' ),
			self::link( $turnier ),
			'',
			__( 'Diese E-Mail enthält Kontaktdaten und volle Namen, auch von Kindern. Bitte nicht weiterleiten und vor einer Veröffentlichung die Einwilligung klären.', 'hbaes-fcs-judo' )
		);
		return implode( "\n", $zeilen );
	}

	/**
	 * Zeilen „Name: Wert“ ohne leere Werte.
	 *
	 * @param array<string, string> $angaben Name => Wert.
	 * @return string[]
	 */
	private static function angaben( array $angaben ): array {
		$zeilen = array();
		foreach ( array_filter( $angaben ) as $name => $wert ) {
			$zeilen[] = $name . ': ' . $wert;
		}
		return $zeilen;
	}

	/**
	 * Adresse des Turniers in der Übersicht (Leserecht genügt).
	 *
	 * @param array<string, mixed> $turnier Turnier.
	 * @return string
	 */
	private static function link( array $turnier ): string {
		return add_query_arg(
			array(
				'page'     => 'hbaes-fcsjudo',
				'zeitraum' => 'alle',
				's'        => rawurlencode( self::klartext( $turnier['titel'] ) ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Text der E-Mail mit den Ergebnissen (reiner Text).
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
		$zeilen  = self::angaben( $angaben );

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
				$zeilen[] = '- ' . self::aufzaehlung( Ergebnisse::platz_text( $m['platz'] ), $m['name'], $m['altersklasse'], Ergebnisse::bilanz_text( $m ) );
				foreach ( $m['begegnungen'] as $b ) {
					$zeilen[] = '  - ' . Ergebnisse::begegnung_text( $b );
				}
				foreach ( $m['judoka'] as $k ) {
					$zeilen[] = '  - ' . self::aufzaehlung( Judoka::name( $k ), $k['gewichtsklasse'], self::kaempfe( $k ) );
				}
			}
		}

		array_push(
			$zeilen,
			'',
			__( 'Kontaktdaten der Eltern vor Ort stehen im Turnierkalender:', 'hbaes-fcs-judo' ),
			self::link( $turnier ),
			'',
			__( 'Diese E-Mail enthält volle Namen, auch von Kindern. Bitte vor einer Veröffentlichung die Einwilligung klären.', 'hbaes-fcs-judo' )
		);
		return implode( "\n", $zeilen );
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
