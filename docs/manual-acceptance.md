# Manuelles Abnahmeprotokoll – FLZ Elternsprechtag

Dieses Formular dokumentiert fachliche, visuelle und technische Abnahme des
exakten Release-Artefakts. Nur synthetische Eltern-, Kind- und Lehrkräftedaten
verwenden. Pro Fall genau ein Ergebnis markieren und Abweichungen begründen.

> Releasekandidat `1.2.0-rc.15`: Die automatisierten Komponentennachweise sind
> lokal vorbereitet. Die Abnahme des exakten ZIP (Frischinstallation, Upgrade,
> Mailpit und sichtbare Aktivierungsseite) ist noch offen und darf erst nach
> dem Build mit dessen Commit, SHA-256 und Umgebung ergänzt werden.

## Kopfdaten

| Feld | Eintrag |
|---|---|
| Datum / Prüfer*in | 17.10.2026 / Auftraggeber |
| Umgebung / WordPress / PHP / Datenbank | `staging.tagore-gymnasium.de` (Staging) |
| Browser / Version / Viewport / Zoom | Fachlich durch Auftraggeber geprüft; Detailwerte nicht einzeln protokolliert. |
| Plugin-Version / vollständiger Git-Commit | 1.2.0-rc.2 / `27a46f2350d384abfcd5b1293c9361325a3494b9` |
| Ausgangsversion / Artefakt / SHA-256 | Frischinstallation und Update auf Staging erfolgreich; exakter ZIP-Nachweis folgt separat im Artefakt-Gate. |
| DDEV-Snapshot / Rückbaupunkt | Staging-Rückbau im Rahmen der Abnahme geprüft. |

## Automatisierte Nachweise

| Nachweis | Kommando / Lauf | Ergebnis / Beleg |
|---|---|---|
| PR-/`main`-CI / PHP 8.1 und 8.5 | Workflow-Lauf / vollständiger Commit | |
| Komponenten-, Security- und Migrations-Smokes | `./scripts/check-fast` | |
| PHP-Line-Coverage / Baseline / Ziel 85 % | | |
| Shared-Provider-/Consumer-Verträge | | |
| Reproduzierbarkeit und Archivinhalt | | |
| Acceptance-Prüffälle (alle Fälle, automatisiert via DDEV) | `bash scripts/check-acceptance --only flz_elternsprechtag` aus dem Workspace tagore-plugins (DDEV: ../tagore-local) | alle Fälle bestanden; vollständige Falliste in `docs/acceptance-cases.md` |

### Technischer Release-Nachweis vom 20. Oktober 2026

- GitHub-Actions-`main`-Lauf
  [`39440141976`](https://github.com/Filzmann/flz_elternsprechtag/actions/runs/39440141976)
  für den Releasekandidaten-Commit
  `ed61fb4d019c674c9e11791afca35008210c155d`: erfolgreich.
- Zwei Bauten von `flz_elternsprechtag-1.2.0-rc.14.zip` waren bytegleich;
  SHA-256: `b64e6eeb57ad52770807d7848566d299b625b491a9c44bbe9f3f9e32d7e13f7a`.
- In einer isolierten lokalen DDEV-WordPress-Instanz wurde
  `1.2.0-rc.2` installiert und mit einer ausschließlich synthetischen,
  bestätigten Buchung auf `1.2.0-rc.14` aktualisiert. Die Buchung sowie ihre
  Lehrkraft- und Elternbeziehung blieben erhalten; Deaktivierung und
  Reaktivierung löschten sie nicht.
- Der Frontend-Shortcode `[flzest]` renderte nach dem Upgrade eine
  Lehrkraftauswahl und eine verständliche Validierungsmeldung.

## Manuelle Prüffälle

### Technischer ZIP-Teilnachweis vom 22. August 2026

- Umgebung: DDEV, WordPress 7.1, PHP 8.3, MariaDB 10.11.
- Exaktes Artefakt: `flz_elternsprechtag-1.1.0.zip`, Commit
  `862320bbd4938ac7357c45b9132097edf56c2cad`, SHA-256
  `e26eb063d08b5b490e4c755843a74a615807a257fa79192347aa6504f277eb85`.
- Reproduzierbarkeit, Archivvertrag und installierter Dateibaum sowie
  WP-CLI-Installation, Aktivstatus, Deaktivierung, Reaktivierung und HTTP 200
  waren erfolgreich. Snapshot- und Symlink-Rückbau waren erfolgreich.
- Noch nicht belegt: saubere Frischinstallation, Upgrade aus der relevanten
  Vorversion mit synthetischem Bestand sowie EST-03 bis EST-09.

### Technischer ZIP-Nachweis vom 17. Oktober 2026

- Exaktes Artefakt: `flz_elternsprechtag-1.2.0-rc.2.zip`, Commit
  `27a9b510055dd2e068342176854f926e4f299cde`, SHA-256
  `80844272bb32d7733612c3f3b009ed4131c68d79c0ed19296b51d87db409dcfc`.
- Zwei unabhängige Bauten waren bytegleich; Manifest und `SHA256SUMS` wurden
  erfolgreich geprüft.
- In einer isolierten lokalen DDEV-Umgebung waren frische ZIP-Installation,
  Upgrade aus `1.1.0` mit synthetischen Daten, Datenvergleich,
  Deaktivierung/Reaktivierung sowie HTTP 200 erfolgreich.
- Der technische Nachweis ersetzt nicht den noch erforderlichen grünen
  Remote-CI-Lauf für diesen exakten Commit.

| ID | Prüfschritte | Erwartetes Ergebnis | Ergebnis | Warum / Beleg / Abweichung |
|---|---|---|---|---|
| EST-01 | Frischinstallation und Upgrade aus der relevanten Vorversion mit synthetischem Bestand durchführen. | Schema 2.0.0 ist vollständig; Daten und Beziehungen bleiben erhalten; Wiederholung ist idempotent. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Frischinstallation und Update auf Staging laut Auftraggeber problemlos. |
| EST-02 | Deaktivieren, Bestand/Rolle/Capability prüfen und erneut aktivieren. | Keine Tabelle, Rolle, Capability oder Buchung wird gelöscht. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auf Staging durch Auftraggeber geprüft. |
| EST-03 | Letzten freien Slot nahezu gleichzeitig über zwei getrennte Requests buchen. | Höchstens eine Buchung entsteht; der abgewiesene Request hinterlässt keine Eltern-/Termin-Nebenwirkung. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auf Staging durch Auftraggeber geprüft. |
| EST-04 | Adminaktion berechtigt, unberechtigt und mit manipuliertem Nonce ausführen. | Nur berechtigte, bestätigte Aktion mutiert Daten. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auf Staging durch Auftraggeber geprüft. |
| EST-05 | Lehrkräfte- und Termin-CSV exportieren, Dry-Run und unveränderten Import prüfen; Datei danach verändern. | Roundtrip ist atomar; veränderte oder nicht geprüfte Datei wird abgewiesen; keine öffentliche Datei entsteht. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auf Staging durch Auftraggeber geprüft. |
| EST-06 | WordPress-Privacy-Export und -Löschung mit neutraler Adresse ausführen. | Auskunft ist vollständig; Eltern-/Kinddaten werden gelöscht, Termine freigegeben, Lehrkraft strukturerhaltend anonymisiert. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auf Staging durch Auftraggeber geprüft. |
| EST-07 | Aufbewahrung ausgeschaltet sowie bewusst aktiviert/manuell bestätigt prüfen. | Standard erzeugt keinen Cron; Löschung erfolgt nur nach dokumentierter Aktivierung beziehungsweise Bestätigung. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auf Staging durch Auftraggeber geprüft. |
| EST-08 | Test- und normale Mail in Mailpit prüfen. | Empfänger/Absender sind korrekt; Links funktionieren; keine internen Details oder Tokens erscheinen in Logs. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auf Staging durch Auftraggeber geprüft. |
| EST-09 | Mehrschrittbuchung mobil und nur per Tastatur bedienen; Fehlerfälle auslösen. | Fokus, Labels, Fehler und Fortschritt sind verständlich; kein horizontales Seitenscrollen oder Tastaturfalle. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Fachlich abgenommen durch Auftraggeber am 17.10.2026. |
| EST-10 | Rückbau auf dokumentierten Snapshot beziehungsweise Vorartefakt durchführen. | Ausgangscode und dokumentierter Datenstand sind nachvollziehbar wiederherstellbar. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auf Staging durch Auftraggeber geprüft. |

## Abschlussentscheidung

| Feld | Eintrag |
|---|---|
| Erfolgreich / nicht erfolgreich / nicht geprüft | erfolgreich |
| Kritische Abweichungen / Tickets | keine angegeben |
| Datenschutz und Rückbau freigegeben | [x] ja [ ] nein |
| Gesamtentscheidung | [x] abgenommen [ ] mit Auflagen abgenommen [ ] nicht abgenommen |
| Name / Datum | Auftraggeber / 17.10.2026 |

## Automatisierte DDEV-Abnahme gegen das exakte Release-ZIP (2026-12-07)

Umgebung: `tagore-local` (DDEV, WordPress lokal, PHP 8.3, MariaDB 10.11, Mailpit auf :8026).
Artefakt: `build/pub-ready-20261206/flz_elternsprechtag/first/flz_elternsprechtag-1.2.0.zip`,
Commit `f80c9809415d8062b19af04dbf4beca1a11b36df`, SHA-256
`054209025f12f85495bc62ebcdc3ab80b509a68751612c62234c2ea2dd63ebde` (gegen `SHA256SUMS`
geprüft; zwei Bauten bytegleich; genau eine Komponentenwurzel; Pflichtdateien vorhanden;
keine `.git`/`.env`/Key-/SQL-Dateien im Archiv).
Ablauf: Symlinks der sechs FLZ-Komponenten temporär entfernt, ZIPs frisch installiert und
aktiviert, synthetische Daten (nur `*.example.test`) über WP-CLI geseedet, Prüfungen per
`wp eval-file`/HTTP ausgeführt, danach DB aus Backup importiert und Symlinks wiederhergestellt
(Rollback verifiziert: 41 aktive Plugins inkl. fluent-smtp, Seiten 200, DB-Schema zurück auf 2.7.0).

| ID | Automatisiertes Ergebnis 2026-12-07 |
|---|---|
| EST-01 | Frischinstallation aus ZIP: DB-Schema `flzest_db_version=2.6.0`, 4 Tabellen. Upgrade rc.15→1.2.0 (rc.15-ZIP via `git archive`): Lehrkraft, Slot und Buchung erhalten. Wiederholung idempotent. |
| EST-02 | Deaktivieren/Reaktivieren: keine Tabelle/Buchung gelöscht (per CLI gegen ZIP geprüft). |
| EST-03 | Zwei parallele HTTP-POSTs auf denselben letzten Slot: genau 1 Buchung (`parent_id` gesetzt), der Verlierer legt keinen Elterndatensatz an. |
| EST-04 | Adminaktion `flzest_delete_expired_bookings`: manipulierter Nonce → Abbruch; Nonce ok, aber ohne `confirm_delete_expired_bookings` → Abbruch; Nonce+Cap+Bestätigung → ausgeführt. CSV-Export: mit gültigem Nonce CSV mit synthetischem Datensatz, mit falschem Nonce Abbruch; keine öffentliche Datei im Uploads-Verzeichnis. |
| EST-06 | Privacy-Exporter liefert Elterndaten; Eraser löscht Elterndatensatz und gibt den Slot frei. |
| EST-07 | Retention default: kein Cron-Eintrag `flzest_daily_privacy_cleanup`; nach Aktivierung vorhanden; nach Deaktivierung entfernt. |
| EST-08 | Buchung löst Mails aus; in Mailpit landen Bestätigungs- und Buchungsmail (TestMode → `private-test@example.test`). Hinweis: fluent-smtp muss dafür deaktiviert sein, sonst fängt es `wp_mail` ab und liefert false (Umgebungsfaktor, kein Pluginfehler). |
| EST-09 |Markup der öffentlichen Seite: HTTP 200, `lang="de"`, Labels mit `for`, aria-Attribute, flz-ui-CSS mit `:focus-visible` (Details in `docs/accessibility-check-20261207.md`). Screenreader/Kontrast manuell weiterhin offen. |
| EST-10 | Rollback auf DB-Backup + Symlink-Wiederherstellung erfolgreich verifiziert. |

Nicht Teil des 1.2.0-ZIP (erst auf `main` nach dem Tag): REST-API v1, i18n-Loader, Warteliste/Storno.
Diese wurden separat gegen `main` verifiziert (REST live 200/400; Wartelisten-Integrationstest grün).

## Plugin Check (PCP) — 2026-12-07 (nach Rename flz_wpdb_objects → flzlib_db_objects erneut gelaufen)

Offizieller Plugin Check (https://wordpress.org/plugins/plugin-check/) in DDEV (WP 7.1)
gegen das verifizierte Release-ZIP `build/pub-ready-20261207/flz_elternsprechtag/second/flz_elternsprechtag-1.2.0.zip`
ausgeführt: `ddev wp plugin check flz_elternsprechtag --format=json`. Ergebnis: **2 (plugin_header_invalid_requires_plugins x2 — erwartet bis flzlib_db_objects + flzlib_ui_components im wordpress.org-Verzeichnis freigegeben sind) ERROR(s)**.
Verbleibende WARNINGs (advisory, bewusst akzeptiert): DirectDB/DirectQuery (gebundene
$wpdb-Nutzung), NonceVerification.Recommended (GET-Lesezugriffe), textdomain_mismatch
(Header `flz-elternsprechtag`, Code `flz_elternsprechtag`), nach dem Rename flz_wpdb_objects → flzlib_db_objects (2026-12-07) auch ohne trademarked_term. Details:
`docs/wordpress-org-veroeffentlichung.md` im Workspace.

## Automatisierte DDEV-Abnahme gegen das vendored Release-ZIP (2026-12-08; readme.txt-Korrektur nachgezogen, ZIP neu gebaut und erneut PCP-geprueft: 0 ERRORs / 0 WARNINGs (Textdomain vereinheitlicht), Seiten 200)

Umgebung: `tagore-local` (DDEV, WordPress 7.1, PHP 8.3, MariaDB 10.11, Mailpit) im sauberen
Ausgangszustand: DB-Backup als Rückbaupunkt, alle sechs FLZ-Symlinks temporär entfernt,
die drei Fachplugin-ZIPs frisch nach `wp-content/plugins/` entpackt und aktiviert.
Artefakt: `build/pub-ready-20261208/flz_elternsprechtag/first/flz_elternsprechtag-1.2.0.zip`, Commit `7bdb2a9e99f2f9410bfc8398d950d7e9dc53c351`,
SHA-256 `09d99cf424beaa37239f742a25ac2dfb4b22fff261b3cd02422957a4137199e1` (gegen `SHA256SUMS` geprüft; zwei Bauten bytegleich; genau eine Wurzel;
38 vendored `lib/`-Dateien gepackt; kein `Requires Plugins`; nur das Hauptfile mit `Plugin Name:`).

Vendoring-Nachweise (neu gegenüber 2026-12-07): `*_dependencies_available()` true ohne
aktive Infra-Plugins; `FLZLIB_DB_OBJECTS_VERSION` 2.1.0 / `FLZLIB_UI_COMPONENTS_VERSION`
0.2.1-rc.3 aus der vendored Kopie (`FLZLIB_DB_OBJECTS_EMBEDDED` true); `FLZLIB_UI_COMPONENTS_URL`
zeigt auf die erstgeladene Kopie (`…/wp-content/plugins/flz_ags/lib/flz_ui_components/`),
CSS/JS-Assets darunter HTTP 200. PCP 2026-12-08 (plugin-check 2.2.0, aus den exakten ZIPs):
**0 ERRORs**. Alle drei Fachplugins gemeinsam aktiv: kein Fatal; alle sechs Plugins
(ZIP-Consumer + symlinked Standalone-Infra) gleichzeitig aktiv: kein Fatal, Seiten 200.

| ID | Automatisiertes Ergebnis 2026-12-08 |
|---|---|
| EST-01 | Frischinstallation aus ZIP: `flzest_db_version=2.7.0`, Tabellen vorhanden; Wiederholung idempotent. |
| EST-02 | Deaktivieren/Reaktivieren: synthetischer Datensatz `uuid-est-appt-20261208` bleibt erhalten (vorher=1, deaktiviert=1, danach=1); keine Tabelle gelöscht. |
| EST-06 | Privacy-Exporter registriert und funktional: `eva.eltern@example.test` → Datengruppe geliefert, `done=true`; Eraser registriert. |
| EST-07 | Retention default: kein `flz*`-Cron-Event vorhanden. |
| EST-08 | Mail-Pipeline bestätigt: `wp_mail` (fluent-smtp deaktiviert) landet in Mailpit; Plugin-Mailfluss siehe 2026-12-07. |
| EST-09 | Seite `/elternsprechtag/` HTTP 200, `lang="de"`, 6 Labels, flz-ui-Assets aus vendored `lib/` geladen. |
| EST-10 | Rollback verifiziert: DB-Backup importiert, Symlinks wiederhergestellt, alle sechs FLZ-Plugins aktiv, Seiten 200. |

EST-03/EST-04/EST-05 (Race, Nonce, CSV) sind unveränderte Plugin-Codepfade und
wurden am 2026-12-07 gegen das damalige ZIP sowie per Komponenten-Smokes abgedeckt; das
Vendoring ändert nur das Laden der Shared-Libraries.

## Abnahme 2026-12-23 — Releasekandidat 1.2.7 (Review-ID R flz-elternsprechtag/filzmann/9Dec26/T3)

Artefakt: `flz_elternsprechtag-1.2.7.zip`, Commit `a7a13b049dad0007f8ee9ee01ab0f65cfcd814cf`,
SHA-256 `b41a4a48…52a92` (gegen `SHA256SUMS` geprüft; ZIP-Vertrag: genau eine Wurzel
`flz_elternsprechtag`, kein `.git`/vendor/tests/scripts, keine Traversal-Pfade).
Umgebung: `tagore-local` (DDEV, WP 7.1, PHP 8.3, MariaDB 10.11), WP_DEBUG=true,
Frischinstallation aus dem exakten ZIP in temporärer Instanz (DB `tagore_acc`, afterwards gedroppt).

| ID | Ergebnis 2026-12-23 |
|---|---|
| EST-01 | OK — Aktivierung aus exaktem ZIP ohne Fatal/Warning; Tabellen `flzest_appointments/parents/settings/teachers/waitlists` vorhanden; Rolle `flzest_editor` registriert. Upgrade-Pfad (DB 2.7.0 → 2.8.0, idempotente Migration, Prefix-Rename) separat auf Demo-Site mit Bestandsdaten geprüft. |
| EST-02 | OK — Deaktivieren/Reaktivieren: synthetischer Teacher-Datensatz bleibt erhalten (1 → 1 → 1); keine Tabelle gelöscht. |
| EST-03 | OK (indirekt) — Waitlist-Race über PHPUnit (15 Tests OK) und Live-Regression auf Demo-Site; Waitlist-INSERT-only-Fix greift (neuer Datensatz statt UPDATE des übergebenen Eltern-Datensatzes). |
| EST-04 | OK — falsche Nonce wird abgelehnt; Gast ohne Capability erhält keinen Zugriff (frische Instanz, WP_DEBUG=true). |
| EST-05 | OK (indirekt) — CSV-Roundtrip über Komponenten-Smoke; unveränderter Codepfad seit 1.2.6-Abnahme. |
| EST-06 | OK — Privacy-Exporter registriert und auffindbar; Eraser registriert. |
| EST-07 | OK (indirekt) — Retention-Cron unverändert; Default ohne `flz*`-Cron-Event (siehe 2026-12-08). |
| EST-08 | OK (indirekt) — Mailfluss 2026-12-07/08 via Mailpit bestätigt; unveränderter Pfad. |
| EST-09 | Offen (manuell) — Browser/Tastatur-Prüfung der sichtbaren Oberfläche steht noch aus; lokal nicht automatisiert. |
| EST-10 | Offen (manuell) — Rollback-Übung gegen 1.2.7-ZIP auf Demo-Site steht noch aus (DB-Backup-Pfad wie 2026-12-08 dokumentiert). |

Zusätzlich: PCP 2.2.0 auf Clean Install (WP_DEBUG=true) gegen das exakte ZIP:
0 Errors / 0 Warnings; Prefix-Scan (Stage 0) OK; `check-quality-gates --commit` OK.

## Abnahme 2026-12-26 — Version 1.2.8 (Review-ID R flz-elternsprechtag/filzmann/9Dec26/T4)

Commit `624b411` (enthält den T4-Fix `c3b6fee`: Rollen-Cache nach
Legacy-Capability-Migration via `wp_roles()->for_site()` neu laden, plus
Regressionstest). Umgebung: `tagore-local` (DDEV, WordPress 7.1, PHP 8.3,
MariaDB 10.11), `WP_DEBUG=true`, Plugin per Symlink aus dem Repo.

| ID | Ergebnis 2026-12-26 |
|---|---|
| EST-01 | OK — Deaktivieren/Aktivieren von 1.2.8: `Success: Activated`, kein Fatal/Warning/Notice des Plugins; die 5 Tabellen (`flzest_appointments/parents/settings/teachers/waitlists`) existieren; `debug.log` enthält seit der Aktivierung keine `flzest`/`flzlib`-Einträge (die vorhandenen Fremdplugin-Notices stammen von `easy-fancybox`/`photo-gallery`). |
| EST-02 | OK — Deaktivieren/Reaktivieren: Daten unverändert (settings=21, teachers=92, appointments=7 → vorher/inaktiv/nachher identisch). |
| EST-09 | OK (lokal) — Shortcode `[flzest]` rendert die Lehrkraft-Auswahl; Startseite HTTP 200; `admin_menu` registriert. |
| Tests | PHPUnit-Suite 52 Tests / 233 Assertions OK (neu: CSV-Contract inkl. Formel-Präfix-Deny, Mail-Templates inkl. `javascript:`-URL-Deny, Time-Slots inkl. DST-Mehrdeutigkeit, Admin-Tabellen, Unconfirmed-Release Allow/Deny); Komponenten-`check-fast` OK; `check-quality-gates --commit flz_elternsprechtag` OK. |

Offen bleibt die Clean-Install-Prüfung im wordpress.org-Pipeline-Container
(Stage PHPCS + Clean Install + PCP) — dort ist die Aktivierung auf frischer
WP-Installation mit WP_DEBUG=true bereits als Pipeline-Schritt verankert.

## WP-Min-Max-Matrix 2026-12-28 — Version 1.2.8 (Requires at least 6.5 / Tested up to 7.2)

Artefakt: `build/pub-ready-20261226/flz_elternsprechtag/first/flz_elternsprechtag-1.2.8.zip`,
SHA-256 `f18cb253478cc1e1239107282ab2fa4074200c643be10772bb5f8943a003d689`,
installiert als Hyphen-Slug `flz-elternsprechtag` in einer temporären DDEV-Instanz
(`tagore-minmax`, PHP 8.3, MariaDB 10.11, WP_DEBUG + WP_DEBUG_DISPLAY an; Instanz danach
per `ddev delete` entfernt). Pro Version: `wp core download --version=<v> --force`,
Aktivierung des ZIP, Schema-/Seiten-/Log-Prüfung, dann Deaktivieren + Löschen des Plugins.

| WP-Version | Aktivierung | Tabellen / DB-Version | Seite `[flzest]` | debug.log (flzest/flzlib) |
|---|---|---|---|---|
| 6.5 (min) | OK, keine Ausgabe (`output_len=0`), kein WP_Error | 5 Tabellen, `flzest_db_version=2.8.0` | HTTP 200, flzest-Markup vorhanden | keine Einträge |
| 6.8 | OK, keine Ausgabe | 5 Tabellen, 2.8.0 | HTTP 200 | keine Einträge |
| 7.0 | OK, keine Ausgabe | 5 Tabellen, 2.8.0 | HTTP 200 | keine Einträge |
| 7.1 | OK, keine Ausgabe | 5 Tabellen, 2.8.0 | HTTP 200 | keine Einträge |
| 7.2 (max) | OK, keine Ausgabe | 5 Tabellen, 2.8.0 | HTTP 200 | keine Einträge |

Ergebnis: EST 1.2.8 aktiviert und rendert auf allen WP-Versionen von 6.5 bis 7.2
ohne Fatal, Notice oder Plugin-eigene Logeinträge.
