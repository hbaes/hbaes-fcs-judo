<?php
/**
 * Backend-Übersicht: Monatskalender und Turnierliste.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo\Admin;

use Hbaes\FcsJudo\Ergebnisse;
use Hbaes\FcsJudo\Kalender;
use Hbaes\FcsJudo\Rechte;
use Hbaes\FcsJudo\Turniere;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Übersicht für alle mit Leserecht (z. B. Pressewart). Bearbeiten-Links nur mit Bearbeitungsrecht.
 */
final class Uebersicht {

	/**
	 * Konstruktor.
	 *
	 * @param Turniere   $turniere   Turniere.
	 * @param Ergebnisse $ergebnisse Ergebnisse.
	 */
	public function __construct(
		private readonly Turniere $turniere,
		private readonly Ergebnisse $ergebnisse
	) {
	}

	/**
	 * Gibt die Seite aus.
	 *
	 * @return void
	 */
	public function anzeigen(): void {
		if ( ! Rechte::darf_lesen() ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-fcs-judo' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Anzeige und Filter.
		$monat    = Kalender::monat( isset( $_GET['monat'] ) ? sanitize_text_field( wp_unslash( $_GET['monat'] ) ) : '' );
		$zeitraum = isset( $_GET['zeitraum'] ) ? sanitize_key( wp_unslash( $_GET['zeitraum'] ) ) : 'kommende';
		$suche    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		if ( ! in_array( $zeitraum, array( 'kommende', 'vergangene', 'alle' ), true ) ) {
			$zeitraum = 'kommende';
		}
		$art             = Artenseite::gewaehlt();
		$darf_bearbeiten = Rechte::darf_bearbeiten();
		?>
		<div class="wrap hbaes-fcsjudo-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Turnierkalender', 'hbaes-fcs-judo' ); ?></h1>
			<?php if ( $darf_bearbeiten ) : ?>
				<a href="<?php echo esc_url( Menue::url( Menue::SEITE_TURNIER ) ); ?>" class="page-title-action"><?php esc_html_e( 'Neues Turnier', 'hbaes-fcs-judo' ); ?></a>
			<?php endif; ?>
			<hr class="wp-header-end">
			<?php Meldungen::anzeigen(); ?>

			<?php $this->kalender( $monat, $darf_bearbeiten ); ?>

			<h2><?php esc_html_e( 'Turniere', 'hbaes-fcs-judo' ); ?></h2>
			<form method="get" class="hbaes-fcsjudo-filter">
				<input type="hidden" name="page" value="<?php echo esc_attr( Menue::SEITE_UEBERSICHT ); ?>">
				<select name="zeitraum">
					<option value="kommende" <?php selected( $zeitraum, 'kommende' ); ?>><?php esc_html_e( 'Kommende', 'hbaes-fcs-judo' ); ?></option>
					<option value="vergangene" <?php selected( $zeitraum, 'vergangene' ); ?>><?php esc_html_e( 'Vergangene', 'hbaes-fcs-judo' ); ?></option>
					<option value="alle" <?php selected( $zeitraum, 'alle' ); ?>><?php esc_html_e( 'Alle', 'hbaes-fcs-judo' ); ?></option>
				</select>
				<?php Artenseite::auswahlfeld( $art ); ?>
				<input type="search" name="s" value="<?php echo esc_attr( $suche ); ?>" placeholder="<?php esc_attr_e( 'Turnier, Ort, Ausrichter', 'hbaes-fcs-judo' ); ?>">
				<?php submit_button( __( 'Filtern', 'hbaes-fcs-judo' ), 'secondary', '', false ); ?>
			</form>
			<?php $this->tabelle( $zeitraum, $art, $suche, $darf_bearbeiten ); ?>
		</div>
		<?php
	}

	/**
	 * Monatskalender mit Navigation.
	 *
	 * @param \DateTimeImmutable $monat           Erster Tag des Monats.
	 * @param bool               $darf_bearbeiten Links zum Bearbeiten.
	 * @return void
	 */
	private function kalender( \DateTimeImmutable $monat, bool $darf_bearbeiten ): void {
		[ $von, $bis ] = Kalender::bereich( $monat );
		$turniere      = $this->turniere->liste(
			array(
				'von' => $von,
				'bis' => $bis,
			)
		);
		$trainer       = $this->turniere->trainer_fuer( array_column( $turniere, 'id' ) );
		?>
		<div class="hbaes-fcsjudo-karte">
			<div class="hbaes-fcsjudo-kalenderkopf">
				<a class="button" href="<?php echo esc_url( Menue::url( Menue::SEITE_UEBERSICHT, array( 'monat' => $monat->modify( '-1 month' )->format( 'Y-m' ) ) ) ); ?>">&larr;</a>
				<h2><?php echo esc_html( Kalender::titel( $monat ) ); ?></h2>
				<a class="button" href="<?php echo esc_url( Menue::url( Menue::SEITE_UEBERSICHT, array( 'monat' => $monat->modify( '+1 month' )->format( 'Y-m' ) ) ) ); ?>">&rarr;</a>
				<a class="button-link" href="<?php echo esc_url( Menue::url( Menue::SEITE_UEBERSICHT ) ); ?>"><?php esc_html_e( 'Heute', 'hbaes-fcs-judo' ); ?></a>
			</div>
			<table class="hbaes-fcsjudo-kalender">
				<thead><tr>
					<?php foreach ( Kalender::wochentage() as $name ) : ?>
						<th scope="col"><?php echo esc_html( $name ); ?></th>
					<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( Kalender::wochen( $monat, $turniere ) as $woche ) : ?>
					<tr>
					<?php
					foreach ( $woche as $tag ) :
						$klassen = array_filter(
							array(
								$tag['im_monat'] ? '' : 'fremd',
								$tag['heute'] ? 'heute' : '',
							)
						);
						?>
						<td class="<?php echo esc_attr( implode( ' ', $klassen ) ); ?>">
							<span class="tagnummer">
								<?php if ( $darf_bearbeiten ) : ?>
									<a href="<?php echo esc_url( Menue::url( Menue::SEITE_TURNIER, array( 'datum' => $tag['datum'] ) ) ); ?>" title="<?php esc_attr_e( 'Turnier an diesem Tag anlegen', 'hbaes-fcs-judo' ); ?>"><?php echo (int) $tag['tag']; ?></a>
								<?php else : ?>
									<?php echo (int) $tag['tag']; ?>
								<?php endif; ?>
							</span>
							<?php
							foreach ( $tag['turniere'] as $t ) :
								$info = array_filter( array( Turniere::art_text( $t['art'] ), $t['uhrzeit'], $t['ort'], Turniere::trainer_namen( $trainer[ $t['id'] ] ?? array() ) ) );
								?>
								<div class="eintrag status-<?php echo esc_attr( $t['status'] ); ?>" title="<?php echo esc_attr( implode( ' · ', $info ) ); ?>">
									<?php if ( $darf_bearbeiten ) : ?>
										<a href="<?php echo esc_url( Menue::url( Menue::SEITE_TURNIER, array( 'id' => $t['id'] ) ) ); ?>"><?php echo esc_html( $t['titel'] ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $t['titel'] ); ?>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</td>
					<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Tabelle der Turniere.
	 *
	 * @param string $zeitraum        kommende, vergangene, alle.
	 * @param string $art             Kürzel der Art, leer = alle.
	 * @param string $suche           Suchtext.
	 * @param bool   $darf_bearbeiten Aktionen anzeigen.
	 * @return void
	 */
	private function tabelle( string $zeitraum, string $art, string $suche, bool $darf_bearbeiten ): void {
		$filter = array(
			'art'    => $art,
			'suche'  => $suche,
			'anzahl' => 200,
		);
		if ( 'kommende' === $zeitraum ) {
			$filter['von'] = wp_date( 'Y-m-d' );
		} else {
			$filter['absteigend'] = true;
			if ( 'vergangene' === $zeitraum ) {
				$filter['bis'] = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
			}
		}
		$turniere   = $this->turniere->liste( $filter );
		$ids        = array_column( $turniere, 'id' );
		$trainer    = $this->turniere->trainer_fuer( $ids );
		$fotoeltern = $this->turniere->fotoeltern_fuer( $ids );
		$medaillen  = $this->ergebnisse->medaillen( $ids );
		?>
		<table class="widefat striped hbaes-fcsjudo-tabelle">
			<thead><tr>
				<th><?php esc_html_e( 'Termin', 'hbaes-fcs-judo' ); ?></th>
				<th><?php esc_html_e( 'Turnier', 'hbaes-fcs-judo' ); ?></th>
				<th><?php esc_html_e( 'Ort', 'hbaes-fcs-judo' ); ?></th>
				<th><?php esc_html_e( 'Trainer', 'hbaes-fcs-judo' ); ?></th>
				<th><?php esc_html_e( 'Eltern vor Ort (Fotos)', 'hbaes-fcs-judo' ); ?></th>
				<th><?php esc_html_e( 'Ergebnisse', 'hbaes-fcs-judo' ); ?></th>
				<th><?php esc_html_e( 'Status', 'hbaes-fcs-judo' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $turniere ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'Keine Turniere gefunden.', 'hbaes-fcs-judo' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $turniere as $t ) : ?>
				<tr class="status-<?php echo esc_attr( $t['status'] ); ?>">
					<td><?php echo esc_html( Turniere::termin_text( $t ) ); ?></td>
					<td>
						<strong>
						<?php if ( $darf_bearbeiten ) : ?>
							<a href="<?php echo esc_url( Menue::url( Menue::SEITE_TURNIER, array( 'id' => $t['id'] ) ) ); ?>"><?php echo esc_html( $t['titel'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $t['titel'] ); ?>
						<?php endif; ?>
						</strong>
						<?php $angaben = array_filter( array( Turniere::art_text( $t['art'] ), $t['veranstalter'] ) ); ?>
						<?php if ( $angaben ) : ?>
							<br><span class="description"><?php echo esc_html( implode( ' · ', $angaben ) ); ?></span>
						<?php endif; ?>
						<?php if ( $darf_bearbeiten ) : ?>
							<div class="row-actions">
								<a href="<?php echo esc_url( Menue::url( Menue::SEITE_TURNIER, array( 'id' => $t['id'] ) ) ); ?>"><?php esc_html_e( 'Bearbeiten', 'hbaes-fcs-judo' ); ?></a> |
								<a href="
								<?php
								echo esc_url(
									Menue::url(
										Menue::SEITE_TURNIER,
										array(
											'id'  => $t['id'],
											'tab' => 'ergebnisse',
										)
									)
								);
								?>
											"><?php esc_html_e( 'Ergebnisse', 'hbaes-fcs-judo' ); ?></a> |
								<span class="trash"><a class="hbaes-fcsjudo-loeschen" href="<?php echo esc_url( Turnierseite::loeschen_url( $t['id'] ) ); ?>"><?php esc_html_e( 'Löschen', 'hbaes-fcs-judo' ); ?></a></span>
							</div>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( $t['ort'] ); ?></td>
					<td><?php echo esc_html( Turniere::trainer_namen( $trainer[ $t['id'] ] ?? array() ) ); ?></td>
					<td>
						<?php foreach ( $fotoeltern[ $t['id'] ] ?? array() as $f ) : ?>
							<div class="hbaes-fcsjudo-kontakt">
								<?php echo esc_html( $f['name'] ); ?>
								<?php if ( '' !== $f['telefon'] ) : ?>
									· <a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $f['telefon'] ) ); ?>"><?php echo esc_html( $f['telefon'] ); ?></a>
								<?php endif; ?>
								<?php if ( '' !== $f['email'] ) : ?>
									· <a href="<?php echo esc_url( 'mailto:' . antispambot( $f['email'] ) ); ?>"><?php echo esc_html( antispambot( $f['email'] ) ); ?></a>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</td>
					<td><?php echo esc_html( Ergebnisse::medaillen_text( $medaillen[ $t['id'] ] ?? null ) ); ?></td>
					<td><?php echo esc_html( Turniere::status_text( $t['status'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
