<?php
/**
 * Backend-Seite „Turnier bearbeiten“ mit den Tabs Turnier (Schritt 1) und Ergebnisse (Schritt 2).
 *
 * @package HbaesFcsTurnierkalender
 */

namespace Hbaes\FcsTurnierkalender\Admin;

use Hbaes\FcsTurnierkalender\Ergebnisse;
use Hbaes\FcsTurnierkalender\Judoka;
use Hbaes\FcsTurnierkalender\Rechte;
use Hbaes\FcsTurnierkalender\Trainer;
use Hbaes\FcsTurnierkalender\Turniere;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Formulare und admin-post-Aktionen für Turniere und Ergebnisse.
 */
final class Turnierseite {

	public const AKTION_SPEICHERN  = 'hbaes_fcstk_turnier_speichern';
	public const AKTION_ERGEBNISSE = 'hbaes_fcstk_ergebnisse_speichern';
	public const AKTION_LOESCHEN   = 'hbaes_fcstk_turnier_loeschen';

	/** Leere Zusatzzeilen in den Wiederholungsfeldern (ohne JavaScript nutzbar). */
	private const LEERE_ZEILEN = 2;

	/**
	 * Konstruktor.
	 *
	 * @param Turniere   $turniere   Turniere.
	 * @param Trainer    $trainer    Trainerauswahl.
	 * @param Judoka     $judoka     Judoka.
	 * @param Ergebnisse $ergebnisse Ergebnisse.
	 */
	public function __construct(
		private readonly Turniere $turniere,
		private readonly Trainer $trainer,
		private readonly Judoka $judoka,
		private readonly Ergebnisse $ergebnisse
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
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-fcs-turnierkalender' ), '', array( 'response' => 403 ) );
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
		do_action( 'hbaes_fcstk_turnier_gespeichert', $ergebnis, 0 === $id );

		Meldungen::weiterleiten(
			Menue::url( Menue::SEITE_TURNIER, array( 'id' => $ergebnis ) ),
			0 === $id
				? __( 'Turnier angelegt. Teilnehmer und Ergebnisse erfasst du im Tab „Ergebnisse“.', 'hbaes-fcs-turnierkalender' )
				: __( 'Turnier gespeichert.', 'hbaes-fcs-turnierkalender' )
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
			Meldungen::weiterleiten( Menue::url( Menue::SEITE_UEBERSICHT ), __( 'Das Turnier gibt es nicht.', 'hbaes-fcs-turnierkalender' ), false );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Bereinigung in Ergebnisse::setzen().
		$zeilen = isset( $_POST['teilnahmen'] ) && is_array( $_POST['teilnahmen'] ) ? array_values( (array) wp_unslash( $_POST['teilnahmen'] ) ) : array();
		$anzahl = $this->ergebnisse->setzen( $id, array_filter( $zeilen, 'is_array' ) );

		if ( ! empty( $_POST['abschliessen'] ) && 'abgeschlossen' !== $turnier['status'] ) {
			$turnier['status'] = 'abgeschlossen';
			$this->turniere->speichern( $id, $turnier );
		}

		/**
		 * Nach dem Speichern der Ergebnisse eines Turniers.
		 *
		 * @param int $turnier_id Turnier.
		 * @param int $anzahl     Anzahl Teilnahmen.
		 */
		do_action( 'hbaes_fcstk_ergebnisse_gespeichert', $id, $anzahl );

		Meldungen::weiterleiten(
			Menue::url(
				Menue::SEITE_TURNIER,
				array(
					'id'  => $id,
					'tab' => 'ergebnisse',
				)
			),
			/* translators: %d: Anzahl Teilnehmer */
			sprintf( _n( 'Ergebnisse gespeichert (%d Teilnehmer).', 'Ergebnisse gespeichert (%d Teilnehmer).', $anzahl, 'hbaes-fcs-turnierkalender' ), $anzahl )
		);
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
			$ok ? __( 'Turnier gelöscht.', 'hbaes-fcs-turnierkalender' ) : __( 'Das Turnier konnte nicht gelöscht werden.', 'hbaes-fcs-turnierkalender' ),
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
			wp_die( esc_html__( 'Das Turnier gibt es nicht.', 'hbaes-fcs-turnierkalender' ) );
		}
		if ( ! $turnier ) {
			$tab = 'turnier';
		}
		?>
		<div class="wrap hbaes-fcstk-admin">
			<h1 class="wp-heading-inline">
				<?php echo $turnier ? esc_html( $turnier['titel'] ) : esc_html__( 'Neues Turnier', 'hbaes-fcs-turnierkalender' ); ?>
			</h1>
			<a href="<?php echo esc_url( Menue::url( Menue::SEITE_UEBERSICHT ) ); ?>" class="page-title-action"><?php esc_html_e( 'Zur Übersicht', 'hbaes-fcs-turnierkalender' ); ?></a>
			<hr class="wp-header-end">
			<?php Meldungen::anzeigen(); ?>
			<?php if ( $turnier ) : ?>
				<nav class="nav-tab-wrapper">
					<a href="<?php echo esc_url( Menue::url( Menue::SEITE_TURNIER, array( 'id' => $id ) ) ); ?>" class="nav-tab <?php echo 'turnier' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( '1. Turnier', 'hbaes-fcs-turnierkalender' ); ?></a>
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
								" class="nav-tab <?php echo 'ergebnisse' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( '2. Teilnehmer & Ergebnisse', 'hbaes-fcs-turnierkalender' ); ?></a>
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
				$auswahl[ $bid ] = sprintf( __( '%s (nicht mehr in Trainerrolle)', 'hbaes-fcs-turnierkalender' ), Trainer::vorname( $bid ) );
			}
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::AKTION_SPEICHERN ); ?>">
			<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( self::AKTION_SPEICHERN ); ?>

			<div class="hbaes-fcstk-karte">
				<h2><?php esc_html_e( 'Turnier', 'hbaes-fcs-turnierkalender' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="fcstk-titel"><?php esc_html_e( 'Turnier', 'hbaes-fcs-turnierkalender' ); ?> *</label></th>
						<td><input type="text" id="fcstk-titel" name="turnier[titel]" value="<?php echo esc_attr( $t['titel'] ); ?>" class="regular-text" required maxlength="200" placeholder="<?php esc_attr_e( 'z. B. Bezirkseinzelmeisterschaft U13', 'hbaes-fcs-turnierkalender' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="fcstk-beginn"><?php esc_html_e( 'Wann', 'hbaes-fcs-turnierkalender' ); ?> *</label></th>
						<td>
							<input type="date" id="fcstk-beginn" name="turnier[beginn]" value="<?php echo esc_attr( $t['beginn'] ); ?>" required>
							<label for="fcstk-ende"><?php esc_html_e( 'bis', 'hbaes-fcs-turnierkalender' ); ?></label>
							<input type="date" id="fcstk-ende" name="turnier[ende]" value="<?php echo esc_attr( (string) $t['ende'] ); ?>">
							<label for="fcstk-uhrzeit"><?php esc_html_e( 'Beginn', 'hbaes-fcs-turnierkalender' ); ?></label>
							<input type="time" id="fcstk-uhrzeit" name="turnier[uhrzeit]" value="<?php echo esc_attr( $t['uhrzeit'] ); ?>">
							<p class="description"><?php esc_html_e( 'Enddatum nur bei mehrtägigen Turnieren.', 'hbaes-fcs-turnierkalender' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fcstk-ort"><?php esc_html_e( 'Wo', 'hbaes-fcs-turnierkalender' ); ?></label></th>
						<td>
							<input type="text" id="fcstk-ort" name="turnier[ort]" value="<?php echo esc_attr( $t['ort'] ); ?>" class="regular-text" maxlength="200" placeholder="<?php esc_attr_e( 'Ort / Halle', 'hbaes-fcs-turnierkalender' ); ?>"><br>
							<input type="text" name="turnier[adresse]" value="<?php echo esc_attr( $t['adresse'] ); ?>" class="regular-text" maxlength="255" placeholder="<?php esc_attr_e( 'Adresse (optional)', 'hbaes-fcs-turnierkalender' ); ?>" aria-label="<?php esc_attr_e( 'Adresse', 'hbaes-fcs-turnierkalender' ); ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fcstk-veranstalter"><?php esc_html_e( 'Ausrichter', 'hbaes-fcs-turnierkalender' ); ?></label></th>
						<td><input type="text" id="fcstk-veranstalter" name="turnier[veranstalter]" value="<?php echo esc_attr( $t['veranstalter'] ); ?>" class="regular-text" maxlength="200"></td>
					</tr>
					<tr>
						<th scope="row"><label for="fcstk-link"><?php esc_html_e( 'Ausschreibung (Link)', 'hbaes-fcs-turnierkalender' ); ?></label></th>
						<td><input type="url" id="fcstk-link" name="turnier[link]" value="<?php echo esc_attr( $t['link'] ); ?>" class="regular-text" maxlength="255" placeholder="https://"></td>
					</tr>
					<tr>
						<th scope="row"><label for="fcstk-status"><?php esc_html_e( 'Status', 'hbaes-fcs-turnierkalender' ); ?></label></th>
						<td>
							<select id="fcstk-status" name="turnier[status]">
								<?php foreach ( Turniere::STATUS as $status ) : ?>
									<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $t['status'], $status ); ?>><?php echo esc_html( Turniere::status_text( $status ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fcstk-notiz"><?php esc_html_e( 'Interne Notiz', 'hbaes-fcs-turnierkalender' ); ?></label></th>
						<td><textarea id="fcstk-notiz" name="turnier[notiz]" rows="3" class="large-text"><?php echo esc_textarea( (string) $t['notiz'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Wird nicht auf der Website angezeigt (z. B. Abfahrt, Meldeschluss, Startgeld).', 'hbaes-fcs-turnierkalender' ); ?></p></td>
					</tr>
				</table>
			</div>

			<div class="hbaes-fcstk-karte">
				<h2><?php esc_html_e( 'Trainer', 'hbaes-fcs-turnierkalender' ); ?></h2>
				<?php if ( ! $auswahl ) : ?>
					<p>
						<?php esc_html_e( 'Es sind keine Trainer verfügbar.', 'hbaes-fcs-turnierkalender' ); ?>
						<?php if ( current_user_can( Rechte::VERWALTEN ) ) : ?>
							<a href="<?php echo esc_url( Menue::url( Menue::SEITE_EINSTELLUNGEN ) ); ?>"><?php esc_html_e( 'Trainerrolle in den Einstellungen festlegen', 'hbaes-fcs-turnierkalender' ); ?></a>
						<?php endif; ?>
					</p>
				<?php else : ?>
					<fieldset class="hbaes-fcstk-trainer">
						<legend class="screen-reader-text"><?php esc_html_e( 'Trainer', 'hbaes-fcs-turnierkalender' ); ?></legend>
						<?php foreach ( $auswahl as $bid => $vorname ) : ?>
							<label><input type="checkbox" name="trainer[]" value="<?php echo (int) $bid; ?>" <?php checked( in_array( (int) $bid, $gewaehlt, true ) ); ?>> <?php echo esc_html( $vorname ); ?></label>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Angezeigt wird nur der Vorname.', 'hbaes-fcs-turnierkalender' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="hbaes-fcstk-karte">
				<h2><?php esc_html_e( 'Fotos – Eltern als Ansprechpartner für den Pressewart', 'hbaes-fcs-turnierkalender' ); ?></h2>
				<table class="widefat hbaes-fcstk-wiederholung">
					<thead><tr>
						<th><?php esc_html_e( 'Name', 'hbaes-fcs-turnierkalender' ); ?></th>
						<th><?php esc_html_e( 'Telefon', 'hbaes-fcs-turnierkalender' ); ?></th>
						<th><?php esc_html_e( 'E-Mail', 'hbaes-fcs-turnierkalender' ); ?></th>
						<th><?php esc_html_e( 'Notiz', 'hbaes-fcs-turnierkalender' ); ?></th>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Entfernen', 'hbaes-fcs-turnierkalender' ); ?></span></th>
					</tr></thead>
					<tbody id="hbaes-fcstk-fotoeltern">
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
				<template id="hbaes-fcstk-fotoeltern-vorlage"><?php $this->fotoeltern_zeile( '__i__', array() ); ?></template>
				<p><button type="button" class="button" data-hbaes-fcstk-zeile="hbaes-fcstk-fotoeltern"><?php esc_html_e( 'Weitere Person', 'hbaes-fcs-turnierkalender' ); ?></button></p>
				<p class="description"><?php esc_html_e( 'Kontaktdaten sehen nur angemeldete Benutzer mit Leserecht für den Turnierkalender, auf der Website erscheinen sie nicht öffentlich.', 'hbaes-fcs-turnierkalender' ); ?></p>
			</div>

			<?php submit_button( $id ? __( 'Turnier speichern', 'hbaes-fcs-turnierkalender' ) : __( 'Turnier anlegen', 'hbaes-fcs-turnierkalender' ) ); ?>
		</form>
		<?php if ( $id ) : ?>
			<p><a class="hbaes-fcstk-loeschen button-link-delete" href="<?php echo esc_url( self::loeschen_url( $id ) ); ?>"><?php esc_html_e( 'Turnier löschen', 'hbaes-fcs-turnierkalender' ); ?></a></p>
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
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[name]" value="<?php echo esc_attr( (string) ( $f['name'] ?? '' ) ); ?>" maxlength="150" aria-label="<?php esc_attr_e( 'Name', 'hbaes-fcs-turnierkalender' ); ?>"></td>
			<td><input type="tel" name="<?php echo esc_attr( $name ); ?>[telefon]" value="<?php echo esc_attr( (string) ( $f['telefon'] ?? '' ) ); ?>" maxlength="50" aria-label="<?php esc_attr_e( 'Telefon', 'hbaes-fcs-turnierkalender' ); ?>"></td>
			<td><input type="email" name="<?php echo esc_attr( $name ); ?>[email]" value="<?php echo esc_attr( (string) ( $f['email'] ?? '' ) ); ?>" maxlength="150" aria-label="<?php esc_attr_e( 'E-Mail', 'hbaes-fcs-turnierkalender' ); ?>"></td>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[notiz]" value="<?php echo esc_attr( (string) ( $f['notiz'] ?? '' ) ); ?>" maxlength="255" aria-label="<?php esc_attr_e( 'Notiz', 'hbaes-fcs-turnierkalender' ); ?>"></td>
			<td><button type="button" class="button-link hbaes-fcstk-zeile-entfernen" aria-label="<?php esc_attr_e( 'Zeile entfernen', 'hbaes-fcs-turnierkalender' ); ?>">&times;</button></td>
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
		$id         = (int) $turnier['id'];
		$teilnahmen = $this->ergebnisse->teilnahmen( $id );
		$optionen   = array();
		foreach ( $this->judoka->liste( true ) as $j ) {
			$optionen[ $j['id'] ] = $j;
		}
		// Inaktive Judoka mit Ergebnis in diesem Turnier bleiben wählbar.
		foreach ( $teilnahmen as $z ) {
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
		<?php if ( ! $optionen ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php esc_html_e( 'Es gibt noch keine Judoka.', 'hbaes-fcs-turnierkalender' ); ?>
				<a href="<?php echo esc_url( Menue::url( Menue::SEITE_JUDOKA ) ); ?>"><?php esc_html_e( 'Judoka anlegen', 'hbaes-fcs-turnierkalender' ); ?></a>
			</p></div>
			<?php
			return;
		endif;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::AKTION_ERGEBNISSE ); ?>">
			<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( self::AKTION_ERGEBNISSE ); ?>
			<div class="hbaes-fcstk-karte">
				<p class="description"><?php esc_html_e( 'Teilnehmer kannst du schon vor dem Turnier eintragen (Meldung) und die Platzierungen danach ergänzen. Platz leer = ohne Platzierung. Im Judo gibt es meist zwei dritte Plätze.', 'hbaes-fcs-turnierkalender' ); ?></p>
				<table class="widefat hbaes-fcstk-wiederholung hbaes-fcstk-ergebnistabelle">
					<thead><tr>
						<th><?php esc_html_e( 'Judoka', 'hbaes-fcs-turnierkalender' ); ?></th>
						<th><?php esc_html_e( 'Altersklasse', 'hbaes-fcs-turnierkalender' ); ?></th>
						<th><?php esc_html_e( 'Gewichtsklasse', 'hbaes-fcs-turnierkalender' ); ?></th>
						<th><?php esc_html_e( 'Platz', 'hbaes-fcs-turnierkalender' ); ?></th>
						<th><?php esc_html_e( 'Siege', 'hbaes-fcs-turnierkalender' ); ?></th>
						<th><?php esc_html_e( 'Niederl.', 'hbaes-fcs-turnierkalender' ); ?></th>
						<th><?php esc_html_e( 'Bemerkung', 'hbaes-fcs-turnierkalender' ); ?></th>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Entfernen', 'hbaes-fcs-turnierkalender' ); ?></span></th>
					</tr></thead>
					<tbody id="hbaes-fcstk-teilnahmen">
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
				<template id="hbaes-fcstk-teilnahmen-vorlage"><?php $this->teilnahme_zeile( '__i__', array(), $optionen ); ?></template>
				<datalist id="hbaes-fcstk-altersklassen">
					<?php foreach ( array( 'U9', 'U11', 'U13', 'U15', 'U18', 'U21', 'Männer', 'Frauen', 'Ü30' ) as $klasse ) : ?>
						<option value="<?php echo esc_attr( $klasse ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
				<p>
					<button type="button" class="button" data-hbaes-fcstk-zeile="hbaes-fcstk-teilnahmen"><?php esc_html_e( 'Weiterer Teilnehmer', 'hbaes-fcs-turnierkalender' ); ?></button>
					<a href="<?php echo esc_url( Menue::url( Menue::SEITE_JUDOKA ) ); ?>"><?php esc_html_e( 'Judoka-Liste bearbeiten', 'hbaes-fcs-turnierkalender' ); ?></a>
				</p>
				<?php if ( 'abgeschlossen' !== $turnier['status'] ) : ?>
					<p><label><input type="checkbox" name="abschliessen" value="1" <?php checked( $turnier['beginn'] < wp_date( 'Y-m-d' ) ); ?>> <?php esc_html_e( 'Turnier als abgeschlossen markieren', 'hbaes-fcs-turnierkalender' ); ?></label></p>
				<?php endif; ?>
			</div>
			<?php submit_button( __( 'Ergebnisse speichern', 'hbaes-fcs-turnierkalender' ) ); ?>
		</form>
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
		$jid   = (int) ( $z['judoka_id'] ?? 0 );
		$platz = (int) ( $z['platz'] ?? 0 );
		?>
		<tr>
			<td>
				<select name="<?php echo esc_attr( $name ); ?>[judoka_id]" aria-label="<?php esc_attr_e( 'Judoka', 'hbaes-fcs-turnierkalender' ); ?>">
					<option value="0">—</option>
					<?php foreach ( $optionen as $j ) : ?>
						<option value="<?php echo (int) $j['id']; ?>" <?php selected( $jid, (int) $j['id'] ); ?>>
							<?php echo esc_html( $j['nachname'] . ', ' . $j['vorname'] . ( (int) $j['jahrgang'] > 0 ? ' (' . (int) $j['jahrgang'] . ')' : '' ) ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</td>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[altersklasse]" value="<?php echo esc_attr( (string) ( $z['altersklasse'] ?? '' ) ); ?>" maxlength="30" size="6" placeholder="U13" list="hbaes-fcstk-altersklassen" aria-label="<?php esc_attr_e( 'Altersklasse', 'hbaes-fcs-turnierkalender' ); ?>"></td>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[gewichtsklasse]" value="<?php echo esc_attr( (string) ( $z['gewichtsklasse'] ?? '' ) ); ?>" maxlength="30" size="6" placeholder="-40 kg" aria-label="<?php esc_attr_e( 'Gewichtsklasse', 'hbaes-fcs-turnierkalender' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name ); ?>[platz]" value="<?php echo $platz > 0 ? (int) $platz : ''; ?>" min="0" max="<?php echo (int) Ergebnisse::MAX_PLATZ; ?>" class="small-text" aria-label="<?php esc_attr_e( 'Platz', 'hbaes-fcs-turnierkalender' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name ); ?>[siege]" value="<?php echo ! empty( $z['siege'] ) ? (int) $z['siege'] : ''; ?>" min="0" max="99" class="small-text" aria-label="<?php esc_attr_e( 'Siege', 'hbaes-fcs-turnierkalender' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name ); ?>[niederlagen]" value="<?php echo ! empty( $z['niederlagen'] ) ? (int) $z['niederlagen'] : ''; ?>" min="0" max="99" class="small-text" aria-label="<?php esc_attr_e( 'Niederlagen', 'hbaes-fcs-turnierkalender' ); ?>"></td>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[bemerkung]" value="<?php echo esc_attr( (string) ( $z['bemerkung'] ?? '' ) ); ?>" maxlength="255" aria-label="<?php esc_attr_e( 'Bemerkung', 'hbaes-fcs-turnierkalender' ); ?>"></td>
			<td><button type="button" class="button-link hbaes-fcstk-zeile-entfernen" aria-label="<?php esc_attr_e( 'Zeile entfernen', 'hbaes-fcs-turnierkalender' ); ?>">&times;</button></td>
		</tr>
		<?php
	}
}
