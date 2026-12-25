<?php
/**
 * Ausgabe des Blocks „Judo-Turniere“. WordPress stellt $attributes bereit.
 *
 * @package HbaesFcsJudo
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$hbaes_fcsjudo_html = \Hbaes\FcsJudo\Plugin::instanz()->frontend->tabelle_html( (array) $attributes );
$hbaes_fcsjudo_attr = get_block_wrapper_attributes();
echo '<div ' . $hbaes_fcsjudo_attr . '>' . $hbaes_fcsjudo_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- In Frontend::tabelle_html() escaped, Wrapper von WordPress.
