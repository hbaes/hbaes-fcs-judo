<?php
/**
 * Tab „Veranstaltungen“ der Einstellungen: Abgleich mit Events Manager.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo\Admin;

use Hbaes\FcsJudo\Rechte;
use Hbaes\FcsJudo\Turnierbilder;
use Hbaes\FcsJudo\Veranstaltungen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schalter, Kategorie, Bilder und Abgleich aller Turniere.
 */
final class Veranstaltungsseite {

	public const AKTION = 'hbaes_fcsjudo_veranstaltungen';
	public const TAB    = 'veranstaltungen';

	/**
	 * Konstruktor.
	 *
	 * @param Veranstaltungen $veranstaltungen Abgleich.
	 * @param Turnierbilder   $bilder          Beitragsbilder.
	 */
	public function __construct(
		private readonly Veranstaltungen $veranstaltungen,
		private readonly Turnierbilder $bilder
	) {
	}

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		add_action( 'admin_post_' . self::AKTION, array( $this, 'ausfuehren' ) );
	}

	/**
	 * Adresse des Tabs.
	 *
	 * @return string
	 */
	public static function url(): string {
		return Menue::url( Menue::SEITE_EINSTELLUNGEN, array( 'tab' => self::TAB ) );
	}

	/**
	 * Speichern, abgleichen, Bilder laden oder entfernen (admin-post, Feld „schritt“).
	 *
	 * @return never
	 */
	public function ausfuehren(): never {
		if ( ! current_user_can( Rechte::VERWALTEN ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-fcs-judo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::AKTION );
		$ziel    = self::url();
		$schritt = isset( $_POST['schritt'] ) ? sanitize_key( wp_unslash( $_POST['schritt'] ) ) : '';
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // Bilder verkleinern dauert auf langsamen Servern.
		}

		if ( 'bilder' === $schritt ) {
			$e = $this->bilder->importieren();
			/* translators: %d: Anzahl */
			Meldungen::weiterleiten( $ziel, sprintf( _n( '%d Bild geladen.', '%d Bilder geladen.', $e['neu'], 'hbaes-fcs-judo' ), $e['neu'] ), ! $e['fehler'], array(), $e['fehler'] );
		}
		if ( 'entfernen' === $schritt ) {
			$anzahl = $this->veranstaltungen->alle_entfernen();
			/* translators: %d: Anzahl */
			Meldungen::weiterleiten( $ziel, sprintf( _n( '%d Veranstaltung in den Papierkorb gelegt.', '%d Veranstaltungen in den Papierkorb gelegt.', $anzahl, 'hbaes-fcs-judo' ), $anzahl ) );
		}
		if ( 'orte' === $schritt ) {
			$orte   = isset( $_POST['orte'] ) && is_array( $_POST['orte'] ) ? array_map( 'absint', $_POST['orte'] ) : array();
			$anzahl = $this->veranstaltungen->orte_entfernen( $orte );
			/* translators: %d: Anzahl */
			$text = sprintf( _n( '%d Veranstaltungsort in den Papierkorb gelegt.', '%d Veranstaltungsorte in den Papierkorb gelegt.', $anzahl, 'hbaes-fcs-judo' ), $anzahl );
			Meldungen::weiterleiten( $ziel, $orte ? $text : __( 'Bitte zuerst Veranstaltungsorte ankreuzen.', 'hbaes-fcs-judo' ), $anzahl > 0 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Bereinigung in Veranstaltungen::bereinigen().
		$eingabe = isset( $_POST['veranstaltungen'] ) && is_array( $_POST['veranstaltungen'] ) ? (array) wp_unslash( $_POST['veranstaltungen'] ) : array();
		$this->veranstaltungen->einstellungen_speichern( $eingabe );
		if ( ! $this->veranstaltungen->aktiv() ) {
			Meldungen::weiterleiten( $ziel, __( 'Einstellungen gespeichert, der Abgleich ist ausgeschaltet.', 'hbaes-fcs-judo' ) );
		}
		$e = $this->veranstaltungen->alle_abgleichen();
		/* translators: 1: Anzahl übertragen, 2: Anzahl entfernt */
		Meldungen::weiterleiten( $ziel, sprintf( __( 'Einstellungen gespeichert. Turniere übertragen: %1$d, entfernt: %2$d.', 'hbaes-fcs-judo' ), $e['abgeglichen'], $e['entfernt'] ), ! $e['fehler'], array(), $e['fehler'] );
	}

	/**
	 * Zeigt den Inhalt des Tabs.
	 *
	 * @return void
	 */
	public function inhalt(): void {
		$e          = $this->veranstaltungen->einstellungen();
		$em         = Veranstaltungen::verfuegbar();
		$filebird   = Turnierbilder::verfuegbar();
		$kategorien = Veranstaltungen::kategorien();
		$kategorie  = $this->veranstaltungen->kategorie_id();
		$anzahl     = count( $this->bilder->bilder() );
		$waisen     = Veranstaltungen::verwaiste_orte();
		?>
			<?php if ( ! $em ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Das Plugin Events Manager ist nicht aktiv. Solange werden keine Turniere übertragen.', 'hbaes-fcs-judo' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $filebird ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Das Plugin FileBird ist nicht aktiv. Neue Veranstaltungen bekommen kein Beitragsbild.', 'hbaes-fcs-judo' ); ?></p></div>
			<?php endif; ?>
			<?php if ( $e['aktiv'] && Veranstaltungen::absagen_ausgeblendet() ) : ?>
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'Events Manager blendet abgesagte Veranstaltungen aus. Besucher sehen dort nicht, dass ein Turnier abgesagt ist, es fehlt einfach. Abhilfe: in den Einstellungen von Events Manager im Tab „Seiten“ die Option „Abgesagte Veranstaltungen einbeziehen?“ einschalten. Sie gilt für alle Veranstaltungen der Website.', 'hbaes-fcs-judo' ); ?></p>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=event&page=events-manager-options#pages' ) ); ?>"><?php esc_html_e( 'Einstellungen von Events Manager öffnen', 'hbaes-fcs-judo' ); ?></a></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::AKTION ); ?>">
				<?php wp_nonce_field( self::AKTION ); ?>
				<div class="hbaes-fcsjudo-karte">
					<h2><?php esc_html_e( 'Abgleich mit Events Manager', 'hbaes-fcs-judo' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Turniere übertragen', 'hbaes-fcs-judo' ); ?></th>
							<td>
								<label><input type="checkbox" name="veranstaltungen[aktiv]" value="1" <?php checked( $e['aktiv'] ); ?>> <?php esc_html_e( 'Alle Turniere auch im Veranstaltungskalender anzeigen', 'hbaes-fcs-judo' ); ?></label>
								<p class="description"><?php esc_html_e( 'Übertragen werden Name, Termin, Ort, Ausrichter, Link zur Ausschreibung und Absagen, aber keine Namen von Trainern, Eltern oder Judoka. Turniere „Ohne Teilnahme“ erscheinen nicht.', 'hbaes-fcs-judo' ); ?></p>
								<p class="description"><?php esc_html_e( 'Titel, Termin und Ort bitte am Turnier ändern, sonst überschreibt sie der nächste Abgleich. Eigene Texte und Bilder der Veranstaltung bleiben erhalten.', 'hbaes-fcs-judo' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="hbaes-fcsjudo-kategorie"><?php esc_html_e( 'Kategorie', 'hbaes-fcs-judo' ); ?></label></th>
							<td>
								<select id="hbaes-fcsjudo-kategorie" name="veranstaltungen[kategorie]">
									<?php if ( 0 === $kategorie ) : ?>
										<option value="0"><?php echo esc_html( Veranstaltungen::KATEGORIE ); ?></option>
									<?php endif; ?>
									<?php foreach ( $kategorien as $id => $name ) : ?>
										<option value="<?php echo (int) $id; ?>" <?php selected( $kategorie, (int) $id ); ?>><?php echo esc_html( $name ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Dazu bekommt jede Veranstaltung die Schlagwörter „Judo“ und „Turnier“. Eigene Schlagwörter bleiben erhalten.', 'hbaes-fcs-judo' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Veranstaltungsorte', 'hbaes-fcs-judo' ); ?></th>
							<td>
								<label><input type="checkbox" name="veranstaltungen[ortsdaten]" value="1" <?php checked( $e['ortsdaten'] ); ?>> <?php esc_html_e( 'Öffentliche Daten aus OpenStreetMap und Wikipedia ergänzen', 'hbaes-fcs-judo' ); ?></label>
								<p class="description"><?php esc_html_e( 'Ergänzt im Hintergrund Koordinaten, Bundesland und eine kurze Beschreibung mit Quellenangabe. Dafür gehen Straße, PLZ und Stadt an die beiden Dienste. Nötig sind PLZ und Stadt in der Adresse. Orte mit eigener Beschreibung bleiben unverändert.', 'hbaes-fcs-judo' ); ?></p>
							</td>
						</tr>
					</table>
					<p>
						<button type="submit" class="button button-primary" name="schritt" value="speichern"><?php esc_html_e( 'Speichern und abgleichen', 'hbaes-fcs-judo' ); ?></button>
					</p>
				</div>

				<div class="hbaes-fcsjudo-karte">
					<h2><?php esc_html_e( 'Beitragsbilder', 'hbaes-fcs-judo' ); ?></h2>
					<p>
						<?php
						/* translators: 1: Ordnerpfad, 2: Anzahl der Bilder */
						echo esc_html( sprintf( __( 'Neue Veranstaltungen bekommen ein zufälliges Bild aus dem FileBird-Ordner „%1$s“. Bilder im Ordner: %2$d.', 'hbaes-fcs-judo' ), $this->bilder->pfad(), $anzahl ) );
						?>
					</p>
					<p class="description"><?php esc_html_e( 'Du kannst eigene Bilder in den Ordner legen oder Bilder daraus entfernen. Einmal gewählte Bilder ändern sich nicht mehr.', 'hbaes-fcs-judo' ); ?></p>
					<p><button type="submit" class="button" name="schritt" value="bilder" <?php disabled( ! $filebird || ! $this->bilder->mitgeliefert() ); ?>><?php esc_html_e( 'Mitgelieferte Bilder in die Mediathek laden', 'hbaes-fcs-judo' ); ?></button></p>
				</div>

				<div class="hbaes-fcsjudo-karte">
					<h2><?php esc_html_e( 'Verwaiste Veranstaltungsorte', 'hbaes-fcs-judo' ); ?></h2>
					<p><?php esc_html_e( 'Ändert sich die Adresse eines Turniers, entsteht oft ein neuer Veranstaltungsort und der alte bleibt übrig. Hier stehen Orte, die ein Turnier verwendet hat und die jetzt zu keiner Veranstaltung mehr gehören, auch nicht im Papierkorb.', 'hbaes-fcs-judo' ); ?></p>
					<?php if ( ! $waisen ) : ?>
						<p><strong><?php esc_html_e( 'Zurzeit gibt es keine.', 'hbaes-fcs-judo' ); ?></strong></p>
					<?php else : ?>
						<ul>
							<?php foreach ( $waisen as $id => $ort ) : ?>
								<li>
									<label><input type="checkbox" name="orte[]" value="<?php echo (int) $id; ?>"> <strong><?php echo esc_html( $ort['name'] ); ?></strong> <?php echo esc_html( $ort['adresse'] ); ?></label>
									<?php if ( ! $ort['angelegt'] ) : ?>
										<em><?php esc_html_e( '(vielleicht von Hand angelegt)', 'hbaes-fcs-judo' ); ?></em>
									<?php endif; ?>
									<?php if ( current_user_can( 'edit_post', $id ) ) : ?>
										<a href="<?php echo esc_url( (string) get_edit_post_link( $id ) ); ?>"><?php esc_html_e( 'Ansehen', 'hbaes-fcs-judo' ); ?></a>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
						<p><button type="submit" class="button" name="schritt" value="orte"><?php esc_html_e( 'Ausgewählte Orte in den Papierkorb', 'hbaes-fcs-judo' ); ?></button></p>
						<p class="description"><?php esc_html_e( 'Aus dem Papierkorb von Events Manager kannst du sie wiederherstellen.', 'hbaes-fcs-judo' ); ?></p>
					<?php endif; ?>
				</div>

				<div class="hbaes-fcsjudo-karte">
					<h2><?php esc_html_e( 'Veranstaltungen entfernen', 'hbaes-fcs-judo' ); ?></h2>
					<p><?php esc_html_e( 'Nach dem Ausschalten bleiben übertragene Veranstaltungen stehen, werden aber nicht mehr aktualisiert. Hier legst du sie alle in den Papierkorb. Turniere und Veranstaltungsorte bleiben.', 'hbaes-fcs-judo' ); ?></p>
					<p><button type="submit" class="button" name="schritt" value="entfernen" <?php disabled( ! $em || $e['aktiv'] ); ?>><?php esc_html_e( 'Übertragene Veranstaltungen in den Papierkorb', 'hbaes-fcs-judo' ); ?></button></p>
					<?php if ( $e['aktiv'] ) : ?>
						<p class="description"><?php esc_html_e( 'Dazu zuerst den Abgleich ausschalten und speichern.', 'hbaes-fcs-judo' ); ?></p>
					<?php endif; ?>
				</div>
			</form>
		<?php
	}
}
