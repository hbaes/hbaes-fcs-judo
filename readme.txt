=== FCS Judo ===
Contributors: hbaes
Tags: judo, turniere, kalender, verein, ergebnisse
Requires at least: 6.8
Tested up to: 6.9
Requires PHP: 8.2
Stable tag: 2.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Kalender der Judo-Turnierteilnahmen des FC Schweitenkirchen: Turnier, Termin, Ort, Trainer, Fotoeltern und Ergebnisse.

== Description ==

* Turniere mit Termin (auch mehrtägig), Ort, Ausrichter, Ausschreibung und Status
* Trainer aus konfigurierbaren Rollen, Anzeige nur mit Vornamen
* Eltern, die sich um Fotos kümmern, als Ansprechpartner für den Pressewart
* Ergebnisse: Judoka-Stammliste, Alters- und Gewichtsklasse, Platzierung, Siege und Niederlagen, Medaillenspiegel
* Auswertung je Judoka und Saison: Medaillen, Siege, Niederlagen, Siegquote
* Backend mit Monatskalender und Liste
* Block „FCS Judo Turnierkalender“ und Shortcode [fcs_judo_kalender] für die Website
* Judoka-Stammliste als CSV, XLSX, JSON oder XML exportieren und importieren
* Öffentlicher iCal-Feed zum Abonnieren (Titel, Termin, Ort, Absagen)
* Eigene Rechte für das Plugin Members

== Installation ==

1. Plugin hochladen und aktivieren.
2. Unter FCS Judo → Einstellungen die Trainerrolle(n) festlegen.
3. Rechte hbaes_fcsjudo_bearbeiten / hbaes_fcsjudo_lesen mit Members vergeben.

== Changelog ==

= 2.2.0 =
* Auswertung je Judoka und Saison (Kalenderjahr) im Backend, Saisonübersicht beim Judoka, WP-CLI fcs-judo auswertung.

= 2.1.0 =
* iCal-Feed der Turniere zum Abonnieren, Links unter dem Kalender (Block-Schalter bzw. Shortcode-Attribut abo).

= 2.0.0 =
* Umbenennung von „FCS Turnierkalender“ (hbaes-fcs-turnierkalender) in „FCS Judo“ (hbaes-fcs-judo): Textdomain, Namespace, Präfix hbaes_fcsjudo_ für Tabellen, Option und Rechte, Shortcode [fcs_judo_kalender], WP-CLI fcs-judo. Keine Datenübernahme aus 1.x.

= 1.1.0 =
* Export und Import der Judoka (CSV, XLSX, JSON, XML) mit Probelauf, auch per WP-CLI.

= 1.0.0 =
* Erste Version.
