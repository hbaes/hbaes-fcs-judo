<?php
/**
 * Backend-Seite „Auswertung“.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo\Admin;

use Hbaes\FcsJudo\Arten;
use Hbaes\FcsJudo\Auswertung;
use Hbaes\FcsJudo\ErgebnisExport;
use Hbaes\FcsJudo\Rechte;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Medaillen und Kampfbilanz je Judoka und Saison. Zeigt volle Namen, deshalb nur mit Leserecht (z. B. Pressewart).
 * Links zur Stammliste und Export nur mit Bearbeitungsrecht.
 */
final class Auswertungsseite {

	public const AKTION_EXPORT = 'hbaes_fcsjudo_ergebnisse_export';

	/**
	 * Konstruktor.
	 *
	 * @param Auswertung     $auswertung Auswertung.
	 * @param ErgebnisExport $export     Export der Ergebnisse.
	 */
	public function __construct(
		private readonly Auswertung $auswertung,
		private readonly ErgebnisExport $export
	) {
	}

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		add_action( 'admin_post_' . self::AKTION_EXPORT, array( $this, 'exportieren' ) );
	}

	/**
	 * Liefert die Ergebnisse zum Herunterladen (admin-post, POST).
	 *
	 * @return never
	 */
	public function exportieren(): never {
		if ( ! Rechte::darf_bearbeiten() ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-fcs-judo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::AKTION_EXPORT );
		$saison = isset( $_POST['saison'] ) ? absint( $_POST['saison'] ) : 0;
		$format = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'xlsx';
		$art    = isset( $_POST['art'] ) ? sanitize_text_field( wp_unslash( $_POST['art'] ) ) : '';
		$datei  = $this->export->exportieren( $format, $saison, $art );
		if ( is_wp_error( $datei ) ) {
			$param = array_filter( array( 'art' => rawurlencode( $art ) ) ) + array( 'saison' => $saison );
			Meldungen::weiterleiten( Menue::url( Menue::SEITE_AUSWERTUNG, $param ), $datei->get_error_message(), false );
		}
		Download::senden( $datei );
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
		$art             = Artenseite::gewaehlt();
		$zeilen          = $this->auswertung->je_judoka( $saison, $art );
		$darf_bearbeiten = Rechte::darf_bearbeiten();
		?>
		<div class="wrap hbaes-fcsjudo-admin">
			<h1><?php esc_html_e( 'Auswertung', 'hbaes-fcs-judo' ); ?></h1>
			<?php Meldungen::anzeigen(); ?>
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
				<?php Artenseite::auswahlfeld( $art ); ?>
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
					<tr><td colspan="10"><?php echo '' !== $art ? esc_html__( 'Keine Ergebnisse für diese Auswahl.', 'hbaes-fcs-judo' ) : esc_html__( 'Noch keine Ergebnisse erfasst.', 'hbaes-fcs-judo' ); ?></td></tr>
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
			<p class="description"><?php esc_html_e( 'Eine Saison ist das Kalenderjahr, in dem das Turnier beginnt. Abgesagte und künftige Turniere zählen nicht. Gold, Silber und Bronze stehen für Einzelstarts, Medaillen mit einer Mannschaft zählen als Team-Medaillen. Wer im Einzel und in der Mannschaft startet, hat zwei Teilnahmen. Die Siegquote berücksichtigt nur eingetragene Siege und Niederlagen.', 'hbaes-fcs-judo' ); ?></p>
			<?php
			if ( $darf_bearbeiten && $zeilen ) {
				self::export_formular( $saison, $art );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Formular für den Export der angezeigten Auswahl.
	 *
	 * @param int    $saison Kalenderjahr, 0 = alle Saisons.
	 * @param string $art    Kürzel der Turnierart, leer = alle.
	 * @return void
	 */
	private static function export_formular( int $saison, string $art ): void {
		?>
		<h2><?php esc_html_e( 'Ergebnisse exportieren', 'hbaes-fcs-judo' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hbaes-fcsjudo-austausch">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::AKTION_EXPORT ); ?>">
			<input type="hidden" name="saison" value="<?php echo (int) $saison; ?>">
			<input type="hidden" name="art" value="<?php echo esc_attr( $art ); ?>">
			<?php wp_nonce_field( self::AKTION_EXPORT ); ?>
			<span>
				<?php
				/* translators: %d: Kalenderjahr */
				echo esc_html( $saison > 0 ? sprintf( __( 'Saison %d', 'hbaes-fcs-judo' ), $saison ) : __( 'Alle Saisons', 'hbaes-fcs-judo' ) );
				echo '' !== $art ? esc_html( ', ' . Arten::text( $art ) ) : '';
				?>
			</span>
			<select name="format" aria-label="<?php esc_attr_e( 'Format', 'hbaes-fcs-judo' ); ?>">
				<option value="xlsx"><?php esc_html_e( 'Excel (XLSX)', 'hbaes-fcs-judo' ); ?></option>
				<option value="csv"><?php esc_html_e( 'CSV (Excel, Semikolon)', 'hbaes-fcs-judo' ); ?></option>
			</select>
			<?php submit_button( __( 'Herunterladen', 'hbaes-fcs-judo' ), 'secondary', 'submit', false ); ?>
		</form>
		<p class="description"><?php esc_html_e( 'Eine Zeile je Teilnahme mit Turnier, Art, Termin, Judoka, Klassen, Platz, Siegen und Niederlagen, bei Mannschaften je Kämpfer mit dem Platz der Mannschaft. Die Datei enthält volle Namen, bitte nur vereinsintern weitergeben.', 'hbaes-fcs-judo' ); ?></p>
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
			__( 'Team-Medaillen', 'hbaes-fcs-judo' ),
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
		foreach ( array( 'teilnahmen', 'gold', 'silber', 'bronze', 'team_medaillen', 'siege', 'niederlagen' ) as $feld ) {
			echo '<td class="zahl">' . (int) $z[ $feld ] . '</td>';
		}
		echo '<td class="zahl">' . esc_html( Auswertung::siegquote_text( $z ) ) . '</td>';
	}
}
