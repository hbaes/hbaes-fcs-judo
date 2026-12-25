<?php
/**
 * Backend-Seite „Einstellungen“.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo\Admin;

use Hbaes\FcsJudo\Einstellungen;
use Hbaes\FcsJudo\Frontend;
use Hbaes\FcsJudo\Ical;
use Hbaes\FcsJudo\Rechte;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trainerrollen, Namensformat und Sichtbarkeit der Ergebnisse.
 */
final class Einstellungsseite {

	public const AKTION   = 'hbaes_fcsjudo_einstellungen_speichern';
	public const TAB_MAIL = 'mails';

	/** Einstellungen im Tab „E-Mails“, alle übrigen gehören zu „Allgemein“. */
	private const FELDER_MAIL = array( 'mail_ergebnisse', 'mail_erinnerung', 'mail_vorab', 'vorab_tage' );

	/**
	 * Konstruktor.
	 *
	 * @param Einstellungen       $einstellungen       Einstellungen.
	 * @param Veranstaltungsseite $veranstaltungsseite Inhalt des Tabs „Veranstaltungen“.
	 */
	public function __construct(
		private readonly Einstellungen $einstellungen,
		private readonly Veranstaltungsseite $veranstaltungsseite
	) {
	}

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		add_action( 'admin_post_' . self::AKTION, array( $this, 'speichern' ) );
		$this->veranstaltungsseite->registrieren();
	}

	/**
	 * Speichert die Einstellungen (admin-post).
	 *
	 * @return never
	 */
	public function speichern(): never {
		if ( ! current_user_can( Rechte::VERWALTEN ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-fcs-judo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::AKTION );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Bereinigung in Einstellungen::bereinigen().
		$eingabe = isset( $_POST['einstellungen'] ) && is_array( $_POST['einstellungen'] ) ? (array) wp_unslash( $_POST['einstellungen'] ) : array();
		$mail    = isset( $_POST['tab'] ) && self::TAB_MAIL === $_POST['tab'];
		// Nur die Felder des Tabs übernehmen: Ein fehlendes Häkchen heißt „aus“, das darf den anderen Tab nicht treffen.
		$alle    = $this->einstellungen->alle();
		$felder  = array_flip( $mail ? self::FELDER_MAIL : array_diff( array_keys( Einstellungen::STANDARD ), self::FELDER_MAIL ) );
		$eingabe = array_merge( array_diff_key( $alle, $felder ), array_intersect_key( $eingabe, $felder ) );
		$this->einstellungen->speichern( $eingabe );
		Meldungen::weiterleiten( Menue::url( Menue::SEITE_EINSTELLUNGEN, $mail ? array( 'tab' => self::TAB_MAIL ) : array() ), __( 'Einstellungen gespeichert.', 'hbaes-fcs-judo' ) );
	}

	/**
	 * Gibt die Seite mit den Tabs „Allgemein“, „E-Mails“ und „Veranstaltungen“ aus.
	 *
	 * @return void
	 */
	public function anzeigen(): void {
		if ( ! current_user_can( Rechte::VERWALTEN ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-fcs-judo' ) );
		}
		$tabs = array(
			''                       => __( 'Allgemein', 'hbaes-fcs-judo' ),
			self::TAB_MAIL           => __( 'E-Mails', 'hbaes-fcs-judo' ),
			Veranstaltungsseite::TAB => __( 'Veranstaltungen', 'hbaes-fcs-judo' ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Auswahl des Tabs.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$tab = isset( $tabs[ $tab ] ) ? $tab : '';
		?>
		<div class="wrap hbaes-fcsjudo-admin">
			<h1><?php esc_html_e( 'FCS Judo – Einstellungen', 'hbaes-fcs-judo' ); ?></h1>
			<?php Meldungen::anzeigen(); ?>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $slug => $name ) : ?>
					<a href="<?php echo esc_url( Menue::url( Menue::SEITE_EINSTELLUNGEN, '' === $slug ? array() : array( 'tab' => $slug ) ) ); ?>" class="nav-tab <?php echo $slug === $tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $name ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( Veranstaltungsseite::TAB === $tab ) {
				$this->veranstaltungsseite->inhalt();
			} elseif ( self::TAB_MAIL === $tab ) {
				$this->mails();
			} else {
				$this->allgemein();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Tab „E-Mails“.
	 *
	 * @return void
	 */
	private function mails(): void {
		$e = $this->einstellungen->alle();
		?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::AKTION ); ?>">
				<input type="hidden" name="tab" value="<?php echo esc_attr( self::TAB_MAIL ); ?>">
				<?php wp_nonce_field( self::AKTION ); ?>
				<div class="hbaes-fcsjudo-karte">
					<h2><?php esc_html_e( 'E-Mails', 'hbaes-fcs-judo' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'An Pressewarte', 'hbaes-fcs-judo' ); ?></th>
							<td>
								<p><label><input type="checkbox" name="einstellungen[mail_vorab]" value="1" <?php checked( ! empty( $e['mail_vorab'] ) ); ?>> <?php esc_html_e( 'Vor dem Turnier: gemeldete Judoka und Kontaktdaten der Eltern vor Ort (Fotos)', 'hbaes-fcs-judo' ); ?></label></p>
								<p><label><input type="number" name="einstellungen[vorab_tage]" value="<?php echo (int) $e['vorab_tage']; ?>" min="1" max="<?php echo (int) Einstellungen::MAX_VORAB_TAGE; ?>" class="small-text"> <?php esc_html_e( 'Tage vorher', 'hbaes-fcs-judo' ); ?></label></p>
								<p><label><input type="checkbox" name="einstellungen[mail_ergebnisse]" value="1" <?php checked( ! empty( $e['mail_ergebnisse'] ) ); ?>> <?php esc_html_e( 'Nach dem Abschluss: Ergebnisse', 'hbaes-fcs-judo' ); ?></label></p>
								<p class="description"><?php esc_html_e( 'Empfänger sind alle Benutzer mit der Rolle „FCS Judo: Pressewart“. Die E-Mails enthalten volle Namen der Judoka, bitte die Eltern über die Weitergabe ihrer Kontaktdaten informieren.', 'hbaes-fcs-judo' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'An Trainer', 'hbaes-fcs-judo' ); ?></th>
							<td><label><input type="checkbox" name="einstellungen[mail_erinnerung]" value="1" <?php checked( ! empty( $e['mail_erinnerung'] ) ); ?>> <?php esc_html_e( 'Tägliche Erinnerung, wenn 24 Stunden nach einem Turnier Ergebnisse fehlen', 'hbaes-fcs-judo' ); ?></label></td>
						</tr>
					</table>
				</div>
				<?php submit_button(); ?>
			</form>
		<?php
	}

	/**
	 * Tab „Allgemein“.
	 *
	 * @return void
	 */
	private function allgemein(): void {
		$e      = $this->einstellungen->alle();
		$rollen = wp_roles()->get_names();
		asort( $rollen, SORT_NATURAL | SORT_FLAG_CASE );
		$maps_em = Einstellungen::maps_schluessel_events_manager();
		$formate = array(
			'vorname_initial' => __( 'Vorname und Initial des Nachnamens (Anna M.)', 'hbaes-fcs-judo' ),
			'vorname'         => __( 'Nur Vorname (Anna)', 'hbaes-fcs-judo' ),
			'voll'            => __( 'Vor- und Nachname (Anna Muster)', 'hbaes-fcs-judo' ),
		);
		?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::AKTION ); ?>">
				<?php wp_nonce_field( self::AKTION ); ?>
				<div class="hbaes-fcsjudo-karte">
					<h2><?php esc_html_e( 'Trainer', 'hbaes-fcs-judo' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Benutzer mit einer dieser Rollen stehen bei den Turnieren als Trainer zur Auswahl. Angezeigt wird nur der Vorname.', 'hbaes-fcs-judo' ); ?></p>
					<select name="einstellungen[trainer_rollen][]" multiple size="12" class="hbaes-fcsjudo-rollen" aria-label="<?php esc_attr_e( 'Trainerrollen', 'hbaes-fcs-judo' ); ?>">
						<?php foreach ( $rollen as $slug => $name ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( in_array( $slug, (array) $e['trainer_rollen'], true ) ); ?>><?php echo esc_html( translate_user_role( $name ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Mehrfachauswahl mit Strg bzw. Cmd.', 'hbaes-fcs-judo' ); ?></p>
				</div>

				<div class="hbaes-fcsjudo-karte">
					<h2><?php esc_html_e( 'Website', 'hbaes-fcs-judo' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Ergebnisse', 'hbaes-fcs-judo' ); ?></th>
							<td><label><input type="checkbox" name="einstellungen[ergebnisse_oeffentlich]" value="1" <?php checked( ! empty( $e['ergebnisse_oeffentlich'] ) ); ?>> <?php esc_html_e( 'Ergebnisse auch für Besucher ohne Anmeldung anzeigen', 'hbaes-fcs-judo' ); ?></label>
							<p class="description"><?php esc_html_e( 'Bei Minderjährigen vorher die Einwilligung der Eltern klären.', 'hbaes-fcs-judo' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fcsjudo-namensformat"><?php esc_html_e( 'Namen der Judoka', 'hbaes-fcs-judo' ); ?></label></th>
							<td><select id="fcsjudo-namensformat" name="einstellungen[namensformat]">
								<?php foreach ( $formate as $wert => $text ) : ?>
									<option value="<?php echo esc_attr( $wert ); ?>" <?php selected( $e['namensformat'], $wert ); ?>><?php echo esc_html( $text ); ?></option>
								<?php endforeach; ?>
							</select></td>
						</tr>
						<tr>
							<th scope="row"><label for="fcsjudo-ical"><?php esc_html_e( 'Kalender-Abo (iCal)', 'hbaes-fcs-judo' ); ?></label></th>
							<td><input type="url" id="fcsjudo-ical" class="large-text code" readonly value="<?php echo esc_url( Ical::url() ); ?>">
							<p class="description"><?php esc_html_e( 'Öffentliche Adresse für Kalender-Apps, z. B. in Google Kalender unter „Per URL“. Enthält nur Titel, Termin, Ort und Absagen, keine Namen.', 'hbaes-fcs-judo' ); ?></p></td>
						</tr>
					</table>
					<p>
						<?php
						printf(
							/* translators: 1: Blockname, 2: Shortcode */
							esc_html__( 'Einbinden über den Block „%1$s“ oder den Shortcode %2$s.', 'hbaes-fcs-judo' ),
							esc_html__( 'FCS Judo Turnierkalender', 'hbaes-fcs-judo' ),
							'<code>[' . esc_html( Frontend::SHORTCODE ) . ' ansicht="liste|monat" zeitraum="kommende|vergangene|alle" anzahl="10" art="…"]</code>'
						);
						?>
					</p>
				</div>

				<div class="hbaes-fcsjudo-karte">
					<h2><?php esc_html_e( 'Google Maps', 'hbaes-fcs-judo' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="fcsjudo-maps"><?php esc_html_e( 'API-Schlüssel', 'hbaes-fcs-judo' ); ?></label></th>
							<td><input type="text" id="fcsjudo-maps" name="einstellungen[maps_schluessel]" value="<?php echo esc_attr( (string) $e['maps_schluessel'] ); ?>" maxlength="100" class="regular-text code" autocomplete="off" spellcheck="false">
							<p class="description">
								<?php
								if ( '' !== $e['maps_schluessel'] ) {
									esc_html_e( 'Der eigene Schlüssel wird verwendet. Leer lassen, um den Schlüssel aus Events Manager zu übernehmen.', 'hbaes-fcs-judo' );
								} elseif ( '' !== $maps_em ) {
									/* translators: %s: letzte vier Zeichen des Schlüssels */
									echo esc_html( sprintf( __( 'Leer: Der Schlüssel aus Events Manager wird automatisch übernommen (endet auf „%s“).', 'hbaes-fcs-judo' ), substr( $maps_em, -4 ) ) );
								} else {
									esc_html_e( 'Kein Schlüssel vorhanden, auch nicht in Events Manager. Die Adresssuche beim Turnier ist deshalb ausgeblendet.', 'hbaes-fcs-judo' );
								}
								?>
							</p>
							<p class="description"><?php esc_html_e( 'Für die Adresssuche beim Turnier. Im Google-Projekt müssen „Maps JavaScript API“ und „Places API (New)“ oder die ältere „Places API“ aktiv sein. Der Schlüssel ist im Browser sichtbar, bitte bei Google auf die Adresse dieser Website beschränken.', 'hbaes-fcs-judo' ); ?></p></td>
						</tr>
					</table>
				</div>

				<div class="hbaes-fcsjudo-karte">
					<h2><?php esc_html_e( 'Rollen und Rechte', 'hbaes-fcs-judo' ); ?></h2>
					<p><?php esc_html_e( 'Das Plugin bringt drei Rollen mit, die du Benutzern geben kannst, auch zusätzlich zu anderen Rollen:', 'hbaes-fcs-judo' ); ?></p>
					<ul class="hbaes-fcsjudo-details">
						<li><?php esc_html_e( 'FCS Judo: Trainer – Turniere, Judoka und Ergebnisse bearbeiten', 'hbaes-fcs-judo' ); ?></li>
						<li><?php esc_html_e( 'FCS Judo: Pressewart – Turnierkalender, Eltern vor Ort (Fotos) und Auswertung sehen, E-Mails vor und nach dem Turnier', 'hbaes-fcs-judo' ); ?></li>
						<li><?php esc_html_e( 'FCS Judo: Admin – wie Trainer, dazu diese Einstellungen', 'hbaes-fcs-judo' ); ?></li>
					</ul>
					<p>
						<?php
						printf(
							/* translators: 1: Recht bearbeiten, 2: Recht lesen, 3: Recht verwalten */
							esc_html__( 'Für andere Rollen lassen sich die Rechte %1$s, %2$s und %3$s mit dem Plugin Members vergeben. Administratoren haben alle.', 'hbaes-fcs-judo' ),
							'<code>' . esc_html( Rechte::BEARBEITEN ) . '</code>',
							'<code>' . esc_html( Rechte::LESEN ) . '</code>',
							'<code>' . esc_html( Rechte::VERWALTEN ) . '</code>'
						);
						?>
					</p>
				</div>
				<?php submit_button(); ?>
			</form>
		<?php
	}
}
