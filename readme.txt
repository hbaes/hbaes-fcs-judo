=== FCS Judo ===
Contributors: hbaes
Tags: judo, turniere, kalender, verein, ergebnisse
Requires at least: 6.8
Tested up to: 6.9
Requires PHP: 8.2
Requires Plugins: events-manager, filebird, members
Stable tag: 2.14.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Kalender der Judo-Turnierteilnahmen des FC Schweitenkirchen: Turnier, Termin, Ort, Trainer, Eltern vor Ort (Fotos) und Ergebnisse.

== Description ==

* Turniere mit Termin (auch mehrtägig), Ort, Ausrichter, Ausschreibung und Status
* Trainer aus konfigurierbaren Rollen, Anzeige nur mit Vornamen
* Eltern vor Ort (Fotos) als Ansprechpartner für den Pressewart
* Ergebnisse: Judoka-Stammliste, Alters- und Gewichtsklasse, Platzierung, Siege und Niederlagen, Medaillenspiegel
* Mannschaften mit Platz, Begegnungen und Kämpfern, auch zusammen mit Einzelstartern
* Auswertung je Judoka und Saison: Medaillen, Siege, Niederlagen, Siegquote
* Ergebnisse als XLSX oder CSV exportieren, eine Zeile je Teilnahme
* E-Mail mit den Ergebnissen an alle Pressewarte, sobald ein Turnier abgeschlossen ist
* E-Mail an die Pressewarte vor dem Turnier mit gemeldeten Judoka und Kontaktdaten der Eltern vor Ort (Fotos)
* Tägliche Erinnerung an die Trainer, wenn nach einem Turnier Ergebnisse fehlen
* Backend mit Monatskalender und Liste
* Block „FCS Judo Turnierkalender“ und Shortcode [fcs_judo_kalender] für die Website
* Judoka-Stammliste als CSV, XLSX, JSON oder XML exportieren und importieren
* Öffentlicher iCal-Feed zum Abonnieren (Titel, Termin, Ort, Absagen)
* Abgleich mit Events Manager: Turniere als Veranstaltungen mit Ort, Kategorie, Schlagwörtern und Beitragsbild (abschaltbar)
* Eigene Rollen für Trainer, Pressewart und Admin, Rechte auch über das Plugin Members

== Installation ==

1. Events Manager, FileBird und Members installieren und aktivieren, danach dieses Plugin hochladen und aktivieren.
2. Unter FCS Judo → Einstellungen die Trainerrolle(n) festlegen.
3. Benutzern die Rollen „FCS Judo: Trainer“, „FCS Judo: Pressewart“ oder „FCS Judo: Admin“ geben.
4. Auf Wunsch unter FCS Judo → Einstellungen → Veranstaltungen den Abgleich mit Events Manager einschalten.

== Changelog ==

= 2.14.0 =
* Mannschaften: einzelne Begegnungen mit Gegner und Ergebnis, auch unentschieden. Gewonnene, unentschiedene und verlorene Begegnungen zählt das Plugin selbst.
* Verwaiste Veranstaltungsorte erkennen und aufräumen (Einstellungen, Tab „Veranstaltungen“).

= 2.13.2 =
* Eltern vor Ort (Fotos) erscheinen nicht mehr auf der Website, auch nicht für angemeldete Benutzer. Trainer und Pressewarte sehen sie im Backend.

= 2.13.1 =
* Adresssuche mit Google Maps funktioniert auch, wenn im Google-Projekt nur die ältere „Places API“ aktiv ist (wie bei Events Manager).

= 2.13.0 =
* Turnierliste, Auswertung, Ergebnis-Export und beide Blöcke lassen sich nach Turnierart filtern, der Shortcode mit art="…".
* Die Art steht jetzt auch im Block „FCS Judo Turnierkalender“, im Ergebnis-Export (neue Spalte „Art“) und im Veranstaltungskalender.
* Einstellung für den Google-Maps-Schlüssel. Bleibt sie leer, gilt der Schlüssel aus Events Manager.

= 2.12.0 =
* Neuer Menüpunkt „Turnierarten“: Arten anlegen, umbenennen, sortieren und löschen (solange kein Turnier sie verwendet).

= 2.11.0 =
* Neuer Block „Judo-Turniere“: Tabelle mit Datum/Uhrzeit, Turnier, Art, Ort und Trainer.
* Eigene Block-Kategorie „FC Schweitenkirchen“, auch für den Block „FCS Judo Turnierkalender“.
* Neues Feld „Art“ beim Turnier (Meisterschaft, Pokalturnier, Ligakampf, Freundschaftsturnier, Randori, Sonstiges).
* Adresssuche mit Google Maps beim Turnier (Schlüssel aus Events Manager).
* Abgleich mit Events Manager erkennt vorhandene Veranstaltungsorte auch an der Adresse.
* Veranstaltungsorte ohne Beschreibung bekommen Koordinaten, Bundesland und Kurztext aus OpenStreetMap und Wikipedia (abschaltbar).

= 2.10.0 =
* Übertragene Veranstaltungen bekommen die Schlagwörter „Judo“ und „Turnier“.
* Hinweis im Tab „Veranstaltungen“, solange Events Manager abgesagte Turniere ausblendet.

= 2.9.0 =
* Abgleich mit Events Manager: Turniere erscheinen auf Wunsch auch im Veranstaltungskalender, mit Ort, Kategorie und Absagen.
* 20 Illustrationen als Beitragsbilder, zufällig gewählt aus dem FileBird-Ordner „Abteilungen → Judo → Events“.
* Neuer Tab FCS Judo → Einstellungen → Veranstaltungen mit Schalter, Kategorie und Bildern.
* Die E-Mail-Einstellungen haben einen eigenen Tab.
* Benötigt jetzt die Plugins Events Manager, FileBird und Members.

= 2.8.1 =
* Website: Abgesagte Turniere sind auch in der Liste unter dem Monatskalender als abgesagt erkennbar.
* Judoka: Bei künftigen Turnieren steht „gemeldet“ statt „teilgenommen“.
* Handbuch mit Bildschirmfotos (docs/handbuch.pdf).

= 2.8.0 =
* Neuer Status „Ohne Teilnahme“: Solche Turniere stehen nur im Backend, nicht auf der Website und nicht im Kalender-Abo.
* E-Mail an die Pressewarte vor dem Turnier (Standard: 3 Tage vorher) mit gemeldeten Judoka und Kontaktdaten der Eltern vor Ort (Fotos).
* Alle E-Mails lassen sich in den Einstellungen einzeln ausschalten.

= 2.7.0 =
* Nach dem Abschluss eines Turniers bekommen alle Benutzer mit der Rolle „FCS Judo: Pressewart“ die Ergebnisse per E-Mail.
* Trainer bekommen täglich eine Erinnerung, wenn 24 Stunden nach einem Turnier noch kein Ergebnis eingetragen ist.
* Vergangene Turniere ohne Ergebnis lassen sich mit einem Klick als abgesagt schließen.

= 2.6.1 =
* „Fotoeltern“ heißen in der Oberfläche jetzt „Eltern vor Ort (Fotos)“.

= 2.6.0 =
* Mannschaftsturniere: Mannschaften mit Platz, Begegnungen und Kämpfern erfassen, auch zusammen mit Einzelstartern.
* Auswertung mit Spalte „Team-Medaillen“, eigene Kämpfe in der Mannschaft zählen zur Kampfbilanz.
* Export der Ergebnisse mit den Spalten Wettbewerb und Mannschaft.

= 2.5.0 =
* Seite „Über“ mit Ablauf, Leistungen, Rollen, eigenen Rechten und Neuigkeiten.

= 2.4.0 =
* Export der Ergebnisse (XLSX, CSV) je Saison oder für alle Saisons, auch per WP-CLI fcs-judo ergebnisse-export.
* Judoka-Formular: Das Feld Jahrgang verdeckt die Beschriftung nicht mehr.
* XLSX-Dateien haben Filter in der Kopfzeile, Gewichtsklassen wie „-40 kg“ bleiben im CSV unverändert.

= 2.3.0 =
* Eigene Rollen „FCS Judo: Trainer“, „FCS Judo: Pressewart“ und „FCS Judo: Admin“, neues Recht hbaes_fcsjudo_verwalten für die Einstellungen.
* Die Auswertung ist jetzt mit Leserecht sichtbar.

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
