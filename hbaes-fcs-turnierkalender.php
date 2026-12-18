<?php
/**
 * Plugin Name:       FCS Turnierkalender
 * Description:       Kalender der Judo-Turnierteilnahmen des FC Schweitenkirchen: Turnier, Termin, Ort, Trainer, Fotoeltern und Ergebnisse der Judoka.
 * Version:           1.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Author:            Harald Bäs-Fischlmair
 * Author URI:        https://cdata.de
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hbaes-fcs-turnierkalender
 * Domain Path:       /languages
 *
 * @package HbaesFcsTurnierkalender
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HBAES_FCSTK_VERSION', '1.1.0' );
define( 'HBAES_FCSTK_FILE', __FILE__ );
define( 'HBAES_FCSTK_DIR', plugin_dir_path( __FILE__ ) );
define( 'HBAES_FCSTK_URL', plugin_dir_url( __FILE__ ) );

require_once HBAES_FCSTK_DIR . 'src/autoload.php';

register_activation_hook( __FILE__, array( \Hbaes\FcsTurnierkalender\Plugin::instanz(), 'aktivieren' ) );

\Hbaes\FcsTurnierkalender\Plugin::instanz()->starten();
