# Schnittstellen – FCS Turnierkalender

## Backend-Seiten (`admin.php?page=…`)

| Slug | Recht | Inhalt |
|---|---|---|
| `hbaes-fcstk` | `hbaes_fcstk_lesen` | Übersicht: Monatskalender (`&monat=JJJJ-MM`), Liste (`&zeitraum=kommende|vergangene|alle`, `&s=`) |
| `hbaes-fcstk-turnier` | `hbaes_fcstk_bearbeiten` | `&id=` bearbeiten, ohne id neu (`&datum=JJJJ-MM-TT` vorbelegt), `&tab=ergebnisse` |
| `hbaes-fcstk-judoka` | `hbaes_fcstk_bearbeiten` | Stammliste, `&id=` bearbeiten |
| `hbaes-fcstk-einstellungen` | `manage_options` | Einstellungen |

## admin-post-Aktionen

| Aktion | Methode | Felder |
|---|---|---|
| `hbaes_fcstk_turnier_speichern` | POST | `id`, `turnier[titel|beginn|ende|uhrzeit|ort|adresse|veranstalter|link|status|notiz]`, `trainer[]`, `fotoeltern[i][name|telefon|email|notiz]` |
| `hbaes_fcstk_ergebnisse_speichern` | POST | `id`, `teilnahmen[i][judoka_id|altersklasse|gewichtsklasse|platz|siege|niederlagen|bemerkung]`, `abschliessen` |
| `hbaes_fcstk_turnier_loeschen` | GET | `id`, Nonce `hbaes_fcstk_turnier_loeschen_<id>` |
| `hbaes_fcstk_judoka_speichern` | POST | `id`, `judoka[vorname|nachname|jahrgang|geschlecht|aktiv|notiz]` |
| `hbaes_fcstk_judoka_loeschen` | GET | `id`, Nonce `hbaes_fcstk_judoka_loeschen_<id>` |
| `hbaes_fcstk_judoka_export` | POST | `format` (`csv|xlsx|json|xml`), `nur_aktive` → Datei-Download |
| `hbaes_fcstk_judoka_import` | POST (multipart) | `datei`, `probelauf` → Meldung mit Zählung und bis zu 20 Fehlerzeilen |
| `hbaes_fcstk_einstellungen_speichern` | POST | `einstellungen[trainer_rollen][]|namensformat|ergebnisse_oeffentlich` |

POST-Aktionen nutzen die Nonce mit dem Namen der Aktion (`_wpnonce`).

## Frontend

**Block** `hbaes-fcs-turnierkalender/kalender` (dynamisch, `render.php`). Attribute:
`ansicht` (`liste|monat`), `zeitraum` (`kommende|vergangene|alle`, nur Liste), `anzahl` (1–100), `ergebnisse` (bool),
`trainer` (bool).

**Shortcode** `[fcs_turnierkalender ansicht="liste" zeitraum="kommende" anzahl="10" ergebnisse="1" trainer="1"]`
(`0|false|nein|no` schaltet aus).

Monatsnavigation über GET-Parameter `fcstk_monat=JJJJ-MM`.

## WP-CLI

```powershell
studio wp fcs-turniere liste [--von=JJJJ-MM-TT] [--bis=JJJJ-MM-TT] [--format=table|csv|json]
studio wp fcs-turniere ergebnisse <id> [--format=…]
studio wp fcs-turniere judoka [--aktiv] [--format=…]
studio wp fcs-turniere judoka-export [--format=csv|xlsx|json|xml] [--datei=<pfad>] [--aktiv]   # xlsx nur mit --datei
studio wp fcs-turniere judoka-import <datei> [--probelauf]
```

## Hooks

| Hook | Typ | Parameter |
|---|---|---|
| `hbaes_fcstk_turnier_gespeichert` | Action | `int $turnier_id`, `bool $neu` |
| `hbaes_fcstk_ergebnisse_gespeichert` | Action | `int $turnier_id`, `int $anzahl` |

## PHP-Dienste (`Plugin::instanz()->…`)

- `turniere`: `speichern( int $id, array $eingabe ): int|WP_Error`, `holen()`, `liste( array $filter )`
  (`von`, `bis`, `status[]`, `suche`, `absteigend`, `anzahl`), `loeschen()`, `trainer_setzen()`, `trainer()`,
  `trainer_fuer()`, `fotoeltern_setzen()`, `fotoeltern()`, `fotoeltern_fuer()`; statisch `bereinigen()`,
  `termin_text()`, `trainer_namen()`, `status_text()`, `datum_gueltig()`.
- `judoka`: `liste( bool $nur_aktive )`, `holen()`, `speichern()`, `loeschen(): true|WP_Error`; statisch `name()`.
- `ergebnisse`: `teilnahmen( $turnier_id )`, `fuer_judoka()`, `setzen()`, `medaillen( int[] )`; statisch
  `medaillen_text()`, `platz_text()`.
- `judoka_austausch`: `exportieren( string $format, bool $nur_aktive ): array{inhalt, mime, dateiname}|WP_Error`,
  `importieren( array $saetze, bool $probelauf ): array{neu, aktualisiert, unveraendert, fehler}`; statisch
  `lesen( string $inhalt, string $format ): array|WP_Error` (Zeilennummer => Datensatz), `format_erkennen()`.
- `trainer`: `auswahl()`, `ist_trainer()`; statisch `vorname()`.
- `frontend`: `html( array $attribute ): string` (escaped).

Die Dienste prüfen **keine Rechte**, das machen die Aufrufer.

## Fehlermeldungen (WP_Error-Codes)

`titel`, `beginn`, `ende`, `uhrzeit`, `unbekannt`, `db` (Turniere); `name`, `jahrgang`, `unbekannt`, `db`,
`ergebnisse` (Judoka); `format`, `xlsx`, `groesse`, `leer`, `zeilen`, `kopf`, `json`, `xml` (Datei) sowie je Zeile
`name`, `jahrgang`, `geschlecht`, `aktiv` (Import, als „Zeile n: …“). Die Texte sind übersetzbar und werden über `Admin\Meldungen` angezeigt.
