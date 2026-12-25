# Schnittstellen – FCS Judo

## Backend-Seiten (`admin.php?page=…`)

| Slug | Recht | Inhalt |
|---|---|---|
| `hbaes-fcsjudo` | `hbaes_fcsjudo_lesen` | Übersicht: Monatskalender (`&monat=JJJJ-MM`), Liste (`&zeitraum=kommende|vergangene|alle`, `&art=<kürzel>`, `&s=`) |
| `hbaes-fcsjudo-turnier` | `hbaes_fcsjudo_bearbeiten` | `&id=` bearbeiten, ohne id neu (`&datum=JJJJ-MM-TT` vorbelegt), `&tab=ergebnisse` |
| `hbaes-fcsjudo-judoka` | `hbaes_fcsjudo_bearbeiten` | Stammliste, `&id=` bearbeiten |
| `hbaes-fcsjudo-arten` | `hbaes_fcsjudo_bearbeiten` | Turnierarten |
| `hbaes-fcsjudo-auswertung` | `hbaes_fcsjudo_lesen` | `&saison=JJJJ` (0 = alle, Standard: neueste Saison mit Ergebnissen), `&art=<kürzel>` |
| `hbaes-fcsjudo-einstellungen` | `hbaes_fcsjudo_verwalten` | Einstellungen, `&tab=mails` E-Mails, `&tab=veranstaltungen` Abgleich mit Events Manager |
| `hbaes-fcsjudo-ueber` | `hbaes_fcsjudo_lesen` | Über das Plugin |

## admin-post-Aktionen

| Aktion | Methode | Felder |
|---|---|---|
| `hbaes_fcsjudo_turnier_speichern` | POST | `id`, `turnier[titel|art|beginn|ende|uhrzeit|ort|adresse|veranstalter|link|status|notiz]`, `trainer[]`, `fotoeltern[i][name|telefon|email|notiz]` |
| `hbaes_fcsjudo_ergebnisse_speichern` | POST | `id`, `teilnahmen[i][judoka_id|altersklasse|gewichtsklasse|platz|siege|niederlagen|bemerkung]`, `mannschaften[i][name|altersklasse|platz|siege|unentschieden|niederlagen|bemerkung]`, `mannschaften[i][judoka][k][judoka_id|gewichtsklasse|siege|niederlagen]`, `mannschaften[i][begegnungen][k][gegner|punkte|punkte_gegner]`, `abschliessen` |
| `hbaes_fcsjudo_turnier_schliessen` | POST | `id`, `status` (`ohne_teilnahme|abgesagt`), Nonce `hbaes_fcsjudo_turnier_schliessen_<id>` |
| `hbaes_fcsjudo_turnier_loeschen` | GET | `id`, Nonce `hbaes_fcsjudo_turnier_loeschen_<id>` |
| `hbaes_fcsjudo_judoka_speichern` | POST | `id`, `judoka[vorname|nachname|jahrgang|geschlecht|aktiv|notiz]` |
| `hbaes_fcsjudo_judoka_loeschen` | GET | `id`, Nonce `hbaes_fcsjudo_judoka_loeschen_<id>` |
| `hbaes_fcsjudo_arten_speichern` | POST | `arten[<kürzel>][name|platz|loeschen]`, `neue[i][name|platz]` |
| `hbaes_fcsjudo_judoka_export` | POST | `format` (`csv|xlsx|json|xml`), `nur_aktive` → Datei-Download |
| `hbaes_fcsjudo_judoka_import` | POST (multipart) | `datei`, `probelauf` → Meldung mit Zählung und bis zu 20 Fehlerzeilen |
| `hbaes_fcsjudo_ergebnisse_export` | POST | `saison` (0 = alle), `art` (Kürzel, leer = alle), `format` (`xlsx|csv`) → Datei-Download |
| `hbaes_fcsjudo_einstellungen_speichern` | POST | `tab` (`mails` oder leer, nur Felder dieses Tabs werden geändert), `einstellungen[trainer_rollen][]|namensformat|ergebnisse_oeffentlich|maps_schluessel|mail_ergebnisse|mail_erinnerung|mail_vorab|vorab_tage` |
| `hbaes_fcsjudo_veranstaltungen` | POST | `schritt` (`speichern|bilder|entfernen|orte`), `orte[]` (Beitrags-IDs), `veranstaltungen[aktiv|kategorie|ortsdaten]` |

POST-Aktionen nutzen die Nonce mit dem Namen der Aktion (`_wpnonce`).

## Frontend

**Block** `hbaes-fcs-judo/kalender` (dynamisch, `render.php`). Attribute:
`ansicht` (`liste|monat`), `zeitraum` (`kommende|vergangene|alle`, nur Liste), `anzahl` (1–100), `art` (Kürzel, leer = alle), `ergebnisse` (bool),
`trainer` (bool), `abo` (bool, Links zum iCal-Feed).

**Block** `hbaes-fcs-judo/turniere` („Judo-Turniere“, dynamisch): Tabelle Datum/Uhrzeit, Turnier, Art, Ort, Trainer.
Attribute `zeitraum`, `anzahl`, `art` wie oben. Beide Blöcke stehen in der Kategorie `fc-schweitenkirchen`.

**Shortcode** `[fcs_judo_kalender ansicht="liste" zeitraum="kommende" anzahl="10" ergebnisse="1" trainer="1" abo="1"]`
(`0|false|nein|no` schaltet aus). `art="Pokalturnier"` filtert nach Bezeichnung oder Kürzel.

Monatsnavigation über GET-Parameter `fcsjudo_monat=JJJJ-MM`.

**iCal-Feed** (GET, öffentlich): `/?fcsjudo_ical=1` → `text/calendar`, `Cache-Control: public, max-age=900`. Als Abo-Link
mit `webcal://`.

## WP-CLI

```powershell
studio wp fcs-judo liste [--von=JJJJ-MM-TT] [--bis=JJJJ-MM-TT] [--art=<art>] [--format=table|csv|json]
studio wp fcs-judo ergebnisse <id> [--format=…]
studio wp fcs-judo auswertung [<jahr>] [--art=<art>] [--format=…]   # ohne Jahr alle Saisons
studio wp fcs-judo ergebnisse-export [<jahr>] [--art=<art>] [--format=csv|xlsx] [--datei=<pfad>]   # xlsx nur mit --datei
studio wp fcs-judo veranstaltungen   # alle Turniere nach Events Manager übertragen
studio wp fcs-judo judoka [--aktiv] [--format=…]
studio wp fcs-judo judoka-export [--format=csv|xlsx|json|xml] [--datei=<pfad>] [--aktiv]   # xlsx nur mit --datei
studio wp fcs-judo judoka-import <datei> [--probelauf]
```

## Hooks

| Hook | Typ | Parameter |
|---|---|---|
| `hbaes_fcsjudo_erinnerung` | Cron (täglich) | – |
| `hbaes_fcsjudo_ortsdaten` | Cron (einmalig, bei Bedarf) | – |
| `hbaes_fcsjudo_turnier_gespeichert` | Action | `int $turnier_id`, `bool $neu` |
| `hbaes_fcsjudo_turnier_geloescht` | Action | `int $turnier_id` |
| `hbaes_fcsjudo_arten_umbenannt` | Action | `string[] $kuerzel` |
| `hbaes_fcsjudo_ergebnisse_gespeichert` | Action | `int $turnier_id`, `int $anzahl` (Einzel), `int $mannschaften` |

## PHP-Dienste (`Plugin::instanz()->…`)

- `turniere`: `speichern( int $id, array $eingabe ): int|WP_Error`, `holen()`, `liste( array $filter )`
  (`von`, `bis`, `status[]`, `art`, `suche`, `absteigend`, `anzahl`), `loeschen()`, `trainer_setzen()`, `trainer()`,
  `trainer_fuer()`, `fotoeltern_setzen()`, `fotoeltern()`, `fotoeltern_fuer()`; statisch `bereinigen()`,
  `termin_text()`, `trainer_namen()`, `status_text()`, `art_text()`, `datum_gueltig()`.
- `arten`: `verwendung(): array` (Kürzel => Anzahl), `speichern( array $vorhandene, array $neue ): true|WP_Error`; statisch
  `alle()` (Kürzel => Bezeichnung), `standard()`, `text()`, `kuerzel()` (aus Kürzel oder Bezeichnung).
- `judoka`: `liste( bool $nur_aktive )`, `holen()`, `speichern()`, `loeschen(): true|WP_Error`; statisch `name()`.
- `ergebnisse`: `teilnahmen( $turnier_id )`, `fuer_judoka()`, `setzen()`, `mannschaften( $turnier_id )`,
  `mannschaften_setzen(): int`, `medaillen( int[] )`, `hat_ergebnis( $turnier_id ): bool`; statisch `medaillen_text()`, `platz_text()`, `teilnahme_text()`, `medaille()`,
  `mannschaften_loeschen()`, `bilanz()`, `bilanz_text()`, `begegnung_text()`.
- `auswertung`: `saisons(): int[]`, `je_judoka( int $saison = 0, string $art = '' )`, `je_saison( int $judoka_id )` (Jahr => Zählung),
  `teilnahmen( int $saison = 0, int $judoka_id = 0, string $art = '' )`; statisch
  `summe()`, `siegquote(): ?int`, `siegquote_text()`.
- `ergebnis_export`: `exportieren( string $format, int $saison = 0, string $art = '' ): array{inhalt, mime, dateiname}|WP_Error`
  (Fehler `format`, `leer`, `xlsx`).
- `pressemail`: `empfaenger(): string[]`, `meldereif( int $turnier_id ): bool`,
  `senden( int $turnier_id ): array{gesendet, fehler}`, `ergebnisse_aktiv(): bool`, `vorab_faellige()`,
  `vorab_senden(): int`.
- `erinnerung`: `offene()`, `senden(): int`; statisch `planen()`, `abplanen()`.
- `judoka_austausch`: `exportieren( string $format, bool $nur_aktive ): array{inhalt, mime, dateiname}|WP_Error`,
  `importieren( array $saetze, bool $probelauf ): array{neu, aktualisiert, unveraendert, fehler}`; statisch
  `lesen( string $inhalt, string $format ): array|WP_Error` (Zeilennummer => Datensatz), `format_erkennen()`.
- `veranstaltungen`: `aktiv()`, `abgleichen( int $turnier_id ): int|WP_Error` (Beitrags-ID, -1 = entfernt, 0 = nichts zu tun),
  `alle_abgleichen(): array{abgeglichen, entfernt, fehler}`, `entfernen()`, `alle_entfernen(): int`, `veranstaltung(): int`,
  `kategorie_id()`, `orte_ergaenzen(): int`, `orte_entfernen( int[] $post_ids ): int`; statisch `verwaiste_orte()`, `verfuegbar()`, `absagen_ausgeblendet()`, `kategorien()`, `adresse_zerlegen()`,
  `passender_ort(): ?object`.
- `Ortsdaten` (über `veranstaltungen`): `vormerken( int $post_id )`, `lauf(): int`, `ergaenzen( int $post_id ): bool|WP_Error`.
- `turnierbilder`: `importieren(): array{neu, fehler}`, `bilder(): int[]`, `zufaellig(): int`, `ordner_id()`.
- `trainer`: `auswahl()`, `ist_trainer()`; statisch `vorname()`.
- `ical`: `kalender(): string` (RFC 5545); statisch `url( bool $abo = false )`.
- `frontend`: `html( array $attribute ): string`, `tabelle_html( array $attribute ): string` (escaped).

Die Dienste prüfen **keine Rechte**, das machen die Aufrufer.

## Fehlermeldungen (WP_Error-Codes)

`titel`, `beginn`, `ende`, `uhrzeit`, `unbekannt`, `db` (Turniere); `name`, `jahrgang`, `unbekannt`, `db`,
`ergebnisse` (Judoka); `name`, `doppelt`, `verwendet` (Turnierarten); `events_manager`, `ort`, `veranstaltung` (Abgleich); `format`, `xlsx`, `groesse`, `leer`, `zeilen`, `kopf`, `json`, `xml` (Datei) sowie je Zeile
`name`, `jahrgang`, `geschlecht`, `aktiv` (Import, als „Zeile n: …“). Die Texte sind übersetzbar und werden über `Admin\Meldungen` angezeigt.
