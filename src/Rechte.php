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
 * Bearbeiten schließt Lesen ein. Administratoren bekommen beide Rechte bei der Aktivierung.
 */
final class Rechte {

	/** Turniere, Judoka und Ergebnisse anlegen, ändern, löschen. */
	public const BEARBEITEN = 'hbaes_fcsjudo_bearbeiten';

	/** Backend-Übersicht und Fotoeltern (Kontaktdaten) sehen. */
	public const LESEN = 'hbaes_fcsjudo_lesen';

	/** Einstellungen ändern. */
	public const VERWALTEN = 'manage_options';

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
		add_filter( 'user_has_cap', array( self::class, 'bearbeiten_schliesst_lesen_ein' ) );
	}

	/**
	 * Wer bearbeiten darf, darf auch lesen (Menü und Übersicht verlangen das Leserecht).
	 *
	 * @param array<string, bool> $rechte Rechte des Benutzers.
	 * @return array<string, bool>
	 */
	public static function bearbeiten_schliesst_lesen_ein( array $rechte ): array {
		if ( ! empty( $rechte[ self::BEARBEITEN ] ) ) {
			$rechte[ self::LESEN ] = true;
		}
		return $rechte;
	}

	/**
	 * Gibt Administratoren beide Rechte (Aktivierung).
	 *
	 * @return void
	 */
	public static function administratoren_berechtigen(): void {
		$rolle = get_role( 'administrator' );
		if ( $rolle ) {
			$rolle->add_cap( self::BEARBEITEN );
			$rolle->add_cap( self::LESEN );
		}
	}

	/**
	 * Entfernt die Rechte aus allen Rollen (Deinstallation).
	 *
	 * @return void
	 */
	public static function entfernen(): void {
		foreach ( wp_roles()->role_objects as $rolle ) {
			$rolle->remove_cap( self::BEARBEITEN );
			$rolle->remove_cap( self::LESEN );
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
				'label' => __( 'Turnierkalender im Backend und Fotoeltern sehen', 'hbaes-fcs-judo' ),
				'group' => self::GRUPPE,
			)
		);
	}
}
