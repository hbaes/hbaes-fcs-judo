<?php
/**
 * Plugin Name:       FCS Judo
 * Description:       Kalender der Judo-Turnierteilnahmen des FC Schweitenkirchen: Turnier, Termin, Ort, Trainer, Eltern vor Ort (Fotos) und Ergebnisse der Judoka.
 * Version:           2.13.2
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Requires Plugins:  events-manager, filebird, members
 * Author:            Harald Bäs-Fischlmair
 * Author URI:        https://cdata.de
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hbaes-fcs-judo
 * Domain Path:       /languages
 *
 * @package HbaesFcsJudo
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HBAES_FCSJUDO_VERSION', '2.13.2' );
define( 'HBAES_FCSJUDO_FILE', __FILE__ );
define( 'HBAES_FCSJUDO_DIR', plugin_dir_path( __FILE__ ) );
define( 'HBAES_FCSJUDO_URL', plugin_dir_url( __FILE__ ) );

require_once HBAES_FCSJUDO_DIR . 'src/autoload.php';

register_activation_hook( __FILE__, array( \Hbaes\FcsJudo\Plugin::instanz(), 'aktivieren' ) );
register_deactivation_hook( __FILE__, array( \Hbaes\FcsJudo\Plugin::instanz(), 'deaktivieren' ) );

\Hbaes\FcsJudo\Plugin::instanz()->starten();
