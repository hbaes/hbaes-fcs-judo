<?php
/**
 * Export der Ergebnisse als Tabelle.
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
 * Eine Zeile je Teilnahme (auch je Kämpfer einer Mannschaft), gewertet wie in der Auswertung (ohne abgesagte und künftige Turniere).
 *
 * Enthält volle Namen. Trainer, Fotoeltern, Notizen und Bemerkungen sind bewusst nicht dabei, weil solche Dateien
 * weitergegeben werden. Prüft keine Rechte, das machen die Aufrufer.
 */
final class ErgebnisExport {

	/** Unterstützte Formate. */
	public const FORMATE = array( 'xlsx', 'csv' );

	/** Spalten (Überschrift => Breite in XLSX). */
	public const SPALTEN = array(
		'Saison'         => 8,
		'Beginn'         => 12,
		'Ende'           => 12,
		'Turnier'        => 32,
		'Art'            => 20,
		'Ort'            => 22,
		'Nachname'       => 18,
		'Vorname'        => 16,
		'Jahrgang'       => 10,
		'Altersklasse'   => 14,
		'Gewichtsklasse' => 16,
		'Platz'          => 8,
		'Siege'          => 8,
		'Niederlagen'    => 13,
		'Wettbewerb'     => 13,
		'Mannschaft'     => 24,
	);

	/**
	 * Konstruktor.
	 *
	 * @param Auswertung $auswertung Auswertung.
	 */
	public function __construct( private readonly Auswertung $auswertung ) {
	}

	/**
	 * Erzeugt die Exportdatei.
	 *
	 * @param string $format xlsx oder csv.
	 * @param int    $saison Kalenderjahr, 0 = alle Saisons.
	 * @param string $art    Kürzel der Turnierart, leer = alle.
	 * @return array{inhalt:string, mime:string, dateiname:string}|WP_Error
	 */
	public function exportieren( string $format, int $saison = 0, string $art = '' ): array|WP_Error {
		if ( ! in_array( $format, self::FORMATE, true ) ) {
			return new WP_Error( 'format', __( 'Unbekanntes Format.', 'hbaes-fcs-judo' ) );
		}
		$zeilen = array_map( array( self::class, 'zeile' ), $this->auswertung->teilnahmen( $saison, 0, $art ) );
		if ( ! $zeilen ) {
			return new WP_Error( 'leer', __( 'Für diese Auswahl gibt es keine Ergebnisse.', 'hbaes-fcs-judo' ) );
		}
		$kopf   = array_keys( self::SPALTEN );
		$inhalt = 'csv' === $format
			? Tabellendatei::csv( $kopf, $zeilen )
			: Tabellendatei::xlsx( $kopf, $zeilen, 'Ergebnisse', array_values( self::SPALTEN ) );
		if ( is_wp_error( $inhalt ) ) {
			return $inhalt;
		}
		return array(
			'inhalt'    => $inhalt,
			'mime'      => Tabellendatei::MIME[ $format ],
			'dateiname' => 'judo-ergebnisse-' . ( $saison > 0 ? $saison : 'alle' ) . ( '' !== $art ? '-' . sanitize_file_name( $art ) : '' ) . '.' . $format,
		);
	}

	/**
	 * Zellen einer Teilnahme in der Reihenfolge von SPALTEN.
	 *
	 * @param array<string, mixed> $z Zeile aus Auswertung::teilnahmen().
	 * @return array<int, mixed>
	 */
	private static function zeile( array $z ): array {
		$utc    = new \DateTimeZone( 'UTC' );
		$beginn = new \DateTimeImmutable( (string) $z['beginn'], $utc );
		// sanitize_text_field() speichert z. B. „<“ als Entität.
		$text = static fn( string $feld ): string => wp_specialchars_decode( (string) $z[ $feld ], ENT_QUOTES );
		return array(
			(int) $beginn->format( 'Y' ),
			$beginn,
			$z['ende'] ? new \DateTimeImmutable( (string) $z['ende'], $utc ) : $beginn,
			$text( 'titel' ),
			wp_specialchars_decode( Turniere::art_text( (string) $z['art'] ), ENT_QUOTES ),
			$text( 'ort' ),
			$text( 'nachname' ),
			$text( 'vorname' ),
			(int) $z['jahrgang'] > 0 ? (int) $z['jahrgang'] : '',
			$text( 'altersklasse' ),
			$text( 'gewichtsklasse' ),
			(int) $z['platz'] > 0 ? (int) $z['platz'] : '',
			(int) $z['siege'],
			(int) $z['niederlagen'],
			'' !== $z['mannschaft'] ? 'Mannschaft' : 'Einzel',
			$text( 'mannschaft' ),
		);
	}
}
