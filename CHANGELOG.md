# Changelog

Alle wesentlichen Änderungen an `flz_elternsprechtag` werden in dieser Datei
dokumentiert. Ein Datum wird erst bei einer tatsächlichen Veröffentlichung
ergänzt.

## Unreleased

## 1.2.8 (2026-12-26)

- Review round T4 (wordpress.org): Beim Upgrade von einer deaktivierten Legacy-Version lädt `FlzestSchemaMigrator::rename_legacy_capability()` nach dem Aktualisieren der Rollen-Option den WordPress-Rollen-Cache neu (`wp_roles()->for_site()`), damit die anschließenden `add_role()`/`add_cap()`-Aufrufe in der Aktivierung die migrierte Capability `flzest` nicht überschreiben. Regressionstest in `tests/test-legacy-prefix-migrationTest.php`; verifiziert per Upgrade-Szenario auf frischer WordPress-Installation mit WP_DEBUG=true (Cache und DB enthalten danach `flzest`/`flzest_editor`, keine Legacy-Namen, kein debug.log).

## 1.2.7 (2026-12-23)

- Migration (DB 2.8.0): Legacy-Tabellen `flz_est_*` werden idempotent auf `flzest_*` umbenannt (RENAME, nur wenn Ziel fehlt), Capability `flz_est` -> `flzest` in allen Rollen. Test: `tests/test-legacy-prefix-migrationTest.php`.

- Sicherheitsfix (wordpress.org-Review): Der Wartelisten-Pfad speichert
  ausschließlich einen neuen Elterndatensatz (`FlzEstParent::new_record_copy()`);
  ein über eine gebuchte Termin-ID geladenes, bereits persistiertes Eltern-Objekt
  wird nicht mehr per UPDATE überschrieben (`flzest_join_waitlist()`,
  `flzest_set_parent()`). Regressionstest:
  `tests/test-waitlist-parent-isolationTest.php`.
- Warteliste (Einstellung `WaitlistEnabled`, Standard aus): Bei belegtem Termin kann
  das Elternformular auf die Warteliste setzen; frei werdende Termine (Stornierung,
  Admin-Leerung, automatische Freigabe) werden automatisch an den ältesten
  Wartelisteneintrag vergeben und per Mail bestätigt.
- Self-Service-Stornierung: Buchungsmails enthalten einen signierten Stornolink
  (neuer Platzhalter `{cancel_link}` / `{cancel_url}`), der den Termin per Token
  (`hash_equals`) freigibt und die Warteliste befördert.
- Datenbankversion 2.7.0: additive Migration ergänzt `cancelToken` an
  `flzest_appointments` und die neue Tabelle `flzest_waitlists`
  (eindeutig pro Lehrkraft + Elterndatensatz).
- Korrektur der Prefix-Migration (DB 2.8.0): Die Wartelisten-Tabelle heißt
  abgeleitet aus der Klasse `FlzestWaitlist` tatsächlich `flzest_waitlists`
  (Plural-s); das Rename-Mapping `flz_est_waitlist` griff nie und wurde auf
  `flz_est_waitlists` -> `flzest_waitlists` korrigiert. Zusätzlich wird
  `FlzestWaitlist::create_table()` idempotent bei jedem Upgrade ausgeführt,
  damit auch ein Upgrade von >= 2.7.0 die Tabelle anlegt. Klassen- und
  Testklassen-Namen vereinheitlicht (`FlzestAppointment` statt `flzEstAppointment`).
- Self-contained: vendored Kopien von `flz_db_objects` und `flz_ui_components`
  unter `lib/` (Loader mit Sentinel-Guards), `Requires Plugins`-Header entfernt;
  das Plugin ist allein lauffähig und ins wordpress.org-Verzeichnis einreichbar.

## 1.2.6 (2026-12-16)

- Review-Runde 4 (wordpress.org): Aktivierungs-Fatal gefixt (doppelt backtick-quotete
  Tabellennamen an wpdb-Zeilenmethoden; `validated_table_name_plain()` reicht den
  nackten Namen weiter). Alle Template-Echos escaped über
  `wp_kses(..., flzlib_ui_components_kses_allowed_html())` mit dokumentierter
  Allowlist (Formular-Controls + Inline-SVG, Event-Handler bleiben verboten).
  Geteilte vendored Libraries auf 6-Zeichen-Präfix `flzlib_` umbenannt.
  Verifiziert per Clean Install (WP_DEBUG=true): Aktivierung fehler- und
  ausgabefrei, alle Tabellen angelegt, Plugin Check 0 Errors.

## 1.2.5 (2026-12-09)

- - Review round 3 (wordpress.org): `esc_sql()`-Markierung aller intern validierten Tabellennamen (Migrator, Privacy, Model), Nonce-Hinweise an read-only GET-Stellen und signierten Token-Links per `phpcs:ignore` dokumentiert, `WordPress.DB.DirectDatabaseQuery`-Hinweise mit Begründung unterdrückt, vendored Libs aktualisiert (`flz_db_objects` 2.1.2, `flz_ui_components` 0.2.1-rc.4). PCP-Scan (alle Kategorien): 0 Errors, 44 Warnings (nur strukturelle Präfix-Hinweise der vendored Libs).

## 1.2.4 (2026-12-09)

- Review-Runde 2 (wordpress.org): Deklarationen auf den einheitlichen Präfix
  `flzest_`/`FLZEST_` vereinheitlicht (Namespace `flzest`; Tabellen- und
  Capability-Namen bleiben aus Bestandsgründen `flz_est*`), Template-Variablen
  präfixiert, `load_plugin_textdomain()` entfernt (Directory-Plugins laden
  Übersetzungen seit WP 4.6 automatisch), vendored `flz_db_objects` protokolliert
  via `wp_trigger_error()` statt direktem PHP-Logging.

## 1.2.3 (2026-12-09)

- Review-Fixes (wordpress.org, P0):
  - SQL-Bezeichner (Tabellen-, Spalten-, Schema-Namen) werden zentral in
    Backticks gequotet (`FlzlibDbObject::validated_identifier()` +
    `quote_schema_identifiers()`); reservierte MySQL-Schlüsselwörter wie
    `start`/`end` als Spaltennamen produzieren sonst auf MySQL einen
    Aktivierungs-Fatal (unquoted `end` in CREATE TABLE).
  - Inline-`<script>`-Alert nach Admin-Aktionen entfernt; stattdessen
    `wp_admin_notice()` — kein Inline-JS mehr.
  - Vendored-Loader verankert die Asset-URL an `plugins_url( 'lib/…',
    WP_PLUGIN_DIR/<slug>/<hauptdatei> )` statt am Realpath-Verzeichnisnamen.

## 1.2.2 (2026-12-09)

- readme.txt: `Tested up to` auf 7.2 angehoben — der automatisierte Upload-Scan
  auf wordpress.org lehnt `Tested up to: 7.1 < 7.2` als ERROR ab
  (`outdated_tested_upto_header`).
- PHPUnit wieder lauffähig: `phpunit/phpunit ^9.6` und `yoast/phpunit-polyfills`
  in `require-dev`, neues `tests/bootstrap.php` lädt die vendored Libraries und
  Plugin-Klassen ohne WordPress, Testdatei auf das `test-`-Präfix der
  phpunit.xml.dist umbenannt, `scripts/check-fast` führt PHPUnit aus, sobald
  `vendor/bin/phpunit` installiert ist.

## 1.2.1 (2026-12-09)

- Prefix-Vertrag repariert: 15 globale Funktionen (u. a. `processAppointmentForm`,
  `sendMails`, `setParent`, `redirectToThankYouPage`) und die globale Konstante
  `SECONDS_IN_MINUTE` trugen kein aus dem Slug abgeleitetes Präfix und konnten mit
  anderen Plugins kollidieren („Cannot redeclare“). Alle Symbole und Aufrufstellen
  heißen jetzt `flz_est_*` bzw. `FLZ_EST_SECONDS_IN_MINUTE`. Kein Verhaltenswechsel.
- Neuer Contract-Test `tests/function-prefix-contract-smoke.php` (tokenizerbasiert,
  über `scripts/check-fast` verankert) verhindert künftig unpräfixierte globale
  PHP-Symbole.

## 1.2.0 (2026-12-07)

- Eltern-Bestätigungsmails enthalten jetzt standardmäßig denselben
  Bestätigungsweg als Link, als deutlich beschrifteten Button und als
  kopierbares URL-Feld mit Hinweisen für Smartphone, Tablet und Desktop.
- Die neuen Platzhalter `{confirmation_link}`, `{confirmation_button}` und
  `{confirmation_url_copy}` stehen in den Mailvorlagen bereit. Beim Upgrade
  auf Datenbankversion 2.5.1 wird die Elternvorlage einmalig auf diesen
  freigegebenen Standard gesetzt.
- Sammelaktionen in der Terminverwaltung behalten sichtbare Textbeschriftungen.

## 1.2.0-rc.15

- Buchungs-E-Mails enthalten nun standardmäßig eine HTML- und eine
  Klartextvariante (`multipart/alternative`).
- Der Bestätigungslink zeigt eine eigenständige Aktivierungsseite statt des
  Buchungsformulars. Text sowie das Buttonziel (Startseite oder frisches
  Elternsprechtag-Formular) sind in den EST-Einstellungen konfigurierbar.
- Die beiden neuen Einstellungen werden beim Upgrade additiv ergänzt; bereits
  gespeicherte Werte bleiben unverändert.

## 1.2.0-rc.14

- Bearbeitbare Mailtexte und der Hinweis auf der Buchungsseite verwenden jetzt
  den kompakten WordPress-Editor; die Buchungsmails werden sicher als HTML
  versendet.

## 1.2.0-rc.13

- Die Betreff- und Textfelder jeder E-Mail-Vorlage stehen in den Einstellungen
  stets direkt untereinander.

## 1.2.0-rc.12

- Die Buchungsseite weist deutlich auf die notwendige Bestätigung per E-Mail
  hin; der Hinweis ist in den EST-Einstellungen bearbeitbar.

## 1.2.0-rc.11

- Betreff und Klartextinhalt beider Buchungs-E-Mails sind in den Einstellungen
  mit geprüften Platzhaltern bearbeitbar.
- Die Einstellungsspeicherung verwendet für Vorlagen `LONGTEXT`; bestehende
  Einstellungen bleiben beim additiven Upgrade erhalten.

## 1.2.0-rc.10

- Der Lehrkraft-Hinweis ist nun ein breites Editor-Detailfeld in der jeweiligen
  bearbeitbaren Tabellenzeile und wird mit deren regulärem Save-Button gespeichert.

## 1.2.0-rc.9

- Lehrkräfte können einen formatierten Hinweis für die Terminbuchung pflegen;
  dieser erscheint nach der Auswahl der Lehrkraft vor den freien Terminen.

## 1.2.0-rc.8

- Die Datenschutzbestätigung der öffentlichen Terminbuchung akzeptiert nun
  kompatibel die gültigen Checkboxwerte der UI-Komponenten und speichert sie
  zuverlässig.

## 1.2.0-rc.7

- Alle EST-CSV-Importe verwenden den gemeinsamen, einmalig konsumierbaren
  Prüfstand aus `flz_db_objects`.

## 1.2.0-rc.6

- Termin-CSV: geprüfte Daten werden pro Admin höchstens 15 Minuten temporär
  vorgehalten und nach separater Bestätigung ohne erneute Dateiauswahl
  importiert; nach Import oder fehlgeschlagener Bestätigung werden sie gelöscht.

## 1.2.0-rc.5

- Termin- und Lehrkräfte-CSV-Importe zeigen sichere, konkrete Hinweise für
  Validierungs- und Uploadfehler; unerwartete technische Fehler nennen
  handlungsfähige nächste Schritte ohne interne Details preiszugeben.

## 1.2.0-rc.4

- Für die sichtbare Odd-/Even-Markierung editierbarer Tabellenzeilen wird
  `flz_ui_components` ab Version `0.2.1-rc.2` benötigt.

## 1.2.0-rc.3

- Die Prüfung des nächsten Elternsprechtags parst das gespeicherte Datum
  `TT.MM.JJ` strikt als Kalendertag; Monatswechsel werden nicht mehr als
  Uhrzeit am heutigen Tag fehlinterpretiert.
- Termin- und Lehrkräftetabelle markieren ihre logischen Datenzeilen wieder
  abwechselnd, unabhängig von aufklappbaren Detailzeilen.
- WordPress-Integrationstest-Infrastruktur mit isolierter Datenbank und
  eigenem CI-Job ergänzt.

## 1.2.0-rc.2

- Schulgebundene Texte durch neutrale Plugin-, Buchungs- und Kontakttexte ersetzt.
- Synthetische Demoseeds mit eigenem Herkunftsnachweis, idempotentem Anlegen
  und bestätigtem Entfernen über die Einstellungen ergänzt. Veränderte oder
  zusätzlich referenzierte Demodaten blockieren die Entfernung vollständig.
- Frühere Einstellungen werden beim Entfernen wiederhergestellt, spätere
  manuelle Änderungen bleiben erhalten. Die Seed-Terminsuche verwendet
  vollständige Zeitstempel statt einer fehleranfälligen Datumsinterpretation.
- WordPress-Integrationstests für Seed-Lebenszyklus und geschützte Adminaktionen ergänzt.
- Den übermittelten Wert der Einwilligungscheckbox mit der serverseitigen
  Elternvalidierung abgeglichen, damit gültige Buchungen abgeschlossen werden.
- Reproduzierbare PR-/Main-CI für PHP 8.1 und 8.5 ergänzt.
- Branchgleicher Checkout beider Shared-Plugins mit sicherem `main`-Fallback
  ergänzt.
- Formale Lizenz- und Abnahmenachweise in den Delivery-Vertrag aufgenommen.
- PHP-No-Regression-Ratsche bei 10,69 Prozent remote enforced.
- Reproduzierbaren Ein-Wurzel-ZIP-Bau mit Manifest, SHA-256 und CI-Prüfung
  ergänzt.

## 1.1.0

- Additive, idempotente Migration der vier Legacy-Tabellen ergänzt.
- Deaktivierung auf vollständigen Datenerhalt umgestellt.
- Geschützte CSV-Roundtrips mit Dry-Run sowie WordPress-Datenschutzwerkzeuge
  ergänzt.
- Buchungs-, Validierungs-, Mail- und Aufbewahrungsgrenzen gehärtet.
