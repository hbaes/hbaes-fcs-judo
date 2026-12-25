<?php
/**
 * Backend-Seite „Auswertung“.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo\Admin;

use Hbaes\FcsJudo\Auswertung;
use Hbaes\FcsJudo\Rechte;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Medaillen und Kampfbilanz je Judoka und Saison. Zeigt volle Namen, deshalb nur mit Leserecht (z. B. Pressewart).
 * Links zur Stammliste nur mit Bearbeitungsrecht.
 */
final class Auswertungsseite {

	/**
	 * Konstruktor.
	 *
	 * @param Auswertung $auswertung Auswertung.
	 */
	public function __construct( private readonly Auswertung $auswertung ) {
	}

	/**
	 * Gibt die Seite aus.
	 *
	 * @return void
	 */
	public function anzeigen(): void {
		if ( ! Rechte::darf_lesen() ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-fcs-judo' ), '', array( 'response' => 403 ) );
		}
		$saisons = $this->auswertung->saisons();
		// Ohne (gültige) Auswahl die neueste Saison mit Ergebnissen, „0“ = alle Saisons.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		$saison = isset( $_GET['saison'] ) ? absint( $_GET['saison'] ) : -1;
		if ( 0 !== $saison && ! in_array( $saison, $saisons, true ) ) {
			$saison = $saisons[0] ?? 0;
		}
		$zeilen          = $this->auswertung->je_judoka( $saison );
		$darf_bearbeiten = Rechte::darf_bearbeiten();
		?>
		<div class="wrap hbaes-fcsjudo-admin">
			<h1><?php esc_html_e( 'Auswertung', 'hbaes-fcs-judo' ); ?></h1>
			<form method="get" class="hbaes-fcsjudo-filter">
				<input type="hidden" name="page" value="<?php echo esc_attr( Menue::SEITE_AUSWERTUNG ); ?>">
				<select name="saison" aria-label="<?php esc_attr_e( 'Saison', 'hbaes-fcs-judo' ); ?>">
					<?php foreach ( $saisons as $jahr ) : ?>
						<option value="<?php echo (int) $jahr; ?>" <?php selected( $saison, $jahr ); ?>>
							<?php
							/* translators: %d: Kalenderjahr */
							echo esc_html( sprintf( __( 'Saison %d', 'hbaes-fcs-judo' ), $jahr ) );
							?>
						</option>
					<?php endforeach; ?>
					<option value="0" <?php selected( $saison, 0 ); ?>><?php esc_html_e( 'Alle Saisons', 'hbaes-fcs-judo' ); ?></option>
				</select>
				<?php submit_button( __( 'Anzeigen', 'hbaes-fcs-judo' ), 'secondary', '', false ); ?>
			</form>
			<table class="widefat striped hbaes-fcsjudo-auswertung">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Name', 'hbaes-fcs-judo' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Jahrgang', 'hbaes-fcs-judo' ); ?></th>
					<?php self::kopfzellen(); ?>
				</tr></thead>
				<tbody>
				<?php if ( ! $zeilen ) : ?>
					<tr><td colspan="9"><?php esc_html_e( 'Noch keine Ergebnisse erfasst.', 'hbaes-fcs-judo' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $zeilen as $z ) : ?>
					<tr>
						<td><strong>
						<?php if ( $darf_bearbeiten ) : ?>
							<a href="<?php echo esc_url( Menue::url( Menue::SEITE_JUDOKA, array( 'id' => $z['judoka_id'] ) ) ); ?>"><?php echo esc_html( $z['nachname'] . ', ' . $z['vorname'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $z['nachname'] . ', ' . $z['vorname'] ); ?>
						<?php endif; ?>
						</strong></td>
						<td><?php echo $z['jahrgang'] > 0 ? (int) $z['jahrgang'] : ''; ?></td>
						<?php self::wertzellen( $z ); ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
				<?php if ( $zeilen ) : ?>
					<tfoot><tr>
						<th scope="row" colspan="2">
							<?php
							/* translators: %d: Anzahl Judoka */
							echo esc_html( sprintf( __( 'Gesamt (%d Judoka)', 'hbaes-fcs-judo' ), count( $zeilen ) ) );
							?>
						</th>
						<?php self::wertzellen( Auswertung::summe( $zeilen ) ); ?>
					</tr></tfoot>
				<?php endif; ?>
			</table>
			<p class="description"><?php esc_html_e( 'Eine Saison ist das Kalenderjahr, in dem das Turnier beginnt. Abgesagte und künftige Turniere zählen nicht. Die Siegquote berücksichtigt nur eingetragene Siege und Niederlagen.', 'hbaes-fcs-judo' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Saisonübersicht eines Judoka (für die Judoka-Seite).
	 *
	 * @param int $judoka_id Judoka.
	 * @return void
	 */
	public function saisontabelle( int $judoka_id ): void {
		$saisons = $this->auswertung->je_saison( $judoka_id );
		if ( ! $saisons ) {
			return;
		}
		?>
		<h3><?php esc_html_e( 'Saisons', 'hbaes-fcs-judo' ); ?></h3>
		<div class="hbaes-fcsjudo-scrollen">
		<table class="widefat striped hbaes-fcsjudo-auswertung">
			<thead><tr><th scope="col"><?php esc_html_e( 'Saison', 'hbaes-fcs-judo' ); ?></th><?php self::kopfzellen(); ?></tr></thead>
			<tbody>
			<?php foreach ( $saisons as $jahr => $z ) : ?>
				<tr><th scope="row"><?php echo (int) $jahr; ?></th><?php self::wertzellen( $z ); ?></tr>
			<?php endforeach; ?>
			</tbody>
			<?php if ( count( $saisons ) > 1 ) : ?>
				<tfoot><tr><th scope="row"><?php esc_html_e( 'Gesamt', 'hbaes-fcs-judo' ); ?></th><?php self::wertzellen( Auswertung::summe( $saisons ) ); ?></tr></tfoot>
			<?php endif; ?>
		</table>
		</div>
		<?php
	}

	/**
	 * Überschriften der Wertspalten (Reihenfolge wie wertzellen()).
	 *
	 * @return void
	 */
	private static function kopfzellen(): void {
		$namen = array(
			__( 'Teilnahmen', 'hbaes-fcs-judo' ),
			__( 'Gold', 'hbaes-fcs-judo' ),
			__( 'Silber', 'hbaes-fcs-judo' ),
			__( 'Bronze', 'hbaes-fcs-judo' ),
			__( 'Siege', 'hbaes-fcs-judo' ),
			__( 'Niederlagen', 'hbaes-fcs-judo' ),
			__( 'Siegquote', 'hbaes-fcs-judo' ),
		);
		foreach ( $namen as $name ) {
			echo '<th scope="col" class="zahl">' . esc_html( $name ) . '</th>';
		}
	}

	/**
	 * Wertspalten einer Zählung.
	 *
	 * @param array<string, mixed> $z Zählung.
	 * @return void
	 */
	private static function wertzellen( array $z ): void {
		foreach ( array( 'teilnahmen', 'gold', 'silber', 'bronze', 'siege', 'niederlagen' ) as $feld ) {
			echo '<td class="zahl">' . (int) $z[ $feld ] . '</td>';
		}
		echo '<td class="zahl">' . esc_html( Auswertung::siegquote_text( $z ) ) . '</td>';
	}
}
