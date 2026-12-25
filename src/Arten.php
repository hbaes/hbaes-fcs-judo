<?php
/**
 * Pflegbare Arten der Turniere.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

use WP_Error;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Liste Kürzel => Bezeichnung in der Option hbaes_fcsjudo_arten, in der gewünschten Reihenfolge.
 *
 * Turniere speichern nur das Kürzel (Spalte art), es ändert sich nie. Eine Umbenennung gilt deshalb sofort überall.
 * Prüft keine Rechte, das machen die Aufrufer.
 */
final class Arten {

	public const OPTION = 'hbaes_fcsjudo_arten';

	/** Höchstlänge einer Bezeichnung. */
	public const MAX_LAENGE = 60;

	/** Höchstlänge eines Kürzels (Spalte turniere.art). */
	private const MAX_KUERZEL = 20;

	/**
	 * Mitgelieferte Arten, solange nichts gespeichert ist.
	 *
	 * @return array<string, string>
	 */
	public static function standard(): array {
		return array(
			'meisterschaft' => __( 'Meisterschaft', 'hbaes-fcs-judo' ),
			'pokal'         => __( 'Pokalturnier', 'hbaes-fcs-judo' ),
			'liga'          => __( 'Ligakampf', 'hbaes-fcs-judo' ),
			'freundschaft'  => __( 'Freundschaftsturnier', 'hbaes-fcs-judo' ),
			'randori'       => __( 'Randori', 'hbaes-fcs-judo' ),
			'sonstiges'     => __( 'Sonstiges', 'hbaes-fcs-judo' ),
		);
	}

	/**
	 * Alle Arten in der gespeicherten Reihenfolge.
	 *
	 * @return array<string, string> Kürzel => Bezeichnung.
	 */
	public static function alle(): array {
		$wert = get_option( self::OPTION );
		return is_array( $wert ) ? $wert : self::standard();
	}

	/**
	 * Bezeichnung einer Art.
	 *
	 * @param string $art Kürzel.
	 * @return string Leer ohne Angabe oder bei unbekanntem Kürzel.
	 */
	public static function text( string $art ): string {
		return self::alle()[ $art ] ?? '';
	}

	/**
	 * Kürzel zu einem Kürzel oder einer Bezeichnung (Filter in Block, Shortcode und WP-CLI).
	 *
	 * @param string $text Kürzel oder Bezeichnung, Groß-/Kleinschreibung der Bezeichnung egal.
	 * @return string Leer ohne Angabe. Unbekanntes bleibt unverändert, der Filter findet dann nichts.
	 */
	public static function kuerzel( string $text ): string {
		$text  = trim( $text );
		$arten = self::alle();
		if ( '' === $text || isset( $arten[ $text ] ) ) {
			return $text;
		}
		$klein = mb_strtolower( $text );
		foreach ( $arten as $kuerzel => $name ) {
			if ( mb_strtolower( $name ) === $klein ) {
				return (string) $kuerzel;
			}
		}
		return $text;
	}

	/**
	 * Zahl der Turniere je Art.
	 *
	 * @return array<string, int> Kürzel => Anzahl, nur benutzte Arten.
	 */
	public function verwendung(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$zeilen = $wpdb->get_results( $wpdb->prepare( "SELECT art, COUNT(*) AS anzahl FROM %i WHERE art <> '' GROUP BY art", Schema::tabelle( 'turniere' ) ) );
		$anzahl = array();
		foreach ( (array) $zeilen as $z ) {
			$anzahl[ (string) $z->art ] = (int) $z->anzahl;
		}
		return $anzahl;
	}

	/**
	 * Speichert die ganze Liste, bei einem Fehler nichts.
	 *
	 * Arten, die in der Eingabe fehlen, bleiben erhalten (jemand anderes kann sie gerade angelegt haben).
	 *
	 * @param array<string, array<string, mixed>>     $vorhandene Kürzel => name, platz, loeschen.
	 * @param array<int|string, array<string, mixed>> $neue       Neue Arten mit name und platz, leere werden ignoriert.
	 * @return true|WP_Error Fehler: name, doppelt, verwendet.
	 */
	public function speichern( array $vorhandene, array $neue = array() ): true|WP_Error {
		$verwendung = $this->verwendung();
		$zeilen     = array();
		$stelle     = 0;
		foreach ( self::alle() as $kuerzel => $bisher ) {
			++$stelle;
			$eingabe = isset( $vorhandene[ $kuerzel ] ) ? (array) $vorhandene[ $kuerzel ] : array( 'name' => $bisher );
			if ( ! empty( $eingabe['loeschen'] ) ) {
				if ( ! empty( $verwendung[ $kuerzel ] ) ) {
					/* translators: %s: Bezeichnung der Art */
					return new WP_Error( 'verwendet', sprintf( __( '„%s“ wird bei Turnieren verwendet und kann nicht gelöscht werden.', 'hbaes-fcs-judo' ), $bisher ) );
				}
				continue;
			}
			$name = self::name_bereinigen( $eingabe['name'] ?? '' );
			if ( '' === $name ) {
				/* translators: %s: bisherige Bezeichnung */
				return new WP_Error( 'name', sprintf( __( 'Bitte eine Bezeichnung für „%s“ angeben.', 'hbaes-fcs-judo' ), $bisher ) );
			}
			// Eine geänderte Nummer gewinnt gegen die Art, die dort schon steht.
			$platz    = max( 1, (int) ( $eingabe['platz'] ?? $stelle ) );
			$zeilen[] = array( $platz + 0.5 * ( $platz <=> $stelle ), (string) $kuerzel, $name );
		}
		$kuerzel_belegt = array_map( 'strval', array_keys( self::alle() ) );
		foreach ( $neue as $eingabe ) {
			$name = self::name_bereinigen( ( (array) $eingabe )['name'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			$platz            = (int) ( ( (array) $eingabe )['platz'] ?? 0 );
			$kuerzel          = self::neues_kuerzel( $name, $kuerzel_belegt );
			$kuerzel_belegt[] = $kuerzel;
			$zeilen[]         = array( $platz > 0 ? $platz - 0.5 : INF, $kuerzel, $name );
		}

		usort( $zeilen, static fn( array $a, array $b ): int => $a[0] <=> $b[0] );
		$arten = array();
		$klein = array();
		foreach ( $zeilen as $z ) {
			$vergleich = mb_strtolower( $z[2] );
			if ( isset( $klein[ $vergleich ] ) ) {
				/* translators: %s: Bezeichnung der Art */
				return new WP_Error( 'doppelt', sprintf( __( 'Die Art „%s“ gibt es schon.', 'hbaes-fcs-judo' ), $z[2] ) );
			}
			$klein[ $vergleich ] = true;
			$arten[ $z[1] ]      = $z[2];
		}
		$umbenannt = array_keys( array_diff_assoc( array_intersect_key( $arten, self::alle() ), self::alle() ) );
		update_option( self::OPTION, $arten );
		if ( $umbenannt ) {
			/**
			 * Arten wurden umbenannt.
			 *
			 * @param string[] $umbenannt Kürzel der umbenannten Arten.
			 */
			do_action( 'hbaes_fcsjudo_arten_umbenannt', $umbenannt );
		}
		return true;
	}

	/**
	 * Bereinigt eine Bezeichnung.
	 *
	 * @param mixed $name Rohwert.
	 * @return string
	 */
	private static function name_bereinigen( mixed $name ): string {
		return is_scalar( $name ) ? trim( mb_substr( sanitize_text_field( (string) $name ), 0, self::MAX_LAENGE ) ) : '';
	}

	/**
	 * Freies Kürzel zu einer Bezeichnung.
	 *
	 * @param string   $name   Bezeichnung.
	 * @param string[] $belegt Vergebene Kürzel.
	 * @return string
	 */
	private static function neues_kuerzel( string $name, array $belegt ): string {
		$basis = substr( (string) preg_replace( '/[^a-z0-9]+/', '_', strtolower( remove_accents( $name, 'de_DE' ) ) ), 0, self::MAX_KUERZEL - 4 );
		$basis = trim( $basis, '_' );
		// Reine Zahlen würden als Array-Schlüssel zu int.
		if ( '' === $basis || ctype_digit( $basis ) ) {
			$basis = 'art_' . substr( $basis, 0, self::MAX_KUERZEL - 8 );
		}
		$kuerzel = $basis;
		$nummer  = 2;
		while ( in_array( $kuerzel, $belegt, true ) ) {
			$kuerzel = $basis . '_' . $nummer;
			++$nummer;
		}
		return $kuerzel;
	}
}
