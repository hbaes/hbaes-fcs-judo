<?php
/**
 * Einstellungen von FCS Judo.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zugriff auf die Option hbaes_fcsjudo_einstellungen (ohne Autoload).
 */
final class Einstellungen {

	public const OPTION = 'hbaes_fcsjudo_einstellungen';

	/** Erlaubte Namensformate der Judoka im Frontend. */
	public const NAMENSFORMATE = array( 'vorname', 'vorname_initial', 'voll' );

	/** Höchster Vorlauf der E-Mail vor dem Turnier in Tagen. */
	public const MAX_VORAB_TAGE = 14;

	/** Standardwerte. Eine neue Einstellung braucht einen Eintrag hier und in bereinigen(). */
	public const STANDARD = array(
		'trainer_rollen'         => array( Rollen::TRAINER ),
		'namensformat'           => 'vorname_initial',
		'ergebnisse_oeffentlich' => false,
		'maps_schluessel'        => '',
		'mail_ergebnisse'        => true,
		'mail_erinnerung'        => true,
		'mail_vorab'             => true,
		'vorab_tage'             => 3,
	);

	/**
	 * Alle Einstellungen, ergänzt um Standardwerte.
	 *
	 * @return array<string, mixed>
	 */
	public function alle(): array {
		$gespeichert = get_option( self::OPTION, array() );
		return array_merge( self::STANDARD, is_array( $gespeichert ) ? $gespeichert : array() );
	}

	/**
	 * Einzelner Wert.
	 *
	 * @param string $schluessel Schlüssel aus STANDARD.
	 * @return mixed
	 */
	public function wert( string $schluessel ): mixed {
		return $this->alle()[ $schluessel ] ?? null;
	}

	/**
	 * Konfigurierte Trainerrollen (Slugs, nur existierende Rollen).
	 *
	 * @return string[]
	 */
	public function trainer_rollen(): array {
		$rollen = (array) $this->wert( 'trainer_rollen' );
		return array_values( array_filter( array_map( 'strval', $rollen ), static fn( $r ) => null !== get_role( $r ) ) );
	}

	/**
	 * Google-Maps-Schlüssel: der eigene, sonst der aus Events Manager.
	 *
	 * @return string Leer, wenn keiner hinterlegt ist.
	 */
	public function maps_schluessel(): string {
		$eigener = (string) $this->wert( 'maps_schluessel' );
		return '' !== $eigener ? $eigener : self::maps_schluessel_events_manager();
	}

	/**
	 * Browser-Schlüssel für Google Maps aus den Einstellungen von Events Manager.
	 *
	 * @return string
	 */
	public static function maps_schluessel_events_manager(): string {
		return trim( (string) get_option( 'dbem_google_maps_browser_key' ) );
	}

	/**
	 * Bereinigt Eingaben aus dem Formular.
	 *
	 * @param array<string, mixed> $eingabe Rohwerte (bereits ohne Slashes).
	 * @return array<string, mixed>
	 */
	public static function bereinigen( array $eingabe ): array {
		$rollen = array();
		foreach ( (array) ( $eingabe['trainer_rollen'] ?? array() ) as $rolle ) {
			$rolle = sanitize_key( (string) $rolle );
			if ( '' !== $rolle && null !== get_role( $rolle ) ) {
				$rollen[] = $rolle;
			}
		}
		$format = (string) ( $eingabe['namensformat'] ?? '' );
		return array(
			'trainer_rollen'         => array_values( array_unique( $rollen ) ),
			'namensformat'           => in_array( $format, self::NAMENSFORMATE, true ) ? $format : self::STANDARD['namensformat'],
			'ergebnisse_oeffentlich' => ! empty( $eingabe['ergebnisse_oeffentlich'] ),
			'maps_schluessel'        => substr( (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $eingabe['maps_schluessel'] ?? '' ) ), 0, 100 ),
			'mail_ergebnisse'        => ! empty( $eingabe['mail_ergebnisse'] ),
			'mail_erinnerung'        => ! empty( $eingabe['mail_erinnerung'] ),
			'mail_vorab'             => ! empty( $eingabe['mail_vorab'] ),
			'vorab_tage'             => max( 1, min( self::MAX_VORAB_TAGE, (int) ( $eingabe['vorab_tage'] ?? self::STANDARD['vorab_tage'] ) ) ),
		);
	}

	/**
	 * Speichert bereinigte Werte.
	 *
	 * @param array<string, mixed> $eingabe Rohwerte.
	 * @return void
	 */
	public function speichern( array $eingabe ): void {
		update_option( self::OPTION, self::bereinigen( $eingabe ), false );
	}
}
