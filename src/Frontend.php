<?php
/**
 * Ausgabe auf der Website: Blöcke „FCS Judo Turnierkalender“ und „Judo-Turniere“ sowie Shortcode [fcs_judo_kalender].
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rendert Liste oder Monatsansicht.
 *
 * Öffentlich: Turnier, Termin, Ort, Veranstalter, Link, Trainer (nur Vorname). Ergebnisse nur mit der Einstellung
 * „ergebnisse_oeffentlich“ oder für Benutzer mit Leserecht. Fotoeltern nur für Benutzer mit Leserecht.
 */
final class Frontend {

	public const SHORTCODE = 'fcs_judo_kalender';

	/** Kategorie der Blöcke im Editor. */
	public const KATEGORIE = 'fc-schweitenkirchen';

	/** GET-Parameter für den angezeigten Monat. */
	public const PARAM_MONAT = 'fcsjudo_monat';

	/** Standardattribute (gleich wie in blocks/kalender/block.json). */
	public const STANDARD = array(
		'ansicht'    => 'liste',
		'zeitraum'   => 'kommende',
		'anzahl'     => 10,
		'art'        => '',
		'ergebnisse' => true,
		'trainer'    => true,
		'abo'        => true,
	);

	/**
	 * Konstruktor.
	 *
	 * @param Einstellungen $einstellungen Einstellungen.
	 * @param Turniere      $turniere      Turniere.
	 * @param Ergebnisse    $ergebnisse    Ergebnisse.
	 */
	public function __construct(
		private readonly Einstellungen $einstellungen,
		private readonly Turniere $turniere,
		private readonly Ergebnisse $ergebnisse
	) {
	}

	/**
	 * Hooks registrieren.
	 *
	 * @return void
	 */
	public function registrieren(): void {
		add_action( 'init', array( $this, 'block_registrieren' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'arten_fuer_editor' ) );
		add_filter( 'block_categories_all', array( self::class, 'kategorie_registrieren' ) );
		add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );
	}

	/**
	 * Registriert das Stylesheet (vor dem Block, der es per Handle nutzt) und die Blöcke aus blocks/.
	 *
	 * @return void
	 */
	public function block_registrieren(): void {
		wp_register_style( 'hbaes-fcsjudo-frontend', HBAES_FCSJUDO_URL . 'assets/frontend.css', array(), HBAES_FCSJUDO_VERSION );
		register_block_type( HBAES_FCSJUDO_DIR . 'blocks/kalender' );
		register_block_type( HBAES_FCSJUDO_DIR . 'blocks/turniere' );
	}

	/**
	 * Stellt den Editor-Skripten beider Blöcke die Turnierarten für die Auswahl bereit.
	 *
	 * @return void
	 */
	public static function arten_fuer_editor(): void {
		$arten = array();
		foreach ( Arten::alle() as $kuerzel => $name ) {
			$arten[] = array(
				'value' => $kuerzel,
				'label' => wp_specialchars_decode( $name, ENT_QUOTES ),
			);
		}
		$skript = 'window.hbaesFcsjudoArten = ' . wp_json_encode( $arten, JSON_HEX_TAG | JSON_HEX_AMP ) . ';';
		foreach ( array( 'hbaes-fcs-judo/kalender', 'hbaes-fcs-judo/turniere' ) as $block ) {
			wp_add_inline_script( generate_block_asset_handle( $block, 'editorScript' ), $skript, 'before' );
		}
	}

	/**
	 * Eigene Kategorie „FC Schweitenkirchen“ im Block-Inserter (einmalig, hinten angehängt).
	 *
	 * @param array<int, array<string, mixed>> $kategorien Registrierte Kategorien.
	 * @return array<int, array<string, mixed>>
	 */
	public static function kategorie_registrieren( array $kategorien ): array {
		if ( ! in_array( self::KATEGORIE, array_column( $kategorien, 'slug' ), true ) ) {
			$kategorien[] = array(
				'slug'  => self::KATEGORIE,
				'title' => 'FC Schweitenkirchen',
				'icon'  => null,
			);
		}
		return $kategorien;
	}

	/**
	 * Shortcode [fcs_judo_kalender ansicht="liste|monat" zeitraum="kommende|vergangene|alle" anzahl="10"
	 * art="Pokalturnier" ergebnisse="1" trainer="1" abo="1"]. Art: Bezeichnung oder Kürzel, leer = alle.
	 *
	 * @param array<string, string>|string $atts Attribute.
	 * @return string
	 */
	public function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'ansicht'    => self::STANDARD['ansicht'],
				'zeitraum'   => self::STANDARD['zeitraum'],
				'anzahl'     => (string) self::STANDARD['anzahl'],
				'art'        => '',
				'ergebnisse' => '1',
				'trainer'    => '1',
				'abo'        => '1',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		return $this->html(
			array(
				'ansicht'    => $atts['ansicht'],
				'zeitraum'   => $atts['zeitraum'],
				'anzahl'     => (int) $atts['anzahl'],
				'art'        => $atts['art'],
				'ergebnisse' => ! in_array( strtolower( (string) $atts['ergebnisse'] ), array( '0', 'false', 'nein', 'no' ), true ),
				'trainer'    => ! in_array( strtolower( (string) $atts['trainer'] ), array( '0', 'false', 'nein', 'no' ), true ),
				'abo'        => ! in_array( strtolower( (string) $atts['abo'] ), array( '0', 'false', 'nein', 'no' ), true ),
			)
		);
	}

	/**
	 * Bereinigt die Attribute.
	 *
	 * @param array<string, mixed> $attribute Rohwerte.
	 * @return array{ansicht:string, zeitraum:string, anzahl:int, art:string, ergebnisse:bool, trainer:bool, abo:bool}
	 */
	public static function attribute( array $attribute ): array {
		$a = array_merge( self::STANDARD, $attribute );
		return array(
			'ansicht'    => in_array( $a['ansicht'], array( 'liste', 'monat' ), true ) ? $a['ansicht'] : 'liste',
			'zeitraum'   => in_array( $a['zeitraum'], array( 'kommende', 'vergangene', 'alle' ), true ) ? $a['zeitraum'] : 'kommende',
			'anzahl'     => max( 1, min( 100, (int) $a['anzahl'] ) ),
			'art'        => is_scalar( $a['art'] ) ? Arten::kuerzel( (string) $a['art'] ) : '',
			'ergebnisse' => (bool) $a['ergebnisse'],
			'trainer'    => (bool) $a['trainer'],
			'abo'        => (bool) $a['abo'],
		);
	}

	/**
	 * HTML des Kalenders (escaped).
	 *
	 * @param array<string, mixed> $attribute Block- bzw. Shortcode-Attribute.
	 * @return string
	 */
	public function html( array $attribute ): string {
		$a = self::attribute( $attribute );
		wp_enqueue_style( 'hbaes-fcsjudo-frontend' );
		$inhalt = 'monat' === $a['ansicht'] ? $this->monat_html( $a ) : $this->liste_html( $a );
		if ( $a['abo'] ) {
			$inhalt .= self::abo_html();
		}
		return '<div class="hbaes-fcsjudo hbaes-fcsjudo-' . esc_attr( $a['ansicht'] ) . '">' . $inhalt . '</div>';
	}

	/**
	 * Links zum Abonnieren und Herunterladen des iCal-Feeds (alle Turniere, unabhängig von der Ansicht).
	 *
	 * @return string
	 */
	private static function abo_html(): string {
		return '<p class="hbaes-fcsjudo-abo"><a href="' . esc_url( Ical::url( true ) ) . '" rel="nofollow">' . esc_html__( 'Kalender abonnieren', 'hbaes-fcs-judo' ) . '</a> · '
			. '<a href="' . esc_url( Ical::url() ) . '" rel="nofollow" download="fcs-judo-turniere.ics">' . esc_html__( 'Kalenderdatei (.ics)', 'hbaes-fcs-judo' ) . '</a></p>';
	}

	/**
	 * Dürfen Ergebnisse gezeigt werden?
	 *
	 * @param array<string, mixed> $a Attribute.
	 * @return bool
	 */
	private function ergebnisse_sichtbar( array $a ): bool {
		return $a['ergebnisse'] && ( $this->einstellungen->wert( 'ergebnisse_oeffentlich' ) || Rechte::darf_lesen() );
	}

	/**
	 * Tabelle des Blocks „Judo-Turniere“: Datum/Uhrzeit, Turnier, Art, Ort, Trainer (nur Vorname), escaped.
	 *
	 * @param array<string, mixed> $attribute Attribute zeitraum, anzahl und art.
	 * @return string
	 */
	public function tabelle_html( array $attribute ): string {
		$a = self::attribute( $attribute );
		wp_enqueue_style( 'hbaes-fcsjudo-frontend' );
		$turniere = $this->turniere_im_zeitraum( $a );
		if ( ! $turniere ) {
			return '<div class="hbaes-fcsjudo hbaes-fcsjudo-tabelle">' . self::leerhinweis() . '</div>';
		}
		$trainer = $this->turniere->trainer_fuer( array_column( $turniere, 'id' ) );
		$spalten = array(
			'art'     => __( 'Art', 'hbaes-fcs-judo' ),
			'ort'     => __( 'Ort', 'hbaes-fcs-judo' ),
			'trainer' => __( 'Trainer', 'hbaes-fcs-judo' ),
		);
		$html    = '<div class="hbaes-fcsjudo hbaes-fcsjudo-tabelle"><table><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Datum / Uhrzeit', 'hbaes-fcs-judo' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Turnier', 'hbaes-fcs-judo' ) . '</th>';
		foreach ( $spalten as $name ) {
			$html .= '<th scope="col">' . esc_html( $name ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $turniere as $t ) {
			$termin = Turniere::termin_text( $t );
			if ( $t['ende'] && '' !== $t['uhrzeit'] ) {
				/* translators: %s: Uhrzeit HH:MM */
				$termin .= ', ' . sprintf( __( 'ab %s Uhr', 'hbaes-fcs-judo' ), $t['uhrzeit'] );
			}
			$werte = array(
				'art'     => Turniere::art_text( $t['art'] ),
				'ort'     => $t['ort'],
				'trainer' => Turniere::trainer_namen( $trainer[ $t['id'] ] ?? array() ),
			);
			$html .= '<tr class="hbaes-fcsjudo-status-' . esc_attr( $t['status'] ) . '"><td>' . esc_html( $termin ) . '</td>'
				. '<th scope="row"><span class="hbaes-fcsjudo-name">' . self::titel_html( $t ) . '</span>' . ( 'abgesagt' === $t['status'] ? self::absagehinweis() : '' ) . '</th>';
			foreach ( $spalten as $schluessel => $name ) {
				$html .= '<td data-spalte="' . esc_attr( $name ) . '">' . esc_html( $werte[ $schluessel ] ) . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table></div>';
	}

	/**
	 * Öffentliche Turniere im gewählten Zeitraum.
	 *
	 * @param array<string, mixed> $a Bereinigte Attribute.
	 * @return array<int, array<string, mixed>>
	 */
	private function turniere_im_zeitraum( array $a ): array {
		$filter = array(
			'anzahl' => $a['anzahl'],
			'art'    => $a['art'],
			'status' => Turniere::OEFFENTLICH,
		);
		if ( 'kommende' === $a['zeitraum'] ) {
			$filter['von'] = wp_date( 'Y-m-d' );
		} else {
			$filter['absteigend'] = true;
			if ( 'vergangene' === $a['zeitraum'] ) {
				$filter['bis'] = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
			}
		}
		return $this->turniere->liste( $filter );
	}

	/**
	 * Hinweis, wenn es keine Turniere gibt.
	 *
	 * @return string
	 */
	private static function leerhinweis(): string {
		return '<p class="hbaes-fcsjudo-leer">' . esc_html__( 'Keine Turniere eingetragen.', 'hbaes-fcs-judo' ) . '</p>';
	}

	/**
	 * Name des Turniers, mit Link zur Ausschreibung, falls vorhanden.
	 *
	 * @param array<string, mixed> $t Turnier.
	 * @return string HTML (escaped).
	 */
	private static function titel_html( array $t ): string {
		$titel = esc_html( $t['titel'] );
		return '' === $t['link'] ? $titel : '<a href="' . esc_url( $t['link'] ) . '" rel="noopener" target="_blank">' . $titel . '</a>';
	}

	/**
	 * Listenansicht.
	 *
	 * @param array<string, mixed> $a Attribute.
	 * @return string
	 */
	private function liste_html( array $a ): string {
		$turniere = $this->turniere_im_zeitraum( $a );
		if ( ! $turniere ) {
			return self::leerhinweis();
		}
		$ids        = array_column( $turniere, 'id' );
		$trainer    = $a['trainer'] ? $this->turniere->trainer_fuer( $ids ) : array();
		$medaillen  = $this->ergebnisse_sichtbar( $a ) ? $this->ergebnisse->medaillen( $ids ) : array();
		$fotoeltern = Rechte::darf_lesen() ? $this->turniere->fotoeltern_fuer( $ids ) : array();

		$html = '<ul class="hbaes-fcsjudo-liste">';
		foreach ( $turniere as $t ) {
			$html .= '<li class="hbaes-fcsjudo-turnier hbaes-fcsjudo-status-' . esc_attr( $t['status'] ) . '">';
			$html .= '<div class="hbaes-fcsjudo-termin">' . esc_html( Turniere::termin_text( $t ) ) . '</div>';
			$html .= '<div class="hbaes-fcsjudo-titel">' . self::titel_html( $t );
			if ( 'abgesagt' === $t['status'] ) {
				$html .= self::absagehinweis();
			}
			$html   .= '</div>';
			$angaben = array();
			$art     = Turniere::art_text( $t['art'] );
			if ( '' !== $art ) {
				$angaben[] = '<span class="hbaes-fcsjudo-art">' . esc_html( $art ) . '</span>';
			}
			if ( '' !== $t['ort'] ) {
				$angaben[] = '<span class="hbaes-fcsjudo-ort">' . esc_html( $t['ort'] ) . '</span>';
			}
			if ( '' !== $t['veranstalter'] ) {
				/* translators: %s: Veranstalter */
				$angaben[] = '<span class="hbaes-fcsjudo-veranstalter">' . esc_html( sprintf( __( 'Ausrichter: %s', 'hbaes-fcs-judo' ), $t['veranstalter'] ) ) . '</span>';
			}
			$namen = Turniere::trainer_namen( $trainer[ $t['id'] ] ?? array() );
			if ( '' !== $namen ) {
				/* translators: %s: Vornamen der Trainer */
				$angaben[] = '<span class="hbaes-fcsjudo-trainer">' . esc_html( sprintf( __( 'Trainer: %s', 'hbaes-fcs-judo' ), $namen ) ) . '</span>';
			}
			if ( $angaben ) {
				$html .= '<div class="hbaes-fcsjudo-angaben">' . implode( ' · ', $angaben ) . '</div>';
			}
			if ( isset( $fotoeltern[ $t['id'] ] ) ) {
				$html .= '<div class="hbaes-fcsjudo-fotoeltern">' . esc_html__( 'Eltern vor Ort (Fotos):', 'hbaes-fcs-judo' ) . ' '
					. esc_html( implode( ', ', array_column( $fotoeltern[ $t['id'] ], 'name' ) ) ) . '</div>';
			}
			$text = Ergebnisse::medaillen_text( $medaillen[ $t['id'] ] ?? null );
			if ( '' !== $text ) {
				$html .= $this->ergebnisse_html( $t['id'], $text );
			}
			$html .= '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Aufklappbare Ergebnistabelle eines Turniers.
	 *
	 * @param int    $turnier_id Turnier.
	 * @param string $zusammenfassung Medaillenspiegel als Text.
	 * @return string
	 */
	private function ergebnisse_html( int $turnier_id, string $zusammenfassung ): string {
		$format = (string) $this->einstellungen->wert( 'namensformat' );
		$zeilen = array();
		foreach ( $this->ergebnisse->teilnahmen( $turnier_id ) as $z ) {
			$klasse   = trim( $z['altersklasse'] . ' ' . $z['gewichtsklasse'] );
			$zeilen[] = self::ergebniszeile( $z['platz'], esc_html( Judoka::name( $z, $format ) ), $klasse );
		}
		$html = '<details class="hbaes-fcsjudo-ergebnisse"><summary>' . esc_html( $zusammenfassung ) . '</summary>';
		if ( $zeilen ) {
			$html .= self::ergebnistabelle( __( 'Name', 'hbaes-fcs-judo' ), $zeilen );
		}
		$zeilen = array();
		foreach ( $this->ergebnisse->mannschaften( $turnier_id ) as $m ) {
			$namen    = array_map( static fn( array $k ): string => Judoka::name( $k, $format ), $m['judoka'] );
			$zeilen[] = self::ergebniszeile(
				$m['platz'],
				esc_html( $m['name'] ) . ( $namen ? '<br><small>' . esc_html( implode( ', ', $namen ) ) . '</small>' : '' ),
				$m['altersklasse']
			);
		}
		if ( $zeilen ) {
			$html .= self::ergebnistabelle( __( 'Mannschaft', 'hbaes-fcs-judo' ), $zeilen );
		}
		return $html . '</details>';
	}

	/**
	 * Tabelle mit Platz, Name und Klasse.
	 *
	 * @param string   $spalte Überschrift der Namensspalte.
	 * @param string[] $zeilen Zeilen als HTML aus ergebniszeile().
	 * @return string
	 */
	private static function ergebnistabelle( string $spalte, array $zeilen ): string {
		return '<table><thead><tr>'
			. '<th>' . esc_html__( 'Platz', 'hbaes-fcs-judo' ) . '</th>'
			. '<th>' . esc_html( $spalte ) . '</th>'
			. '<th>' . esc_html__( 'Klasse', 'hbaes-fcs-judo' ) . '</th>'
			. '</tr></thead><tbody>' . implode( '', $zeilen ) . '</tbody></table>';
	}

	/**
	 * Zeile der Ergebnistabelle.
	 *
	 * @param int    $platz  Platz.
	 * @param string $name   Name als fertiges HTML (escaped).
	 * @param string $klasse Alters- und Gewichtsklasse.
	 * @return string
	 */
	private static function ergebniszeile( int $platz, string $name, string $klasse ): string {
		return '<tr class="hbaes-fcsjudo-platz-' . $platz . '"><td>' . esc_html( $platz > 0 ? $platz . '.' : '–' ) . '</td>'
			. '<td>' . $name . '</td><td>' . esc_html( $klasse ) . '</td></tr>';
	}

	/**
	 * Monatsansicht mit Navigation über den GET-Parameter fcsjudo_monat.
	 *
	 * @param array<string, mixed> $a Attribute.
	 * @return string
	 */
	private function monat_html( array $a ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige, Wert wird geprüft.
		$monat         = Kalender::monat( isset( $_GET[ self::PARAM_MONAT ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::PARAM_MONAT ] ) ) : '' );
		[ $von, $bis ] = Kalender::bereich( $monat );
		$turniere      = $this->turniere->liste(
			array(
				'von'    => $von,
				'bis'    => $bis,
				'art'    => $a['art'],
				'status' => Turniere::OEFFENTLICH,
			)
		);
		$trainer       = $a['trainer'] ? $this->turniere->trainer_fuer( array_column( $turniere, 'id' ) ) : array();
		$vorher        = add_query_arg( self::PARAM_MONAT, $monat->modify( '-1 month' )->format( 'Y-m' ) );
		$nachher       = add_query_arg( self::PARAM_MONAT, $monat->modify( '+1 month' )->format( 'Y-m' ) );

		$html  = '<div class="hbaes-fcsjudo-navigation">';
		$html .= '<a href="' . esc_url( $vorher ) . '" rel="nofollow" aria-label="' . esc_attr__( 'Vorheriger Monat', 'hbaes-fcs-judo' ) . '">&larr;</a>';
		$html .= '<strong>' . esc_html( Kalender::titel( $monat ) ) . '</strong>';
		$html .= '<a href="' . esc_url( $nachher ) . '" rel="nofollow" aria-label="' . esc_attr__( 'Nächster Monat', 'hbaes-fcs-judo' ) . '">&rarr;</a>';
		$html .= '</div><table class="hbaes-fcsjudo-monat-tabelle"><thead><tr>';
		foreach ( Kalender::wochentage() as $name ) {
			$html .= '<th scope="col">' . esc_html( $name ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( Kalender::wochen( $monat, $turniere ) as $woche ) {
			$html .= '<tr>';
			foreach ( $woche as $tag ) {
				$klassen = array( 'hbaes-fcsjudo-tag' );
				if ( ! $tag['im_monat'] ) {
					$klassen[] = 'hbaes-fcsjudo-fremd';
				}
				if ( $tag['heute'] ) {
					$klassen[] = 'hbaes-fcsjudo-heute';
				}
				if ( $tag['turniere'] ) {
					$klassen[] = 'hbaes-fcsjudo-belegt';
				}
				$html .= '<td class="' . esc_attr( implode( ' ', $klassen ) ) . '"><span class="hbaes-fcsjudo-tagnummer">' . (int) $tag['tag'] . '</span>';
				foreach ( $tag['turniere'] as $t ) {
					$info  = array_filter( array( Turniere::art_text( $t['art'] ), $t['uhrzeit'], $t['ort'], Turniere::trainer_namen( $trainer[ $t['id'] ] ?? array() ) ) );
					$html .= '<div class="hbaes-fcsjudo-eintrag hbaes-fcsjudo-status-' . esc_attr( $t['status'] ) . '" title="' . esc_attr( implode( ' · ', $info ) ) . '">'
						. esc_html( $t['titel'] ) . '</div>';
				}
				$html .= '</td>';
			}
			$html .= '</tr>';
		}
		$html .= '</tbody></table>';

		// Kompakte Liste darunter: lesbar auf dem Handy und für Screenreader.
		$im_monat = array_filter(
			$turniere,
			static fn( $t ) => ( $t['ende'] ?? $t['beginn'] ) >= $monat->format( 'Y-m-01' ) && $t['beginn'] <= $monat->format( 'Y-m-t' )
		);
		if ( $im_monat ) {
			$html .= '<ul class="hbaes-fcsjudo-monatsliste">';
			foreach ( $im_monat as $t ) {
				$info  = array_filter( array( Turniere::art_text( $t['art'] ), $t['ort'], Turniere::trainer_namen( $trainer[ $t['id'] ] ?? array() ) ) );
				$html .= '<li class="hbaes-fcsjudo-status-' . esc_attr( $t['status'] ) . '"><span class="hbaes-fcsjudo-termin">' . esc_html( Turniere::termin_text( $t ) ) . '</span> '
					. '<strong>' . esc_html( $t['titel'] ) . '</strong>' . ( 'abgesagt' === $t['status'] ? self::absagehinweis() : '' )
					. ( $info ? ' <span class="hbaes-fcsjudo-angaben">' . esc_html( implode( ' · ', $info ) ) . '</span>' : '' ) . '</li>';
			}
			$html .= '</ul>';
		}
		return $html;
	}

	/**
	 * Hinweis „abgesagt“ hinter dem Titel.
	 *
	 * @return string
	 */
	private static function absagehinweis(): string {
		return ' <span class="hbaes-fcsjudo-abgesagt">' . esc_html__( 'abgesagt', 'hbaes-fcs-judo' ) . '</span>';
	}
}
