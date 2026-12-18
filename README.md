# FCS Turnierkalender

WordPress-Plugin für den FC Schweitenkirchen 1946 e.V.: Kalender der **Judo-Turnierteilnahmen** mit Trainern,
Fotoeltern und Ergebnissen.

## Funktionen

- **Turniere** erfassen: welches Turnier, wann (auch mehrtägig), wo, Ausrichter, Ausschreibung, Status
- **Trainer** aus einer oder mehreren konfigurierbaren Rollen wählen. Angezeigt wird nur der Vorname.
- **Fotoeltern:** Eltern, die sich um Fotos kümmern, als Ansprechpartner für den Pressewart (Name, Telefon, E-Mail)
- **Schritt 2 – Ergebnisse:** Judoka aus einer Stammliste, Alters- und Gewichtsklasse, Platz, Siege und Niederlagen, Medaillenspiegel
- **Judoka-Export/-Import:** CSV, XLSX, JSON und XML, mit Probelauf; vorhandene Judoka werden abgeglichen statt doppelt angelegt
- **Backend:** Monatskalender, Turnierliste mit Filter, Turnierhistorie je Judoka
- **Website:** Block „FCS Turnierkalender“ bzw. Shortcode `[fcs_turnierkalender]` als Liste oder Monatskalender
- **Rechte:** `hbaes_fcstk_bearbeiten` und `hbaes_fcstk_lesen`, vergeben mit dem Plugin Members

## Voraussetzungen

WordPress 6.8+, PHP 8.2+. Läuft mit MariaDB/MySQL und lokal in WordPress Studio (SQLite).

## Einrichtung

1. Plugin aktivieren
2. Unter *Turnierkalender → Einstellungen* die Trainerrolle(n) wählen, z. B. „Entra: Judo“
3. Mit Members die Rechte an Rollen vergeben (z. B. Bearbeiten für die Judo-Verwaltung, Lesen für den Pressewart)
4. Judoka unter *Turnierkalender → Judoka* anlegen
5. Den Block oder Shortcode auf einer Seite einfügen

## Entwicklung

```powershell
.\tests\alle-tests.ps1                 # Integrationstests über studio wp eval-file
studio wp fcs-turniere liste
```

Dokumentation: [docs/architecture.md](docs/architecture.md), [docs/api-spec.md](docs/api-spec.md),
[docs/roadmap.md](docs/roadmap.md).

Lizenz: GPL-2.0-or-later · Autor: Harald Bäs-Fischlmair
