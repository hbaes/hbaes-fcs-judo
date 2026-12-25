<?php
/**
 * Tägliche Erinnerung an die Trainer, wenn nach einem Turnier Ergebnisse fehlen.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Läuft einmal täglich über WP-Cron. Erinnert wird frühestens 24 Stunden nach dem letzten Turniertag und so lange, bis
 * ein Ergebnis eingetragen oder das Turnier abgesagt ist. Jeder Trainer bekommt eine E-Mail mit allen offenen Turnieren.
 */
final class Erinnerung {

	/** Cron-Hook, auch für die E-Mail vor dem Turnier (Pressemail::vorab_senden()). */
	public const HOOK = 'hbaes_fcsjudo_erinnerung';

	/** Uhrzeit des Laufs (Zeitzone der Site). */
	private const UHRZEIT = '08:00';

	/**
	 * Konstruktor.
	 *
	 * @param Einstellungen $einstellungen Einstellungen.
	 * @param Turniere      $turniere      Turniere.
	 * @param Ergebnisse    $ergebnisse    Ergebnisse.
	 * @param Trainer       $trainer       Trainerauswahl.
	 */
	public function __construct(
		private readonly Einstellungen $einstellungen,
		private readonly Turniere $turniere,
		private readonly Ergebnisse $ergebnisse,
		private readonly Trainer $trainer
	) {
	}

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		add_action( 'init', array( self::class, 'planen' ) );
		add_action( self::HOOK, array( $this, 'senden' ) );
	}

	/**
	 * Plant den täglichen Lauf, falls er fehlt (auch nach Updates).
	 *
	 * @return void
	 */
	public static function planen(): void {
		if ( wp_next_scheduled( self::HOOK ) ) {
			return;
		}
		$start = current_datetime()->modify( 'today ' . self::UHRZEIT );
		if ( $start->getTimestamp() <= time() ) {
			$start = $start->modify( '+1 day' );
		}
		wp_schedule_event( $start->getTimestamp(), 'daily', self::HOOK );
	}

	/**
	 * Entfernt den geplanten Lauf (Deaktivierung, Deinstallation).
	 *
	 * @return void
	 */
	public static function abplanen(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Turniere, deren letzter Tag seit mindestens 24 Stunden vorbei ist und für die nichts eingetragen wurde.
	 *
	 * Abgesagte und Turniere ohne Teilnahme zählen nicht, abgeschlossene mit Teilnehmern auch nicht (alle ohne Platzierung).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function offene(): array {
		$grenze   = current_datetime()->modify( '-2 days' )->format( 'Y-m-d' );
		$turniere = $this->turniere->liste(
			array(
				'bis'    => $grenze,
				'status' => array( 'geplant', 'abgeschlossen' ),
			)
		);
		return array_values(
			array_filter(
				$turniere,
				fn( array $t ): bool => ( $t['ende'] ?? $t['beginn'] ) <= $grenze
					&& ! $this->ergebnisse->hat_ergebnis( $t['id'] )
					&& ! ( 'abgeschlossen' === $t['status'] && $this->ergebnisse->medaillen( array( $t['id'] ) ) )
			)
		);
	}

	/**
	 * Verschickt die Erinnerungen (Cron), wenn sie eingeschaltet sind.
	 *
	 * @return int Anzahl erfolgreich übergebener E-Mails.
	 */
	public function senden(): int {
		if ( ! $this->einstellungen->wert( 'mail_erinnerung' ) ) {
			return 0;
		}
		$je_trainer = array();
		foreach ( $this->offene() as $t ) {
			foreach ( $this->empfaenger( $t['id'] ) as $benutzer_id ) {
				$je_trainer[ $benutzer_id ][] = $t;
			}
		}
		$anzahl = 0;
		foreach ( $je_trainer as $benutzer_id => $turniere ) {
			$benutzer = get_userdata( $benutzer_id );
			if ( ! $benutzer || ! is_email( $benutzer->user_email ) ) {
				continue;
			}
			/* translators: %d: Anzahl Turniere */
			$betreff = sprintf( _n( 'Judo: Ergebnisse für %d Turnier fehlen', 'Judo: Ergebnisse für %d Turniere fehlen', count( $turniere ), 'hbaes-fcs-judo' ), count( $turniere ) );
			if ( wp_mail( $benutzer->user_email, $betreff, self::text( Trainer::vorname( $benutzer_id ), $turniere ) ) ) {
				++$anzahl;
			}
		}
		return $anzahl;
	}

	/**
	 * Trainer des Turniers, die noch eine Trainerrolle haben, sonst alle wählbaren Trainer.
	 *
	 * @param int $turnier_id Turnier.
	 * @return int[] Benutzer-IDs.
	 */
	private function empfaenger( int $turnier_id ): array {
		$ids = array_filter( $this->turniere->trainer( $turnier_id ), array( $this->trainer, 'ist_trainer' ) );
		return $ids ? $ids : array_keys( $this->trainer->auswahl() );
	}

	/**
	 * Text der E-Mail (reiner Text).
	 *
	 * @param string                           $vorname  Vorname des Trainers.
	 * @param array<int, array<string, mixed>> $turniere Offene Turniere.
	 * @return string
	 */
	private static function text( string $vorname, array $turniere ): string {
		$zeilen = array(
			/* translators: %s: Vorname */
			sprintf( __( 'Hallo %s,', 'hbaes-fcs-judo' ), $vorname ),
			'',
			__( 'für diese Turniere sind noch keine Ergebnisse eingetragen:', 'hbaes-fcs-judo' ),
		);
		foreach ( $turniere as $t ) {
			$url = add_query_arg(
				array(
					'page' => 'hbaes-fcsjudo-turnier',
					'id'   => $t['id'],
					'tab'  => 'ergebnisse',
				),
				admin_url( 'admin.php' )
			);
			array_push( $zeilen, '', '- ' . implode( ', ', array_filter( array( $t['titel'], Turniere::termin_text( $t ), $t['ort'] ) ) ), '  ' . $url );
		}
		array_push(
			$zeilen,
			'',
			__( 'Hat ein Turnier nicht stattgefunden oder war niemand dabei, kannst du es auf derselben Seite als „Abgesagt“ oder „Ohne Teilnahme“ schließen.', 'hbaes-fcs-judo' ),
			__( 'Die Erinnerung kommt täglich, bis Ergebnisse eingetragen sind oder das Turnier geschlossen ist.', 'hbaes-fcs-judo' )
		);
		return wp_specialchars_decode( implode( "\n", $zeilen ), ENT_QUOTES );
	}
}
