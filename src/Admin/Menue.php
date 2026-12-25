<?php
/**
 * Backend-Menü „FCS Judo“.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo\Admin;

use Hbaes\FcsJudo\Einstellungen;
use Hbaes\FcsJudo\Rechte;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registriert Menü, Seiten und die Assets der eigenen Seiten.
 */
final class Menue {

	public const SEITE_UEBERSICHT    = 'hbaes-fcsjudo';
	public const SEITE_TURNIER       = 'hbaes-fcsjudo-turnier';
	public const SEITE_JUDOKA        = 'hbaes-fcsjudo-judoka';
	public const SEITE_ARTEN         = 'hbaes-fcsjudo-arten';
	public const SEITE_AUSWERTUNG    = 'hbaes-fcsjudo-auswertung';
	public const SEITE_EINSTELLUNGEN = 'hbaes-fcsjudo-einstellungen';
	public const SEITE_UEBER         = 'hbaes-fcsjudo-ueber';

	/**
	 * Konstruktor.
	 *
	 * @param Uebersicht        $uebersicht         Übersicht.
	 * @param Turnierseite      $turnierseite       Turnier bearbeiten.
	 * @param Judokaseite       $judokaseite        Judoka-Stammliste.
	 * @param Artenseite        $artenseite         Turnierarten.
	 * @param Auswertungsseite  $auswertungsseite   Auswertung je Saison.
	 * @param Einstellungsseite $einstellungsseite  Einstellungen.
	 * @param Ueberseite        $ueberseite         Über das Plugin.
	 */
	public function __construct(
		private readonly Uebersicht $uebersicht,
		private readonly Turnierseite $turnierseite,
		private readonly Judokaseite $judokaseite,
		private readonly Artenseite $artenseite,
		private readonly Auswertungsseite $auswertungsseite,
		private readonly Einstellungsseite $einstellungsseite,
		private readonly Ueberseite $ueberseite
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
		$this->artenseite->registrieren();
		$this->auswertungsseite->registrieren();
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
			__( 'FCS Judo', 'hbaes-fcs-judo' ),
			__( 'FCS Judo', 'hbaes-fcs-judo' ),
			Rechte::LESEN,
			self::SEITE_UEBERSICHT,
			array( $this->uebersicht, 'anzeigen' ),
			'dashicons-calendar-alt',
			26
		);
		add_submenu_page( self::SEITE_UEBERSICHT, __( 'Turnierkalender', 'hbaes-fcs-judo' ), __( 'Turnierkalender', 'hbaes-fcs-judo' ), Rechte::LESEN, self::SEITE_UEBERSICHT, array( $this->uebersicht, 'anzeigen' ) );
		add_submenu_page( self::SEITE_UEBERSICHT, __( 'Turnier bearbeiten', 'hbaes-fcs-judo' ), __( 'Neues Turnier', 'hbaes-fcs-judo' ), Rechte::BEARBEITEN, self::SEITE_TURNIER, array( $this->turnierseite, 'anzeigen' ) );
		add_submenu_page( self::SEITE_UEBERSICHT, __( 'Judoka', 'hbaes-fcs-judo' ), __( 'Judoka', 'hbaes-fcs-judo' ), Rechte::BEARBEITEN, self::SEITE_JUDOKA, array( $this->judokaseite, 'anzeigen' ) );
		add_submenu_page( self::SEITE_UEBERSICHT, __( 'Turnierarten', 'hbaes-fcs-judo' ), __( 'Turnierarten', 'hbaes-fcs-judo' ), Rechte::BEARBEITEN, self::SEITE_ARTEN, array( $this->artenseite, 'anzeigen' ) );
		add_submenu_page( self::SEITE_UEBERSICHT, __( 'Auswertung', 'hbaes-fcs-judo' ), __( 'Auswertung', 'hbaes-fcs-judo' ), Rechte::LESEN, self::SEITE_AUSWERTUNG, array( $this->auswertungsseite, 'anzeigen' ) );
		add_submenu_page( self::SEITE_UEBERSICHT, __( 'Einstellungen', 'hbaes-fcs-judo' ), __( 'Einstellungen', 'hbaes-fcs-judo' ), Rechte::VERWALTEN, self::SEITE_EINSTELLUNGEN, array( $this->einstellungsseite, 'anzeigen' ) );
		add_submenu_page( self::SEITE_UEBERSICHT, __( 'Über FCS Judo', 'hbaes-fcs-judo' ), __( 'Über', 'hbaes-fcs-judo' ), Rechte::LESEN, self::SEITE_UEBER, array( $this->ueberseite, 'anzeigen' ) );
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
		wp_enqueue_style( 'hbaes-fcsjudo-admin', HBAES_FCSJUDO_URL . 'assets/admin.css', array(), HBAES_FCSJUDO_VERSION );
		wp_enqueue_script( 'hbaes-fcsjudo-admin', HBAES_FCSJUDO_URL . 'assets/admin.js', array(), HBAES_FCSJUDO_VERSION, true );
		wp_localize_script(
			'hbaes-fcsjudo-admin',
			'hbaesFcsjudo',
			array(
				'loeschenFrage'  => __( 'Wirklich löschen? Das kann nicht rückgängig gemacht werden.', 'hbaes-fcs-judo' ),
				'mapsSchluessel' => self::maps_schluessel(),
				'mapsSuche'      => __( 'Halle oder Adresse suchen', 'hbaes-fcs-judo' ),
				'mapsFertig'     => __( 'Ort und Adresse übernommen. Bitte prüfen und speichern.', 'hbaes-fcs-judo' ),
				'mapsFehler'     => __( 'Google Maps ist nicht verfügbar. Bitte die Adresse von Hand eintragen. Für Admins: Schlüssel und „Places API“ im Google-Projekt prüfen.', 'hbaes-fcs-judo' ),
			)
		);
	}

	/**
	 * Browser-Schlüssel für Google Maps (eigene Einstellung, sonst aus Events Manager).
	 *
	 * Nur für Benutzer, die Turniere bearbeiten.
	 *
	 * @return string Leer, wenn keiner hinterlegt ist.
	 */
	public static function maps_schluessel(): string {
		return Rechte::darf_bearbeiten() ? ( new Einstellungen() )->maps_schluessel() : '';
	}
}
