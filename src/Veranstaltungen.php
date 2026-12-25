<?php
/**
 * Überträgt Turniere als Veranstaltungen in das Plugin Events Manager.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

use EM_Event;
use EM_Location;
use WP_Error;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abgleich nur in eine Richtung: Turnier → Veranstaltung. Es werden nur Angaben übertragen, die auch der
 * Turnierkalender der Website öffentlich zeigt, aber keine Namen (Trainer, Eltern, Judoka) und keine Notizen.
 */
final class Veranstaltungen {

	/** Eigene Option, damit das Speichern der allgemeinen Einstellungen diese Werte nicht zurücksetzt. */
	public const OPTION = 'hbaes_fcsjudo_veranstaltungen';

	/** Metafeld an der Veranstaltung: ID des Turniers. */
	public const META = '_hbaes_fcsjudo_turnier_id';

	/** Metafeld an der Veranstaltung: Prüfsumme des übertragenen Textes (erkennt Änderungen von Hand). */
	public const META_TEXT = '_hbaes_fcsjudo_text';

	/** Metafeld am Veranstaltungsort: ID des Turniers, für das ihn das Plugin angelegt hat. */
	public const META_ORT = '_hbaes_fcsjudo_ort';

	/** Kategorie, wenn keine ausgewählt ist. */
	public const KATEGORIE = 'Judo';

	/** Schlagwörter, die jede Veranstaltung bekommt. */
	public const SCHLAGWOERTER = array( 'Judo', 'Turnier' );

	/** Standardwerte. „kategorie“ = Term-ID, 0 = Kategorie „Judo“. */
	public const STANDARD = array(
		'aktiv'     => false,
		'kategorie' => 0,
		'ortsdaten' => true,
	);

	/**
	 * Konstruktor.
	 *
	 * @param Turniere      $turniere Turniere.
	 * @param Turnierbilder $bilder   Beitragsbilder.
	 * @param Ortsdaten     $ortsdaten Öffentliche Daten zu Veranstaltungsorten.
	 */
	public function __construct(
		private readonly Turniere $turniere,
		private readonly Turnierbilder $bilder,
		private readonly Ortsdaten $ortsdaten = new Ortsdaten()
	) {
	}

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		add_action( 'hbaes_fcsjudo_turnier_gespeichert', array( $this, 'bei_speichern' ) );
		add_action( 'hbaes_fcsjudo_turnier_geloescht', array( $this, 'bei_loeschen' ) );
		add_action( 'hbaes_fcsjudo_arten_umbenannt', array( $this, 'bei_umbenennung' ) );
		add_action( Ortsdaten::HOOK, array( $this, 'orte_ergaenzen' ) );
	}

	/**
	 * Ist Events Manager aktiv?
	 *
	 * @return bool
	 */
	public static function verfuegbar(): bool {
		return class_exists( 'EM_Event' ) && class_exists( 'EM_Location' ) && defined( 'EM_LOCATIONS_TABLE' );
	}

	/**
	 * Blendet Events Manager abgesagte Veranstaltungen in Listen und Kalender aus?
	 *
	 * Nur lesen: Die Einstellung gilt für alle Veranstaltungen der Website, das Plugin ändert sie nie.
	 *
	 * @return bool
	 */
	public static function absagen_ausgeblendet(): bool {
		return self::verfuegbar() && get_option( 'dbem_event_status_enabled' ) && ! get_option( 'dbem_events_include_status_cancelled' );
	}

	/**
	 * Einstellungen, ergänzt um Standardwerte.
	 *
	 * @return array{aktiv:bool, kategorie:int}
	 */
	public function einstellungen(): array {
		$wert = get_option( self::OPTION, array() );
		return self::bereinigen( array_merge( self::STANDARD, is_array( $wert ) ? $wert : array() ) );
	}

	/**
	 * Bereinigt Eingaben aus dem Formular.
	 *
	 * @param array<string, mixed> $eingabe Rohwerte.
	 * @return array{aktiv:bool, kategorie:int}
	 */
	public static function bereinigen( array $eingabe ): array {
		return array(
			'aktiv'     => ! empty( $eingabe['aktiv'] ),
			'kategorie' => absint( $eingabe['kategorie'] ?? 0 ),
			'ortsdaten' => ! empty( $eingabe['ortsdaten'] ),
		);
	}

	/**
	 * Speichert die Einstellungen.
	 *
	 * @param array<string, mixed> $eingabe Rohwerte.
	 * @return void
	 */
	public function einstellungen_speichern( array $eingabe ): void {
		update_option( self::OPTION, self::bereinigen( $eingabe ), false );
	}

	/**
	 * Ergänzt vorgemerkte Veranstaltungsorte um öffentliche Daten (Cron).
	 *
	 * @return int Anzahl ergänzter Orte.
	 */
	public function orte_ergaenzen(): int {
		if ( ! $this->aktiv() || ! $this->einstellungen()['ortsdaten'] ) {
			return 0;
		}
		return (int) $this->mit_rechten( fn() => $this->ortsdaten->lauf() );
	}

	/**
	 * Merkt einen Ort für den Hintergrundlauf vor, wenn das eingeschaltet ist.
	 *
	 * @param int $post_id Beitrags-ID des Veranstaltungsortes.
	 * @return void
	 */
	private function ort_vormerken( int $post_id ): void {
		if ( $this->einstellungen()['ortsdaten'] ) {
			$this->ortsdaten->vormerken( $post_id );
		}
	}

	/**
	 * Eingeschaltet und Events Manager vorhanden?
	 *
	 * @return bool
	 */
	public function aktiv(): bool {
		return $this->einstellungen()['aktiv'] && self::verfuegbar();
	}

	/**
	 * Turnier wurde im Backend gespeichert oder geschlossen.
	 *
	 * @param int $turnier_id Turnier.
	 * @return void
	 */
	public function bei_speichern( int $turnier_id ): void {
		if ( $this->aktiv() ) {
			$this->abgleichen( $turnier_id );
		}
	}

	/**
	 * Umbenannte Turnierarten auch in die Texte der Veranstaltungen übernehmen.
	 *
	 * @param string[] $arten Kürzel.
	 * @return void
	 */
	public function bei_umbenennung( array $arten ): void {
		if ( ! $this->aktiv() ) {
			return;
		}
		foreach ( $arten as $art ) {
			foreach ( $this->turniere->liste( array( 'art' => $art ) ) as $turnier ) {
				$this->abgleichen( (int) $turnier['id'] );
			}
		}
	}

	/**
	 * Turnier wurde gelöscht. Die Veranstaltung kommt auch bei ausgeschaltetem Abgleich in den Papierkorb, sonst
	 * bliebe sie ohne Turnier stehen.
	 *
	 * @param int $turnier_id Turnier.
	 * @return void
	 */
	public function bei_loeschen( int $turnier_id ): void {
		if ( self::verfuegbar() ) {
			$this->entfernen( $turnier_id );
		}
	}

	/**
	 * Gleicht alle Turniere ab. Ist der Bilderordner leer, werden zuerst die mitgelieferten Bilder geladen.
	 *
	 * @return array{abgeglichen:int, entfernt:int, fehler:string[]}
	 */
	public function alle_abgleichen(): array {
		$ergebnis = array(
			'abgeglichen' => 0,
			'entfernt'    => 0,
			'fehler'      => array(),
		);
		if ( Turnierbilder::verfuegbar() && ! $this->bilder->bilder() && $this->bilder->mitgeliefert() ) {
			$ergebnis['fehler'] = $this->bilder->importieren()['fehler'];
		}
		foreach ( $this->turniere->liste() as $turnier ) {
			$post_id = $this->abgleichen( (int) $turnier['id'] );
			if ( is_wp_error( $post_id ) ) {
				$ergebnis['fehler'][] = $turnier['titel'] . ': ' . $post_id->get_error_message();
			} elseif ( $post_id > 0 ) {
				++$ergebnis['abgeglichen'];
			} elseif ( -1 === $post_id ) {
				++$ergebnis['entfernt'];
			}
		}
		return $ergebnis;
	}

	/**
	 * Gleicht ein Turnier ab: Veranstaltung anlegen, ändern oder (ohne Teilnahme) in den Papierkorb legen.
	 *
	 * @param int $turnier_id Turnier.
	 * @return int|WP_Error Beitrags-ID, -1 = entfernt, 0 = nichts zu tun.
	 */
	public function abgleichen( int $turnier_id ): int|WP_Error {
		if ( ! self::verfuegbar() ) {
			return new WP_Error( 'events_manager', __( 'Das Plugin Events Manager ist nicht aktiv.', 'hbaes-fcs-judo' ) );
		}
		$turnier = $this->turniere->holen( $turnier_id );
		if ( ! $turnier ) {
			return new WP_Error( 'unbekannt', __( 'Das Turnier gibt es nicht.', 'hbaes-fcs-judo' ) );
		}
		if ( ! in_array( $turnier['status'], Turniere::OEFFENTLICH, true ) ) {
			return $this->entfernen( $turnier_id ) ? -1 : 0;
		}
		return $this->mit_rechten( fn() => $this->uebertragen( $turnier ) );
	}

	/**
	 * Legt die Veranstaltung eines Turniers in den Papierkorb.
	 *
	 * @param int $turnier_id Turnier.
	 * @return bool Wurde etwas entfernt?
	 */
	public function entfernen( int $turnier_id ): bool {
		$post_id = $this->veranstaltung( $turnier_id );
		if ( ! self::verfuegbar() || 0 === $post_id || 'trash' === get_post_status( $post_id ) ) {
			return false;
		}
		return (bool) $this->mit_rechten( static fn() => ( new EM_Event( $post_id, 'post_id' ) )->delete() );
	}

	/**
	 * Legt alle übertragenen Veranstaltungen in den Papierkorb.
	 *
	 * @return int Anzahl.
	 */
	public function alle_entfernen(): int {
		$anzahl = 0;
		foreach ( $this->turniere->liste() as $turnier ) {
			$anzahl += $this->entfernen( (int) $turnier['id'] ) ? 1 : 0;
		}
		return $anzahl;
	}

	/**
	 * Beitrags-ID der Veranstaltung eines Turniers, auch im Papierkorb.
	 *
	 * @param int $turnier_id Turnier.
	 * @return int 0 = keine.
	 */
	public function veranstaltung( int $turnier_id ): int {
		global $wpdb;
		// Direkt statt über WP_Query, weil Events Manager dessen Abfragen für Veranstaltungen verändert.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
				WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type <> 'revision' ORDER BY p.ID LIMIT 1",
				self::META,
				(string) $turnier_id
			)
		);
	}

	/**
	 * Veranstaltungsorte des Plugins, die keine Veranstaltung mehr verwendet.
	 *
	 * Bekannt sind selbst angelegte Orte (META_ORT) und Orte, die ein Turnier verwendet hat (Merker von Ortsdaten, dort
	 * auch vor 2.14.0 angelegte). Veranstaltungen im Papierkorb zählen als Verwendung, damit sie nach dem Wiederherstellen
	 * ihren Ort behalten. Zeilen, deren Beitrag endgültig gelöscht ist, zählen nicht.
	 *
	 * @return array<int, array{post_id:int, name:string, adresse:string, angelegt:bool}> Beitrags-ID => Ort.
	 */
	public static function verwaiste_orte(): array {
		global $wpdb;
		if ( ! self::verfuegbar() || ! defined( 'EM_EVENTS_TABLE' ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$zeilen = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.post_id, l.location_name, l.location_address, l.location_postcode, l.location_town
				FROM %i l INNER JOIN {$wpdb->posts} p ON p.ID = l.post_id
				WHERE p.post_status = 'publish'
				AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key IN ( %s, %s ) )
				AND NOT EXISTS (
					SELECT 1 FROM %i e LEFT JOIN {$wpdb->posts} v ON v.ID = e.post_id
					WHERE e.location_id = l.location_id AND ( v.ID IS NOT NULL OR e.post_id IS NULL OR e.post_id = 0 )
				)
				ORDER BY l.location_name, l.post_id",
				EM_LOCATIONS_TABLE,
				self::META_ORT,
				Ortsdaten::META,
				EM_EVENTS_TABLE
			)
		);
		$orte   = array();
		foreach ( (array) $zeilen as $z ) {
			$id          = (int) $z->post_id;
			$orte[ $id ] = array(
				'post_id'  => $id,
				'name'     => (string) $z->location_name,
				'adresse'  => implode( ', ', array_filter( array( (string) $z->location_address, trim( $z->location_postcode . ' ' . $z->location_town ) ) ) ),
				'angelegt' => metadata_exists( 'post', $id, self::META_ORT ),
			);
		}
		return $orte;
	}

	/**
	 * Legt verwaiste Veranstaltungsorte in den Papierkorb. Andere oder inzwischen wieder verwendete Orte bleiben.
	 *
	 * @param int[] $post_ids Beitrags-IDs.
	 * @return int Anzahl.
	 */
	public function orte_entfernen( array $post_ids ): int {
		$anzahl = 0;
		foreach ( array_intersect( array_keys( self::verwaiste_orte() ), array_map( 'intval', $post_ids ) ) as $id ) {
			$anzahl += $this->mit_rechten( static fn() => ( new EM_Location( $id, 'post_id' ) )->delete() ) ? 1 : 0;
		}
		return $anzahl;
	}

	/**
	 * Kategorien von Events Manager.
	 *
	 * @return array<int, string> Term-ID => Name.
	 */
	public static function kategorien(): array {
		if ( ! self::kategorien_moeglich() ) {
			return array();
		}
		$terme = get_terms(
			array(
				'taxonomy'   => EM_TAXONOMY_CATEGORY,
				'hide_empty' => false,
				'fields'     => 'id=>name',
			)
		);
		return is_wp_error( $terme ) ? array() : $terme;
	}

	/**
	 * Term-ID der eingestellten Kategorie, sonst „Judo“.
	 *
	 * @param bool $anlegen „Judo“ anlegen, falls es fehlt.
	 * @return int 0 = keine.
	 */
	public function kategorie_id( bool $anlegen = false ): int {
		if ( ! self::kategorien_moeglich() ) {
			return 0;
		}
		$id = $this->einstellungen()['kategorie'];
		if ( $id > 0 && term_exists( $id, EM_TAXONOMY_CATEGORY ) ) {
			return $id;
		}
		$term = get_term_by( 'name', self::KATEGORIE, EM_TAXONOMY_CATEGORY );
		if ( $term ) {
			return (int) $term->term_id;
		}
		$neu = $anlegen ? wp_insert_term( self::KATEGORIE, EM_TAXONOMY_CATEGORY ) : null;
		return is_array( $neu ) ? (int) $neu['term_id'] : 0;
	}

	/**
	 * Zerlegt eine Adresse „Straße 1, 85301 Ort“ in ihre Teile.
	 *
	 * @param string $adresse Adresse.
	 * @param string $ort     Ort des Turniers, Ersatz für den Städtenamen.
	 * @return array{strasse:string, plz:string, stadt:string}
	 */
	public static function adresse_zerlegen( string $adresse, string $ort ): array {
		$adresse = trim( $adresse );
		if ( preg_match( '/^(.*?)[\s,;]*\b(\d{5})\s+([^,;]+)/u', $adresse, $t ) ) {
			return array(
				'strasse' => trim( $t[1] ),
				'plz'     => $t[2],
				'stadt'   => trim( $t[3] ),
			);
		}
		return array(
			'strasse' => $adresse,
			'plz'     => '',
			'stadt'   => $ort,
		);
	}

	/**
	 * Gibt es die Taxonomie der Kategorien (in Events Manager abschaltbar)?
	 *
	 * @return bool
	 */
	private static function kategorien_moeglich(): bool {
		return defined( 'EM_TAXONOMY_CATEGORY' ) && taxonomy_exists( EM_TAXONOMY_CATEGORY );
	}

	/**
	 * Führt eine Aktion aus, während Events Manager die Rechte nicht prüft: Trainer dürfen Turniere bearbeiten, haben
	 * aber keine Rechte an Veranstaltungen. Die Rechte am Turnier hat der Aufrufer geprüft.
	 *
	 * @param callable $aktion Aktion.
	 * @return mixed Rückgabe der Aktion.
	 */
	private function mit_rechten( callable $aktion ): mixed {
		add_filter( 'em_object_can_manage', '__return_true', 999 );
		// Turniere ohne Ort sind erlaubt, auch wenn Events Manager sonst einen Ort verlangt.
		add_filter( 'pre_option_dbem_require_location', '__return_zero', 999 );
		try {
			return $aktion();
		} finally {
			remove_filter( 'em_object_can_manage', '__return_true', 999 );
			remove_filter( 'pre_option_dbem_require_location', '__return_zero', 999 );
		}
	}

	/**
	 * Schreibt ein öffentliches Turnier in seine Veranstaltung.
	 *
	 * @param array<string, mixed> $t Turnier.
	 * @return int|WP_Error Beitrags-ID.
	 */
	private function uebertragen( array $t ): int|WP_Error {
		$post_id  = $this->veranstaltung( (int) $t['id'] );
		$event    = $post_id > 0 ? new EM_Event( $post_id, 'post_id' ) : new EM_Event();
		$abgesagt = 'abgesagt' === $t['status'];
		$ort_id   = $this->ort( $t );
		if ( is_wp_error( $ort_id ) ) {
			return $ort_id;
		}

		/* translators: %s: Name des Turniers */
		$event->event_name = $abgesagt ? sprintf( __( 'Abgesagt: %s', 'hbaes-fcs-judo' ), $t['titel'] ) : $t['titel'];

		$ganztags                = '' === $t['uhrzeit'] || $t['ende'];
		$event->event_timezone   = wp_timezone_string();
		$event->event_start_date = $t['beginn'];
		$event->event_end_date   = $t['ende'] ? $t['ende'] : $t['beginn'];
		$event->event_all_day    = $ganztags ? 1 : 0;
		// Turniere haben keine Endzeit: gleiche Zeit für Beginn und Ende, Events Manager zeigt dann nur eine an.
		$event->event_start_time    = $ganztags ? '00:00:00' : $t['uhrzeit'] . ':00';
		$event->event_end_time      = $ganztags ? '23:59:59' : $t['uhrzeit'] . ':00';
		$event->event_rsvp          = 0;
		$event->location_id         = $ort_id;
		$event->event_active_status = $abgesagt ? 0 : 1;
		$event->force_status        = 'publish';

		// Von Hand geänderten Text nicht überschreiben.
		$text       = self::text( $t );
		$pruefung   = $post_id > 0 ? (string) get_post_meta( $post_id, self::META_TEXT, true ) : '';
		$unberuehrt = 0 === $post_id || md5( (string) $event->post_content ) === $pruefung;
		if ( $unberuehrt ) {
			$event->post_content = $text;
		}

		if ( ! $event->save() || ! $event->post_id ) {
			$fehler = implode( ' ', array_map( 'wp_strip_all_tags', array_filter( (array) $event->get_errors(), 'is_string' ) ) );
			return new WP_Error( 'veranstaltung', '' !== $fehler ? $fehler : __( 'Die Veranstaltung konnte nicht gespeichert werden.', 'hbaes-fcs-judo' ) );
		}

		$post_id = (int) $event->post_id;
		update_post_meta( $post_id, self::META, (string) $t['id'] );
		if ( $unberuehrt ) {
			update_post_meta( $post_id, self::META_TEXT, md5( (string) get_post_field( 'post_content', $post_id, 'raw' ) ) );
		}
		$kategorie = $this->kategorie_id( true );
		if ( $kategorie > 0 ) {
			wp_set_object_terms( $post_id, array( $kategorie ), EM_TAXONOMY_CATEGORY );
		}
		// Nur ergänzen, eigene Schlagwörter bleiben. Schlagwörter sind in Events Manager abschaltbar.
		if ( defined( 'EM_TAXONOMY_TAG' ) && taxonomy_exists( EM_TAXONOMY_TAG ) ) {
			wp_set_object_terms( $post_id, self::SCHLAGWOERTER, EM_TAXONOMY_TAG, true );
		}
		if ( ! has_post_thumbnail( $post_id ) ) {
			$bild = $this->bilder->zufaellig();
			if ( $bild > 0 ) {
				set_post_thumbnail( $post_id, $bild );
			}
		}
		return $post_id;
	}

	/**
	 * Text der Veranstaltung (nur öffentliche Angaben).
	 *
	 * @param array<string, mixed> $t Turnier.
	 * @return string HTML.
	 */
	private static function text( array $t ): string {
		$absaetze = array();
		if ( 'abgesagt' === $t['status'] ) {
			$absaetze[] = '<strong>' . esc_html__( 'Das Turnier ist abgesagt.', 'hbaes-fcs-judo' ) . '</strong>';
		}
		// Mehrtägige Veranstaltungen sind ganztägig, die Uhrzeit steht deshalb im Text.
		if ( $t['ende'] && '' !== $t['uhrzeit'] ) {
			/* translators: %s: Uhrzeit */
			$absaetze[] = esc_html( sprintf( __( 'Beginn am ersten Tag: %s Uhr', 'hbaes-fcs-judo' ), $t['uhrzeit'] ) );
		}
		$art = Turniere::art_text( $t['art'] );
		if ( '' !== $art ) {
			/* translators: %s: Art des Turniers */
			$absaetze[] = esc_html( sprintf( __( 'Art: %s', 'hbaes-fcs-judo' ), $art ) );
		}
		if ( '' !== $t['veranstalter'] ) {
			/* translators: %s: Ausrichter */
			$absaetze[] = esc_html( sprintf( __( 'Ausrichter: %s', 'hbaes-fcs-judo' ), $t['veranstalter'] ) );
		}
		if ( '' !== $t['link'] ) {
			$absaetze[] = '<a href="' . esc_url( $t['link'] ) . '">' . esc_html__( 'Zur Ausschreibung', 'hbaes-fcs-judo' ) . '</a>';
		}
		return implode( "\n", array_map( static fn( $a ) => '<p>' . $a . '</p>', $absaetze ) );
	}

	/**
	 * Veranstaltungsort eines Turniers: vorhandenen verwenden (nie ändern), sonst anlegen.
	 *
	 * @param array<string, mixed> $t Turnier.
	 * @return int|WP_Error Orts-ID, 0 = Turnier ohne Ort.
	 */
	private function ort( array $t ): int|WP_Error {
		global $wpdb;
		$name = trim( (string) $t['ort'] );
		if ( '' === $name ) {
			return 0;
		}
		$teile = self::adresse_zerlegen( (string) $t['adresse'], $name );

		// Vergleich in PHP, weil SQLite Umlaute nicht ohne Groß-/Kleinschreibung vergleicht. Der Join schließt verwaiste
		// Einträge aus, deren Beitrag es nicht mehr gibt.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$orte = $wpdb->get_results( $wpdb->prepare( "SELECT l.location_id, l.post_id, l.location_name, l.location_address, l.location_postcode, l.location_town FROM %i l INNER JOIN {$wpdb->posts} p ON p.ID = l.post_id WHERE p.post_status = 'publish' ORDER BY l.location_id", EM_LOCATIONS_TABLE ) );
		$ort  = self::passender_ort( (array) $orte, $name, $teile );
		if ( $ort ) {
			$this->ort_vormerken( (int) $ort->post_id );
			return (int) $ort->location_id;
		}

		$land                   = (string) get_option( 'dbem_location_default_country' );
		$neu                    = new EM_Location();
		$neu->location_name     = $name;
		$neu->location_address  = $teile['strasse'];
		$neu->location_postcode = $teile['plz'];
		$neu->location_town     = $teile['stadt'];
		$neu->location_country  = '' !== $land ? $land : 'DE';
		$neu->post_content      = '';
		if ( ! $neu->save() || ! $neu->location_id ) {
			return new WP_Error( 'ort', __( 'Der Veranstaltungsort konnte nicht angelegt werden.', 'hbaes-fcs-judo' ) );
		}
		update_post_meta( (int) $neu->post_id, self::META_ORT, (string) $t['id'] );
		$this->ort_vormerken( (int) $neu->post_id );
		return (int) $neu->location_id;
	}

	/**
	 * Sucht einen vorhandenen Veranstaltungsort.
	 *
	 * Reihenfolge: 1. gleicher Name und keine widersprechende Adresse, 2. gleiche Adresse (Name egal, ohne
	 * Hausnummer nur bei ähnlichem Namen), 3. fast gleiche Straße mit gleicher Hausnummer am selben Ort und fast
	 * gleicher Name (Tippfehler).
	 *
	 * @param object[]              $orte  Zeilen mit location_name, location_address, location_postcode, location_town.
	 * @param string                $name  Name des gesuchten Ortes.
	 * @param array<string, string> $teile Ergebnis von adresse_zerlegen().
	 * @return object|null
	 */
	public static function passender_ort( array $orte, string $name, array $teile ): ?object {
		$name            = self::vergleichbar( $name );
		$gesucht         = self::vergleichbar( $teile['strasse'] );
		$stadt           = self::vergleichbar( $teile['stadt'] );
		$gleiche_adresse = null;
		$aehnlich        = null;
		foreach ( $orte as $ort ) {
			$ort_name = self::vergleichbar( (string) $ort->location_name );
			$strasse  = self::vergleichbar( (string) $ort->location_address );
			$plz      = trim( (string) $ort->location_postcode );
			$beide    = '' !== $plz && '' !== $teile['plz'];
			if ( $ort_name === $name && ( ! $beide || $plz === $teile['plz'] ) && ( '' === $gesucht || '' === $strasse || $strasse === $gesucht ) ) {
				return $ort;
			}
			$selbe_stadt = $beide ? $plz === $teile['plz'] : ( '' !== $stadt && self::vergleichbar( (string) $ort->location_town ) === $stadt );
			if ( '' === $gesucht || '' === $strasse || ! $selbe_stadt ) {
				continue;
			}
			similar_text( $ort_name, $name, $prozent );
			$nummer = self::hausnummer( $gesucht );
			if ( $strasse === $gesucht ) {
				if ( '' !== $nummer || $prozent >= 60 ) {
					$gleiche_adresse ??= $ort;
				}
				continue;
			}
			// Kurze Straßennamen unterscheiden sich oft nur in einem Buchstaben, deshalb dort strenger.
			$erlaubt = strlen( $gesucht ) >= 14 ? 2 : 1;
			if ( $prozent >= 80 && self::hausnummer( $strasse ) === $nummer && levenshtein( $strasse, $gesucht ) <= $erlaubt ) {
				$aehnlich ??= $ort;
			}
		}
		return $gleiche_adresse ?? $aehnlich;
	}

	/**
	 * Hausnummer am Ende einer vereinheitlichten Straße („schulstr5a“ → „5a“).
	 *
	 * @param string $strasse Ergebnis von vergleichbar().
	 * @return string
	 */
	private static function hausnummer( string $strasse ): string {
		return preg_match( '/\d+[a-z]?$/', $strasse, $t ) ? $t[0] : '';
	}

	/**
	 * Vereinheitlicht Namen und Straßen für den Vergleich („Hauptstraße 1“ = „Hauptstr. 1“).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function vergleichbar( string $text ): string {
		$text = strtr(
			mb_strtolower( $text ),
			array(
				'ä' => 'ae',
				'ö' => 'oe',
				'ü' => 'ue',
				'ß' => 'ss',
			)
		);
		$text = str_replace( 'strasse', 'str', $text );
		return (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $text );
	}
}
