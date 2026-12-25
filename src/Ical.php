<?php
/**
 * Öffentlicher iCal-Feed der Turniere (Abo-Link).
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Erzeugt den Kalender nach RFC 5545 und liefert ihn unter /?fcsjudo_ical=1 aus.
 *
 * Der Feed ist ohne Anmeldung abrufbar und enthält deshalb nur Titel, Termin, Ort und Absage. Trainer, Fotoeltern,
 * Ergebnisse, Adresse und interne Notiz gehören nicht hinein, auch nicht für angemeldete Benutzer.
 */
final class Ical {

	/** GET-Parameter des Feeds. */
	public const PARAM = 'fcsjudo_ical';

	/** So weit reicht der Feed in die Vergangenheit. */
	private const RUECKBLICK = '-12 months';

	/**
	 * Konstruktor.
	 *
	 * @param Turniere $turniere Turniere.
	 */
	public function __construct( private readonly Turniere $turniere ) {
	}

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		// Vor redirect_canonical() (Priorität 10).
		add_action( 'template_redirect', array( $this, 'ausliefern' ), 0 );
	}

	/**
	 * Adresse des Feeds (nicht escaped).
	 *
	 * @param bool $abo true = webcal://, öffnet direkt die Kalender-App.
	 * @return string
	 */
	public static function url( bool $abo = false ): string {
		$url = add_query_arg( self::PARAM, '1', home_url( '/' ) );
		return $abo ? (string) preg_replace( '#^https?://#i', 'webcal://', $url ) : $url;
	}

	/**
	 * Gibt den Feed aus, wenn er angefragt ist.
	 *
	 * @return void
	 */
	public function ausliefern(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Öffentlicher, nur lesender Feed.
		if ( ! isset( $_GET[ self::PARAM ] ) ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="fcs-judo-turniere.ics"' );
		header( 'Cache-Control: public, max-age=900' );
		header( 'X-Robots-Tag: noindex' );
		echo $this->kalender(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/calendar, Werte in text() maskiert.
		exit;
	}

	/**
	 * Kompletter Kalender als Text.
	 *
	 * @return string
	 */
	public function kalender(): string {
		$von    = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->modify( self::RUECKBLICK )->format( 'Y-m-d' );
		$zeilen = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//hbaes//FCS Judo//DE',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::text( __( 'FCS Judo – Turniere', 'hbaes-fcs-judo' ) ),
			'REFRESH-INTERVAL;VALUE=DURATION:PT12H',
			'X-PUBLISHED-TTL:PT12H',
		);
		foreach ( $this->turniere->liste(
			array(
				'von'    => $von,
				'status' => Turniere::OEFFENTLICH,
			)
		) as $turnier ) {
			array_push( $zeilen, ...self::termin( $turnier ) );
		}
		$zeilen[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( array( self::class, 'falten' ), $zeilen ) ) . "\r\n";
	}

	/**
	 * Zeilen eines Turniers (VEVENT).
	 *
	 * Eintägig mit Uhrzeit: Beginn in UTC und ohne Ende, weil keines erfasst wird. Sonst ganztägig, DTEND ist nach
	 * RFC 5545 der Tag nach dem letzten Turniertag.
	 *
	 * @param array<string, mixed> $turnier Turnier.
	 * @return string[]
	 */
	private static function termin( array $turnier ): array {
		$utc      = new \DateTimeZone( 'UTC' );
		$stand    = date_create_immutable( (string) $turnier['geaendert_am'], $utc );
		$stempel  = ( $stand ? $stand : new \DateTimeImmutable( 'now', $utc ) )->format( 'Ymd\THis\Z' );
		$abgesagt = 'abgesagt' === $turnier['status'];
		$titel    = (string) $turnier['titel'];
		if ( $abgesagt ) {
			// Nicht jede Kalender-App zeigt STATUS:CANCELLED an.
			/* translators: %s: Turniername */
			$titel = sprintf( __( 'Abgesagt: %s', 'hbaes-fcs-judo' ), $titel );
		}

		$zeilen = array(
			'BEGIN:VEVENT',
			'UID:turnier-' . (int) $turnier['id'] . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
			'DTSTAMP:' . $stempel,
			'LAST-MODIFIED:' . $stempel,
		);
		if ( null === $turnier['ende'] && '' !== (string) $turnier['uhrzeit'] ) {
			$beginn   = new \DateTimeImmutable( $turnier['beginn'] . ' ' . $turnier['uhrzeit'], wp_timezone() );
			$zeilen[] = 'DTSTART:' . $beginn->setTimezone( $utc )->format( 'Ymd\THis\Z' );
		} else {
			$beginn   = new \DateTimeImmutable( (string) $turnier['beginn'], $utc );
			$ende     = new \DateTimeImmutable( (string) ( $turnier['ende'] ?? $turnier['beginn'] ), $utc );
			$zeilen[] = 'DTSTART;VALUE=DATE:' . $beginn->format( 'Ymd' );
			$zeilen[] = 'DTEND;VALUE=DATE:' . $ende->modify( '+1 day' )->format( 'Ymd' );
		}
		$zeilen[] = 'SUMMARY:' . self::text( $titel );
		if ( '' !== (string) $turnier['ort'] ) {
			$zeilen[] = 'LOCATION:' . self::text( (string) $turnier['ort'] );
		}
		$zeilen[] = 'STATUS:' . ( $abgesagt ? 'CANCELLED' : 'CONFIRMED' );
		$zeilen[] = 'TRANSP:TRANSPARENT';
		$zeilen[] = 'END:VEVENT';
		return $zeilen;
	}

	/**
	 * Maskiert einen Textwert nach RFC 5545.
	 *
	 * @param string $text Text aus der Datenbank (sanitize_text_field() speichert z. B. „<“ als Entität).
	 * @return string
	 */
	private static function text( string $text ): string {
		$text = wp_specialchars_decode( $text, ENT_QUOTES );
		$text = (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $text );
		return strtr(
			$text,
			array(
				'\\' => '\\\\',
				';'  => '\\;',
				','  => '\\,',
			)
		);
	}

	/**
	 * Bricht Zeilen nach höchstens 75 Bytes um, ohne UTF-8-Zeichen zu trennen.
	 *
	 * @param string $zeile Zeile ohne Zeilenende.
	 * @return string
	 */
	private static function falten( string $zeile ): string {
		$teile = array();
		// Offset 74 vorhanden = mehr als 74 Bytes.
		while ( isset( $zeile[74] ) ) {
			$teil    = mb_strcut( $zeile, 0, 74, 'UTF-8' );
			$teile[] = $teil;
			$zeile   = substr( $zeile, strlen( $teil ) );
		}
		$teile[] = $zeile;
		// Folgezeilen beginnen mit einem Leerzeichen, das mitzählt (74 + 1).
		return implode( "\r\n ", $teile );
	}
}
