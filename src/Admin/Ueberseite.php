<?php
/**
 * Backend-Seite „Über“: Ablauf, Eckdaten, Leistungen, Rollen, eigene Rechte und Neuigkeiten.
 *
 * @package HbaesFcsJudo
 */

namespace Hbaes\FcsJudo\Admin;

use Hbaes\FcsJudo\Rechte;
use Hbaes\FcsJudo\Schema;
use Hbaes\FcsJudo\Turniere;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aufbau wie die Seite „Über“ von hbaes Reisekostenabrechnung. Neue Funktionen in leistungen() eintragen,
 * „Neu in Version …“ liest den obersten Eintrag des Changelogs aus der readme.txt.
 */
final class Ueberseite {

	/** Quellcode und Dokumentation. */
	public const QUELLCODE = 'https://github.com/hbaes/hbaes-fcs-judo';

	/**
	 * Gibt die Seite aus.
	 *
	 * @return void
	 */
	public function anzeigen(): void {
		if ( ! Rechte::darf_lesen() ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-fcs-judo' ), '', array( 'response' => 403 ) );
		}
		$ablauf   = array(
			'geplant'        => __( 'Turnier mit Termin, Ort, Trainern und Eltern vor Ort (Fotos) anlegen, Judoka vorab melden', 'hbaes-fcs-judo' ),
			'abgeschlossen'  => __( 'Platzierungen, Siege und Niederlagen sind eingetragen, die Pressewarte bekommen sie per E-Mail', 'hbaes-fcs-judo' ),
			'ohne_teilnahme' => __( 'niemand war dabei, steht nur im Backend', 'hbaes-fcs-judo' ),
			'abgesagt'       => __( 'bleibt gekennzeichnet im Kalender, zählt aber nicht in der Auswertung', 'hbaes-fcs-judo' ),
		);
		$eckdaten = array(
			__( 'Version', 'hbaes-fcs-judo' )        => HBAES_FCSJUDO_VERSION,
			__( 'Schema-Version', 'hbaes-fcs-judo' ) => (string) Schema::VERSION,
			__( 'WordPress', 'hbaes-fcs-judo' )      => get_bloginfo( 'version' ),
			__( 'PHP', 'hbaes-fcs-judo' )            => PHP_VERSION,
		);
		$links    = array(
			__( 'README mit allen Funktionen', 'hbaes-fcs-judo' ) => self::QUELLCODE . '#readme',
			__( 'Architektur und Datenbank', 'hbaes-fcs-judo' ) => self::QUELLCODE . '/blob/main/docs/architecture.md',
			__( 'Schnittstellen', 'hbaes-fcs-judo' ) => self::QUELLCODE . '/blob/main/docs/api-spec.md',
			__( 'Roadmap', 'hbaes-fcs-judo' )        => self::QUELLCODE . '/blob/main/docs/roadmap.md',
		);
		$rollen   = array(
			__( 'FCS Judo: Trainer', 'hbaes-fcs-judo' )    => __( 'Turniere, Judoka und Ergebnisse bearbeiten, Ergebnisse exportieren', 'hbaes-fcs-judo' ),
			__( 'FCS Judo: Pressewart', 'hbaes-fcs-judo' ) => __( 'Turnierkalender, Eltern vor Ort (Fotos) und Auswertung sehen', 'hbaes-fcs-judo' ),
			__( 'FCS Judo: Admin', 'hbaes-fcs-judo' )      => __( 'wie Trainer, dazu die Einstellungen', 'hbaes-fcs-judo' ),
		);
		$rechte   = array(
			Rechte::LESEN      => __( 'Turnierkalender, Eltern vor Ort (Fotos) und Auswertung sehen', 'hbaes-fcs-judo' ),
			Rechte::BEARBEITEN => __( 'Turniere, Judoka und Ergebnisse bearbeiten', 'hbaes-fcs-judo' ),
			Rechte::VERWALTEN  => __( 'Einstellungen ändern', 'hbaes-fcs-judo' ),
		);
		$neu      = self::neuigkeiten();
		?>
		<div class="wrap hbaes-fcsjudo-admin hbaes-fcsjudo-ueber">
			<h1><?php esc_html_e( 'Über FCS Judo', 'hbaes-fcs-judo' ); ?></h1>
			<p class="einleitung"><?php esc_html_e( 'Die Judo-Turniere des FC Schweitenkirchen an einem Ort: vom Termin über Trainer und Eltern vor Ort (Fotos) bis zu Ergebnissen und Auswertung.', 'hbaes-fcs-judo' ); ?></p>

			<div class="hbaes-fcsjudo-spalten">
				<div class="hbaes-fcsjudo-karte hbaes-fcsjudo-breit">
					<h2><?php esc_html_e( 'So läuft ein Turnier', 'hbaes-fcs-judo' ); ?></h2>
					<ul class="ablauf">
						<?php foreach ( $ablauf as $status => $text ) : ?>
							<li><span class="status status-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( Turniere::status_text( $status ) ); ?></span> <span><?php echo esc_html( $text ); ?></span></li>
						<?php endforeach; ?>
					</ul>
				</div>
				<div class="hbaes-fcsjudo-karte">
					<h2><?php esc_html_e( 'Eckdaten', 'hbaes-fcs-judo' ); ?></h2>
					<?php self::tabelle( $eckdaten ); ?>
					<ul class="links">
						<?php foreach ( $links as $text => $url ) : ?>
							<li><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $text ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</div>
			</div>

			<h2 class="zwischentitel"><?php esc_html_e( 'Leistungen', 'hbaes-fcs-judo' ); ?></h2>
			<div class="leistungen">
				<?php foreach ( self::leistungen() as $leistung ) : ?>
					<div class="hbaes-fcsjudo-karte">
						<h3><span class="dashicons dashicons-<?php echo esc_attr( $leistung['icon'] ); ?>" aria-hidden="true"></span> <?php echo esc_html( $leistung['titel'] ); ?></h3>
						<?php self::liste( $leistung['punkte'] ); ?>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="hbaes-fcsjudo-spalten">
				<div class="hbaes-fcsjudo-karte hbaes-fcsjudo-breit">
					<h2><?php esc_html_e( 'Rollen', 'hbaes-fcs-judo' ); ?></h2>
					<?php self::tabelle( $rollen ); ?>
					<p class="description"><?php esc_html_e( 'Die Rollen vergibt ein WordPress-Administrator, auch zusätzlich zu anderen Rollen.', 'hbaes-fcs-judo' ); ?></p>
				</div>
				<div class="hbaes-fcsjudo-karte">
					<h2><?php esc_html_e( 'Deine Rechte', 'hbaes-fcs-judo' ); ?></h2>
					<ul class="rechte">
						<?php
						foreach ( $rechte as $recht => $text ) :
							$hat = current_user_can( $recht );
							?>
							<li class="<?php echo $hat ? 'erlaubt' : 'verboten'; ?>">
								<span class="dashicons dashicons-<?php echo $hat ? 'yes' : 'minus'; ?>" aria-hidden="true"></span>
								<span class="screen-reader-text"><?php echo $hat ? esc_html__( 'Erlaubt:', 'hbaes-fcs-judo' ) : esc_html__( 'Nicht erlaubt:', 'hbaes-fcs-judo' ); ?></span>
								<span><?php echo esc_html( $text ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			</div>

			<?php if ( $neu ) : ?>
				<div class="hbaes-fcsjudo-karte">
					<h2>
						<?php
						/* translators: %s: Versionsnummer */
						echo esc_html( sprintf( __( 'Neu in Version %s', 'hbaes-fcs-judo' ), $neu['version'] ) );
						?>
					</h2>
					<?php self::liste( $neu['punkte'] ); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Leistungsübersicht nach Themen (Zusammenfassung der README).
	 *
	 * @return array<int, array{icon:string, titel:string, punkte:string[]}>
	 */
	private static function leistungen(): array {
		return array(
			array(
				'icon'   => 'calendar-alt',
				'titel'  => __( 'Turniere planen', 'hbaes-fcs-judo' ),
				'punkte' => array(
					__( 'Termin (auch mehrtägig), Ort, Ausrichter, Ausschreibung und Status', 'hbaes-fcs-judo' ),
					__( 'Turnierarten selbst pflegen', 'hbaes-fcs-judo' ),
					__( 'Trainer aus den eingestellten Rollen wählen', 'hbaes-fcs-judo' ),
					__( 'Monatskalender und Liste mit Suche und Filter nach Art', 'hbaes-fcs-judo' ),
				),
			),
			array(
				'icon'   => 'camera',
				'titel'  => __( 'Eltern vor Ort (Fotos)', 'hbaes-fcs-judo' ),
				'punkte' => array(
					__( 'Ansprechpartner für Fotos je Turnier', 'hbaes-fcs-judo' ),
					__( 'Nur für Trainer und Pressewart im Backend, nie auf der Website', 'hbaes-fcs-judo' ),
				),
			),
			array(
				'icon'   => 'awards',
				'titel'  => __( 'Ergebnisse', 'hbaes-fcs-judo' ),
				'punkte' => array(
					__( 'Alters- und Gewichtsklasse, Platz, Siege und Niederlagen', 'hbaes-fcs-judo' ),
					__( 'Mannschaften mit Platz, Kämpfern und Begegnungen je Gegner', 'hbaes-fcs-judo' ),
					__( 'Medaillenspiegel je Turnier', 'hbaes-fcs-judo' ),
					__( 'E-Mails an alle Pressewarte vor dem Turnier und nach dem Abschluss', 'hbaes-fcs-judo' ),
					__( 'Tägliche Erinnerung an die Trainer, wenn Ergebnisse fehlen', 'hbaes-fcs-judo' ),
				),
			),
			array(
				'icon'   => 'groups',
				'titel'  => __( 'Judoka', 'hbaes-fcs-judo' ),
				'punkte' => array(
					__( 'Stammliste mit Turnieren und Saisons je Judoka', 'hbaes-fcs-judo' ),
					__( 'Export und Import als CSV, XLSX, JSON oder XML mit Probelauf', 'hbaes-fcs-judo' ),
				),
			),
			array(
				'icon'   => 'chart-bar',
				'titel'  => __( 'Auswerten', 'hbaes-fcs-judo' ),
				'punkte' => array(
					__( 'Medaillen, Kampfbilanz und Siegquote je Judoka und Kalenderjahr, auch je Turnierart', 'hbaes-fcs-judo' ),
					__( 'Ergebnisse als Excel-Datei oder CSV, eine Zeile je Teilnahme', 'hbaes-fcs-judo' ),
				),
			),
			array(
				'icon'   => 'layout',
				'titel'  => __( 'Auf der Website', 'hbaes-fcs-judo' ),
				'punkte' => array(
					__( 'Block und Shortcode als Liste oder Monatskalender', 'hbaes-fcs-judo' ),
					__( 'Block „Judo-Turniere“ als Tabelle mit Termin, Art, Ort und Trainer', 'hbaes-fcs-judo' ),
					__( 'Kalender-Abo (iCal) für Handy und Computer', 'hbaes-fcs-judo' ),
					__( 'Turniere auf Wunsch auch im Veranstaltungskalender (Events Manager), mit Ort und Bild', 'hbaes-fcs-judo' ),
					__( 'Veranstaltungsorte mit öffentlichen Daten aus OpenStreetMap und Wikipedia', 'hbaes-fcs-judo' ),
					__( 'Verwaiste Veranstaltungsorte finden und aufräumen', 'hbaes-fcs-judo' ),
				),
			),
			array(
				'icon'   => 'shield',
				'titel'  => __( 'Datenschutz', 'hbaes-fcs-judo' ),
				'punkte' => array(
					__( 'Trainer nur mit Vornamen', 'hbaes-fcs-judo' ),
					__( 'Ergebnisse öffentlich nur nach Freigabe und mit gekürzten Namen (einstellbar)', 'hbaes-fcs-judo' ),
					__( 'Kalender-Abo ohne Namen', 'hbaes-fcs-judo' ),
				),
			),
		);
	}

	/**
	 * Oberster Eintrag des Changelogs aus der readme.txt.
	 *
	 * @param string $datei Pfad (zum Testen austauschbar).
	 * @return array{version:string, punkte:string[]}|array{} Leer, wenn Datei oder Changelog fehlen.
	 */
	public static function neuigkeiten( string $datei = HBAES_FCSJUDO_DIR . 'readme.txt' ): array {
		if ( ! is_readable( $datei ) ) {
			return array();
		}
		$text = (string) file_get_contents( $datei ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei des Plugins.
		if ( ! preg_match( '/^== Changelog ==\s*^= (\S+) =[ \t]*\R(.*?)(?=^=|\z)/msu', $text, $treffer ) ) {
			return array();
		}
		preg_match_all( '/^\* (.+?)\s*$/mu', $treffer[2], $punkte );
		return $punkte[1] ? array(
			'version' => $treffer[1],
			'punkte'  => $punkte[1],
		) : array();
	}

	/**
	 * Aufzählung.
	 *
	 * @param string[] $punkte Texte.
	 * @return void
	 */
	private static function liste( array $punkte ): void {
		echo '<ul class="punkte">';
		foreach ( $punkte as $punkt ) {
			echo '<li>' . esc_html( $punkt ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Zweispaltige Tabelle.
	 *
	 * @param array<string, string> $zeilen Bezeichnung => Wert.
	 * @return void
	 */
	private static function tabelle( array $zeilen ): void {
		echo '<table class="daten"><tbody>';
		foreach ( $zeilen as $name => $wert ) {
			echo '<tr><th scope="row">' . esc_html( $name ) . '</th><td>' . esc_html( $wert ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
