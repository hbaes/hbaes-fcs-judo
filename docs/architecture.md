# Architektur – FCS Judo

## Klassen (`src/`, Namespace `Hbaes\FcsJudo\`)

| Klasse | Aufgabe |
|---|---|
| `Plugin` | Singleton, erzeugt alle Dienste im Konstruktor (keine Hooks, keine DB), `starten()` registriert Hooks, `aktivieren()`, `deinstallieren()` |
| `Schema` | Tabellen per `dbDelta()`, `VERSION` + Option `hbaes_fcsjudo_schema_version`, nachgezogen bei `plugins_loaded` |
| `Einstellungen` | Option `hbaes_fcsjudo_einstellungen` (ohne Autoload), `STANDARD`, `bereinigen()` |
| `Rechte` | Capabilities `hbaes_fcsjudo_bearbeiten` / `_lesen` / `_verwalten`, Members-Gruppe, Filter `user_has_cap` (Bearbeiten ⇒ Lesen, `manage_options` ⇒ Verwalten) |
| `Rollen` | Rollen Trainer, Pressewart, Admin, einmalig angelegt (`VERSION`, nachgezogen bei `init`) |
| `Trainer` | Wählbare Trainer aus den konfigurierten Rollen, `vorname()` (nie Nachname) |
| `Turniere` | CRUD Turniere, Trainerzuordnung, Fotoeltern, `termin_text()` |
| `Arten` | Pflegbare Turnierarten (Option), Verwendung zählen |
| `Judoka` | Stammliste, `name()` mit Namensformat |
| `Ergebnisse` | Teilnahmen/Platzierungen im Einzel, Mannschaften mit Kämpfern, Medaillenspiegel |
| `Auswertung` | Medaillen und Kampfbilanz je Judoka und Saison |
| `ErgebnisExport` | Export der Ergebnisse (XLSX, CSV), eine Zeile je Teilnahme |
| `Pressemail` | E-Mails an alle Benutzer der Rolle Pressewart: vor dem Turnier und mit den Ergebnissen |
| `Erinnerung` | Tägliche E-Mail an Trainer bei fehlenden Ergebnissen (WP-Cron) |
| `Tabellendatei` | Schreibt CSV und XLSX für beide Exporte |
| `JudokaAustausch` | Export/Import der Judoka (CSV, XLSX, JSON, XML), Abgleich, Probelauf |
| `Veranstaltungen` | Abgleich Turnier → Veranstaltung in Events Manager, Veranstaltungsorte, Kategorie, Schlagwörter |
| `Ortsdaten` | Öffentliche Daten zu Veranstaltungsorten aus OpenStreetMap und Wikipedia (WP-Cron) |
| `Turnierbilder` | Beitragsbilder: Import in den FileBird-Ordner, zufällige Auswahl |
| `Kalender` | Monatsraster (Montag zuerst, volle Wochen) für Backend und Frontend |
| `Frontend` | Blöcke `hbaes-fcs-judo/kalender` und `hbaes-fcs-judo/turniere`, Block-Kategorie `fc-schweitenkirchen`, Shortcode `[fcs_judo_kalender]` |
| `Ical` | Öffentlicher iCal-Feed `/?fcsjudo_ical=1` (Hook `template_redirect`, keine Rewrite-Regeln) |
| `Cli` | `wp fcs-judo liste | ergebnisse <id> | auswertung [<jahr>] | ergebnisse-export [<jahr>] | judoka` |
| `Admin\Menue` | Menü „FCS Judo“, Assets nur auf eigenen Seiten |
| `Admin\Uebersicht` | Monatskalender + Turnierliste (Leserecht) |
| `Admin\Turnierseite` | Tab 1 Turnier (Stammdaten, Trainer, Fotoeltern), Tab 2 Teilnehmer & Ergebnisse |
| `Admin\Judokaseite` | Stammliste der Judoka mit Turnierhistorie |
| `Admin\Artenseite` | Turnierarten anlegen, umbenennen, sortieren, löschen (Bearbeitungsrecht) |
| `Admin\Auswertungsseite` | Auswertung mit Saisonauswahl (Leserecht), Saisontabelle für die Judoka-Seite |
| `Admin\Ueberseite` | Seite „Über“: Ablauf, Eckdaten, Leistungen, Rollen, eigene Rechte, Neuigkeiten aus `readme.txt` |
| `Admin\Download` | Sendet Exportdateien |
| `Admin\Einstellungsseite` | Trainerrollen, Namensformat, Ergebnisse öffentlich (Recht `hbaes_fcsjudo_verwalten`) |
| `Admin\Veranstaltungsseite` | Tab „Veranstaltungen“ der Einstellungen: Schalter, Kategorie, Bilder und Abgleich mit Events Manager (Recht `hbaes_fcsjudo_verwalten`) |
| `Admin\Meldungen` | Meldung + Formulareingaben über die admin-post-Weiterleitung (Transient je Benutzer, 5 min) |

## Ablauf

1. **Schritt 1 – Turnier:** Titel, Termin (Beginn, optional Ende bei mehrtägigen Turnieren, Uhrzeit), Ort/Adresse,
   Ausrichter, Link zur Ausschreibung, Status, interne Notiz; Trainer (Checkboxen, nur Benutzer der Trainerrollen);
   Eltern vor Ort (Fotos) (Name, Telefon, E-Mail, Notiz; max. 10), im Code und in der Datenbank `fotoeltern`.
2. **Schritt 2 – Teilnehmer & Ergebnisse:** Judoka aus der Stammliste, Alters-/Gewichtsklasse, Platz (0 = ohne),
   Siege, Niederlagen, Bemerkung. Dazu Mannschaften (Name, Altersklasse, Platz, Begegnungen mit Gegner und Ergebnis)
   mit Kämpfern (Gewichtsklasse, eigene Siege/Niederlagen). Hat eine Begegnung ein Ergebnis, zählt `Ergebnisse::bilanz()` Siege,
   Unentschieden und Niederlagen, sonst gelten die Summen von Hand. Einzel und Mannschaft sind im selben Turnier möglich. Teilnehmer können vorab (Meldung) eingetragen werden. Optional „abgeschlossen“ setzen.

Alle Formulare posten an `admin-post.php` (Nonce + Rechteprüfung), danach Weiterleitung mit Meldung.

Adresssuche mit Google Maps im Formular (`assets/admin.js`, `PlaceAutocompleteElement`): Google wird erst nach dem Klick auf den
Knopf geladen, übernommen werden Name und Adresse. Schlüssel aus der Einstellung
`maps_schluessel`, sonst aus Events Manager (`dbem_google_maps_browser_key`), ohne beide bleibt
nur der Link „In Google Maps ansehen“. Im Google-Projekt müssen Maps JavaScript API und Places API (New) aktiv sein. Ist die neue
API gesperrt, nutzt die Suche die ältere Places API wie Events Manager (Probeanfrage nach dem Klick).

## Schutzregeln

- Trainer werden **nur mit Vornamen** ausgegeben (`Trainer::vorname()`: Profilfeld `first_name`, sonst erstes Wort des
  Anzeigenamens).
- `Turniere::trainer_setzen()` nimmt nur Benutzer der Trainerrollen an, **bereits zugeordnete** Trainer bleiben auch
  ohne Rolle erhalten (Historie vergangener Turniere).
- Fotoeltern sieht nur, wer `hbaes_fcsjudo_lesen` hat und nur im Backend. Auf der Website erscheinen sie nie, auch nicht für
  angemeldete Benutzer.
- Ergebnisse im Frontend nur mit `ergebnisse_oeffentlich` oder Leserecht, Namen im Format der Einstellung
  (Standard „Vorname N.“).
- Ein Judoka mit Ergebnissen (Einzel oder Mannschaft) kann nicht gelöscht, nur deaktiviert werden. Inaktive Judoka bleiben in bestehenden
  Ergebnissen wählbar.
- Löschen eines Turniers entfernt Trainerzuordnung, Fotoeltern, Teilnahmen und Mannschaften (keine Fremdschlüssel, SQLite/MariaDB).

## Auswertung

- Saison = Kalenderjahr des Turnierbeginns (Turnier über den Jahreswechsel zählt zum alten Jahr).
- Gewertet werden Teilnahmen an Turnieren, die nicht `abgesagt` oder `ohne_teilnahme` sind und spätestens heute beginnen (sonst zählten Meldungen).
- Medaillen = Plätze 1 bis 3. Siegquote = Siege / (Siege + Niederlagen), ohne erfasste Kämpfe leer.
- Ein Start in einer Mannschaft ist eine eigene Teilnahme (Einzel + Mannschaft = 2). Ihre Medaille zählt nur als
  `team_medaillen`, die eigenen Kämpfe zählen zur Kampfbilanz.
- Sortierung: Gold, Silber, Bronze, Team-Medaillen, Siege, wenige Niederlagen, Name.
- Volle Namen, deshalb nur mit `hbaes_fcsjudo_lesen` und nicht im Frontend. Links zur Stammliste nur mit Bearbeitungsrecht.

## Export der Ergebnisse

- Eine Zeile je Teilnahme, gewertet wie die Auswertung: Saison, Beginn, Ende, Turnier, Art, Ort, Nachname, Vorname, Jahrgang,
  Altersklasse, Gewichtsklasse, Platz, Siege, Niederlagen, Wettbewerb (Einzel/Mannschaft), Mannschaft.
  Bei Mannschaften eine Zeile je Kämpfer, Platz = Platz der Mannschaft. Ohne Platzierung ist Platz leer.
- Keine Trainer, Fotoeltern, Notizen und Bemerkungen (die Dateien werden weitergegeben).
- XLSX mit echten Datumswerten und Filtern, CSV mit Datum JJJJ-MM-TT. Nur mit `hbaes_fcsjudo_bearbeiten` und Nonce.

## E-Mail an die Pressewarte

- Auslöser: Ein Turnier wird durch Speichern im Backend meldereif, d. h. Status `abgeschlossen` und mindestens ein Platz
  oder Kampf eingetragen (Einzel oder Mannschaft). Die Reihenfolge ist egal. PHP-Dienste und WP-CLI lösen nichts aus.
- `Admin\Turnierseite` vergleicht vorher und nachher. Korrekturen senden nicht erneut, erneutes Abschließen
  (Geplant → Abgeschlossen) schon.
- Empfänger: Benutzer mit der Rolle `hbaes_fcsjudo_pressewart` (auch als Zusatzrolle), nicht alle mit Leserecht. Jeder
  bekommt eine eigene E-Mail. Versand über `wp_mail()`, Fehler erscheinen als Meldung, das Turnier bleibt gespeichert.
- Inhalt (reiner Text): Turnier, Termin, Ort, Ausrichter, Vornamen der Trainer, Namen der Eltern vor Ort, Ergebnisse mit
  vollen Namen. Keine Kontaktdaten, Notizen, Bemerkungen und Jahrgänge.

**Vor dem Turnier** (`vorab_senden()`, im täglichen Cron-Lauf `hbaes_fcsjudo_erinnerung`):

- Geplante Turniere, die heute oder in den nächsten `vorab_tage` Tagen beginnen (Standard 3, höchstens 14).
- Einmal je Termin: `turniere.vorab_fuer` merkt den Beginn, für den verschickt wurde. Nach einer Verschiebung kommt die
  E-Mail erneut. Scheitern alle E-Mails, versucht es der nächste Lauf wieder.
- Inhalt: Turnierdaten mit Adresse, Eltern vor Ort mit Telefon und E-Mail, gemeldete Judoka und Mannschaften mit vollen
  Namen und Klassen. Keine Notizen und Jahrgänge.

Schalter im Tab „E-Mails“ der Einstellungen: `mail_vorab`, `mail_ergebnisse`, `mail_erinnerung` (alle an). Während der Abschaltung
abgeschlossene Turniere werden nicht nachträglich gemeldet.

## Status

- `geplant`, `abgeschlossen`, `abgesagt` erscheinen öffentlich (`Turniere::OEFFENTLICH`).
- `ohne_teilnahme`: niemand vom FCS war dabei. Nur im Backend sichtbar, nicht auf der Website und nicht im iCal-Feed.

## Erinnerung an fehlende Ergebnisse

- WP-Cron `hbaes_fcsjudo_erinnerung`, täglich ab 08:00 Uhr (Zeitzone der Site). Geplant bei `init`, entfernt bei
  Deaktivierung und Deinstallation. WP-Cron braucht Seitenaufrufe oder einen System-Cron.
- Offen ist ein Turnier, wenn sein letzter Tag seit mindestens 24 Stunden vorbei ist (Turnier am Samstag: erste E-Mail am
  Montag), kein Platz oder Kampf eingetragen und es nicht `abgesagt` oder `ohne_teilnahme` ist. Abgeschlossene Turniere mit Teilnehmern ohne
  Platzierung gelten als erledigt.
- Empfänger: zugeordnete Trainer mit Trainerrolle, sonst alle wählbaren Trainer. Je Trainer eine E-Mail mit allen offenen
  Turnieren, ohne Judoka-Namen, täglich ohne Obergrenze.
- Schließen ohne Ergebnis: Knöpfe im Tab „Teilnehmer & Ergebnisse“ setzen `ohne_teilnahme` oder `abgesagt` (nur mit
  Bearbeitungsrecht, erst ab dem Turniertag und nur ohne Ergebnis).

## iCal-Feed

- Inhalt: nur Titel, Termin, Ort und Absage, für alle Benutzer gleich. Keine Trainer, Fotoeltern, Ergebnisse, Adresse,
  Notiz, Ausrichter oder Links.
- Zeitraum: letzte 12 Monate und alle kommenden Turniere.
- Eintägig mit Uhrzeit: Beginn in UTC, ohne Ende (wird nicht erfasst). Sonst ganztägig, `DTEND` = Folgetag.
- Absagen: `STATUS:CANCELLED` und „Abgesagt: “ im Titel. `UID` = `turnier-<id>@<host>`, `DTSTAMP` aus `geaendert_am`.

## Abgleich mit Events Manager

- Nur Turnier → Veranstaltung, anfangs ausgeschaltet. Auslöser: Speichern oder Schließen eines Turniers im Backend (Hook
  `hbaes_fcsjudo_turnier_gespeichert`), Löschen (`hbaes_fcsjudo_turnier_geloescht`), „Speichern und abgleichen“ und WP-CLI.
- Zuordnung über das Metafeld `_hbaes_fcsjudo_turnier_id` am Beitrag, keine Schemaänderung.
- Übertragen: Titel, Termin, Ort, Art (im Text, nach einer Umbenennung aktualisiert), Ausrichter, Ausschreibung, Absage („Abgesagt: “ im Titel, Hinweis im Text, Status von Events
  Manager). Keine Trainer, Eltern, Judoka, Ergebnisse und Notizen.
- Events Manager zeigt Absagen in Listen und Kalender nur mit der Option `dbem_events_include_status_cancelled`. Sie gilt für die
  ganze Website, deshalb nur ein Hinweis im Tab (`absagen_ausgeblendet()`), keine Änderung.
- Schlagwörter „Judo“ und „Turnier“ (`SCHLAGWOERTER`) werden bei jedem Abgleich ergänzt, eigene bleiben.
- Ohne Uhrzeit oder mehrtägig = ganztägig. Sonst Ende = Beginn, weil Turniere keine Endzeit haben.
- `ohne_teilnahme` und gelöschte Turniere: Veranstaltung in den Papierkorb. Wird das Turnier wieder öffentlich, kommt
  dieselbe Veranstaltung zurück. Gelöscht wird auch bei ausgeschaltetem Abgleich.
- Text nur überschreiben, solange er der Prüfsumme `_hbaes_fcsjudo_text` entspricht (sonst von Hand geändert).
- Orte (`passender_ort()`): 1. gleicher Name und keine widersprechende Adresse, 2. gleiche Straße mit PLZ oder Stadt, auch bei
  anderem Namen (ohne Hausnummer nur bei ähnlichem Namen), 3. Tippfehler in der Straße bei gleicher Hausnummer und fast gleichem
  Namen. Sonst neu. Orte werden nie von selbst gelöscht, vorhandene nur durch `Ortsdaten` ergänzt. Adresse „Straße 1, 85301 Ort“ wird zerlegt, Land = Standard von
  Events Manager, sonst DE.
- Verwaiste Orte (`verwaiste_orte()`): Orte mit dem Meta `_hbaes_fcsjudo_ort` (vom Plugin angelegt) oder `_hbaes_fcsjudo_ortsdaten`
  (von einem Turnier verwendet), die zu keiner Veranstaltung gehören. Veranstaltungen im Papierkorb zählen als Verwendung. Nur
  ausgewählte Orte kommen in den Papierkorb, nie automatisch.
- Trainer haben keine Rechte in Events Manager, deshalb gilt während des Abgleichs `em_object_can_manage` = true.
- `Ortsdaten` (Schalter `ortsdaten`, an): WP-Cron `hbaes_fcsjudo_ortsdaten` ergänzt Orte von Turnieren um Koordinaten,
  Bundesland (OpenStreetMap/Nominatim) und die Einleitung des Wikipedia-Artikels der Halle, sonst der Gemeinde, mit Quellen und
  Lizenzen. Nur leere Felder, nur Orte ohne Beschreibung und mit PLZ. An die Dienste gehen nur Straße, PLZ, Stadt und Land.
  Zwei Orte je Lauf, Pause nach jeder Anfrage an Nominatim, jeder Ort einmal, bei Fehlern höchstens drei Versuche
  (Metas `_hbaes_fcsjudo_ortsdaten` = `offen|erledigt`, `_hbaes_fcsjudo_ortsdaten_versuche`).
- Bild: zufällig aus dem gemeinsamen FileBird-Ordner „Abteilungen → Judo → Events“, nur wenn noch keines gesetzt ist. Die
  Illustrationen aus `assets/turnierbilder/` werden beim ersten Abgleich mit leerem Ordner oder per Knopf importiert
  (`_hbaes_fcsjudo_bild` verhindert Doppelte).
- `Requires Plugins`: Fehlt eines der Plugins, deaktiviert WordPress FCS Judo im Backend. Der Slug muss passen
  (FileBird Pro hat einen anderen Ordner als `filebird`).

## Export / Import der Judoka

- Formate: CSV (Semikolon, UTF-8-BOM; beim Import `;` `,` Tab und Windows-1252 erkannt), XLSX (eigener Schreiber und
  Leser über `ZipArchive`, erstes Blatt, Shared Strings, Inline-Strings), JSON (`{"judoka":[…]}` oder Liste), XML
  (Wurzel mit einem Kindelement je Judoka).
- Spalten: `ID` (nur Export, beim Import ignoriert), Vorname, Nachname, Jahrgang, Geschlecht, Aktiv, Notiz.
  Überschriften ohne Rücksicht auf Groß-/Kleinschreibung, mit Aliasen (`JudokaAustausch::KOPF`).
- Abgleich: Vorname + Nachname + Jahrgang (ohne Groß-/Kleinschreibung). Ohne Jahrgang in der Datei nur über den Namen,
  wenn er eindeutig ist. Vorhandene werden aktualisiert, neue angelegt, **gelöscht wird nie**. Leere Zellen ändern
  nichts. Doppelte Zeilen einer Datei werden nur einmal angelegt.
- Probelauf prüft alle Zeilen wie der echte Import (auch den Jahrgang über `Judoka::jahrgang_gueltig()`), speichert
  aber nichts.
- Schutz: nur mit `hbaes_fcsjudo_bearbeiten` und Nonce, Datei ≤ 2 MB, ≤ 5000 Zeilen, XML mit DOCTYPE/ENTITY wird
  abgelehnt, `LIBXML_NONET`. Im CSV-Export bekommen Zellen, die mit `= + - @` beginnen, ein `'` (CSV-Injection),
  der Import entfernt es wieder.

## DB-Schema (Präfix `{wp}hbaes_fcsjudo_`, INT, kein UNSIGNED)

**turniere**: `id`, `titel`, `art` (Kürzel aus `hbaes_fcsjudo_arten` oder `''`, ab Schema 4), `veranstalter`, `beginn` DATE, `ende` DATE NULL, `uhrzeit` VARCHAR(5), `ort`, `adresse`,
`link`, `status` (`geplant|abgeschlossen|abgesagt|ohne_teilnahme`), `notiz` TEXT, `vorab_fuer` DATE NULL (ab Schema 3), `erstellt_von`, `erstellt_am` (UTC),
`geaendert_am` (UTC). Index `beginn`.

**turnier_trainer**: `turnier_id`, `benutzer_id` (PK beide).

**fotoeltern**: `id`, `turnier_id`, `name`, `telefon`, `email`, `notiz`.

**judoka**: `id`, `vorname`, `nachname`, `jahrgang` (0 = unbekannt), `geschlecht` (`m|w|d|''`), `aktiv`, `notiz`.

**teilnahmen**: `id`, `turnier_id`, `judoka_id`, `altersklasse`, `gewichtsklasse`, `platz` (0 = ohne), `siege`,
`niederlagen`, `bemerkung`. UNIQUE (`turnier_id`, `judoka_id`).

**mannschaften** (ab Schema 2): `id`, `turnier_id`, `name`, `altersklasse`, `platz` (0 = ohne), `siege`, `niederlagen`
(Begegnungen), `unentschieden` (ab Schema 5), `bemerkung`. Index `turnier_id`.

**mannschaft_judoka** (ab Schema 2): `id`, `mannschaft_id`, `judoka_id`, `gewichtsklasse`, `siege`, `niederlagen`. UNIQUE
(`mannschaft_id`, `judoka_id`).

**begegnungen** (ab Schema 5): `id`, `mannschaft_id`, `gegner`, `punkte` INT NULL, `punkte_gegner` INT NULL (beide NULL = noch offen).
Index `mannschaft_id`. Beim Speichern der Ergebnisse werden alle drei Mannschaftstabellen je Turnier ersetzt (neue IDs).

`beginn`/`ende` sind Kalendertage in der Zeitzone der Site.

## Optionen, Rechte, Transients

- `hbaes_fcsjudo_einstellungen`: `trainer_rollen` (string[]), `namensformat` (`vorname_initial|vorname|voll`),
  `mail_ergebnisse`, `mail_erinnerung`, `mail_vorab` (bool), `vorab_tage` (1–14),
  `ergebnisse_oeffentlich` (bool), `maps_schluessel` (leer = aus Events Manager).
- `hbaes_fcsjudo_arten`: Turnierarten Kürzel => Bezeichnung in ihrer Reihenfolge. Fehlt die Option, gelten sechs mitgelieferte. Kürzel
  ändern sich nie, verwendete Arten lassen sich nicht löschen.
- `hbaes_fcsjudo_veranstaltungen`: `aktiv` (bool), `kategorie` (Term-ID, 0 = „Judo“), `ortsdaten` (bool).
- `hbaes_fcsjudo_schema_version`, `hbaes_fcsjudo_rollen_version`.
- Transient `hbaes_fcsjudo_meldung_<user_id>`.
- Capabilities `hbaes_fcsjudo_bearbeiten`, `hbaes_fcsjudo_lesen`, `hbaes_fcsjudo_verwalten` (Administratoren: alle).

| Rolle | Name | Rechte (dazu `read`) |
|---|---|---|
| `hbaes_fcsjudo_trainer` | FCS Judo: Trainer | bearbeiten, lesen |
| `hbaes_fcsjudo_pressewart` | FCS Judo: Pressewart | lesen |
| `hbaes_fcsjudo_admin` | FCS Judo: Admin | bearbeiten, lesen, verwalten |

Vorhandene Rollen werden nie geändert, gelöschte erst bei Aktivierung oder höherer `Rollen::VERSION` neu angelegt. Die
Trainerrolle ist Standard für `trainer_rollen`, eine gespeicherte Auswahl bleibt.

Veranstaltungen, Orte und Bilder bleiben bei der Deinstallation erhalten. Die Deinstallation löscht den Cron-Lauf, Tabellen, Optionen, Transients, die drei Rollen und die Capabilities aus allen Rollen.
