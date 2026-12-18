# Architektur – FCS Turnierkalender

## Klassen (`src/`, Namespace `Hbaes\FcsTurnierkalender\`)

| Klasse | Aufgabe |
|---|---|
| `Plugin` | Singleton, erzeugt alle Dienste im Konstruktor (keine Hooks, keine DB), `starten()` registriert Hooks, `aktivieren()`, `deinstallieren()` |
| `Schema` | Tabellen per `dbDelta()`, `VERSION` + Option `hbaes_fcstk_schema_version`, nachgezogen bei `plugins_loaded` |
| `Einstellungen` | Option `hbaes_fcstk_einstellungen` (ohne Autoload), `STANDARD`, `bereinigen()` |
| `Rechte` | Capabilities `hbaes_fcstk_bearbeiten` / `hbaes_fcstk_lesen`, Members-Gruppe, Filter `user_has_cap` (Bearbeiten ⇒ Lesen) |
| `Trainer` | Wählbare Trainer aus den konfigurierten Rollen, `vorname()` (nie Nachname) |
| `Turniere` | CRUD Turniere, Trainerzuordnung, Fotoeltern, `termin_text()` |
| `Judoka` | Stammliste, `name()` mit Namensformat |
| `Ergebnisse` | Teilnahmen/Platzierungen, Medaillenspiegel |
| `JudokaAustausch` | Export/Import der Judoka (CSV, XLSX, JSON, XML), Abgleich, Probelauf |
| `Kalender` | Monatsraster (Montag zuerst, volle Wochen) für Backend und Frontend |
| `Frontend` | Block `hbaes-fcs-turnierkalender/kalender` und Shortcode `[fcs_turnierkalender]` |
| `Cli` | `wp fcs-turniere liste | ergebnisse <id> | judoka` |
| `Admin\Menue` | Menü „Turnierkalender“, Assets nur auf eigenen Seiten |
| `Admin\Uebersicht` | Monatskalender + Turnierliste (Leserecht) |
| `Admin\Turnierseite` | Tab 1 Turnier (Stammdaten, Trainer, Fotoeltern), Tab 2 Teilnehmer & Ergebnisse |
| `Admin\Judokaseite` | Stammliste der Judoka mit Turnierhistorie |
| `Admin\Einstellungsseite` | Trainerrollen, Namensformat, Ergebnisse öffentlich (nur `manage_options`) |
| `Admin\Meldungen` | Meldung + Formulareingaben über die admin-post-Weiterleitung (Transient je Benutzer, 5 min) |

## Ablauf

1. **Schritt 1 – Turnier:** Titel, Termin (Beginn, optional Ende bei mehrtägigen Turnieren, Uhrzeit), Ort/Adresse,
   Ausrichter, Link zur Ausschreibung, Status, interne Notiz; Trainer (Checkboxen, nur Benutzer der Trainerrollen);
   Fotoeltern (Name, Telefon, E-Mail, Notiz; max. 10).
2. **Schritt 2 – Teilnehmer & Ergebnisse:** Judoka aus der Stammliste, Alters-/Gewichtsklasse, Platz (0 = ohne),
   Siege, Niederlagen, Bemerkung. Teilnehmer können vorab (Meldung) eingetragen werden. Optional „abgeschlossen“ setzen.

Alle Formulare posten an `admin-post.php` (Nonce + Rechteprüfung), danach Weiterleitung mit Meldung.

## Schutzregeln

- Trainer werden **nur mit Vornamen** ausgegeben (`Trainer::vorname()`: Profilfeld `first_name`, sonst erstes Wort des
  Anzeigenamens).
- `Turniere::trainer_setzen()` nimmt nur Benutzer der Trainerrollen an, **bereits zugeordnete** Trainer bleiben auch
  ohne Rolle erhalten (Historie vergangener Turniere).
- Fotoeltern sieht nur, wer `hbaes_fcstk_lesen` hat (Backend und Frontend). Telefon/E-Mail erscheinen nie im Frontend.
- Ergebnisse im Frontend nur mit `ergebnisse_oeffentlich` oder Leserecht, Namen im Format der Einstellung
  (Standard „Vorname N.“).
- Ein Judoka mit Ergebnissen kann nicht gelöscht, nur deaktiviert werden. Inaktive Judoka bleiben in bestehenden
  Ergebnissen wählbar.
- Löschen eines Turniers entfernt Trainerzuordnung, Fotoeltern und Teilnahmen (keine Fremdschlüssel, SQLite/MariaDB).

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
- Schutz: nur mit `hbaes_fcstk_bearbeiten` und Nonce, Datei ≤ 2 MB, ≤ 5000 Zeilen, XML mit DOCTYPE/ENTITY wird
  abgelehnt, `LIBXML_NONET`. Im CSV-Export bekommen Zellen, die mit `= + - @` beginnen, ein `'` (CSV-Injection),
  der Import entfernt es wieder.

## DB-Schema (Präfix `{wp}hbaes_fcstk_`, INT, kein UNSIGNED)

**turniere**: `id`, `titel`, `veranstalter`, `beginn` DATE, `ende` DATE NULL, `uhrzeit` VARCHAR(5), `ort`, `adresse`,
`link`, `status` (`geplant|abgeschlossen|abgesagt`), `notiz` TEXT, `erstellt_von`, `erstellt_am` (UTC),
`geaendert_am` (UTC). Index `beginn`.

**turnier_trainer**: `turnier_id`, `benutzer_id` (PK beide).

**fotoeltern**: `id`, `turnier_id`, `name`, `telefon`, `email`, `notiz`.

**judoka**: `id`, `vorname`, `nachname`, `jahrgang` (0 = unbekannt), `geschlecht` (`m|w|d|''`), `aktiv`, `notiz`.

**teilnahmen**: `id`, `turnier_id`, `judoka_id`, `altersklasse`, `gewichtsklasse`, `platz` (0 = ohne), `siege`,
`niederlagen`, `bemerkung`. UNIQUE (`turnier_id`, `judoka_id`).

`beginn`/`ende` sind Kalendertage in der Zeitzone der Site.

## Optionen, Rechte, Transients

- `hbaes_fcstk_einstellungen`: `trainer_rollen` (string[]), `namensformat` (`vorname_initial|vorname|voll`),
  `ergebnisse_oeffentlich` (bool).
- `hbaes_fcstk_schema_version`.
- Transient `hbaes_fcstk_meldung_<user_id>`.
- Capabilities `hbaes_fcstk_bearbeiten`, `hbaes_fcstk_lesen` (Administratoren bei Aktivierung).

Die Deinstallation löscht Tabellen, Optionen, Transients und die Capabilities aus allen Rollen.
