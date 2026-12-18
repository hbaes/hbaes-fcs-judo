<?php
/**
 * Meldungen und Formulareingaben über eine Weiterleitung hinweg.
 *
 * @package HbaesFcsTurnierkalender
 */

namespace Hbaes\FcsTurnierkalender\Admin;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Speichert Meldung und (bei Fehlern) die Eingaben je Benutzer in einem kurzlebigen Transient, damit nach
 * admin-post → Weiterleitung kein Text in der Adresse steht und das Formular nicht leer ist.
 */
final class Meldungen {

	private const TRANSIENT = 'hbaes_fcstk_meldung_';

	/**
	 * Merkt eine Meldung und leitet weiter (beendet die Anfrage).
	 *
	 * @param string               $ziel    Zieladresse im Backend.
	 * @param string               $text    Meldung.
	 * @param bool                 $erfolg  Erfolg (grün) oder Fehler (rot).
	 * @param array<string, mixed> $eingabe Eingaben, die das Formular wieder anzeigen soll.
	 * @param string[]             $details Weitere Zeilen (z. B. Importfehler), als Liste angezeigt.
	 * @return never
	 */
	public static function weiterleiten( string $ziel, string $text, bool $erfolg = true, array $eingabe = array(), array $details = array() ): never {
		set_transient(
			self::TRANSIENT . get_current_user_id(),
			array(
				'text'    => $text,
				'erfolg'  => $erfolg,
				'eingabe' => $eingabe,
				'details' => array_values( array_map( 'strval', $details ) ),
			),
			5 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( $ziel );
		exit;
	}

	/**
	 * Liest den gemerkten Eintrag einmal (und löscht ihn).
	 *
	 * @return array{text:string, erfolg:bool, eingabe:array<string, mixed>}|null
	 */
	public static function abholen(): ?array {
		static $wert = false;
		if ( false === $wert ) {
			$schluessel = self::TRANSIENT . get_current_user_id();
			$gelesen    = get_transient( $schluessel );
			delete_transient( $schluessel );
			$wert = is_array( $gelesen ) ? $gelesen : null;
		}
		return $wert;
	}

	/**
	 * Gibt die Meldung als Admin-Hinweis aus.
	 *
	 * @return void
	 */
	public static function anzeigen(): void {
		$m = self::abholen();
		if ( ! $m || '' === $m['text'] ) {
			return;
		}
		$liste = '';
		foreach ( (array) ( $m['details'] ?? array() ) as $zeile ) {
			$liste .= '<li>' . esc_html( $zeile ) . '</li>';
		}
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p>%3$s</div>',
			$m['erfolg'] ? 'success' : 'error',
			esc_html( $m['text'] ),
			'' !== $liste ? '<ul class="hbaes-fcstk-details">' . $liste . '</ul>' : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Einträge oben escaped.
		);
	}

	/**
	 * Gemerkte Eingaben (nur nach einem Fehler gesetzt).
	 *
	 * @return array<string, mixed>
	 */
	public static function eingabe(): array {
		$m = self::abholen();
		return $m['eingabe'] ?? array();
	}
}
