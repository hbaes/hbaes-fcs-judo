# FCS Judo

WordPress-Plugin für den FC Schweitenkirchen 1946 e.V.: Kalender der **Judo-Turnierteilnahmen** mit Trainern,
Eltern vor Ort (Fotos) und Ergebnissen.

## Funktionen

- **Turniere** erfassen: welches Turnier, wann (auch mehrtägig), wo, Ausrichter, Ausschreibung, Status
- **Trainer** aus einer oder mehreren konfigurierbaren Rollen wählen. Angezeigt wird nur der Vorname.
- **Eltern vor Ort (Fotos):** Eltern, die sich um Fotos kümmern, als Ansprechpartner für den Pressewart (Name, Telefon, E-Mail)
- **Schritt 2 – Ergebnisse:** Judoka aus einer Stammliste, Alters- und Gewichtsklasse, Platz, Siege und Niederlagen, Medaillenspiegel
- **Mannschaften:** Name, Altersklasse, Platz, Begegnungen mit Gegner und Ergebnis, Kämpfer mit eigener Bilanz, auch zusammen mit Einzelstartern
- **Auswertung:** Medaillen (Team-Medaillen getrennt), Siege, Niederlagen und Siegquote je Judoka und Saison (Kalenderjahr), nur im Backend
- **Ergebnis-Export:** XLSX oder CSV je Saison, eine Zeile je Teilnahme
- **E-Mails an die Pressewarte:** vor dem Turnier gemeldete Judoka und Kontaktdaten der Eltern vor Ort, danach die
  Ergebnisse an alle Benutzer der Rolle „FCS Judo: Pressewart“, sobald ein Turnier
  abgeschlossen ist (über `wp_mail()`, z. B. mit `hbaes-entra-graphmail`)
- **Erinnerung:** täglich per E-Mail an die Trainer, wenn 24 Stunden nach einem Turnier kein Ergebnis eingetragen ist.
  Turniere ohne Ergebnis lassen sich nachträglich als „Ohne Teilnahme“ oder „Abgesagt“ schließen. Alle E-Mails sind einzeln abschaltbar
- **Judoka-Export/-Import:** CSV, XLSX, JSON und XML, mit Probelauf; vorhandene Judoka werden abgeglichen statt doppelt angelegt
- **Backend:** Monatskalender, Turnierliste mit Filter, Turnierhistorie je Judoka
- **Website:** Block „FCS Judo Turnierkalender“ bzw. Shortcode `[fcs_judo_kalender]` als Liste oder Monatskalender
- **Turniertabelle:** Block „Judo-Turniere“ mit Datum/Uhrzeit, Turnier, Art, Ort und Trainer (Block-Kategorie „FC Schweitenkirchen“)
- **Turnierarten:** eigene Liste im Menü, anlegen, umbenennen, sortieren und löschen. Turnierliste, Auswertung, Export und Blöcke
  lassen sich nach Art filtern
- **Adresssuche:** Halle oder Adresse beim Turnier mit Google Maps suchen und übernehmen (Schlüssel aus den Einstellungen oder aus Events Manager)
- **Veranstaltungsorte:** vorhandene werden auch an der Adresse erkannt und auf Wunsch aus OpenStreetMap und Wikipedia ergänzt
- **Kalender-Abo:** öffentlicher iCal-Feed (`/?fcsjudo_ical=1`) mit Titel, Termin, Ort und Absagen, ohne Namen
- **Veranstaltungen:** auf Wunsch alle Turniere auch in Events Manager, mit Veranstaltungsort, Kategorie „Judo“ (wählbar),
  Schlagwörtern „Judo“ und „Turnier“ und zufälligem Beitragsbild aus dem FileBird-Ordner „Abteilungen → Judo → Events“ (20 Illustrationen liegen bei)
- **Rollen:** „FCS Judo: Trainer“ (bearbeiten), „FCS Judo: Pressewart“ (lesen), „FCS Judo: Admin“ (bearbeiten und
  Einstellungen). Die Rechte `hbaes_fcsjudo_bearbeiten`, `_lesen` und `_verwalten` lassen sich auch mit Members vergeben

## Voraussetzungen

WordPress 6.8+, PHP 8.2+, die Plugins Events Manager, FileBird und Members. Läuft mit MariaDB/MySQL und lokal in WordPress Studio (SQLite).

## Einrichtung

1. Plugin aktivieren
2. Unter *FCS Judo → Einstellungen* die Trainerrolle(n) wählen, z. B. „Entra: Judo“
3. Benutzern die Rollen geben, von Hand oder über die Rollenzuordnung von `hbaes-entrasync` (Entra-Gruppe → Rolle)
4. Judoka unter *FCS Judo → Judoka* anlegen
5. Den Block oder Shortcode auf einer Seite einfügen
6. Auf Wunsch unter *FCS Judo → Einstellungen → Veranstaltungen* den Abgleich mit Events Manager einschalten

## Entwicklung

```powershell
.\tests\alle-tests.ps1                 # Integrationstests über studio wp eval-file
studio wp fcs-judo liste
```

Handbuch für Anwender mit Bildschirmfotos: [docs/handbuch.pdf](docs/handbuch.pdf).

Technische Dokumentation: [docs/architecture.md](docs/architecture.md), [docs/api-spec.md](docs/api-spec.md),
[docs/roadmap.md](docs/roadmap.md).

Lizenz: GPL-2.0-or-later · Autor: Harald Bäs-Fischlmair
