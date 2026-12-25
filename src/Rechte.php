<?php
/**
 * Eigene Rechte (Capabilities) von FCS Judo.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rechte anlegen, beim Plugin Members als Gruppe registrieren und prüfen.
 *
 * Bearbeiten schließt Lesen ein, manage_options das Verwalten. Administratoren bekommen alle Rechte in Rollen::anlegen().
 */
final class Rechte {

	/** Turniere, Judoka und Ergebnisse anlegen, ändern, löschen. */
	public const BEARBEITEN = 'hbaes_fcsjudo_bearbeiten';

	/** Backend-Übersicht, Fotoeltern (Kontaktdaten) und Auswertung (volle Namen) sehen. */
	public const LESEN = 'hbaes_fcsjudo_lesen';

	/** Einstellungen von FCS Judo ändern. */
	public const VERWALTEN = 'hbaes_fcsjudo_verwalten';

	/** Alle Rechte des Plugins. */
	public const ALLE = array( self::BEARBEITEN, self::LESEN, self::VERWALTEN );

	/** Gruppe in Members. */
	private const GRUPPE = 'hbaes-fcsjudo';

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		add_action( 'members_register_cap_groups', array( $this, 'members_gruppe' ) );
		add_action( 'members_register_caps', array( $this, 'members_rechte' ) );
		add_filter( 'user_has_cap', array( self::class, 'ableiten' ) );
	}

	/**
	 * Wer bearbeiten darf, darf auch lesen (Menü und Übersicht verlangen das Leserecht). Wer WordPress verwalten darf,
	 * darf auch die Einstellungen ändern, außer das Recht ist ausdrücklich verweigert.
	 *
	 * @param array<string, bool> $rechte Rechte des Benutzers.
	 * @return array<string, bool>
	 */
	public static function ableiten( array $rechte ): array {
		if ( ! empty( $rechte[ self::BEARBEITEN ] ) ) {
			$rechte[ self::LESEN ] = true;
		}
		if ( ! empty( $rechte['manage_options'] ) && ! isset( $rechte[ self::VERWALTEN ] ) ) {
			$rechte[ self::VERWALTEN ] = true;
		}
		return $rechte;
	}

	/**
	 * Gibt Administratoren alle Rechte.
	 *
	 * @return void
	 */
	public static function administratoren_berechtigen(): void {
		$rolle = get_role( 'administrator' );
		if ( $rolle ) {
			array_map( array( $rolle, 'add_cap' ), self::ALLE );
		}
	}

	/**
	 * Entfernt die Rechte aus allen Rollen (Deinstallation).
	 *
	 * @return void
	 */
	public static function entfernen(): void {
		foreach ( wp_roles()->role_objects as $rolle ) {
			array_map( array( $rolle, 'remove_cap' ), self::ALLE );
		}
	}

	/**
	 * Darf der aktuelle Benutzer bearbeiten?
	 *
	 * @return bool
	 */
	public static function darf_bearbeiten(): bool {
		return current_user_can( self::BEARBEITEN );
	}

	/**
	 * Darf der aktuelle Benutzer die internen Daten (Backend, Fotoeltern) sehen?
	 *
	 * @return bool
	 */
	public static function darf_lesen(): bool {
		return current_user_can( self::LESEN );
	}

	/**
	 * Registriert die Gruppe in Members.
	 *
	 * @return void
	 */
	public function members_gruppe(): void {
		if ( ! function_exists( 'members_register_cap_group' ) ) {
			return;
		}
		members_register_cap_group(
			self::GRUPPE,
			array(
				'label'    => __( 'FCS Judo', 'hbaes-fcs-judo' ),
				'caps'     => array(),
				'icon'     => 'dashicons-calendar-alt',
				'priority' => 30,
			)
		);
	}

	/**
	 * Registriert die Rechte in Members.
	 *
	 * @return void
	 */
	public function members_rechte(): void {
		if ( ! function_exists( 'members_register_cap' ) ) {
			return;
		}
		members_register_cap(
			self::BEARBEITEN,
			array(
				'label' => __( 'Turniere, Judoka und Ergebnisse bearbeiten', 'hbaes-fcs-judo' ),
				'group' => self::GRUPPE,
			)
		);
		members_register_cap(
			self::LESEN,
			array(
				'label' => __( 'Turnierkalender, Eltern vor Ort (Fotos) und Auswertung im Backend sehen', 'hbaes-fcs-judo' ),
				'group' => self::GRUPPE,
			)
		);
		members_register_cap(
			self::VERWALTEN,
			array(
				'label' => __( 'Einstellungen von FCS Judo ändern', 'hbaes-fcs-judo' ),
				'group' => self::GRUPPE,
			)
		);
	}
}
