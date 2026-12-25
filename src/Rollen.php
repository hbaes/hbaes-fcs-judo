<?php
/**
 * Eigene Rollen von FCS Judo.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Legt die Rollen Trainer, Pressewart und Admin einmalig an.
 *
 * Vorhandene Rollen werden nie geändert: Anpassungen (z. B. mit Members) und gelöschte Rollen bleiben, wie sie sind.
 */
final class Rollen {

	public const TRAINER    = 'hbaes_fcsjudo_trainer';
	public const PRESSEWART = 'hbaes_fcsjudo_pressewart';
	public const ADMIN      = 'hbaes_fcsjudo_admin';

	/** Erhöhen, wenn Rollen oder Rechte hinzukommen (wird bei init nachgezogen). */
	public const VERSION = 1;

	/** Option mit der angelegten Version. */
	public const OPTION = 'hbaes_fcsjudo_rollen_version';

	/**
	 * Namen und Rechte der Rollen. „read“ öffnet das Backend.
	 *
	 * @return array<string, array{name:string, rechte:string[]}>
	 */
	public static function alle(): array {
		// Die Namen landen in der Datenbank und werden deshalb nicht übersetzt.
		return array(
			self::TRAINER    => array(
				'name'   => 'FCS Judo: Trainer',
				'rechte' => array( 'read', Rechte::BEARBEITEN, Rechte::LESEN ),
			),
			self::PRESSEWART => array(
				'name'   => 'FCS Judo: Pressewart',
				'rechte' => array( 'read', Rechte::LESEN ),
			),
			self::ADMIN      => array(
				'name'   => 'FCS Judo: Admin',
				'rechte' => array( 'read', Rechte::BEARBEITEN, Rechte::LESEN, Rechte::VERWALTEN ),
			),
		);
	}

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		// Der Aktivierungs-Hook läuft bei Updates nicht.
		add_action( 'init', array( $this, 'bei_bedarf' ) );
	}

	/**
	 * Legt die Rollen an, wenn sich VERSION geändert hat.
	 *
	 * @return void
	 */
	public function bei_bedarf(): void {
		if ( (int) get_option( self::OPTION ) !== self::VERSION ) {
			$this->anlegen();
		}
	}

	/**
	 * Legt fehlende Rollen an und gibt Administratoren alle Rechte des Plugins.
	 *
	 * @return void
	 */
	public function anlegen(): void {
		foreach ( self::alle() as $slug => $rolle ) {
			if ( null === get_role( $slug ) ) {
				add_role( $slug, $rolle['name'], array_fill_keys( $rolle['rechte'], true ) );
			}
		}
		Rechte::administratoren_berechtigen();
		update_option( self::OPTION, self::VERSION );
	}

	/**
	 * Entfernt die Rollen (Deinstallation).
	 *
	 * @return void
	 */
	public static function entfernen(): void {
		foreach ( array_keys( self::alle() ) as $slug ) {
			remove_role( $slug );
		}
		delete_option( self::OPTION );
	}
}
