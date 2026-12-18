<?php
/**
 * Ausgabe des Blocks „FCS Turnierkalender“. WordPress stellt $attributes bereit.
 *
 * @package HbaesFcsTurnierkalender
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$hbaes_fcstk_html = \Hbaes\FcsTurnierkalender\Plugin::instanz()->frontend->html( (array) $attributes );
$hbaes_fcstk_attr = get_block_wrapper_attributes();
echo '<div ' . $hbaes_fcstk_attr . '>' . $hbaes_fcstk_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- In Frontend::html() escaped, Wrapper von WordPress.
