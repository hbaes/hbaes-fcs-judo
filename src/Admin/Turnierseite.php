<?php
/**
 * Backend-Seite „Turnier bearbeiten“ mit den Tabs Turnier (Schritt 1) und Ergebnisse (Schritt 2).
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo\Admin;

use Hbaes\FcsJudo\Arten;
use Hbaes\FcsJudo\Ergebnisse;
use Hbaes\FcsJudo\Judoka;
use Hbaes\FcsJudo\Pressemail;
use Hbaes\FcsJudo\Rechte;
use Hbaes\FcsJudo\Trainer;
use Hbaes\FcsJudo\Turniere;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Formulare und admin-post-Aktionen für Turniere und Ergebnisse.
 */
final class Turnierseite {

	public const AKTION_SPEICHERN  = 'hbaes_fcsjudo_turnier_speichern';
	public const AKTION_ERGEBNISSE = 'hbaes_fcsjudo_ergebnisse_speichern';
	public const AKTION_LOESCHEN   = 'hbaes_fcsjudo_turnier_loeschen';
	public const AKTION_SCHLIESSEN = 'hbaes_fcsjudo_turnier_schliessen';

	/** Kämpferzeilen einer neuen Mannschaft. */
	private const KAEMPFER_NEU = 5;

	/** Leere Zusatzzeilen in den Wiederholungsfeldern (ohne JavaScript nutzbar). */
	private const LEERE_ZEILEN = 2;

	/**
	 * Konstruktor.
	 *
	 * @param Turniere   $turniere   Turniere.
	 * @param Trainer    $trainer    Trainerauswahl.
	 * @param Judoka     $judoka     Judoka.
	 * @param Ergebnisse $ergebnisse Ergebnisse.
	 * @param Pressemail $pressemail E-Mail an die Pressewarte.
	 */
	public function __construct(
		private readonly Turniere $turniere,
		private readonly Trainer $trainer,
		private readonly Judoka $judoka,
		private readonly Ergebnisse $ergebnisse,
		private readonly Pressemail $pressemail
	) {
	}

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		add_action( 'admin_post_' . self::AKTION_SPEICHERN, array( $this, 'speichern' ) );
		add_action( 'admin_post_' . self::AKTION_ERGEBNISSE, array( $this, 'ergebnisse_speichern' ) );
		add_action( 'admin_post_' . self::AKTION_LOESCHEN, array( $this, 'loeschen' ) );
		add_action( 'admin_post_' . self::AKTION_SCHLIESSEN, array( $this, 'schliessen' ) );
	}

	/**
	 * Adresse zum Löschen eines Turniers (mit Nonce).
	 *
	 * @param int $id Turnier.
	 * @return string
	 */
	public static function loeschen_url( int $id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::AKTION_LOESCHEN,
					'id'     => $id,
				),
				admin_url( 'admin-post.php' )
			),
			self::AKTION_LOESCHEN . '_' . $id
		);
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
	 * Speichert Stammdaten, Trainer und Fotoeltern (admin-post).
	 *
	 * @return never
	 */
	public function speichern(): never {
		self::recht_pruefen();
		check_admin_referer( self::AKTION_SPEICHERN );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Bereinigung in Turniere.
		$stamm      = isset( $_POST['turnier'] ) && is_array( $_POST['turnier'] ) ? wp_unslash( $_POST['turnier'] ) : array();
		$trainer    = isset( $_POST['trainer'] ) && is_array( $_POST['trainer'] ) ? array_map( 'absint', wp_unslash( $_POST['trainer'] ) ) : array();
		$fotoeltern = isset( $_POST['fotoeltern'] ) && is_array( $_POST['fotoeltern'] ) ? array_values( (array) wp_unslash( $_POST['fotoeltern'] ) ) : array();
		// phpcs:enable

		$vorher   = $this->pressemail->meldereif( $id );
		$ergebnis = $this->turniere->speichern( $id, $stamm );
		if ( is_wp_error( $ergebnis ) ) {
			Meldungen::weiterleiten(
				Menue::url( Menue::SEITE_TURNIER, $id ? array( 'id' => $id ) : array() ),
				$ergebnis->get_error_message(),
				false,
				array(
					'turnier'    => $stamm,
					'trainer'    => $trainer,
					'fotoeltern' => $fotoeltern,
				)
			);
		}
		$this->turniere->trainer_setzen( $ergebnis, $trainer );
		$this->turniere->fotoeltern_setzen( $ergebnis, array_filter( $fotoeltern, 'is_array' ) );

		/**
		 * Nach dem Speichern eines Turniers.
		 *
		 * @param int  $turnier_id Turnier.
		 * @param bool $neu        Neu angelegt.
		 */
		do_action( 'hbaes_fcsjudo_turnier_gespeichert', $ergebnis, 0 === $id );

		[ $erfolg, $details ] = $this->presse_melden( $ergebnis, $vorher );

		Meldungen::weiterleiten(
			Menue::url( Menue::SEITE_TURNIER, array( 'id' => $ergebnis ) ),
			0 === $id
				? __( 'Turnier angelegt. Teilnehmer und Ergebnisse erfasst du im Tab „Ergebnisse“.', 'hbaes-fcs-judo' )
				: __( 'Turnier gespeichert.', 'hbaes-fcs-judo' ),
			$erfolg,
			array(),
			$details
		);
	}

	/**
	 * Speichert Teilnahmen und Ergebnisse (admin-post).
	 *
	 * @return never
	 */
	public function ergebnisse_speichern(): never {
		self::recht_pruefen();
		check_admin_referer( self::AKTION_ERGEBNISSE );
		$id      = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$turnier = $this->turniere->holen( $id );
		if ( ! $turnier ) {
			Meldungen::weiterleiten( Menue::url( Menue::SEITE_UEBERSICHT ), __( 'Das Turnier gibt es nicht.', 'hbaes-fcs-judo' ), false );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Bereinigung in Ergebnisse.
		$zeilen = isset( $_POST['teilnahmen'] ) && is_array( $_POST['teilnahmen'] ) ? array_values( (array) wp_unslash( $_POST['teilnahmen'] ) ) : array();
		$teams  = isset( $_POST['mannschaften'] ) && is_array( $_POST['mannschaften'] ) ? array_values( (array) wp_unslash( $_POST['mannschaften'] ) ) : array();
		// phpcs:enable
		$vorher       = $this->pressemail->meldereif( $id );
		$anzahl       = $this->ergebnisse->setzen( $id, array_filter( $zeilen, 'is_array' ) );
		$mannschaften = $this->ergebnisse->mannschaften_setzen( $id, array_filter( $teams, 'is_array' ) );

		if ( ! empty( $_POST['abschliessen'] ) && 'abgeschlossen' !== $turnier['status'] ) {
			$turnier['status'] = 'abgeschlossen';
			$this->turniere->speichern( $id, $turnier );
		}

		/**
		 * Nach dem Speichern der Ergebnisse eines Turniers.
		 *
		 * @param int $turnier_id   Turnier.
		 * @param int $anzahl       Anzahl Teilnahmen im Einzel.
		 * @param int $mannschaften Anzahl Mannschaften.
		 */
		do_action( 'hbaes_fcsjudo_ergebnisse_gespeichert', $id, $anzahl, $mannschaften );

		[ $erfolg, $details ] = $this->presse_melden( $id, $vorher );

		$text = Ergebnisse::medaillen_text( $this->ergebnisse->medaillen( array( $id ) )[ $id ] ?? null );

		Meldungen::weiterleiten(
			Menue::url(
				Menue::SEITE_TURNIER,
				array(
					'id'  => $id,
					'tab' => 'ergebnisse',
				)
			),
			__( 'Ergebnisse gespeichert.', 'hbaes-fcs-judo' ) . ( '' !== $text ? ' ' . $text : '' ),
			$erfolg,
			array(),
			$details
		);
	}

	/**
	 * Schickt den Pressewarten die Ergebnisse, wenn das Turnier durch das Speichern meldereif geworden ist.
	 *
	 * @param int  $id     Turnier.
	 * @param bool $vorher War schon vor dem Speichern meldereif.
	 * @return array{0:bool, 1:string[]} Erfolg und Zeilen für die Meldung.
	 */
	private function presse_melden( int $id, bool $vorher ): array {
		if ( $vorher || ! $this->pressemail->ergebnisse_aktiv() || ! $this->pressemail->meldereif( $id ) ) {
			return array( true, array() );
		}
		$z = $this->pressemail->senden( $id );
		if ( $z['gesendet'] + $z['fehler'] < 1 ) {
			return array( true, array( __( 'Keine E-Mail verschickt: Es gibt keinen Benutzer mit der Rolle „FCS Judo: Pressewart“.', 'hbaes-fcs-judo' ) ) );
		}
		$details = array();
		if ( $z['gesendet'] > 0 ) {
			/* translators: %d: Anzahl Pressewarte */
			$details[] = sprintf( _n( 'Ergebnisse per E-Mail an %d Pressewart geschickt.', 'Ergebnisse per E-Mail an %d Pressewarte geschickt.', $z['gesendet'], 'hbaes-fcs-judo' ), $z['gesendet'] );
		}
		if ( $z['fehler'] > 0 ) {
			/* translators: %d: Anzahl fehlgeschlagener E-Mails */
			$details[] = sprintf( _n( '%d E-Mail an den Pressewart ist fehlgeschlagen.', '%d E-Mails an Pressewarte sind fehlgeschlagen.', $z['fehler'], 'hbaes-fcs-judo' ), $z['fehler'] )
				. ' ' . __( 'Zum Wiederholen den Status auf „Geplant“ und danach wieder auf „Abgeschlossen“ setzen.', 'hbaes-fcs-judo' );
		}
		return array( 0 === $z['fehler'], $details );
	}

	/**
	 * Schließt ein Turnier ohne Ergebnis als „Abgesagt“ oder „Ohne Teilnahme“ (admin-post, POST).
	 *
	 * @return never
	 */
	public function schliessen(): never {
		self::recht_pruefen();
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( self::AKTION_SCHLIESSEN . '_' . $id );
		$status  = isset( $_POST['status'] ) && 'abgesagt' === $_POST['status'] ? 'abgesagt' : 'ohne_teilnahme';
		$turnier = $this->turniere->holen( $id );
		if ( ! $turnier ) {
			Meldungen::weiterleiten( Menue::url( Menue::SEITE_UEBERSICHT ), __( 'Das Turnier gibt es nicht.', 'hbaes-fcs-judo' ), false );
		}
		$ziel = Menue::url(
			Menue::SEITE_TURNIER,
			array(
				'id'  => $id,
				'tab' => 'ergebnisse',
			)
		);
		if ( $this->ergebnisse->hat_ergebnis( $id ) ) {
			Meldungen::weiterleiten( $ziel, __( 'Für das Turnier sind Ergebnisse eingetragen, es kann hier nicht ohne Ergebnis geschlossen werden.', 'hbaes-fcs-judo' ), false );
		}
		$ergebnis = $this->turniere->speichern( $id, array( 'status' => $status ) + $turnier );
		if ( is_wp_error( $ergebnis ) ) {
			Meldungen::weiterleiten( $ziel, $ergebnis->get_error_message(), false );
		}
		/** Dokumentiert in speichern(). */
		do_action( 'hbaes_fcsjudo_turnier_gespeichert', $id, false );
		/* translators: %s: Status */
		Meldungen::weiterleiten( $ziel, sprintf( __( 'Turnier geschlossen: %s.', 'hbaes-fcs-judo' ), Turniere::status_text( $status ) ) );
	}

	/**
	 * Löscht ein Turnier (admin-post, GET mit Nonce).
	 *
	 * @return never
	 */
	public function loeschen(): never {
		self::recht_pruefen();
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( self::AKTION_LOESCHEN . '_' . $id );
		$ok = $id > 0 && $this->turniere->loeschen( $id );
		Meldungen::weiterleiten(
			Menue::url( Menue::SEITE_UEBERSICHT ),
			$ok ? __( 'Turnier gelöscht.', 'hbaes-fcs-judo' ) : __( 'Das Turnier konnte nicht gelöscht werden.', 'hbaes-fcs-judo' ),
			$ok
		);
	}

	/**
	 * Gibt die Seite aus.
	 *
	 * @return void
	 */
	public function anzeigen(): void {
		self::recht_pruefen();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		$id    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$tab   = isset( $_GET['tab'] ) && 'ergebnisse' === $_GET['tab'] ? 'ergebnisse' : 'turnier';
		$datum = isset( $_GET['datum'] ) ? sanitize_text_field( wp_unslash( $_GET['datum'] ) ) : '';
		// phpcs:enable
		$turnier = $id ? $this->turniere->holen( $id ) : null;
		if ( $id && ! $turnier ) {
			wp_die( esc_html__( 'Das Turnier gibt es nicht.', 'hbaes-fcs-judo' ) );
		}
		if ( ! $turnier ) {
			$tab = 'turnier';
		}
		?>
		<div class="wrap hbaes-fcsjudo-admin">
			<h1 class="wp-heading-inline">
				<?php echo $turnier ? esc_html( $turnier['titel'] ) : esc_html__( 'Neues Turnier', 'hbaes-fcs-judo' ); ?>
			</h1>
			<a href="<?php echo esc_url( Menue::url( Menue::SEITE_UEBERSICHT ) ); ?>" class="page-title-action"><?php esc_html_e( 'Zur Übersicht', 'hbaes-fcs-judo' ); ?></a>
			<hr class="wp-header-end">
			<?php Meldungen::anzeigen(); ?>
			<?php if ( $turnier ) : ?>
				<nav class="nav-tab-wrapper">
					<a href="<?php echo esc_url( Menue::url( Menue::SEITE_TURNIER, array( 'id' => $id ) ) ); ?>" class="nav-tab <?php echo 'turnier' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( '1. Turnier', 'hbaes-fcs-judo' ); ?></a>
					<a href="
					<?php
					echo esc_url(
						Menue::url(
							Menue::SEITE_TURNIER,
							array(
								'id'  => $id,
								'tab' => 'ergebnisse',
							)
						)
					);
					?>
								" class="nav-tab <?php echo 'ergebnisse' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( '2. Teilnehmer & Ergebnisse', 'hbaes-fcs-judo' ); ?></a>
				</nav>
			<?php endif; ?>
			<?php
			if ( 'ergebnisse' === $tab ) {
				$this->ergebnisformular( $turnier );
			} else {
				$this->turnierformular( $turnier, Turniere::datum_gueltig( $datum ) ? $datum : '' );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Formular Schritt 1: Stammdaten, Trainer, Fotoeltern.
	 *
	 * @param array<string, mixed>|null $turnier Turnier oder null (neu).
	 * @param string                    $datum   Vorbelegtes Datum für ein neues Turnier.
	 * @return void
	 */
	private function turnierformular( ?array $turnier, string $datum ): void {
		$eingabe    = Meldungen::eingabe();
		$id         = $turnier ? (int) $turnier['id'] : 0;
		$t          = array_merge(
			array(
				'titel'        => '',
				'veranstalter' => '',
				'beginn'       => $datum,
				'ende'         => '',
				'uhrzeit'      => '',
				'ort'          => '',
				'adresse'      => '',
				'link'         => '',
				'status'       => 'geplant',
				'art'          => '',
				'notiz'        => '',
			),
			$turnier ?? array(),
			(array) ( $eingabe['turnier'] ?? array() )
		);
		$gewaehlt   = isset( $eingabe['trainer'] ) ? array_map( 'intval', (array) $eingabe['trainer'] ) : ( $id ? $this->turniere->trainer( $id ) : array() );
		$fotoeltern = isset( $eingabe['fotoeltern'] ) ? (array) $eingabe['fotoeltern'] : ( $id ? $this->turniere->fotoeltern( $id ) : array() );
		$auswahl    = $this->trainer->auswahl();
		// Zugeordnete Trainer, die nicht mehr in einer Trainerrolle sind, bleiben wählbar.
		foreach ( $gewaehlt as $bid ) {
			if ( ! isset( $auswahl[ $bid ] ) && '' !== Trainer::vorname( $bid ) ) {
				/* translators: %s: Vorname */
				$auswahl[ $bid ] = sprintf( __( '%s (nicht mehr in Trainerrolle)', 'hbaes-fcs-judo' ), Trainer::vorname( $bid ) );
			}
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::AKTION_SPEICHERN ); ?>">
			<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( self::AKTION_SPEICHERN ); ?>

			<div class="hbaes-fcsjudo-karte">
				<h2><?php esc_html_e( 'Turnier', 'hbaes-fcs-judo' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="fcsjudo-titel"><?php esc_html_e( 'Turnier', 'hbaes-fcs-judo' ); ?> *</label></th>
						<td><input type="text" id="fcsjudo-titel" name="turnier[titel]" value="<?php echo esc_attr( $t['titel'] ); ?>" class="regular-text" required maxlength="200" placeholder="<?php esc_attr_e( 'z. B. Bezirkseinzelmeisterschaft U13', 'hbaes-fcs-judo' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="fcsjudo-art"><?php esc_html_e( 'Art', 'hbaes-fcs-judo' ); ?></label></th>
						<td>
							<select id="fcsjudo-art" name="turnier[art]">
								<option value=""><?php esc_html_e( '— keine Angabe —', 'hbaes-fcs-judo' ); ?></option>
								<?php foreach ( Arten::alle() as $art => $name ) : ?>
									<option value="<?php echo esc_attr( $art ); ?>" <?php selected( $t['art'], $art ); ?>><?php echo esc_html( $name ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fcsjudo-beginn"><?php esc_html_e( 'Wann', 'hbaes-fcs-judo' ); ?> *</label></th>
						<td>
							<input type="date" id="fcsjudo-beginn" name="turnier[beginn]" value="<?php echo esc_attr( $t['beginn'] ); ?>" required>
							<label for="fcsjudo-ende"><?php esc_html_e( 'bis', 'hbaes-fcs-judo' ); ?></label>
							<input type="date" id="fcsjudo-ende" name="turnier[ende]" value="<?php echo esc_attr( (string) $t['ende'] ); ?>">
							<label for="fcsjudo-uhrzeit"><?php esc_html_e( 'Beginn', 'hbaes-fcs-judo' ); ?></label>
							<input type="time" id="fcsjudo-uhrzeit" name="turnier[uhrzeit]" value="<?php echo esc_attr( $t['uhrzeit'] ); ?>">
							<p class="description"><?php esc_html_e( 'Enddatum nur bei mehrtägigen Turnieren.', 'hbaes-fcs-judo' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fcsjudo-ort"><?php esc_html_e( 'Wo', 'hbaes-fcs-judo' ); ?></label></th>
						<td>
							<input type="text" id="fcsjudo-ort" name="turnier[ort]" value="<?php echo esc_attr( $t['ort'] ); ?>" class="regular-text" maxlength="200" placeholder="<?php esc_attr_e( 'Ort / Halle', 'hbaes-fcs-judo' ); ?>"><br>
							<input type="text" id="fcsjudo-adresse" name="turnier[adresse]" value="<?php echo esc_attr( $t['adresse'] ); ?>" class="regular-text" maxlength="255" placeholder="<?php esc_attr_e( 'Straße 1, 12345 Stadt (optional)', 'hbaes-fcs-judo' ); ?>" aria-label="<?php esc_attr_e( 'Adresse', 'hbaes-fcs-judo' ); ?>">
							<div id="hbaes-fcsjudo-maps" class="hbaes-fcsjudo-maps" hidden>
								<?php if ( '' !== Menue::maps_schluessel() ) : ?>
									<button type="button" class="button" id="hbaes-fcsjudo-maps-suchen"><?php esc_html_e( 'Adresse mit Google Maps suchen', 'hbaes-fcs-judo' ); ?></button>
								<?php endif; ?>
								<a id="hbaes-fcsjudo-maps-link" href="https://www.google.com/maps" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'In Google Maps ansehen', 'hbaes-fcs-judo' ); ?></a>
								<div id="hbaes-fcsjudo-maps-feld"></div>
								<p class="description" id="hbaes-fcsjudo-maps-status" role="status"></p>
							</div>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fcsjudo-veranstalter"><?php esc_html_e( 'Ausrichter', 'hbaes-fcs-judo' ); ?></label></th>
						<td><input type="text" id="fcsjudo-veranstalter" name="turnier[veranstalter]" value="<?php echo esc_attr( $t['veranstalter'] ); ?>" class="regular-text" maxlength="200"></td>
					</tr>
					<tr>
						<th scope="row"><label for="fcsjudo-link"><?php esc_html_e( 'Ausschreibung (Link)', 'hbaes-fcs-judo' ); ?></label></th>
						<td><input type="url" id="fcsjudo-link" name="turnier[link]" value="<?php echo esc_attr( $t['link'] ); ?>" class="regular-text" maxlength="255" placeholder="https://"></td>
					</tr>
					<tr>
						<th scope="row"><label for="fcsjudo-status"><?php esc_html_e( 'Status', 'hbaes-fcs-judo' ); ?></label></th>
						<td>
							<select id="fcsjudo-status" name="turnier[status]">
								<?php foreach ( Turniere::STATUS as $status ) : ?>
									<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $t['status'], $status ); ?>><?php echo esc_html( Turniere::status_text( $status ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php echo esc_html( $this->pressehinweis() ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fcsjudo-notiz"><?php esc_html_e( 'Interne Notiz', 'hbaes-fcs-judo' ); ?></label></th>
						<td><textarea id="fcsjudo-notiz" name="turnier[notiz]" rows="3" class="large-text"><?php echo esc_textarea( (string) $t['notiz'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Wird nicht auf der Website angezeigt (z. B. Abfahrt, Meldeschluss, Startgeld).', 'hbaes-fcs-judo' ); ?></p></td>
					</tr>
				</table>
			</div>

			<div class="hbaes-fcsjudo-karte">
				<h2><?php esc_html_e( 'Trainer', 'hbaes-fcs-judo' ); ?></h2>
				<?php if ( ! $auswahl ) : ?>
					<p>
						<?php esc_html_e( 'Es sind keine Trainer verfügbar.', 'hbaes-fcs-judo' ); ?>
						<?php if ( current_user_can( Rechte::VERWALTEN ) ) : ?>
							<a href="<?php echo esc_url( Menue::url( Menue::SEITE_EINSTELLUNGEN ) ); ?>"><?php esc_html_e( 'Trainerrolle in den Einstellungen festlegen', 'hbaes-fcs-judo' ); ?></a>
						<?php endif; ?>
					</p>
				<?php else : ?>
					<fieldset class="hbaes-fcsjudo-trainer">
						<legend class="screen-reader-text"><?php esc_html_e( 'Trainer', 'hbaes-fcs-judo' ); ?></legend>
						<?php foreach ( $auswahl as $bid => $vorname ) : ?>
							<label><input type="checkbox" name="trainer[]" value="<?php echo (int) $bid; ?>" <?php checked( in_array( (int) $bid, $gewaehlt, true ) ); ?>> <?php echo esc_html( $vorname ); ?></label>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Angezeigt wird nur der Vorname.', 'hbaes-fcs-judo' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="hbaes-fcsjudo-karte">
				<h2><?php esc_html_e( 'Eltern vor Ort (Fotos)', 'hbaes-fcs-judo' ); ?></h2>
				<table class="widefat hbaes-fcsjudo-wiederholung">
					<thead><tr>
						<th><?php esc_html_e( 'Name', 'hbaes-fcs-judo' ); ?></th>
						<th><?php esc_html_e( 'Telefon', 'hbaes-fcs-judo' ); ?></th>
						<th><?php esc_html_e( 'E-Mail', 'hbaes-fcs-judo' ); ?></th>
						<th><?php esc_html_e( 'Notiz', 'hbaes-fcs-judo' ); ?></th>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Entfernen', 'hbaes-fcs-judo' ); ?></span></th>
					</tr></thead>
					<tbody id="hbaes-fcsjudo-fotoeltern">
						<?php
						$i = 0;
						foreach ( $fotoeltern as $f ) {
							$this->fotoeltern_zeile( (string) $i++, (array) $f );
						}
						for ( $n = 0; $n < self::LEERE_ZEILEN; $n++ ) {
							$this->fotoeltern_zeile( (string) $i++, array() );
						}
						?>
					</tbody>
				</table>
				<template id="hbaes-fcsjudo-fotoeltern-vorlage"><?php $this->fotoeltern_zeile( '__i__', array() ); ?></template>
				<p><button type="button" class="button" data-hbaes-fcsjudo-zeile="hbaes-fcsjudo-fotoeltern"><?php esc_html_e( 'Weitere Person', 'hbaes-fcs-judo' ); ?></button></p>
				<p class="description"><?php esc_html_e( 'Ansprechpartner für den Pressewart. Kontaktdaten sehen nur angemeldete Benutzer mit Leserecht für den Turnierkalender, auf der Website erscheinen sie nicht öffentlich.', 'hbaes-fcs-judo' ); ?></p>
			</div>

			<?php submit_button( $id ? __( 'Turnier speichern', 'hbaes-fcs-judo' ) : __( 'Turnier anlegen', 'hbaes-fcs-judo' ) ); ?>
		</form>
		<?php if ( $id ) : ?>
			<p><a class="hbaes-fcsjudo-loeschen button-link-delete" href="<?php echo esc_url( self::loeschen_url( $id ) ); ?>"><?php esc_html_e( 'Turnier löschen', 'hbaes-fcs-judo' ); ?></a></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Eine Zeile Fotoeltern.
	 *
	 * @param string               $i Index (oder __i__ in der Vorlage).
	 * @param array<string, mixed> $f Werte.
	 * @return void
	 */
	private function fotoeltern_zeile( string $i, array $f ): void {
		$name = 'fotoeltern[' . $i . ']';
		?>
		<tr>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[name]" value="<?php echo esc_attr( (string) ( $f['name'] ?? '' ) ); ?>" maxlength="150" aria-label="<?php esc_attr_e( 'Name', 'hbaes-fcs-judo' ); ?>"></td>
			<td><input type="tel" name="<?php echo esc_attr( $name ); ?>[telefon]" value="<?php echo esc_attr( (string) ( $f['telefon'] ?? '' ) ); ?>" maxlength="50" aria-label="<?php esc_attr_e( 'Telefon', 'hbaes-fcs-judo' ); ?>"></td>
			<td><input type="email" name="<?php echo esc_attr( $name ); ?>[email]" value="<?php echo esc_attr( (string) ( $f['email'] ?? '' ) ); ?>" maxlength="150" aria-label="<?php esc_attr_e( 'E-Mail', 'hbaes-fcs-judo' ); ?>"></td>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[notiz]" value="<?php echo esc_attr( (string) ( $f['notiz'] ?? '' ) ); ?>" maxlength="255" aria-label="<?php esc_attr_e( 'Notiz', 'hbaes-fcs-judo' ); ?>"></td>
			<td><button type="button" class="button-link hbaes-fcsjudo-zeile-entfernen" aria-label="<?php esc_attr_e( 'Zeile entfernen', 'hbaes-fcs-judo' ); ?>">&times;</button></td>
		</tr>
		<?php
	}

	/**
	 * Formular Schritt 2: Teilnehmer und Ergebnisse.
	 *
	 * @param array<string, mixed> $turnier Turnier.
	 * @return void
	 */
	private function ergebnisformular( array $turnier ): void {
		$id           = (int) $turnier['id'];
		$teilnahmen   = $this->ergebnisse->teilnahmen( $id );
		$mannschaften = $this->ergebnisse->mannschaften( $id );
		$optionen     = array();
		foreach ( $this->judoka->liste( true ) as $j ) {
			$optionen[ $j['id'] ] = $j;
		}
		// Inaktive Judoka mit Ergebnis in diesem Turnier bleiben wählbar.
		foreach ( array_merge( $teilnahmen, ...array_column( $mannschaften, 'judoka' ) ) as $z ) {
			$optionen[ $z['judoka_id'] ] ??= array(
				'id'       => $z['judoka_id'],
				'vorname'  => $z['vorname'],
				'nachname' => $z['nachname'],
				'jahrgang' => $z['jahrgang'],
			);
		}
		uasort( $optionen, static fn( $a, $b ) => strnatcasecmp( $a['nachname'] . ' ' . $a['vorname'], $b['nachname'] . ' ' . $b['vorname'] ) );
		?>
		<p>
			<strong><?php echo esc_html( Turniere::termin_text( $turnier ) ); ?></strong>
			<?php if ( '' !== $turnier['ort'] ) : ?>
				· <?php echo esc_html( $turnier['ort'] ); ?>
			<?php endif; ?>
			· <?php echo esc_html( Turniere::status_text( $turnier['status'] ) ); ?>
		</p>
		<?php $this->schliessformular( $turnier ); ?>
		<?php if ( ! $optionen ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php esc_html_e( 'Es gibt noch keine Judoka.', 'hbaes-fcs-judo' ); ?>
				<a href="<?php echo esc_url( Menue::url( Menue::SEITE_JUDOKA ) ); ?>"><?php esc_html_e( 'Judoka anlegen', 'hbaes-fcs-judo' ); ?></a>
			</p></div>
			<?php
			return;
		endif;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::AKTION_ERGEBNISSE ); ?>">
			<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( self::AKTION_ERGEBNISSE ); ?>
			<div class="hbaes-fcsjudo-karte">
				<h2><?php esc_html_e( 'Einzel', 'hbaes-fcs-judo' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Teilnehmer kannst du schon vor dem Turnier eintragen (Meldung) und die Platzierungen danach ergänzen. Platz leer = ohne Platzierung. Im Judo gibt es meist zwei dritte Plätze.', 'hbaes-fcs-judo' ); ?></p>
				<table class="widefat hbaes-fcsjudo-wiederholung hbaes-fcsjudo-ergebnistabelle">
					<thead><tr>
						<th><?php esc_html_e( 'Judoka', 'hbaes-fcs-judo' ); ?></th>
						<th><?php esc_html_e( 'Altersklasse', 'hbaes-fcs-judo' ); ?></th>
						<th><?php esc_html_e( 'Gewichtsklasse', 'hbaes-fcs-judo' ); ?></th>
						<th><?php esc_html_e( 'Platz', 'hbaes-fcs-judo' ); ?></th>
						<th><?php esc_html_e( 'Siege', 'hbaes-fcs-judo' ); ?></th>
						<th><?php esc_html_e( 'Niederl.', 'hbaes-fcs-judo' ); ?></th>
						<th><?php esc_html_e( 'Bemerkung', 'hbaes-fcs-judo' ); ?></th>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Entfernen', 'hbaes-fcs-judo' ); ?></span></th>
					</tr></thead>
					<tbody id="hbaes-fcsjudo-teilnahmen">
						<?php
						$i = 0;
						foreach ( $teilnahmen as $z ) {
							$this->teilnahme_zeile( (string) $i++, $z, $optionen );
						}
						for ( $n = 0; $n < self::LEERE_ZEILEN + 1; $n++ ) {
							$this->teilnahme_zeile( (string) $i++, array(), $optionen );
						}
						?>
					</tbody>
				</table>
				<template id="hbaes-fcsjudo-teilnahmen-vorlage"><?php $this->teilnahme_zeile( '__i__', array(), $optionen ); ?></template>
				<datalist id="hbaes-fcsjudo-altersklassen">
					<?php foreach ( array( 'U9', 'U11', 'U13', 'U15', 'U18', 'U21', 'Männer', 'Frauen', 'Ü30' ) as $klasse ) : ?>
						<option value="<?php echo esc_attr( $klasse ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
				<p>
					<button type="button" class="button" data-hbaes-fcsjudo-zeile="hbaes-fcsjudo-teilnahmen"><?php esc_html_e( 'Weiterer Teilnehmer', 'hbaes-fcs-judo' ); ?></button>
					<a href="<?php echo esc_url( Menue::url( Menue::SEITE_JUDOKA ) ); ?>"><?php esc_html_e( 'Judoka-Liste bearbeiten', 'hbaes-fcs-judo' ); ?></a>
				</p>
			</div>

			<div class="hbaes-fcsjudo-karte">
				<h2><?php esc_html_e( 'Mannschaften', 'hbaes-fcs-judo' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Nur bei Mannschaftskämpfen. Trage je Begegnung den Gegner und das Ergebnis ein (z. B. 5:2), dann zählt das Plugin gewonnene, unentschiedene und verlorene selbst. Ohne einzelne Begegnungen kannst du die Summen von Hand eintragen. Bei den Kämpfern zählen die eigenen Kämpfe.', 'hbaes-fcs-judo' ); ?></p>
				<div id="hbaes-fcsjudo-mannschaften">
					<?php
					foreach ( $mannschaften as $n => $m ) {
						$this->mannschaft_block( (string) $n, $m, $optionen );
					}
					?>
				</div>
				<noscript><?php $this->mannschaft_block( (string) count( $mannschaften ), array(), $optionen ); ?></noscript>
				<template id="hbaes-fcsjudo-mannschaften-vorlage"><?php $this->mannschaft_block( '__i__', array(), $optionen ); ?></template>
				<p><button type="button" class="button" data-hbaes-fcsjudo-zeile="hbaes-fcsjudo-mannschaften"><?php esc_html_e( 'Mannschaft hinzufügen', 'hbaes-fcs-judo' ); ?></button></p>
			</div>
			<?php if ( 'abgeschlossen' !== $turnier['status'] ) : ?>
				<p><label><input type="checkbox" name="abschliessen" value="1" <?php checked( 'geplant' === $turnier['status'] && $turnier['beginn'] < wp_date( 'Y-m-d' ) ); ?>> <?php esc_html_e( 'Turnier als abgeschlossen markieren', 'hbaes-fcs-judo' ); ?></label></p>
				<p class="description"><?php echo esc_html( $this->pressehinweis() ); ?></p>
			<?php endif; ?>
			<?php submit_button( __( 'Ergebnisse speichern', 'hbaes-fcs-judo' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Knöpfe „Ohne Teilnahme“ und „Abgesagt“ für begonnene Turniere ohne Ergebnis.
	 *
	 * @param array<string, mixed> $turnier Turnier.
	 * @return void
	 */
	private function schliessformular( array $turnier ): void {
		$id = (int) $turnier['id'];
		if ( in_array( $turnier['status'], array( 'abgesagt', 'ohne_teilnahme' ), true ) || $turnier['beginn'] > wp_date( 'Y-m-d' ) || $this->ergebnisse->hat_ergebnis( $id ) ) {
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hbaes-fcsjudo-karte">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::AKTION_SCHLIESSEN ); ?>">
			<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( self::AKTION_SCHLIESSEN . '_' . $id ); ?>
			<p>
				<?php esc_html_e( 'Noch keine Ergebnisse. War niemand dabei, schließe das Turnier „Ohne Teilnahme“, es verschwindet dann von der Website und aus dem Kalender-Abo. Hat es nicht stattgefunden, schließe es als „Abgesagt“, es bleibt dort mit diesem Hinweis stehen.', 'hbaes-fcs-judo' ); ?>
			</p>
			<p>
				<button type="submit" name="status" value="ohne_teilnahme" class="button"><?php esc_html_e( 'Ohne Teilnahme schließen', 'hbaes-fcs-judo' ); ?></button>
				<button type="submit" name="status" value="abgesagt" class="button"><?php esc_html_e( 'Als abgesagt schließen', 'hbaes-fcs-judo' ); ?></button>
			</p>
		</form>
		<?php
	}

	/**
	 * Hinweis auf die E-Mail an die Pressewarte.
	 *
	 * @return string '' wenn sie ausgeschaltet ist.
	 */
	private function pressehinweis(): string {
		if ( ! $this->pressemail->ergebnisse_aktiv() ) {
			return '';
		}
		return __( 'Ist das Turnier abgeschlossen und sind Ergebnisse eingetragen, bekommen alle Benutzer mit der Rolle „FCS Judo: Pressewart“ einmal eine E-Mail mit den Ergebnissen.', 'hbaes-fcs-judo' );
	}

	/**
	 * Auswahlfeld für einen Judoka.
	 *
	 * @param string                           $name     Feldname der Zeile.
	 * @param int                              $jid      Gewählter Judoka.
	 * @param array<int, array<string, mixed>> $optionen Wählbare Judoka.
	 * @return void
	 */
	private static function judoka_auswahl( string $name, int $jid, array $optionen ): void {
		?>
		<select name="<?php echo esc_attr( $name ); ?>[judoka_id]" aria-label="<?php esc_attr_e( 'Judoka', 'hbaes-fcs-judo' ); ?>">
			<option value="0">—</option>
			<?php foreach ( $optionen as $j ) : ?>
				<option value="<?php echo (int) $j['id']; ?>" <?php selected( $jid, (int) $j['id'] ); ?>>
					<?php echo esc_html( $j['nachname'] . ', ' . $j['vorname'] . ( (int) $j['jahrgang'] > 0 ? ' (' . (int) $j['jahrgang'] . ')' : '' ) ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Eine Mannschaft mit ihren Kämpfern.
	 *
	 * @param string                           $i        Index (oder __i__ in der Vorlage).
	 * @param array<string, mixed>             $m        Werte aus Ergebnisse::mannschaften(), leer = neu.
	 * @param array<int, array<string, mixed>> $optionen Wählbare Judoka.
	 * @return void
	 */
	private function mannschaft_block( string $i, array $m, array $optionen ): void {
		$name     = 'mannschaften[' . $i . ']';
		$liste    = 'hbaes-fcsjudo-kaempfer-' . $i;
		$kaempfer = $m['judoka'] ?? array();
		$paarung  = 'hbaes-fcsjudo-begegnungen-' . $i;
		$kaempfe  = $m['begegnungen'] ?? array();
		$zahlen   = array(
			'platz'         => array( __( 'Platz', 'hbaes-fcs-judo' ), Ergebnisse::MAX_PLATZ ),
			'siege'         => array( __( 'Begegnungen gewonnen', 'hbaes-fcs-judo' ), 99 ),
			'unentschieden' => array( __( 'unentschieden', 'hbaes-fcs-judo' ), 99 ),
			'niederlagen'   => array( __( 'verloren', 'hbaes-fcs-judo' ), 99 ),
		);
		// Aus Begegnungen gezählte Summen sind gesperrt und werden beim Speichern neu berechnet.
		$gezaehlt = Ergebnisse::bilanz( $kaempfe );
		?>
		<fieldset class="hbaes-fcsjudo-mannschaft">
			<legend class="screen-reader-text"><?php esc_html_e( 'Mannschaft', 'hbaes-fcs-judo' ); ?></legend>
			<div class="hbaes-fcsjudo-mannschaft-kopf">
				<label><?php esc_html_e( 'Mannschaft', 'hbaes-fcs-judo' ); ?>
					<input type="text" name="<?php echo esc_attr( $name ); ?>[name]" value="<?php echo esc_attr( (string) ( $m['name'] ?? '' ) ); ?>" maxlength="100" placeholder="<?php esc_attr_e( 'z. B. FCS U15 männlich', 'hbaes-fcs-judo' ); ?>"></label>
				<label><?php esc_html_e( 'Altersklasse', 'hbaes-fcs-judo' ); ?>
					<input type="text" name="<?php echo esc_attr( $name ); ?>[altersklasse]" value="<?php echo esc_attr( (string) ( $m['altersklasse'] ?? '' ) ); ?>" maxlength="30" size="6" placeholder="U15" list="hbaes-fcsjudo-altersklassen"></label>
				<?php foreach ( $zahlen as $feld => [ $text, $max ] ) : ?>
					<label><?php echo esc_html( $text ); ?>
						<input type="number" name="<?php echo esc_attr( $name . '[' . $feld . ']' ); ?>" value="<?php echo ! empty( $m[ $feld ] ) ? (int) $m[ $feld ] : ''; ?>" min="0" max="<?php echo (int) $max; ?>" class="small-text" <?php disabled( isset( $gezaehlt[ $feld ] ) ); ?>></label>
				<?php endforeach; ?>
				<label><?php esc_html_e( 'Bemerkung', 'hbaes-fcs-judo' ); ?>
					<input type="text" name="<?php echo esc_attr( $name ); ?>[bemerkung]" value="<?php echo esc_attr( (string) ( $m['bemerkung'] ?? '' ) ); ?>" maxlength="255"></label>
			</div>
			<table class="widefat hbaes-fcsjudo-wiederholung hbaes-fcsjudo-begegnungen">
				<thead><tr>
					<th><?php esc_html_e( 'Begegnung gegen', 'hbaes-fcs-judo' ); ?></th>
					<th><?php esc_html_e( 'Punkte FCS', 'hbaes-fcs-judo' ); ?></th>
					<th><?php esc_html_e( 'Punkte Gegner', 'hbaes-fcs-judo' ); ?></th>
					<th><span class="screen-reader-text"><?php esc_html_e( 'Entfernen', 'hbaes-fcs-judo' ); ?></span></th>
				</tr></thead>
				<tbody id="<?php echo esc_attr( $paarung ); ?>">
					<?php
					foreach ( array_merge( $kaempfe, array( array() ) ) as $k => $b ) {
						self::begegnung_zeile( $name . '[begegnungen][' . $k . ']', $b );
					}
					?>
				</tbody>
			</table>
			<template id="<?php echo esc_attr( $paarung ); ?>-vorlage"><?php self::begegnung_zeile( $name . '[begegnungen][__k__]', array() ); ?></template>
			<p><button type="button" class="button" data-hbaes-fcsjudo-zeile="<?php echo esc_attr( $paarung ); ?>" data-hbaes-fcsjudo-platzhalter="__k__"><?php esc_html_e( 'Weitere Begegnung', 'hbaes-fcs-judo' ); ?></button></p>
			<table class="widefat hbaes-fcsjudo-wiederholung">
				<thead><tr>
					<th><?php esc_html_e( 'Kämpfer', 'hbaes-fcs-judo' ); ?></th>
					<th><?php esc_html_e( 'Gewichtsklasse', 'hbaes-fcs-judo' ); ?></th>
					<th><?php esc_html_e( 'Siege', 'hbaes-fcs-judo' ); ?></th>
					<th><?php esc_html_e( 'Niederl.', 'hbaes-fcs-judo' ); ?></th>
					<th><span class="screen-reader-text"><?php esc_html_e( 'Entfernen', 'hbaes-fcs-judo' ); ?></span></th>
				</tr></thead>
				<tbody id="<?php echo esc_attr( $liste ); ?>">
					<?php
					$k = 0;
					foreach ( $kaempfer as $z ) {
						$this->kaempfer_zeile( $name . '[judoka][' . ( $k++ ) . ']', $z, $optionen );
					}
					$leer = $m ? self::LEERE_ZEILEN : self::KAEMPFER_NEU;
					for ( $n = 0; $n < $leer; $n++ ) {
						$this->kaempfer_zeile( $name . '[judoka][' . ( $k++ ) . ']', array(), $optionen );
					}
					?>
				</tbody>
			</table>
			<template id="<?php echo esc_attr( $liste ); ?>-vorlage"><?php $this->kaempfer_zeile( $name . '[judoka][__k__]', array(), $optionen ); ?></template>
			<p>
				<button type="button" class="button" data-hbaes-fcsjudo-zeile="<?php echo esc_attr( $liste ); ?>" data-hbaes-fcsjudo-platzhalter="__k__"><?php esc_html_e( 'Weiterer Kämpfer', 'hbaes-fcs-judo' ); ?></button>
				<button type="button" class="button-link button-link-delete hbaes-fcsjudo-mannschaft-entfernen"><?php esc_html_e( 'Mannschaft entfernen', 'hbaes-fcs-judo' ); ?></button>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Eine Zeile Begegnung einer Mannschaft.
	 *
	 * @param string               $name Feldname der Zeile.
	 * @param array<string, mixed> $b    Werte, leer = neu.
	 * @return void
	 */
	private static function begegnung_zeile( string $name, array $b ): void {
		?>
		<tr>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[gegner]" value="<?php echo esc_attr( (string) ( $b['gegner'] ?? '' ) ); ?>" maxlength="100" placeholder="<?php esc_attr_e( 'z. B. JC Musterstadt', 'hbaes-fcs-judo' ); ?>" aria-label="<?php esc_attr_e( 'Gegner', 'hbaes-fcs-judo' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name ); ?>[punkte]" value="<?php echo esc_attr( (string) ( $b['punkte'] ?? '' ) ); ?>" min="0" max="99" class="small-text" aria-label="<?php esc_attr_e( 'Punkte FCS', 'hbaes-fcs-judo' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name ); ?>[punkte_gegner]" value="<?php echo esc_attr( (string) ( $b['punkte_gegner'] ?? '' ) ); ?>" min="0" max="99" class="small-text" aria-label="<?php esc_attr_e( 'Punkte Gegner', 'hbaes-fcs-judo' ); ?>"></td>
			<td><button type="button" class="button-link hbaes-fcsjudo-zeile-entfernen" aria-label="<?php esc_attr_e( 'Zeile entfernen', 'hbaes-fcs-judo' ); ?>">&times;</button></td>
		</tr>
		<?php
	}

	/**
	 * Eine Zeile Kämpfer einer Mannschaft.
	 *
	 * @param string                           $name     Feldname der Zeile.
	 * @param array<string, mixed>             $z        Werte.
	 * @param array<int, array<string, mixed>> $optionen Wählbare Judoka.
	 * @return void
	 */
	private function kaempfer_zeile( string $name, array $z, array $optionen ): void {
		?>
		<tr>
			<td><?php self::judoka_auswahl( $name, (int) ( $z['judoka_id'] ?? 0 ), $optionen ); ?></td>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[gewichtsklasse]" value="<?php echo esc_attr( (string) ( $z['gewichtsklasse'] ?? '' ) ); ?>" maxlength="30" size="6" placeholder="-40 kg" aria-label="<?php esc_attr_e( 'Gewichtsklasse', 'hbaes-fcs-judo' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name ); ?>[siege]" value="<?php echo ! empty( $z['siege'] ) ? (int) $z['siege'] : ''; ?>" min="0" max="99" class="small-text" aria-label="<?php esc_attr_e( 'Siege', 'hbaes-fcs-judo' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name ); ?>[niederlagen]" value="<?php echo ! empty( $z['niederlagen'] ) ? (int) $z['niederlagen'] : ''; ?>" min="0" max="99" class="small-text" aria-label="<?php esc_attr_e( 'Niederlagen', 'hbaes-fcs-judo' ); ?>"></td>
			<td><button type="button" class="button-link hbaes-fcsjudo-zeile-entfernen" aria-label="<?php esc_attr_e( 'Zeile entfernen', 'hbaes-fcs-judo' ); ?>">&times;</button></td>
		</tr>
		<?php
	}

	/**
	 * Eine Zeile Teilnahme.
	 *
	 * @param string                           $i        Index (oder __i__ in der Vorlage).
	 * @param array<string, mixed>             $z        Werte.
	 * @param array<int, array<string, mixed>> $optionen Wählbare Judoka.
	 * @return void
	 */
	private function teilnahme_zeile( string $i, array $z, array $optionen ): void {
		$name  = 'teilnahmen[' . $i . ']';
		$platz = (int) ( $z['platz'] ?? 0 );
		?>
		<tr>
			<td><?php self::judoka_auswahl( $name, (int) ( $z['judoka_id'] ?? 0 ), $optionen ); ?></td>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[altersklasse]" value="<?php echo esc_attr( (string) ( $z['altersklasse'] ?? '' ) ); ?>" maxlength="30" size="6" placeholder="U13" list="hbaes-fcsjudo-altersklassen" aria-label="<?php esc_attr_e( 'Altersklasse', 'hbaes-fcs-judo' ); ?>"></td>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[gewichtsklasse]" value="<?php echo esc_attr( (string) ( $z['gewichtsklasse'] ?? '' ) ); ?>" maxlength="30" size="6" placeholder="-40 kg" aria-label="<?php esc_attr_e( 'Gewichtsklasse', 'hbaes-fcs-judo' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name ); ?>[platz]" value="<?php echo $platz > 0 ? (int) $platz : ''; ?>" min="0" max="<?php echo (int) Ergebnisse::MAX_PLATZ; ?>" class="small-text" aria-label="<?php esc_attr_e( 'Platz', 'hbaes-fcs-judo' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name ); ?>[siege]" value="<?php echo ! empty( $z['siege'] ) ? (int) $z['siege'] : ''; ?>" min="0" max="99" class="small-text" aria-label="<?php esc_attr_e( 'Siege', 'hbaes-fcs-judo' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name ); ?>[niederlagen]" value="<?php echo ! empty( $z['niederlagen'] ) ? (int) $z['niederlagen'] : ''; ?>" min="0" max="99" class="small-text" aria-label="<?php esc_attr_e( 'Niederlagen', 'hbaes-fcs-judo' ); ?>"></td>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[bemerkung]" value="<?php echo esc_attr( (string) ( $z['bemerkung'] ?? '' ) ); ?>" maxlength="255" aria-label="<?php esc_attr_e( 'Bemerkung', 'hbaes-fcs-judo' ); ?>"></td>
			<td><button type="button" class="button-link hbaes-fcsjudo-zeile-entfernen" aria-label="<?php esc_attr_e( 'Zeile entfernen', 'hbaes-fcs-judo' ); ?>">&times;</button></td>
		</tr>
		<?php
	}
}
