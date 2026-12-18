<?php
/**
 * Backend-Seite „Judoka“ (Stammliste).
 *
 * @package HbaesFcsTurnierkalender
 */

namespace Hbaes\FcsTurnierkalender\Admin;

use Hbaes\FcsTurnierkalender\Ergebnisse;
use Hbaes\FcsTurnierkalender\Judoka;
use Hbaes\FcsTurnierkalender\JudokaAustausch;
use Hbaes\FcsTurnierkalender\Rechte;
use Hbaes\FcsTurnierkalender\Turniere;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Liste, Formular und admin-post-Aktionen der Judoka.
 */
final class Judokaseite {

	public const AKTION_SPEICHERN = 'hbaes_fcstk_judoka_speichern';
	public const AKTION_LOESCHEN  = 'hbaes_fcstk_judoka_loeschen';
	public const AKTION_EXPORT    = 'hbaes_fcstk_judoka_export';
	public const AKTION_IMPORT    = 'hbaes_fcstk_judoka_import';

	/** Höchstzahl der angezeigten Importfehler. */
	private const MAX_FEHLER_ANZEIGE = 20;

	/**
	 * Konstruktor.
	 *
	 * @param Judoka          $judoka     Judoka.
	 * @param Ergebnisse      $ergebnisse Ergebnisse.
	 * @param JudokaAustausch $austausch  Export und Import.
	 */
	public function __construct(
		private readonly Judoka $judoka,
		private readonly Ergebnisse $ergebnisse,
		private readonly JudokaAustausch $austausch
	) {
	}

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		add_action( 'admin_post_' . self::AKTION_SPEICHERN, array( $this, 'speichern' ) );
		add_action( 'admin_post_' . self::AKTION_LOESCHEN, array( $this, 'loeschen' ) );
		add_action( 'admin_post_' . self::AKTION_EXPORT, array( $this, 'exportieren' ) );
		add_action( 'admin_post_' . self::AKTION_IMPORT, array( $this, 'importieren' ) );
	}

	/**
	 * Liefert die Exportdatei zum Herunterladen (admin-post, POST).
	 *
	 * @return never
	 */
	public function exportieren(): never {
		self::recht_pruefen();
		check_admin_referer( self::AKTION_EXPORT );
		$format = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'csv';
		$datei  = $this->austausch->exportieren( $format, ! empty( $_POST['nur_aktive'] ) );
		if ( is_wp_error( $datei ) ) {
			Meldungen::weiterleiten( Menue::url( Menue::SEITE_JUDOKA ), $datei->get_error_message(), false );
		}
		nocache_headers();
		header( 'Content-Type: ' . $datei['mime'] );
		header( 'Content-Disposition: attachment; filename="' . $datei['dateiname'] . '"' );
		header( 'Content-Length: ' . strlen( $datei['inhalt'] ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $datei['inhalt']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Dateiinhalt zum Herunterladen.
		exit;
	}

	/**
	 * Importiert eine hochgeladene Datei (admin-post, POST).
	 *
	 * @return never
	 */
	public function importieren(): never {
		self::recht_pruefen();
		check_admin_referer( self::AKTION_IMPORT );
		$ziel = Menue::url( Menue::SEITE_JUDOKA );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nur tmp_name/name/error/size genutzt und geprüft.
		$datei = isset( $_FILES['datei'] ) && is_array( $_FILES['datei'] ) ? $_FILES['datei'] : array();
		if ( empty( $datei['tmp_name'] ) || UPLOAD_ERR_OK !== (int) ( $datei['error'] ?? UPLOAD_ERR_NO_FILE ) || ! is_uploaded_file( (string) $datei['tmp_name'] ) ) {
			Meldungen::weiterleiten( $ziel, __( 'Bitte eine Datei auswählen.', 'hbaes-fcs-turnierkalender' ), false );
		}
		if ( (int) $datei['size'] > JudokaAustausch::MAX_BYTES ) {
			Meldungen::weiterleiten( $ziel, __( 'Die Datei ist zu groß (höchstens 2 MB).', 'hbaes-fcs-turnierkalender' ), false );
		}
		$inhalt = (string) file_get_contents( (string) $datei['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Hochgeladene Temp-Datei.
		$format = JudokaAustausch::format_erkennen( sanitize_file_name( (string) ( $datei['name'] ?? '' ) ), $inhalt );
		$saetze = JudokaAustausch::lesen( $inhalt, $format );
		if ( is_wp_error( $saetze ) ) {
			Meldungen::weiterleiten( $ziel, $saetze->get_error_message(), false );
		}
		$probelauf = ! empty( $_POST['probelauf'] );
		$ergebnis  = $this->austausch->importieren( $saetze, $probelauf );

		$text = sprintf(
			/* translators: 1: Vorsatz (Probelauf/Import), 2: neu, 3: aktualisiert, 4: unverändert, 5: Fehler */
			__( '%1$s: %2$d neu, %3$d aktualisiert, %4$d unverändert, %5$d fehlerhaft.', 'hbaes-fcs-turnierkalender' ),
			$probelauf ? __( 'Probelauf (nichts gespeichert)', 'hbaes-fcs-turnierkalender' ) : __( 'Import abgeschlossen', 'hbaes-fcs-turnierkalender' ),
			$ergebnis['neu'],
			$ergebnis['aktualisiert'],
			$ergebnis['unveraendert'],
			count( $ergebnis['fehler'] )
		);
		$details = array_slice( $ergebnis['fehler'], 0, self::MAX_FEHLER_ANZEIGE );
		if ( count( $ergebnis['fehler'] ) > self::MAX_FEHLER_ANZEIGE ) {
			/* translators: %d: Anzahl weiterer Fehler */
			$details[] = sprintf( __( '… und %d weitere.', 'hbaes-fcs-turnierkalender' ), count( $ergebnis['fehler'] ) - self::MAX_FEHLER_ANZEIGE );
		}
		Meldungen::weiterleiten( $ziel, $text, ! $ergebnis['fehler'], array(), $details );
	}

	/**
	 * Bricht ohne Bearbeitungsrecht ab.
	 *
	 * @return void
	 */
	private static function recht_pruefen(): void {
		if ( ! Rechte::darf_bearbeiten() ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-fcs-turnierkalender' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Speichert einen Judoka (admin-post).
	 *
	 * @return never
	 */
	public function speichern(): never {
		self::recht_pruefen();
		check_admin_referer( self::AKTION_SPEICHERN );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Bereinigung in Judoka::speichern().
		$eingabe  = isset( $_POST['judoka'] ) && is_array( $_POST['judoka'] ) ? (array) wp_unslash( $_POST['judoka'] ) : array();
		$ergebnis = $this->judoka->speichern( $id, $eingabe );
		if ( is_wp_error( $ergebnis ) ) {
			Meldungen::weiterleiten( Menue::url( Menue::SEITE_JUDOKA, $id ? array( 'id' => $id ) : array() ), $ergebnis->get_error_message(), false, array( 'judoka' => $eingabe ) );
		}
		Meldungen::weiterleiten(
			Menue::url( Menue::SEITE_JUDOKA ),
			/* translators: %s: Name */
			sprintf( __( '%s gespeichert.', 'hbaes-fcs-turnierkalender' ), Judoka::name( $eingabe ) )
		);
	}

	/**
	 * Löscht einen Judoka (admin-post, GET mit Nonce).
	 *
	 * @return never
	 */
	public function loeschen(): never {
		self::recht_pruefen();
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( self::AKTION_LOESCHEN . '_' . $id );
		$ergebnis = $this->judoka->loeschen( $id );
		Meldungen::weiterleiten(
			Menue::url( Menue::SEITE_JUDOKA ),
			is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : __( 'Judoka gelöscht.', 'hbaes-fcs-turnierkalender' ),
			! is_wp_error( $ergebnis )
		);
	}

	/**
	 * Gibt die Seite aus.
	 *
	 * @return void
	 */
	public function anzeigen(): void {
		self::recht_pruefen();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		$id      = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$aktuell = $id ? $this->judoka->holen( $id ) : null;
		$j       = array_merge(
			array(
				'vorname'    => '',
				'nachname'   => '',
				'jahrgang'   => 0,
				'geschlecht' => '',
				'aktiv'      => 1,
				'notiz'      => '',
			),
			$aktuell ?? array(),
			(array) ( Meldungen::eingabe()['judoka'] ?? array() )
		);
		$liste   = $this->judoka->liste();
		?>
		<div class="wrap hbaes-fcstk-admin">
			<h1><?php esc_html_e( 'Judoka', 'hbaes-fcs-turnierkalender' ); ?></h1>
			<?php Meldungen::anzeigen(); ?>
			<div class="hbaes-fcstk-spalten">
				<div class="hbaes-fcstk-karte">
					<h2><?php echo $aktuell ? esc_html__( 'Judoka bearbeiten', 'hbaes-fcs-turnierkalender' ) : esc_html__( 'Neuer Judoka', 'hbaes-fcs-turnierkalender' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::AKTION_SPEICHERN ); ?>">
						<input type="hidden" name="id" value="<?php echo (int) ( $aktuell['id'] ?? 0 ); ?>">
						<?php wp_nonce_field( self::AKTION_SPEICHERN ); ?>
						<p><label><?php esc_html_e( 'Vorname', 'hbaes-fcs-turnierkalender' ); ?> *<br><input type="text" name="judoka[vorname]" value="<?php echo esc_attr( (string) $j['vorname'] ); ?>" required maxlength="100" class="regular-text"></label></p>
						<p><label><?php esc_html_e( 'Nachname', 'hbaes-fcs-turnierkalender' ); ?> *<br><input type="text" name="judoka[nachname]" value="<?php echo esc_attr( (string) $j['nachname'] ); ?>" required maxlength="100" class="regular-text"></label></p>
						<p><label><?php esc_html_e( 'Jahrgang', 'hbaes-fcs-turnierkalender' ); ?><br><input type="number" name="judoka[jahrgang]" value="<?php echo (int) $j['jahrgang'] > 0 ? (int) $j['jahrgang'] : ''; ?>" min="1920" max="<?php echo esc_attr( wp_date( 'Y' ) ); ?>" class="small-text"></label></p>
						<p><label><?php esc_html_e( 'Geschlecht', 'hbaes-fcs-turnierkalender' ); ?><br>
							<select name="judoka[geschlecht]">
								<option value=""><?php esc_html_e( 'keine Angabe', 'hbaes-fcs-turnierkalender' ); ?></option>
								<?php foreach ( array( 'w', 'm', 'd' ) as $g ) : ?>
									<option value="<?php echo esc_attr( $g ); ?>" <?php selected( (string) $j['geschlecht'], $g ); ?>><?php echo esc_html( Judoka::geschlecht_text( $g ) ); ?></option>
								<?php endforeach; ?>
							</select></label></p>
						<p><label><?php esc_html_e( 'Notiz', 'hbaes-fcs-turnierkalender' ); ?><br><input type="text" name="judoka[notiz]" value="<?php echo esc_attr( (string) $j['notiz'] ); ?>" maxlength="255" class="regular-text"></label></p>
						<p><label><input type="checkbox" name="judoka[aktiv]" value="1" <?php checked( ! empty( $j['aktiv'] ) ); ?>> <?php esc_html_e( 'Aktiv (bei Turnieren auswählbar)', 'hbaes-fcs-turnierkalender' ); ?></label></p>
						<?php submit_button( $aktuell ? __( 'Speichern', 'hbaes-fcs-turnierkalender' ) : __( 'Judoka anlegen', 'hbaes-fcs-turnierkalender' ), 'primary', 'submit', false ); ?>
						<?php if ( $aktuell ) : ?>
							<a class="button" href="<?php echo esc_url( Menue::url( Menue::SEITE_JUDOKA ) ); ?>"><?php esc_html_e( 'Abbrechen', 'hbaes-fcs-turnierkalender' ); ?></a>
						<?php endif; ?>
					</form>
					<?php if ( $aktuell ) : ?>
						<?php $this->historie( (int) $aktuell['id'] ); ?>
					<?php endif; ?>
					<?php $this->austausch_formulare(); ?>
				</div>

				<div class="hbaes-fcstk-karte hbaes-fcstk-breit">
					<h2>
						<?php
						/* translators: %d: Anzahl Judoka */
						echo esc_html( sprintf( __( 'Stammliste (%d)', 'hbaes-fcs-turnierkalender' ), count( $liste ) ) );
						?>
					</h2>
					<table class="widefat striped">
						<thead><tr>
							<th><?php esc_html_e( 'Name', 'hbaes-fcs-turnierkalender' ); ?></th>
							<th><?php esc_html_e( 'Jahrgang', 'hbaes-fcs-turnierkalender' ); ?></th>
							<th><?php esc_html_e( 'Geschlecht', 'hbaes-fcs-turnierkalender' ); ?></th>
							<th><?php esc_html_e( 'Status', 'hbaes-fcs-turnierkalender' ); ?></th>
						</tr></thead>
						<tbody>
						<?php if ( ! $liste ) : ?>
							<tr><td colspan="4"><?php esc_html_e( 'Noch keine Judoka erfasst.', 'hbaes-fcs-turnierkalender' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $liste as $z ) : ?>
							<tr class="<?php echo $z['aktiv'] ? '' : 'hbaes-fcstk-inaktiv'; ?>">
								<td>
									<strong><a href="<?php echo esc_url( Menue::url( Menue::SEITE_JUDOKA, array( 'id' => $z['id'] ) ) ); ?>"><?php echo esc_html( $z['nachname'] . ', ' . $z['vorname'] ); ?></a></strong>
									<div class="row-actions">
										<a href="<?php echo esc_url( Menue::url( Menue::SEITE_JUDOKA, array( 'id' => $z['id'] ) ) ); ?>"><?php esc_html_e( 'Bearbeiten', 'hbaes-fcs-turnierkalender' ); ?></a> |
										<span class="trash"><a class="hbaes-fcstk-loeschen" href="<?php echo esc_url( $this->loeschen_url( $z['id'] ) ); ?>"><?php esc_html_e( 'Löschen', 'hbaes-fcs-turnierkalender' ); ?></a></span>
									</div>
								</td>
								<td><?php echo $z['jahrgang'] > 0 ? (int) $z['jahrgang'] : ''; ?></td>
								<td><?php echo esc_html( Judoka::geschlecht_text( $z['geschlecht'] ) ); ?></td>
								<td><?php echo $z['aktiv'] ? esc_html__( 'aktiv', 'hbaes-fcs-turnierkalender' ) : esc_html__( 'inaktiv', 'hbaes-fcs-turnierkalender' ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Formulare für Export und Import.
	 *
	 * @return void
	 */
	private function austausch_formulare(): void {
		$formate = array(
			'csv'  => __( 'CSV (Excel, Semikolon)', 'hbaes-fcs-turnierkalender' ),
			'xlsx' => __( 'Excel (XLSX)', 'hbaes-fcs-turnierkalender' ),
			'json' => 'JSON',
			'xml'  => 'XML',
		);
		?>
		<h3><?php esc_html_e( 'Export', 'hbaes-fcs-turnierkalender' ); ?></h3>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hbaes-fcstk-austausch">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::AKTION_EXPORT ); ?>">
			<?php wp_nonce_field( self::AKTION_EXPORT ); ?>
			<select name="format" aria-label="<?php esc_attr_e( 'Format', 'hbaes-fcs-turnierkalender' ); ?>">
				<?php foreach ( $formate as $wert => $text ) : ?>
					<option value="<?php echo esc_attr( $wert ); ?>"><?php echo esc_html( $text ); ?></option>
				<?php endforeach; ?>
			</select>
			<label><input type="checkbox" name="nur_aktive" value="1"> <?php esc_html_e( 'nur aktive', 'hbaes-fcs-turnierkalender' ); ?></label>
			<?php submit_button( __( 'Herunterladen', 'hbaes-fcs-turnierkalender' ), 'secondary', 'submit', false ); ?>
		</form>

		<h3><?php esc_html_e( 'Import', 'hbaes-fcs-turnierkalender' ); ?></h3>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="hbaes-fcstk-austausch">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::AKTION_IMPORT ); ?>">
			<?php wp_nonce_field( self::AKTION_IMPORT ); ?>
			<input type="file" name="datei" accept=".csv,.txt,.xlsx,.json,.xml" required aria-label="<?php esc_attr_e( 'Datei', 'hbaes-fcs-turnierkalender' ); ?>">
			<label><input type="checkbox" name="probelauf" value="1" checked> <?php esc_html_e( 'Probelauf (nur prüfen)', 'hbaes-fcs-turnierkalender' ); ?></label>
			<?php submit_button( __( 'Importieren', 'hbaes-fcs-turnierkalender' ), 'secondary', 'submit', false ); ?>
		</form>
		<p class="description">
			<?php esc_html_e( 'CSV, XLSX, JSON oder XML, höchstens 2 MB. Spalten: Vorname, Nachname (Pflicht), Jahrgang, Geschlecht (w/m/d), Aktiv (ja/nein), Notiz. Vorhandene Judoka (gleicher Vorname, Nachname und Jahrgang) werden aktualisiert, neue angelegt, gelöscht wird nichts. Leere oder fehlende Spalten ändern nichts. Tipp: zuerst exportieren und die Datei als Vorlage nutzen.', 'hbaes-fcs-turnierkalender' ); ?>
		</p>
		<?php
	}

	/**
	 * Turnierergebnisse eines Judoka.
	 *
	 * @param int $judoka_id Judoka.
	 * @return void
	 */
	private function historie( int $judoka_id ): void {
		$zeilen = $this->ergebnisse->fuer_judoka( $judoka_id );
		if ( ! $zeilen ) {
			return;
		}
		?>
		<h3><?php esc_html_e( 'Turniere', 'hbaes-fcs-turnierkalender' ); ?></h3>
		<table class="widefat striped">
			<tbody>
			<?php foreach ( $zeilen as $z ) : ?>
				<tr>
					<td><?php echo esc_html( Turniere::termin_text( $z + array( 'uhrzeit' => '' ) ) ); ?></td>
					<td><a href="
					<?php
					echo esc_url(
						Menue::url(
							Menue::SEITE_TURNIER,
							array(
								'id'  => $z['turnier_id'],
								'tab' => 'ergebnisse',
							)
						)
					);
					?>
									"><?php echo esc_html( $z['titel'] ); ?></a></td>
					<td><?php echo esc_html( trim( $z['altersklasse'] . ' ' . $z['gewichtsklasse'] ) ); ?></td>
					<td><?php echo esc_html( Ergebnisse::platz_text( $z['platz'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Adresse zum Löschen (mit Nonce).
	 *
	 * @param int $id Judoka.
	 * @return string
	 */
	private function loeschen_url( int $id ): string {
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
}
