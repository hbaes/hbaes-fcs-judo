<?php
/**
 * Beitragsbilder für Veranstaltungen aus einem FileBird-Ordner der Mediathek.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lädt die mitgelieferten Bilder in den FileBird-Ordner und wählt zufällig eines aus dem Ordner aus.
 */
final class Turnierbilder {

	/** Ordner in FileBird, von oben nach unten. */
	public const ORDNER = array( 'Abteilungen', 'Judo', 'Events' );

	/** Metafeld am Medium: Dateiname des mitgelieferten Bildes (verhindert doppelte Importe). */
	public const META = '_hbaes_fcsjudo_bild';

	/**
	 * Konstruktor.
	 *
	 * @param string[] $ordner      Ordnerpfad in FileBird.
	 * @param string   $verzeichnis Verzeichnis der mitgelieferten Bilder.
	 */
	public function __construct(
		private readonly array $ordner = self::ORDNER,
		private readonly string $verzeichnis = HBAES_FCSJUDO_DIR . 'assets/turnierbilder/'
	) {
	}

	/**
	 * Ist FileBird aktiv?
	 *
	 * @return bool
	 */
	public static function verfuegbar(): bool {
		return class_exists( '\FileBird\Model\Folder' );
	}

	/**
	 * Lesbarer Ordnerpfad.
	 *
	 * @return string
	 */
	public function pfad(): string {
		return implode( ' → ', $this->ordner );
	}

	/**
	 * ID des Ordners in FileBird (gemeinsamer Ordnerbaum, nicht der eines Benutzers).
	 *
	 * @param bool $anlegen Fehlende Ordner anlegen.
	 * @return int 0, wenn es den Ordner nicht gibt.
	 */
	public function ordner_id( bool $anlegen = false ): int {
		if ( ! self::verfuegbar() ) {
			return 0;
		}
		$id = 0;
		foreach ( $this->ordner as $name ) {
			$ordner = \FileBird\Model\Folder::detail( $name, $id, 0 );
			if ( $ordner ) {
				$id = (int) $ordner->id;
				continue;
			}
			$neu = $anlegen ? \FileBird\Model\Folder::newFolder( $name, $id, 0 ) : false;
			if ( ! is_array( $neu ) ) {
				return 0;
			}
			$id = (int) $neu['id'];
		}
		return $id;
	}

	/**
	 * Alle Bilder im Ordner, auch selbst hinzugefügte.
	 *
	 * @return int[] IDs der Medien.
	 */
	public function bilder(): array {
		global $wpdb;
		$ordner = $this->ordner_id();
		if ( 0 === $ordner ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM %i f INNER JOIN {$wpdb->posts} p ON p.ID = f.attachment_id
				WHERE f.folder_id = %d AND p.post_type = 'attachment' AND p.post_status <> 'trash' AND p.post_mime_type LIKE %s
				ORDER BY p.ID",
				$wpdb->prefix . 'fbv_attachment_folder',
				$ordner,
				'image/%'
			)
		);
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Ein zufälliges Bild aus dem Ordner.
	 *
	 * @return int 0, wenn der Ordner leer ist.
	 */
	public function zufaellig(): int {
		$bilder = $this->bilder();
		return $bilder ? $bilder[ wp_rand( 0, count( $bilder ) - 1 ) ] : 0;
	}

	/**
	 * Dateinamen der mitgelieferten Bilder.
	 *
	 * @return string[]
	 */
	public function mitgeliefert(): array {
		$dateien = glob( $this->verzeichnis . '*.{webp,jpg,png}', GLOB_BRACE );
		return array_map( 'basename', $dateien ? $dateien : array() );
	}

	/**
	 * Lädt fehlende mitgelieferte Bilder in die Mediathek und legt sie in den Ordner. Bereits importierte bleiben,
	 * wo sie sind (auch wenn sie inzwischen in einem anderen Ordner liegen).
	 *
	 * @return array{neu:int, fehler:string[]}
	 */
	public function importieren(): array {
		$ergebnis = array(
			'neu'    => 0,
			'fehler' => array(),
		);
		$ordner   = $this->ordner_id( true );
		if ( 0 === $ordner ) {
			$ergebnis['fehler'][] = __( 'Der FileBird-Ordner konnte nicht angelegt werden.', 'hbaes-fcs-judo' );
			return $ergebnis;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		foreach ( $this->mitgeliefert() as $datei ) {
			if ( $this->importiert( $datei ) ) {
				continue;
			}
			// media_handle_sideload() verschiebt die Datei, deshalb eine Kopie übergeben.
			$kopie = wp_tempnam( $datei );
			if ( ! $kopie || ! copy( $this->verzeichnis . $datei, $kopie ) ) {
				$ergebnis['fehler'][] = $datei;
				continue;
			}
			$id = media_handle_sideload(
				array(
					'name'     => $datei,
					'tmp_name' => $kopie,
				),
				0,
				__( 'Judo-Turnier', 'hbaes-fcs-judo' )
			);
			if ( is_wp_error( $id ) ) {
				wp_delete_file( $kopie );
				$ergebnis['fehler'][] = $datei . ': ' . $id->get_error_message();
				continue;
			}
			update_post_meta( $id, self::META, $datei );
			update_post_meta( $id, '_wp_attachment_image_alt', __( 'Symbolbild Judo-Turnier', 'hbaes-fcs-judo' ) );
			\FileBird\Model\Folder::setFoldersForPosts( $id, $ordner, true, 0 );
			++$ergebnis['neu'];
		}
		return $ergebnis;
	}

	/**
	 * Wurde das mitgelieferte Bild schon importiert?
	 *
	 * @param string $datei Dateiname.
	 * @return bool
	 */
	private function importiert( string $datei ): bool {
		$treffer = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'any',
				'fields'           => 'ids',
				'numberposts'      => 1,
				'suppress_filters' => true,
				'meta_key'         => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $datei, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return array() !== $treffer;
	}
}
