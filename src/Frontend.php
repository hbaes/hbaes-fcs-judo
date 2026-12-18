<?php
/**
 * Ausgabe auf der Website: Block „FCS Turnierkalender“ und Shortcode [fcs_turnierkalender].
 *
 * @package HbaesFcsTurnierkalender
 */

namespace Hbaes\FcsTurnierkalender;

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

	public const SHORTCODE = 'fcs_turnierkalender';

	/** GET-Parameter für den angezeigten Monat. */
	public const PARAM_MONAT = 'fcstk_monat';

	/** Standardattribute (gleich wie in blocks/kalender/block.json). */
	public const STANDARD = array(
		'ansicht'    => 'liste',
		'zeitraum'   => 'kommende',
		'anzahl'     => 10,
		'ergebnisse' => true,
		'trainer'    => true,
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
		add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );
	}

	/**
	 * Registriert das Stylesheet (vor dem Block, der es per Handle nutzt) und den Block aus blocks/kalender.
	 *
	 * @return void
	 */
	public function block_registrieren(): void {
		wp_register_style( 'hbaes-fcstk-frontend', HBAES_FCSTK_URL . 'assets/frontend.css', array(), HBAES_FCSTK_VERSION );
		register_block_type( HBAES_FCSTK_DIR . 'blocks/kalender' );
	}

	/**
	 * Shortcode [fcs_turnierkalender ansicht="liste|monat" zeitraum="kommende|vergangene|alle" anzahl="10"
	 * ergebnisse="1" trainer="1"].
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
				'ergebnisse' => '1',
				'trainer'    => '1',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		return $this->html(
			array(
				'ansicht'    => $atts['ansicht'],
				'zeitraum'   => $atts['zeitraum'],
				'anzahl'     => (int) $atts['anzahl'],
				'ergebnisse' => ! in_array( strtolower( (string) $atts['ergebnisse'] ), array( '0', 'false', 'nein', 'no' ), true ),
				'trainer'    => ! in_array( strtolower( (string) $atts['trainer'] ), array( '0', 'false', 'nein', 'no' ), true ),
			)
		);
	}

	/**
	 * Bereinigt die Attribute.
	 *
	 * @param array<string, mixed> $attribute Rohwerte.
	 * @return array{ansicht:string, zeitraum:string, anzahl:int, ergebnisse:bool, trainer:bool}
	 */
	public static function attribute( array $attribute ): array {
		$a = array_merge( self::STANDARD, $attribute );
		return array(
			'ansicht'    => in_array( $a['ansicht'], array( 'liste', 'monat' ), true ) ? $a['ansicht'] : 'liste',
			'zeitraum'   => in_array( $a['zeitraum'], array( 'kommende', 'vergangene', 'alle' ), true ) ? $a['zeitraum'] : 'kommende',
			'anzahl'     => max( 1, min( 100, (int) $a['anzahl'] ) ),
			'ergebnisse' => (bool) $a['ergebnisse'],
			'trainer'    => (bool) $a['trainer'],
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
		wp_enqueue_style( 'hbaes-fcstk-frontend' );
		$inhalt = 'monat' === $a['ansicht'] ? $this->monat_html( $a ) : $this->liste_html( $a );
		return '<div class="hbaes-fcstk hbaes-fcstk-' . esc_attr( $a['ansicht'] ) . '">' . $inhalt . '</div>';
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
	 * Listenansicht.
	 *
	 * @param array<string, mixed> $a Attribute.
	 * @return string
	 */
	private function liste_html( array $a ): string {
		$heute  = wp_date( 'Y-m-d' );
		$filter = array( 'anzahl' => $a['anzahl'] );
		if ( 'kommende' === $a['zeitraum'] ) {
			$filter['von'] = $heute;
		} elseif ( 'vergangene' === $a['zeitraum'] ) {
			$filter['bis']        = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
			$filter['absteigend'] = true;
		} else {
			$filter['absteigend'] = true;
		}
		$turniere = $this->turniere->liste( $filter );
		if ( ! $turniere ) {
			return '<p class="hbaes-fcstk-leer">' . esc_html__( 'Keine Turniere eingetragen.', 'hbaes-fcs-turnierkalender' ) . '</p>';
		}
		$ids        = array_column( $turniere, 'id' );
		$trainer    = $a['trainer'] ? $this->turniere->trainer_fuer( $ids ) : array();
		$medaillen  = $this->ergebnisse_sichtbar( $a ) ? $this->ergebnisse->medaillen( $ids ) : array();
		$fotoeltern = Rechte::darf_lesen() ? $this->turniere->fotoeltern_fuer( $ids ) : array();

		$html = '<ul class="hbaes-fcstk-liste">';
		foreach ( $turniere as $t ) {
			$html .= '<li class="hbaes-fcstk-turnier hbaes-fcstk-status-' . esc_attr( $t['status'] ) . '">';
			$html .= '<div class="hbaes-fcstk-termin">' . esc_html( Turniere::termin_text( $t ) ) . '</div>';
			$titel = esc_html( $t['titel'] );
			if ( '' !== $t['link'] ) {
				$titel = '<a href="' . esc_url( $t['link'] ) . '" rel="noopener" target="_blank">' . $titel . '</a>';
			}
			$html .= '<div class="hbaes-fcstk-titel">' . $titel;
			if ( 'abgesagt' === $t['status'] ) {
				$html .= ' <span class="hbaes-fcstk-abgesagt">' . esc_html__( 'abgesagt', 'hbaes-fcs-turnierkalender' ) . '</span>';
			}
			$html   .= '</div>';
			$angaben = array();
			if ( '' !== $t['ort'] ) {
				$angaben[] = '<span class="hbaes-fcstk-ort">' . esc_html( $t['ort'] ) . '</span>';
			}
			if ( '' !== $t['veranstalter'] ) {
				/* translators: %s: Veranstalter */
				$angaben[] = '<span class="hbaes-fcstk-veranstalter">' . esc_html( sprintf( __( 'Ausrichter: %s', 'hbaes-fcs-turnierkalender' ), $t['veranstalter'] ) ) . '</span>';
			}
			$namen = Turniere::trainer_namen( $trainer[ $t['id'] ] ?? array() );
			if ( '' !== $namen ) {
				/* translators: %s: Vornamen der Trainer */
				$angaben[] = '<span class="hbaes-fcstk-trainer">' . esc_html( sprintf( __( 'Trainer: %s', 'hbaes-fcs-turnierkalender' ), $namen ) ) . '</span>';
			}
			if ( $angaben ) {
				$html .= '<div class="hbaes-fcstk-angaben">' . implode( ' · ', $angaben ) . '</div>';
			}
			if ( isset( $fotoeltern[ $t['id'] ] ) ) {
				$html .= '<div class="hbaes-fcstk-fotoeltern">' . esc_html__( 'Fotos:', 'hbaes-fcs-turnierkalender' ) . ' '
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
		$html   = '<details class="hbaes-fcstk-ergebnisse"><summary>' . esc_html( $zusammenfassung ) . '</summary><table><thead><tr>'
			. '<th>' . esc_html__( 'Platz', 'hbaes-fcs-turnierkalender' ) . '</th>'
			. '<th>' . esc_html__( 'Name', 'hbaes-fcs-turnierkalender' ) . '</th>'
			. '<th>' . esc_html__( 'Klasse', 'hbaes-fcs-turnierkalender' ) . '</th>'
			. '</tr></thead><tbody>';
		foreach ( $this->ergebnisse->teilnahmen( $turnier_id ) as $z ) {
			$klasse = trim( $z['altersklasse'] . ' ' . $z['gewichtsklasse'] );
			$html  .= '<tr class="hbaes-fcstk-platz-' . (int) $z['platz'] . '"><td>' . esc_html( $z['platz'] > 0 ? $z['platz'] . '.' : '–' ) . '</td>'
				. '<td>' . esc_html( Judoka::name( $z, $format ) ) . '</td>'
				. '<td>' . esc_html( $klasse ) . '</td></tr>';
		}
		return $html . '</tbody></table></details>';
	}

	/**
	 * Monatsansicht mit Navigation über den GET-Parameter fcstk_monat.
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
				'von' => $von,
				'bis' => $bis,
			)
		);
		$trainer       = $a['trainer'] ? $this->turniere->trainer_fuer( array_column( $turniere, 'id' ) ) : array();
		$vorher        = add_query_arg( self::PARAM_MONAT, $monat->modify( '-1 month' )->format( 'Y-m' ) );
		$nachher       = add_query_arg( self::PARAM_MONAT, $monat->modify( '+1 month' )->format( 'Y-m' ) );

		$html  = '<div class="hbaes-fcstk-navigation">';
		$html .= '<a href="' . esc_url( $vorher ) . '" rel="nofollow" aria-label="' . esc_attr__( 'Vorheriger Monat', 'hbaes-fcs-turnierkalender' ) . '">&larr;</a>';
		$html .= '<strong>' . esc_html( Kalender::titel( $monat ) ) . '</strong>';
		$html .= '<a href="' . esc_url( $nachher ) . '" rel="nofollow" aria-label="' . esc_attr__( 'Nächster Monat', 'hbaes-fcs-turnierkalender' ) . '">&rarr;</a>';
		$html .= '</div><table class="hbaes-fcstk-monat-tabelle"><thead><tr>';
		foreach ( Kalender::wochentage() as $name ) {
			$html .= '<th scope="col">' . esc_html( $name ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( Kalender::wochen( $monat, $turniere ) as $woche ) {
			$html .= '<tr>';
			foreach ( $woche as $tag ) {
				$klassen = array( 'hbaes-fcstk-tag' );
				if ( ! $tag['im_monat'] ) {
					$klassen[] = 'hbaes-fcstk-fremd';
				}
				if ( $tag['heute'] ) {
					$klassen[] = 'hbaes-fcstk-heute';
				}
				if ( $tag['turniere'] ) {
					$klassen[] = 'hbaes-fcstk-belegt';
				}
				$html .= '<td class="' . esc_attr( implode( ' ', $klassen ) ) . '"><span class="hbaes-fcstk-tagnummer">' . (int) $tag['tag'] . '</span>';
				foreach ( $tag['turniere'] as $t ) {
					$info  = array_filter( array( $t['uhrzeit'], $t['ort'], Turniere::trainer_namen( $trainer[ $t['id'] ] ?? array() ) ) );
					$html .= '<div class="hbaes-fcstk-eintrag hbaes-fcstk-status-' . esc_attr( $t['status'] ) . '" title="' . esc_attr( implode( ' · ', $info ) ) . '">'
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
			$html .= '<ul class="hbaes-fcstk-monatsliste">';
			foreach ( $im_monat as $t ) {
				$info  = array_filter( array( $t['ort'], Turniere::trainer_namen( $trainer[ $t['id'] ] ?? array() ) ) );
				$html .= '<li class="hbaes-fcstk-status-' . esc_attr( $t['status'] ) . '"><span class="hbaes-fcstk-termin">' . esc_html( Turniere::termin_text( $t ) ) . '</span> '
					. '<strong>' . esc_html( $t['titel'] ) . '</strong>'
					. ( $info ? ' <span class="hbaes-fcstk-angaben">' . esc_html( implode( ' · ', $info ) ) . '</span>' : '' ) . '</li>';
			}
			$html .= '</ul>';
		}
		return $html;
	}
}
