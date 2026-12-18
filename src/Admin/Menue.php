<?php
/**
 * Backend-Menü „Turnierkalender“.
 *
 * @package HbaesFcsTurnierkalender
 */

namespace Hbaes\FcsTurnierkalender\Admin;

use Hbaes\FcsTurnierkalender\Rechte;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registriert Menü, Seiten und die Assets der eigenen Seiten.
 */
final class Menue {

	public const SEITE_UEBERSICHT    = 'hbaes-fcstk';
	public const SEITE_TURNIER       = 'hbaes-fcstk-turnier';
	public const SEITE_JUDOKA        = 'hbaes-fcstk-judoka';
	public const SEITE_EINSTELLUNGEN = 'hbaes-fcstk-einstellungen';

	/**
	 * Konstruktor.
	 *
	 * @param Uebersicht        $uebersicht         Übersicht.
	 * @param Turnierseite      $turnierseite       Turnier bearbeiten.
	 * @param Judokaseite       $judokaseite        Judoka-Stammliste.
	 * @param Einstellungsseite $einstellungsseite  Einstellungen.
	 */
	public function __construct(
		private readonly Uebersicht $uebersicht,
		private readonly Turnierseite $turnierseite,
		private readonly Judokaseite $judokaseite,
		private readonly Einstellungsseite $einstellungsseite
	) {
	}

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		add_action( 'admin_menu', array( $this, 'menue' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		$this->turnierseite->registrieren();
		$this->judokaseite->registrieren();
		$this->einstellungsseite->registrieren();
	}

	/**
	 * Adresse einer Plugin-Seite.
	 *
	 * @param string               $seite  Slug.
	 * @param array<string, mixed> $param  Weitere Parameter.
	 * @return string
	 */
	public static function url( string $seite, array $param = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $seite ), $param ), admin_url( 'admin.php' ) );
	}

	/**
	 * Menü und Unterseiten.
	 *
	 * @return void
	 */
	public function menue(): void {
		add_menu_page(
			__( 'Turnierkalender', 'hbaes-fcs-turnierkalender' ),
			__( 'Turnierkalender', 'hbaes-fcs-turnierkalender' ),
			Rechte::LESEN,
			self::SEITE_UEBERSICHT,
			array( $this->uebersicht, 'anzeigen' ),
			'dashicons-calendar-alt',
			26
		);
		add_submenu_page( self::SEITE_UEBERSICHT, __( 'Übersicht', 'hbaes-fcs-turnierkalender' ), __( 'Übersicht', 'hbaes-fcs-turnierkalender' ), Rechte::LESEN, self::SEITE_UEBERSICHT, array( $this->uebersicht, 'anzeigen' ) );
		add_submenu_page( self::SEITE_UEBERSICHT, __( 'Turnier bearbeiten', 'hbaes-fcs-turnierkalender' ), __( 'Neues Turnier', 'hbaes-fcs-turnierkalender' ), Rechte::BEARBEITEN, self::SEITE_TURNIER, array( $this->turnierseite, 'anzeigen' ) );
		add_submenu_page( self::SEITE_UEBERSICHT, __( 'Judoka', 'hbaes-fcs-turnierkalender' ), __( 'Judoka', 'hbaes-fcs-turnierkalender' ), Rechte::BEARBEITEN, self::SEITE_JUDOKA, array( $this->judokaseite, 'anzeigen' ) );
		add_submenu_page( self::SEITE_UEBERSICHT, __( 'Einstellungen', 'hbaes-fcs-turnierkalender' ), __( 'Einstellungen', 'hbaes-fcs-turnierkalender' ), Rechte::VERWALTEN, self::SEITE_EINSTELLUNGEN, array( $this->einstellungsseite, 'anzeigen' ) );
	}

	/**
	 * CSS und JS nur auf den eigenen Seiten.
	 *
	 * @param string $hook Seiten-Hook.
	 * @return void
	 */
	public function assets( string $hook ): void {
		if ( ! str_contains( $hook, self::SEITE_UEBERSICHT ) ) {
			return;
		}
		wp_enqueue_style( 'hbaes-fcstk-admin', HBAES_FCSTK_URL . 'assets/admin.css', array(), HBAES_FCSTK_VERSION );
		wp_enqueue_script( 'hbaes-fcstk-admin', HBAES_FCSTK_URL . 'assets/admin.js', array(), HBAES_FCSTK_VERSION, true );
		wp_localize_script(
			'hbaes-fcstk-admin',
			'hbaesFcstk',
			array(
				'loeschenFrage' => __( 'Wirklich löschen? Das kann nicht rückgängig gemacht werden.', 'hbaes-fcs-turnierkalender' ),
			)
		);
	}
}
