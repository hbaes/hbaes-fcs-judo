<?php
/**
 * Ergänzt Veranstaltungsorte um öffentliche Daten aus OpenStreetMap (Nominatim) und Wikipedia.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

use EM_Location;
use WP_Error;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Koordinaten, Bundesland und PLZ (falls leer) sowie eine kurze Beschreibung mit Quellenangabe.
 *
 * Übertragen werden nur Straße, PLZ und Stadt des Veranstaltungsortes. Orte mit eigener Beschreibung bleiben ganz
 * unverändert, weil die Quellenangabe in der Beschreibung steht. Je Ort höchstens zwei Anfragen an Nominatim, mit Pause
 * (Nutzungsregeln: https://operations.osmfoundation.org/policies/nominatim/, höchstens 1 Anfrage je Sekunde), und nur
 * einmal: Der Merker META verhindert Wiederholungen.
 *
 * Prüft keine Rechte. Aufruf über Veranstaltungen (Hintergrundlauf per WP-Cron).
 */
final class Ortsdaten {

	/** Hook des Hintergrundlaufs. */
	public const HOOK = 'hbaes_fcsjudo_ortsdaten';

	/** Metafeld am Veranstaltungsort: „offen“ oder „erledigt“. */
	public const META = '_hbaes_fcsjudo_ortsdaten';

	/** Metafeld mit der Zahl fehlgeschlagener Versuche. */
	public const META_VERSUCHE = '_hbaes_fcsjudo_ortsdaten_versuche';

	/** Orte je Lauf (höchstens 4 Anfragen an Nominatim) und Versuche je Ort. */
	private const JE_LAUF      = 2;
	private const MAX_VERSUCHE = 3;

	private const NOMINATIM = 'https://nominatim.openstreetmap.org/search';
	private const WIKIPEDIA = 'https://de.wikipedia.org/w/api.php';

	/**
	 * Konstruktor.
	 *
	 * @param int $pause Pause nach jeder Anfrage an Nominatim in Mikrosekunden (in Tests 0).
	 */
	public function __construct( private readonly int $pause = 1100000 ) {
	}

	/**
	 * Merkt einen Ort für den Hintergrundlauf vor (nur einmal je Ort).
	 *
	 * @param int $post_id Beitrags-ID des Veranstaltungsortes.
	 * @return void
	 */
	public function vormerken( int $post_id ): void {
		if ( $post_id > 0 && add_post_meta( $post_id, self::META, 'offen', true ) ) {
			self::planen( 30 );
		}
	}

	/**
	 * Plant den nächsten Lauf, falls keiner ansteht.
	 *
	 * @param int $sekunden Abstand.
	 * @return void
	 */
	private static function planen( int $sekunden ): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + $sekunden, self::HOOK );
		}
	}

	/**
	 * Entfernt den geplanten Lauf.
	 *
	 * @return void
	 */
	public static function abplanen(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Bearbeitet die nächsten vorgemerkten Orte.
	 *
	 * @return int Anzahl ergänzter Orte.
	 */
	public function lauf(): int {
		$orte     = get_posts(
			array(
				'post_type'        => EM_POST_TYPE_LOCATION,
				'post_status'      => 'publish',
				'numberposts'      => self::JE_LAUF + 1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'fields'           => 'ids',
				'suppress_filters' => true,
				'meta_key'         => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => 'offen', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$ergaenzt = 0;
		foreach ( array_slice( $orte, 0, self::JE_LAUF ) as $post_id ) {
			$ergebnis = $this->ergaenzen( (int) $post_id );
			if ( is_wp_error( $ergebnis ) ) {
				// Dienst nicht erreichbar: später weiter, nach einigen Versuchen aufgeben.
				$versuche = (int) get_post_meta( $post_id, self::META_VERSUCHE, true ) + 1;
				update_post_meta( $post_id, self::META_VERSUCHE, $versuche );
				if ( $versuche >= self::MAX_VERSUCHE ) {
					update_post_meta( $post_id, self::META, 'erledigt' );
				}
				self::planen( HOUR_IN_SECONDS );
				return $ergaenzt;
			}
			update_post_meta( $post_id, self::META, 'erledigt' );
			$ergaenzt += (int) $ergebnis;
		}
		if ( count( $orte ) > self::JE_LAUF ) {
			self::planen( 5 * MINUTE_IN_SECONDS );
		}
		return $ergaenzt;
	}

	/**
	 * Ergänzt einen Ort. Nur leere Felder werden gefüllt.
	 *
	 * @param int $post_id Beitrags-ID des Veranstaltungsortes.
	 * @return bool|WP_Error true = ergänzt, false = nichts gefunden oder eigene Beschreibung vorhanden.
	 */
	public function ergaenzen( int $post_id ): bool|WP_Error {
		$ort     = new EM_Location( $post_id, 'post_id' );
		$strasse = trim( (string) $ort->location_address );
		$plz     = trim( (string) $ort->location_postcode );
		$stadt   = trim( (string) $ort->location_town );
		// Ohne PLZ wären gleichnamige Städte nicht zu unterscheiden.
		if ( ! $ort->location_id || '' !== trim( (string) $ort->post_content ) || '' === $plz || '' === $stadt ) {
			return false;
		}
		$suche = array(
			'city'         => $stadt,
			'postalcode'   => $plz,
			'countrycodes' => strtolower( (string) $ort->location_country ),
		);

		$haus = null;
		if ( '' !== $strasse ) {
			$haus = $this->nominatim( array( 'street' => $strasse ) + $suche );
			if ( is_wp_error( $haus ) ) {
				return $haus;
			}
			// Nur echte Straßentreffer mit passender PLZ, sonst läge die Markierung irgendwo in der Stadt.
			if ( $haus && ( empty( $haus['address']['road'] ) || ( $haus['address']['postcode'] ?? '' ) !== $plz ) ) {
				$haus = null;
			}
		}
		$titel   = self::wikipedia_titel( $haus );
		$treffer = $haus;
		if ( '' === $titel ) {
			$gemeinde = $this->nominatim( $suche );
			if ( is_wp_error( $gemeinde ) ) {
				return $gemeinde;
			}
			if ( $gemeinde && str_starts_with( mb_strtolower( (string) ( $gemeinde['name'] ?? '' ) ), mb_strtolower( $stadt ) ) ) {
				$titel   = self::wikipedia_titel( $gemeinde );
				$treffer = $treffer ?? $gemeinde;
			}
		}
		$artikel = '' !== $titel ? $this->wikipedia( $titel ) : null;
		if ( is_wp_error( $artikel ) ) {
			return $artikel;
		}
		if ( ! $treffer && ! $artikel ) {
			return false;
		}

		if ( $haus && ! (float) $ort->location_latitude && ! (float) $ort->location_longitude ) {
			$ort->location_latitude  = round( (float) $haus['lat'], 6 );
			$ort->location_longitude = round( (float) $haus['lon'], 6 );
		}
		if ( '' === trim( (string) $ort->location_state ) ) {
			$ort->location_state = sanitize_text_field( (string) ( $treffer['address']['state'] ?? '' ) );
		}
		$ort->post_content = self::beschreibung( $artikel );
		return (bool) $ort->save();
	}

	/**
	 * Beschreibung mit Quellen und Lizenzen.
	 *
	 * @param array{titel:string, text:string, url:string}|null $artikel Wikipedia-Artikel.
	 * @return string HTML.
	 */
	private static function beschreibung( ?array $artikel ): string {
		$quellen = '';
		$text    = '';
		if ( $artikel ) {
			$text    = '<p>' . esc_html( $artikel['text'] ) . "</p>\n";
			$quellen = sprintf(
				/* translators: 1: Link zum Artikel, 2: Link zur Lizenz */
				esc_html__( 'Text: Wikipedia-Artikel %1$s, gekürzt, Lizenz %2$s.', 'hbaes-fcs-judo' ),
				'<a href="' . esc_url( $artikel['url'] ) . '">„' . esc_html( $artikel['titel'] ) . '“</a>',
				'<a href="https://creativecommons.org/licenses/by-sa/4.0/deed.de">CC BY-SA 4.0</a>'
			) . ' ';
		}
		$quellen .= sprintf(
			/* translators: %s: Link zu OpenStreetMap */
			esc_html__( 'Ortsdaten: %s.', 'hbaes-fcs-judo' ),
			'<a href="https://www.openstreetmap.org/copyright">© OpenStreetMap-Mitwirkende</a>'
		);
		return $text . '<p><small>' . $quellen . '</small></p>';
	}

	/**
	 * Titel des deutschen Wikipedia-Artikels aus einem Treffer.
	 *
	 * @param array<string, mixed>|null $treffer Treffer von Nominatim.
	 * @return string
	 */
	private static function wikipedia_titel( ?array $treffer ): string {
		$wert = (string) ( $treffer['extratags']['wikipedia'] ?? '' );
		return str_starts_with( $wert, 'de:' ) ? trim( substr( $wert, 3 ) ) : '';
	}

	/**
	 * Erster Treffer von Nominatim.
	 *
	 * @param array<string, string> $suche street, city, postalcode, countrycodes.
	 * @return array<string, mixed>|WP_Error|null null = nichts gefunden.
	 */
	private function nominatim( array $suche ): array|WP_Error|null {
		$daten = self::abrufen(
			self::NOMINATIM,
			$suche + array(
				'format'          => 'jsonv2',
				'addressdetails'  => '1',
				'extratags'       => '1',
				'limit'           => '1',
				'accept-language' => 'de',
			)
		);
		if ( $this->pause > 0 ) {
			usleep( $this->pause );
		}
		if ( is_wp_error( $daten ) ) {
			return $daten;
		}
		return isset( $daten[0]['lat'], $daten[0]['lon'] ) && is_array( $daten[0] ) ? $daten[0] : null;
	}

	/**
	 * Einleitung eines Artikels der deutschen Wikipedia, gekürzt.
	 *
	 * @param string $titel Titel.
	 * @return array{titel:string, text:string, url:string}|WP_Error|null
	 */
	private function wikipedia( string $titel ): array|WP_Error|null {
		$daten = self::abrufen(
			self::WIKIPEDIA,
			array(
				'action'        => 'query',
				'prop'          => 'extracts|info|pageprops',
				'inprop'        => 'url',
				'ppprop'        => 'disambiguation',
				'exintro'       => '1',
				'explaintext'   => '1',
				'redirects'     => '1',
				'format'        => 'json',
				'formatversion' => '2',
				'titles'        => $titel,
			)
		);
		if ( is_wp_error( $daten ) ) {
			return $daten;
		}
		$seite = $daten['query']['pages'][0] ?? array();
		$text  = trim( (string) preg_replace( '/\s+/u', ' ', (string) ( $seite['extract'] ?? '' ) ) );
		// Klammern mit Lautschrift („[ˈmʏnçn̩]“) weglassen, auch verschachtelt.
		$text = (string) preg_replace_callback( '/\s*(\((?:[^()]++|(?1))*\))/u', static fn( $k ) => str_contains( $k[1], '[' ) ? '' : $k[0], $text );
		if ( '' === $text || isset( $seite['pageprops']['disambiguation'] ) || empty( $seite['fullurl'] ) ) {
			return null;
		}
		return array(
			'titel' => (string) $seite['title'],
			'text'  => wp_trim_words( $text, 60, ' …' ),
			'url'   => (string) $seite['fullurl'],
		);
	}

	/**
	 * GET-Anfrage mit JSON-Antwort. Beide Dienste verlangen eine Kennung der Anwendung. Sie ist bewusst allgemein, die
	 * Standardkennung von WordPress enthielte die Adresse der Website.
	 *
	 * @param string                $url       Adresse.
	 * @param array<string, string> $parameter Parameter.
	 * @return array<int|string, mixed>|WP_Error
	 */
	private static function abrufen( string $url, array $parameter ): array|WP_Error {
		$antwort = wp_remote_get(
			$url . '?' . http_build_query( array_filter( $parameter, static fn( $w ) => '' !== $w ), '', '&', PHP_QUERY_RFC3986 ),
			array(
				'timeout'    => 10,
				'user-agent' => 'WordPress-Turnierkalender/' . HBAES_FCSJUDO_VERSION,
			)
		);
		if ( is_wp_error( $antwort ) ) {
			return $antwort;
		}
		$daten = json_decode( wp_remote_retrieve_body( $antwort ), true );
		if ( 200 !== wp_remote_retrieve_response_code( $antwort ) || ! is_array( $daten ) ) {
			return new WP_Error( 'ortsdaten', __( 'Der Dienst für Ortsdaten antwortet nicht.', 'hbaes-fcs-judo' ) );
		}
		return $daten;
	}
}
