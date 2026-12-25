<?php
/**
 * Backend-Seite „Turnierarten“.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo\Admin;

use Hbaes\FcsJudo\Arten;
use Hbaes\FcsJudo\Rechte;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Arten anlegen, umbenennen, sortieren und löschen, alles in einem Formular.
 */
final class Artenseite {

	public const AKTION = 'hbaes_fcsjudo_arten_speichern';

	/** Leere Zeilen für neue Arten. */
	private const LEERE_ZEILEN = 2;

	/**
	 * Konstruktor.
	 *
	 * @param Arten $arten Arten der Turniere.
	 */
	public function __construct( private readonly Arten $arten ) {
	}

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		add_action( 'admin_post_' . self::AKTION, array( $this, 'speichern' ) );
	}

	/**
	 * Bricht ohne Bearbeitungsrecht ab.
	 *
	 * @return void
	 */
	private static function recht_pruefen(): void {
		if ( ! Rechte::darf_bearbeiten() ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-fcs-judo' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Speichert die Liste (admin-post).
	 *
	 * @return never
	 */
	public function speichern(): never {
		self::recht_pruefen();
		check_admin_referer( self::AKTION );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Bereinigung in Arten::speichern().
		$arten = isset( $_POST['arten'] ) && is_array( $_POST['arten'] ) ? (array) wp_unslash( $_POST['arten'] ) : array();
		$neue  = isset( $_POST['neue'] ) && is_array( $_POST['neue'] ) ? (array) wp_unslash( $_POST['neue'] ) : array();
		// phpcs:enable
		$ergebnis = $this->arten->speichern( $arten, $neue );
		$ziel     = Menue::url( Menue::SEITE_ARTEN );
		if ( is_wp_error( $ergebnis ) ) {
			Meldungen::weiterleiten(
				$ziel,
				$ergebnis->get_error_message(),
				false,
				array(
					'arten' => $arten,
					'neue'  => array_values( $neue ),
				)
			);
		}
		Meldungen::weiterleiten( $ziel, __( 'Turnierarten gespeichert.', 'hbaes-fcs-judo' ) );
	}

	/**
	 * Gibt die Seite aus.
	 *
	 * @return void
	 */
	public function anzeigen(): void {
		self::recht_pruefen();
		$eingabe    = Meldungen::eingabe();
		$verwendung = $this->arten->verwendung();
		$platz      = 0;
		?>
		<div class="wrap hbaes-fcsjudo-admin">
			<h1><?php esc_html_e( 'Turnierarten', 'hbaes-fcs-judo' ); ?></h1>
			<?php Meldungen::anzeigen(); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hbaes-fcsjudo-karte hbaes-fcsjudo-arten">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::AKTION ); ?>">
				<?php wp_nonce_field( self::AKTION ); ?>
				<p><?php esc_html_e( 'Diese Arten stehen beim Turnier zur Auswahl und erscheinen in der Turniertabelle auf der Website. Eine Umbenennung gilt sofort für alle Turniere.', 'hbaes-fcs-judo' ); ?></p>
				<table class="widefat striped">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Reihenfolge', 'hbaes-fcs-judo' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Bezeichnung', 'hbaes-fcs-judo' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Turniere', 'hbaes-fcs-judo' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Löschen', 'hbaes-fcs-judo' ); ?></th>
					</tr></thead>
					<tbody>
					<?php
					foreach ( Arten::alle() as $kuerzel => $name ) :
						$z      = (array) ( $eingabe['arten'][ $kuerzel ] ?? array() );
						$anzahl = $verwendung[ $kuerzel ] ?? 0;
						$feld   = 'arten[' . $kuerzel . ']';
						++$platz;
						?>
						<tr>
							<td><input type="number" name="<?php echo esc_attr( $feld ); ?>[platz]" value="<?php echo (int) ( $z['platz'] ?? $platz ); ?>" min="1" max="999" class="small-text" aria-label="<?php echo esc_attr( self::beschriftung( __( 'Reihenfolge', 'hbaes-fcs-judo' ), $name ) ); ?>"></td>
							<td><input type="text" name="<?php echo esc_attr( $feld ); ?>[name]" value="<?php echo esc_attr( (string) ( $z['name'] ?? $name ) ); ?>" required maxlength="<?php echo (int) Arten::MAX_LAENGE; ?>" class="regular-text" aria-label="<?php echo esc_attr( self::beschriftung( __( 'Bezeichnung', 'hbaes-fcs-judo' ), $name ) ); ?>"></td>
							<td><?php echo (int) $anzahl; ?></td>
							<td>
								<?php if ( $anzahl > 0 ) : ?>
									<span class="description"><?php esc_html_e( 'wird verwendet', 'hbaes-fcs-judo' ); ?></span>
								<?php else : ?>
									<input type="checkbox" name="<?php echo esc_attr( $feld ); ?>[loeschen]" value="1" <?php checked( ! empty( $z['loeschen'] ) ); ?> aria-label="<?php echo esc_attr( self::beschriftung( __( 'Löschen', 'hbaes-fcs-judo' ), $name ) ); ?>">
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					<?php
					for ( $i = 0; $i < self::LEERE_ZEILEN; $i++ ) :
						$z = (array) ( $eingabe['neue'][ $i ] ?? array() );
						?>
						<tr>
							<td><input type="number" name="neue[<?php echo (int) $i; ?>][platz]" value="<?php echo ! empty( $z['platz'] ) ? (int) $z['platz'] : ''; ?>" min="1" max="999" class="small-text" aria-label="<?php esc_attr_e( 'Reihenfolge der neuen Art', 'hbaes-fcs-judo' ); ?>"></td>
							<td><input type="text" name="neue[<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr( (string) ( $z['name'] ?? '' ) ); ?>" maxlength="<?php echo (int) Arten::MAX_LAENGE; ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Neue Art', 'hbaes-fcs-judo' ); ?>" aria-label="<?php esc_attr_e( 'Neue Art', 'hbaes-fcs-judo' ); ?>"></td>
							<td></td>
							<td></td>
						</tr>
					<?php endfor; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'Löschen geht nur bei Arten, die kein Turnier verwendet. Neue Arten ohne Nummer kommen ans Ende.', 'hbaes-fcs-judo' ); ?></p>
				<?php submit_button( __( 'Speichern', 'hbaes-fcs-judo' ), 'primary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Im Filter gewählte Art (GET-Parameter art).
	 *
	 * @return string Kürzel, leer ohne Auswahl oder bei unbekannter Art.
	 */
	public static function gewaehlt(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige und Filter.
		$art = isset( $_GET['art'] ) ? sanitize_text_field( wp_unslash( $_GET['art'] ) ) : '';
		return '' !== Arten::text( $art ) ? $art : '';
	}

	/**
	 * Auswahlfeld „Alle Arten“ für die Filter in Turnierliste und Auswertung.
	 *
	 * @param string $aktuell Gewähltes Kürzel.
	 * @return void
	 */
	public static function auswahlfeld( string $aktuell ): void {
		?>
		<select name="art" aria-label="<?php esc_attr_e( 'Art', 'hbaes-fcs-judo' ); ?>">
			<option value=""><?php esc_html_e( 'Alle Arten', 'hbaes-fcs-judo' ); ?></option>
			<?php foreach ( Arten::alle() as $kuerzel => $name ) : ?>
				<option value="<?php echo esc_attr( $kuerzel ); ?>" <?php selected( $aktuell, $kuerzel ); ?>><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Beschriftung eines Feldes für Screenreader.
	 *
	 * @param string $feld Spalte.
	 * @param string $name Bezeichnung der Art.
	 * @return string
	 */
	private static function beschriftung( string $feld, string $name ): string {
		return $feld . ': ' . $name;
	}
}
