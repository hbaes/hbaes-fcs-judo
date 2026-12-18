<?php
/**
 * Monatsraster für Backend und Frontend.
 *
 * @package HbaesFcsTurnierkalender
 */

namespace Hbaes\FcsTurnierkalender;

use DateTimeImmutable;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Baut die Wochen eines Monats (Montag zuerst) und ordnet die Turniere den Tagen zu.
 */
final class Kalender {

	/**
	 * Erster Tag des Monats aus „JJJJ-MM“, sonst der aktuelle Monat (Zeitzone der Site).
	 *
	 * @param string $text Monat als JJJJ-MM.
	 * @return DateTimeImmutable
	 */
	public static function monat( string $text ): DateTimeImmutable {
		$tz = wp_timezone();
		if ( preg_match( '/^(\d{4})-(\d{2})$/', $text, $t ) && (int) $t[2] >= 1 && (int) $t[2] <= 12 && (int) $t[1] >= 2000 && (int) $t[1] <= 2100 ) {
			return new DateTimeImmutable( sprintf( '%04d-%02d-01', $t[1], $t[2] ), $tz );
		}
		return new DateTimeImmutable( wp_date( 'Y-m-01' ), $tz );
	}

	/**
	 * Erster und letzter Tag, die das Raster des Monats zeigt (volle Wochen).
	 *
	 * @param DateTimeImmutable $monat Erster Tag des Monats.
	 * @return array{0:string, 1:string} JJJJ-MM-TT.
	 */
	public static function bereich( DateTimeImmutable $monat ): array {
		$start = $monat->modify( '-' . ( (int) $monat->format( 'N' ) - 1 ) . ' days' );
		$letzt = $monat->modify( 'last day of this month' );
		$ende  = $letzt->modify( '+' . ( 7 - (int) $letzt->format( 'N' ) ) . ' days' );
		return array( $start->format( 'Y-m-d' ), $ende->format( 'Y-m-d' ) );
	}

	/**
	 * Wochen des Monats mit den Turnieren je Tag. Mehrtägige Turniere stehen an jedem ihrer Tage.
	 *
	 * @param DateTimeImmutable                $monat    Erster Tag des Monats.
	 * @param array<int, array<string, mixed>> $turniere Turniere (beginn, ende).
	 * @return array<int, array<int, array{datum:string, tag:int, im_monat:bool, heute:bool, turniere:array<int, array<string, mixed>>}>>
	 */
	public static function wochen( DateTimeImmutable $monat, array $turniere ): array {
		[ $start, $ende ] = self::bereich( $monat );
		$heute            = wp_date( 'Y-m-d' );
		$tag              = new DateTimeImmutable( $start, wp_timezone() );
		$wochen           = array();
		$woche            = array();
		while ( $tag->format( 'Y-m-d' ) <= $ende ) {
			$datum   = $tag->format( 'Y-m-d' );
			$woche[] = array(
				'datum'    => $datum,
				'tag'      => (int) $tag->format( 'j' ),
				'im_monat' => $tag->format( 'm' ) === $monat->format( 'm' ),
				'heute'    => $datum === $heute,
				'turniere' => array_values(
					array_filter(
						$turniere,
						static fn( $t ) => $t['beginn'] <= $datum && ( $t['ende'] ?? $t['beginn'] ) >= $datum
					)
				),
			);
			if ( 7 === count( $woche ) ) {
				$wochen[] = $woche;
				$woche    = array();
			}
			$tag = $tag->modify( '+1 day' );
		}
		return $wochen;
	}

	/**
	 * Kurze Wochentagsnamen, Montag zuerst.
	 *
	 * @return string[]
	 */
	public static function wochentage(): array {
		global $wp_locale;
		$namen = array();
		for ( $i = 1; $i <= 7; $i++ ) {
			$namen[] = $wp_locale ? $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $i % 7 ) ) : (string) $i;
		}
		return $namen;
	}

	/**
	 * Monatsname mit Jahr, z. B. „Dezember 2026“.
	 *
	 * @param DateTimeImmutable $monat Erster Tag des Monats.
	 * @return string
	 */
	public static function titel( DateTimeImmutable $monat ): string {
		return wp_date( 'F Y', $monat->getTimestamp(), wp_timezone() );
	}
}
