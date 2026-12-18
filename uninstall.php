<?php
/**
 * Entfernt alle Plugin-Daten beim Löschen über das Backend (Logik in Plugin::deinstallieren()).
 *
 * @package HbaesFcsJudo
 */

// Nur über den WordPress-Deinstallationsprozess ausführen.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/autoload.php';

\Hbaes\FcsJudo\Plugin::instanz()->deinstallieren();
