<?php
/**
 * Einstellungen des Turnierkalenders.
 *
 * @package HbaesFcsTurnierkalender
 */

namespace Hbaes\FcsTurnierkalender;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zugriff auf die Option hbaes_fcstk_einstellungen (ohne Autoload).
 */
final class Einstellungen {

	public const OPTION = 'hbaes_fcstk_einstellungen';

	/** Erlaubte Namensformate der Judoka im Frontend. */
	public const NAMENSFORMATE = array( 'vorname', 'vorname_initial', 'voll' );

	/** Standardwerte. Eine neue Einstellung braucht einen Eintrag hier und in bereinigen(). */
	public const STANDARD = array(
		'trainer_rollen'         => array(),
		'namensformat'           => 'vorname_initial',
		'ergebnisse_oeffentlich' => false,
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
