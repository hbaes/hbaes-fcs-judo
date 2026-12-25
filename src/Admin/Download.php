<?php
/**
 * Dateien aus dem Backend herunterladen.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo\Admin;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sendet eine erzeugte Datei. Rechte und Nonce prüfen die Aufrufer.
 */
final class Download {

	/**
	 * Sendet die Datei und beendet die Anfrage.
	 *
	 * @param array{inhalt:string, mime:string, dateiname:string} $datei Datei.
	 * @return never
	 */
	public static function senden( array $datei ): never {
		nocache_headers();
		header( 'Content-Type: ' . $datei['mime'] );
		header( 'Content-Disposition: attachment; filename="' . $datei['dateiname'] . '"' );
		header( 'Content-Length: ' . strlen( $datei['inhalt'] ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $datei['inhalt']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Dateiinhalt zum Herunterladen.
		exit;
	}
}
