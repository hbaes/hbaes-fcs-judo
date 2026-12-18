<?php
/**
 * Trainer aus den konfigurierten Rollen.
 *
 * @package HbaesFcsTurnierkalender
 */

namespace Hbaes\FcsTurnierkalender;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Liefert die wählbaren Trainer und deren Vornamen.
 */
final class Trainer {

	/**
	 * Konstruktor.
	 *
	 * @param Einstellungen $einstellungen Einstellungen.
	 */
	public function __construct( private readonly Einstellungen $einstellungen ) {
	}

	/**
	 * Wählbare Trainer: Benutzer mit einer der konfigurierten Rollen, sortiert nach Vorname.
	 *
	 * @return array<int, string> Benutzer-ID => Vorname.
	 */
	public function auswahl(): array {
		$rollen = $this->einstellungen->trainer_rollen();
		if ( ! $rollen ) {
			return array();
		}
		$benutzer = get_users(
			array(
				'role__in' => $rollen,
				'fields'   => array( 'ID' ),
				'number'   => 500,
			)
		);
		$liste    = array();
		foreach ( $benutzer as $b ) {
			$liste[ (int) $b->ID ] = self::vorname( (int) $b->ID );
		}
		asort( $liste, SORT_NATURAL | SORT_FLAG_CASE );
		return $liste;
	}

	/**
	 * Ist der Benutzer ein wählbarer Trainer?
	 *
	 * @param int $benutzer_id Benutzer-ID.
	 * @return bool
	 */
	public function ist_trainer( int $benutzer_id ): bool {
		$benutzer = get_userdata( $benutzer_id );
		if ( ! $benutzer ) {
			return false;
		}
		return (bool) array_intersect( (array) $benutzer->roles, $this->einstellungen->trainer_rollen() );
	}

	/**
	 * Vorname eines Benutzers: Profilfeld „Vorname“, sonst erstes Wort des Anzeigenamens.
	 * Nachnamen werden bewusst nie ausgegeben.
	 *
	 * @param int $benutzer_id Benutzer-ID.
	 * @return string '' bei unbekanntem Benutzer.
	 */
	public static function vorname( int $benutzer_id ): string {
		$benutzer = get_userdata( $benutzer_id );
		if ( ! $benutzer ) {
			return '';
		}
		$vorname = trim( (string) $benutzer->first_name );
		if ( '' === $vorname ) {
			$teile   = preg_split( '/\s+/', trim( (string) $benutzer->display_name ) );
			$vorname = (string) ( $teile[0] ?? '' );
		}
		return $vorname;
	}
}
