# Roadmap – FCS Judo

## Erledigt (1.0.0, 2026-12-18)

- Turniere mit Termin (auch mehrtägig), Ort, Ausrichter, Ausschreibung, Status, interner Notiz
- Trainer aus konfigurierbaren Rollen, Anzeige nur Vorname
- Fotoeltern als Ansprechpartner für den Pressewart (nur mit Leserecht sichtbar)
- Schritt 2: Judoka-Stammliste, Teilnahmen mit Alters-/Gewichtsklasse, Platz, Siege/Niederlagen, Medaillenspiegel
- Backend: Monatskalender, Liste mit Filter, Turnierhistorie je Judoka
- Frontend: Block und Shortcode (Liste/Monat), Ergebnisse optional öffentlich mit Namensformat
- Rechte über Members, WP-CLI, Integrationstests, WPCS-Lint

## Erledigt (1.1.0, 2026-12-18)

- Export und Import der Judoka (CSV, XLSX, JSON, XML) mit Probelauf, Abgleich und Fehlerliste, auch per WP-CLI

## Erledigt (2.0.0, 2026-12-18)

- Umbenennung in „FCS Judo“ (`hbaes-fcs-judo`), Präfix `hbaes_fcsjudo_`, Shortcode `[fcs_judo_kalender]`, CLI
  `fcs-judo`. Keine Migration der 1.x-Daten (`hbaes_fcstk_`), weil es noch keine Echtdaten gab.

## Erledigt (2.1.0, 2026-12-25)

- Öffentlicher iCal-Feed (Abo-Link) mit Titel, Termin, Ort und Absagen, ohne Trainer

## Erledigt (2.2.0, 2026-12-25)

- Auswertung je Judoka und Saison (Kalenderjahr): Medaillen, Kampfbilanz, Siegquote, auch per WP-CLI (CSV/JSON)

## Erledigt (2.3.0, 2026-12-25)

- Eigene Rollen für Trainer, Pressewart und Admin, Recht `hbaes_fcsjudo_verwalten`, Auswertung mit Leserecht

## Erledigt (2.4.0, 2026-12-25)

- Export der Ergebnisse je Saison (XLSX, CSV), eine Zeile je Teilnahme, auch per WP-CLI

## Erledigt (2.5.0, 2026-12-25)

- Seite „Über“ nach dem Vorbild von hbaes Reisekostenabrechnung

## Erledigt (2.6.0, 2026-12-25)

- Mannschaftsturniere: Mannschaften mit Kämpfern, auch zusammen mit Einzelstartern, Team-Medaillen in der Auswertung

## Erledigt (2.6.1, 2026-12-25)

- „Fotoeltern“ heißen in der Oberfläche „Eltern vor Ort (Fotos)“ (Code und Datenbank unverändert `fotoeltern`)

## Erledigt (2.7.0, 2026-12-25)

- E-Mail mit den Ergebnissen an alle Pressewarte nach dem Abschluss eines Turniers
- Tägliche Erinnerung an die Trainer bei fehlenden Ergebnissen, Schließen als abgesagt ohne Ergebnis

## Erledigt (2.8.0, 2026-12-25)

- Status „Ohne Teilnahme“ (nur im Backend sichtbar)
- E-Mail an die Pressewarte vor dem Turnier mit gemeldeten Judoka und Kontaktdaten der Eltern vor Ort (Fotos)
- E-Mails in den Einstellungen einzeln abschaltbar

## Erledigt (2.8.1, 2026-12-25)

- Absagen auch in der Liste unter dem Monatskalender der Website erkennbar, „gemeldet“ statt „teilgenommen“ vor dem Turnier
- Handbuch als PDF

## Erledigt (2.9.0, 2026-12-25)

- Abgleich der Turniere mit Events Manager: Veranstaltungen, Orte, Kategorie, Beitragsbilder aus FileBird
- Abhängigkeit von Events Manager, FileBird und Members

## Erledigt (2.10.0, 2026-12-25)

- Schlagwörter „Judo“ und „Turnier“ an übertragenen Veranstaltungen
- Hinweis im Tab „Veranstaltungen“, solange Events Manager Absagen ausblendet
- Update und Abgleich mit MariaDB 10.11 getestet

## Erledigt (2.11.0, 2026-12-25)

- Block „Judo-Turniere“ (Tabelle), Block-Kategorie „FC Schweitenkirchen“, Feld „Art“ beim Turnier (Schema 4)
- Veranstaltungsorte auch an der Adresse erkennen, öffentliche Daten aus OpenStreetMap und Wikipedia ergänzen
- Adresssuche mit Google Maps im Turnierformular

## Erledigt (2.12.0, 2026-12-25)

- Turnierarten im Backend pflegbar (eigener Menüpunkt)

## Erledigt (2.13.0, 2026-12-25)

- Filter nach Turnierart in Turnierliste, Auswertung, Export, Blöcken, Shortcode und WP-CLI
- Art im Kalenderblock, im Ergebnis-Export und im Veranstaltungskalender
- Einstellung für den Google-Maps-Schlüssel, sonst automatisch aus Events Manager

## Erledigt (2.13.1, 2026-12-25)

- Adresssuche weicht auf die ältere Places API aus, wenn die neue gesperrt ist

## Erledigt (2.13.2, 2026-12-25)

- Eltern vor Ort (Fotos) nur noch im Backend, nicht mehr auf der Website

## Erledigt (2.14.0, 2026-12-25)

- Mannschaften: einzelne Begegnungen mit Gegner und Ergebnis, Unentschieden (Schema 5)
- Verwaiste Veranstaltungsorte im Tab „Veranstaltungen“ finden und in den Papierkorb legen

## Offen / Ideen

- Zurzeit keine.

## Bekannte Einschränkungen

- Mannschaften: Unentschieden nur bei Begegnungen, nicht bei den Kämpfen der einzelnen Judoka. Ohne JavaScript eine neue
  Mannschaft und eine neue Begegnung je Speichervorgang.
- Teilnehmerliste ohne JavaScript: zwei bis drei leere Zusatzzeilen je Formular, danach speichern und erneut öffnen.
- Abgleich mit Events Manager nur in eine Richtung. Ändert sich die Adresse eines Turniers, entsteht ein neuer
  Veranstaltungsort, der alte bleibt, bis man ihn im Tab „Veranstaltungen“ aufräumt. Zwei Hallen mit derselben Adresse werden zu einem Ort.
- Events Manager blendet Absagen von sich aus in Listen und Kalender aus (Option „Abgesagte Veranstaltungen einbeziehen?“).
- Höchstens 10 Eltern vor Ort (Fotos) je Turnier, Plätze bis 99.
- Monatsansicht im Frontend nutzt einen gemeinsamen GET-Parameter, mehrere Monatsblöcke auf einer Seite blättern
  gemeinsam.
