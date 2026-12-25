# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Kontext

Eigenes WordPress-Plugin „FCS Judo“ (Ordner `hbaes-fcs-judo`) für den FC Schweitenkirchen
1946 e.V. (FCS): Judo-Turnierteilnahmen mit Termin, Ort, Trainern (nur Vorname, aus konfigurierbaren Rollen),
Fotoeltern (Ansprechpartner für den Pressewart, in der Oberfläche immer „Eltern vor Ort (Fotos)“) und als Schritt 2 Teilnehmer/Ergebnisse aus einer Judoka-Stammliste.
Allgemeine Studio-/WP-CLI- und Datenbankregeln stehen in der Root-`CLAUDE.md` → `AGENTS.md` → `STUDIO.md` sowie
`.claude/rules/` (u. a. `INT` statt `BIGINT`, keine `UNSIGNED`). Die Schwester-Plugins `hbaes-entrasync` und
`hbaes-entra-graphmail` haben dieselbe Struktur, `hbaes-entrasync/CLAUDE.md` ist das ausführlichste Beispiel.
Bis 1.1.0 hieß das Plugin „FCS Turnierkalender“ (`hbaes-fcs-turnierkalender`, Präfix `hbaes_fcstk_`, Namespace
`Hbaes\FcsTurnierkalender`); seit 2.0.0 überall `hbaes-fcs-judo` / `hbaes_fcsjudo_` / `Hbaes\FcsJudo`, ohne Migration
(es gab keine Echtdaten). Die Plugins haben jeweils ein eigenes Git-Repository (Branch `main`). Das Site-Repo ignoriert `wp-content/plugins/*`.

## Befehle

`studio` gibt es nur in **PowerShell**, nicht in Git Bash. `php` und `composer` sind nicht im PATH. Die Zeile
„Parameterformat falsch - 65001.“ in der `studio`-Ausgabe ist harmlos.

```powershell
.\tests\alle-tests.ps1                              # alle tests/test_*.php, Exit-Code 1 bei Fehlern
.\tests\alle-tests.ps1 -Muster 'test_frontend*'     # einzelne Tests
studio wp eval-file wp-content\plugins\hbaes-fcs-judo\tests\test_turniere.php   # aus dem Site-Ordner
studio wp fcs-judo liste [--von=JJJJ-MM-TT] [--bis=…] [--format=table|csv|json]
studio wp fcs-judo ergebnisse <id>
studio wp fcs-judo auswertung [<jahr>] [--format=table|csv|json]
studio wp fcs-judo ergebnisse-export [<jahr>] [--format=csv|xlsx] [--datei=…]
studio wp fcs-judo veranstaltungen
studio wp fcs-judo judoka [--aktiv]
studio wp fcs-judo judoka-export --format=xlsx --datei=judoka.xlsx
studio wp fcs-judo judoka-import judoka.csv [--probelauf]
```

Lint (WPCS 3 über `phpcs.xml.dist`, Composer nur für phpcs): PHP 8.2 aus „Local“ mit Erweiterungen per `-d`, Composer
außerhalb des Site-Ordners installieren, weil ein Dateiwächter `vendor/` sperrt. Genaues Vorgehen in
`hbaes-entrasync/CLAUDE.md`, Abschnitt *Befehle*.

## Architektur

- PSR-4 unter `src/` (Namespace `Hbaes\FcsJudo\`) mit eigenem Autoloader `src/autoload.php`. Das Plugin läuft
  also ohne `vendor/`. **Neue Klassen** werden in `Plugin::__construct()` erzeugt (Konstruktor-Injektion) und über
  `readonly`-Eigenschaften bereitgestellt. Hooks registriert `Plugin::starten()`, Admin-Code (`Admin\…`) nur bei
  `is_admin()`. Präfix für Optionen/Hooks/Tabellen `hbaes_fcsjudo_`, Textdomain `hbaes-fcs-judo`.
- Eigene Tabellen (`Schema`, `dbDelta()`, deutsche Spaltennamen). **Bei jeder Schemaänderung `Schema::VERSION`
  erhöhen** (wird bei `plugins_loaded` nachgezogen). Keine Fremdschlüssel: `Turniere::loeschen()` entfernt Trainer,
  Fotoeltern und Teilnahmen selbst. Kein `RENAME TABLE` (SQLite-Integration).
- Dienste (`Turniere`, `Judoka`, `Ergebnisse`, `Auswertung`) prüfen **keine Rechte**, das machen Admin-Seiten (admin-post mit Nonce)
  und Frontend. Rechte nur über `Rechte::darf_bearbeiten()` / `darf_lesen()`, Bearbeiten schließt Lesen ein,
  `manage_options` das Verwalten (Filter `user_has_cap`).
- Datenschutz, nicht aufweichen: Trainer nur mit Vornamen (`Trainer::vorname()`), Fotoeltern nur mit Leserecht und
  nur im Backend, nie auf der Website, Ergebnisse öffentlich nur mit `ergebnisse_oeffentlich` und im Namensformat der
  Einstellung (Standard „Vorname N.“). Der öffentliche iCal-Feed (`Ical`) enthält nur Titel, Termin, Ort und Absage.
  Die `Auswertung` zeigt volle Namen und bleibt im Backend, mindestens mit Leserecht.
- Rollen (`Rollen`: Trainer, Pressewart, Admin) werden einmalig angelegt und danach nie geändert. Neue Rollen oder Rechte
  brauchen ein höheres `Rollen::VERSION`. Einstellungen verlangen `hbaes_fcsjudo_verwalten`, nicht `manage_options`.
- Bereits zugeordnete Trainer bleiben beim Turnier, auch wenn sie die Trainerrolle verlieren (`trainer_setzen()`).
- Admin-Formulare: Meldungen und Eingaben nach Fehlern laufen über `Admin\Meldungen` (Transient je Benutzer), nie als
  Text in der Adresse. Wiederholungszeilen (Fotoeltern, Teilnahmen) als `<template>` mit `__i__`, `assets/admin.js`
  ergänzt Zeilen, ohne JS bleiben leere Zusatzzeilen.
- Blöcke `blocks/kalender` und `blocks/turniere` (Kategorie `Frontend::KATEGORIE`) ohne Build-Schritt (kein JSX, `index.asset.php` von Hand pflegen), Stylesheet-Handle
  `hbaes-fcsjudo-frontend` wird in `Frontend::block_registrieren()` vor dem Block registriert. Block „Kalender“ und
  Shortcode rendern über `Frontend::html()`, „Judo-Turniere“ über `Frontend::tabelle_html()`.
- CSV und XLSX schreibt nur `Tabellendatei` (für `JudokaAustausch` und `ErgebnisExport`). Der Ergebnis-Export enthält
  bewusst keine Trainer, Fotoeltern, Notizen oder Bemerkungen.
- Judoka-Export/-Import (`JudokaAustausch`): ohne Bibliotheken (XLSX über `ZipArchive`). Import löscht nie, leere
  Zellen ändern nichts, Abgleich über Vorname + Nachname + Jahrgang. Ein neues Judoka-Feld braucht Einträge in
  `JudokaAustausch::SPALTEN`, `KOPF`, `normalisieren()` und `gleich()`. Prüfungen, die auch der Probelauf braucht,
  gehören in `normalisieren()` (der Probelauf ruft `Judoka::speichern()` nicht auf). XML mit DOCTYPE bleibt
  abgelehnt, CSV-Export entschärft Formeln.
- Mannschaften (`mannschaften`, `mannschaft_judoka`, `begegnungen`) liegen in `Ergebnisse`. Teilnahmen eines Judoka haben überall das Feld
  `mannschaft` ('' = Einzel). Wer Teilnahmen zählt oder löscht, muss beide Wege berücksichtigen.
- Status `ohne_teilnahme` ist nur im Backend sichtbar: Öffentliche Ausgaben filtern mit `Turniere::OEFFENTLICH`.
- E-Mail mit Ergebnissen (`Pressemail`): verschickt nur `Admin\Turnierseite`, wenn ein Turnier durch das Speichern
  meldereif wird (Vergleich vorher/nachher, kein Merker in der Datenbank). Keine Kontaktdaten, Bemerkungen oder Jahrgänge
  aufnehmen. Kontaktdaten der Eltern stehen nur in der E-Mail vor dem Turnier (`vorab_senden()`, Cron). In Tests fängt `bootstrap.php` jede E-Mail ab (`$GLOBALS['tk_mails']`).
- Tägliche Erinnerung (`Erinnerung`, WP-Cron `hbaes_fcsjudo_erinnerung`): „Ergebnis vorhanden“ entscheidet überall
  `Ergebnisse::hat_ergebnis()` (Platz oder Kampf, eine Meldung allein genügt nicht).
- Abgleich mit Events Manager (`Veranstaltungen`): nur öffentliche Angaben übertragen, eigene Texte
  und Bilder der Veranstaltung erhalten. Eigene Option `hbaes_fcsjudo_veranstaltungen`, in Tests per `$GLOBALS['tk_veranstaltungen']`.
  Testbilder nur in einen FileBird-Ordner `tktest_…` (`new Turnierbilder( … )`), nie in den echten.
- Veranstaltungsorte: Suche nach vorhandenen nur in `Veranstaltungen::passender_ort()`. `Ortsdaten` füllt im Hintergrund nur leere
  Felder von Orten ohne Beschreibung (OpenStreetMap, Wikipedia), sonst bleiben Orte unverändert. Nutzungsregeln von Nominatim
  einhalten (höchstens 1 Anfrage je Sekunde, jeder Ort nur einmal, Quellenangabe). In Tests alle HTTP-Anfragen abfangen.
- Verwaiste Orte nie automatisch löschen, nur über `Veranstaltungen::orte_entfernen()` nach Auswahl durch den Benutzer.
- Turnierarten (`Arten`, eigene Option): nie fest im Code abfragen, Turniere speichern nur das Kürzel. In Tests per
  `$GLOBALS['tk_arten']`.
- Google Maps im Turnierformular lädt erst nach einem Klick. Schlüssel nur über `Einstellungen::maps_schluessel()`
  (eigene Einstellung, sonst Events Manager).
- Seite „Über“ (`Admin\Ueberseite`): neue Funktionen in `leistungen()` ergänzen. „Neu in Version …“ liest den obersten
  Changelog-Eintrag der `readme.txt`, er muss zur Version passen (`test_ueber.php`).
- Eine neue Einstellung braucht einen Eintrag in `Einstellungen::STANDARD` und `bereinigen()`. Jeder Tab
  speichert nur seine Felder: Felder des Tabs „E-Mails“ zusätzlich in `Einstellungsseite::FELDER_MAIL` eintragen.
- Bei Änderungen an Schema, Schnittstellen oder Umfang `docs/`, `README.md` und `readme.txt` mitpflegen.

Dokumente:

- Klassen, Ablauf, Zustände, Schutzmechanismen, DB-Schema, Optionen/Metas/Transients: @docs/architecture.md
- Schnittstellen (Backend-Seite, admin-post, WP-CLI, Hooks, Optionen, PHP-Dienste, Fehlermeldungen): @docs/api-spec.md
- Erledigte und offene Aufgaben, bekannte Einschränkungen: @docs/roadmap.md

## Tests

Integrationstests gegen die laufende Studio-Seite, nur über WP-CLI und nur bei `wp_get_environment_type()` = `local`
bzw. `development`. Jedes Skript beginnt mit `require __DIR__ . '/bootstrap.php';`, prüft mit `tk_pruefen()` (Ausgabe
`OK …` / `FEHLER …`) und endet mit `tk_ende()`.

- Einstellungen kommen per `pre_option_…`-Filter aus `$GLOBALS['tk_einstellungen']`. **Die echte Option nie in Tests
  speichern.** Trainerrolle in Tests ist `tktest_trainer`.
- Testdaten nur mit Präfix `tktest_` (Turniertitel, Judoka-Nachname, Benutzer-Login) über `tk_turnier()`,
  `tk_judoka()`, `tk_benutzer()`. Das Sicherheitsnetz löscht am Anfang und Ende genau diese Daten und die Testrolle.
