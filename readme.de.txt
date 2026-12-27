=== FLZ Elternsprechtag ===
Contributors: filzmann
Tags: parents-day, appointment-booking, school, scheduling, booking
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.2.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Organisationsunabhängige Terminvergabe für Elternsprechtage: öffentliche Buchung, Bestätigungs-E-Mails und ein rollenbasiertes Backoffice.

== Beschreibung ==

FLZ Elternsprechtag ist eine in sich geschlossene Anwendung zur Organisation von Elternsprechtagen — ohne schul-spezifischen Code, daher wiederverwendbar für andere Organisationen (Vereine, Bildungsträger, Beratungsstellen).

Funktionen:

* Konfigurierbares Terminraster pro Lehrkraft mit Slotlängen
* Öffentliche Buchung durch Eltern (Shortcode `[flzest]` und Block), kein Login nötig
* Bestätigungs- und Erinnerungs-E-Mails mit Platzhaltern
* Rollenbasiertes Backoffice für Verwaltung und Lehrkräfte
* Privacy-Exporter/Eraser (WordPress-Datenschutz-Werkzeuge)
* Datensparsam: nur Name und E-Mail der buchenden Person, keine Konten

In Vorbereitung für 1.3.0 (noch nicht veröffentlicht): Warteliste mit automatischer Nachrückung, Selbstbedienungs-Stornierung durch Eltern per signiertem Link, schreibgeschützte REST-API v1.

Abhängigkeiten: keine — das Plugin ist self-contained. Die verwendeten Shared-Libraries (`flz_db_objects`, `flz_ui_components`) sind als vendored Kopien unter `lib/` gebündelt und laden automatisch; kein weiteres Plugin muss installiert oder aktiv sein.

== Installation ==

1. FLZ Elternsprechtag installieren und aktivieren.
2. Im Admin unter „FLZ Elternsprechtag“ Lehrkräfte, Zeitfenster und Mailtexte konfigurieren.
3. Eine Seite mit dem Shortcode `[flzest]` oder dem Block „FLZ Elternsprechtag“ anlegen.

== Häufig gestellte Fragen ==

= Werden personenbezogene Daten gespeichert? =
Nur Name und E-Mail-Adresse der buchenden Person sowie die Termindaten. Keine Konten, kein Tracking.

= Funktioniert das Plugin ohne Schulkontext? =
Ja. Alle Texte und Datenmodelle sind organisationsneutral.

== Screenshots ==

1. 1. Terminübersicht im Backoffice (screenshot-1.png)
2. 2. Lehrkräfteverwaltung (screenshot-2.png)
3. 3. Einstellungen (screenshot-3.png)
4. 4. Öffentliches Buchungsformular (screenshot-4.png)
5. 5. Buchung Schritt 1: Lehrkraft wählen (screenshot-5.png)
6. 6. Buchung Schritt 2: Termin wählen (screenshot-6.png)
7. 7. Buchung Schritt 3: Eltern- und Schülerdaten eingeben (screenshot-7.png)
8. 8. Buchung Schritt 4: Bestätigungsseite (screenshot-8.png)

== Changelog ==

= 1.2.8 =
* Review-Runde T4 (wordpress.org): Nachdem die Legacy-Rollen-Migration die Rollen-Option aktualisiert, wird der WordPress-Rollen-Cache neu geladen (`wp_roles()->for_site()`), damit die anschließenden `add_role()`/`add_cap()`-Aufrufe während der Aktivierung die migrierte Capability `flzest` nicht mehr überschreiben. Verifiziert im Upgrade-Szenario auf einer frischen WordPress-Installation mit WP_DEBUG=true: Rollen-Cache und Datenbank enthalten `flzest`/`flzest_editor`, keine Legacy-Namen mehr; die Aktivierung erzeugt keine Fehler und keine Ausgabe.

= 1.2.7 =
* Review-Runde: Legacy-Präfix-Migration (`flz_est*` -> `flzest*`) idempotent gemacht; Warteliste mit automatischer Nachrückung, Selbstbedienungs-Stornierung per signiertem Token-Link; Sicherheitsfix auf dem Wartelisten-Pfad (neue Datensatzkopie statt UPDATE auf ein geladenes Eltern-Objekt). Verifiziert auf einer sauberen Installation mit WP_DEBUG=true und Plugin Check ohne Fehler.

= 1.2.6 =
* Review-Runde 4 (wordpress.org): Fatal bei der Aktivierung behoben (doppelt backtick-quotierte Tabellennamen an wpdb-Zeilenmethoden übergeben), gesamte Template-Ausgabe über `wp_kses()` escaped mit dokumentierter Komponenten-Allowlist (Formular-Controls + inline SVG; Event-Handler werden gestrippt), vendored Shared-Libraries auf das 6-Zeichen-Präfix `flzlib_` umbenannt (`flzlib_db_objects`, `flzlib_ui_components`). Verifiziert auf einer frischen WordPress-Installation mit WP_DEBUG=true: Aktivierung ohne Fehler/Ausgabe, alle Tabellen erstellt, Plugin Check ohne Fehler.

= 1.2.5 =
* Review-Runde 3 (wordpress.org): `esc_sql()` auf allen intern validierten Tabellennamen, Nonce-Hinweise an schreibgeschützten GET-/signierten-Token-Stellen dokumentiert, DirectDatabaseQuery-Hinweise mit Begründung unterdrückt; vendored Libs aktualisiert. PCP-Scan (alle Kategorien): 0 Fehler, 44 Warnungen (nur strukturelle Präfix-Hinweise der vendored Libs).

= 1.3.0 (in Vorbereitung auf main, noch nicht getaggt) =
* Warteliste mit automatischer Nachrückung
* Selbstbedienungs-Stornierung durch Eltern per signiertem Link
* Schreibgeschützte REST-API v1 (`flz/v1/elternsprechtag`)
* POT-Katalog enthalten; Übersetzungen laden automatisch über den Plugin-Slug (verzeichnis-gehostet seit WP 4.6)

= 1.2.3 =
* Review-Fixes: SQL-Identifier (Tabellen, Spalten, Schema) werden zentral backtick-quotiert, damit reservierte MySQL-Schlüsselwörter (`start`, `end`) als Spaltennamen funktionieren; inline `<script>`-Alert durch `wp_admin_notice()` ersetzt; vendored Loader verankert Asset-URLs über `plugins_url(..., Hauptdatei des Plugins)`.

= 1.2.2 =
* `Tested up to` auf 7.2 angehoben — der wordpress.org-Upload-Scan lehnt `Tested up to: 7.1 < 7.2` ab (`outdated_tested_upto_header`).

= 1.2.1 =
* Präfix-Vertrag korrigiert: 15 bisher ungeprefixed globale Funktionen (z. B. `sendMails`, `setParent`, `redirectToThankYouPage`) und eine globale Konstante tragen jetzt das abgeleitete Präfix `flz_est_` und können nicht mehr mit anderen Plugins kollidieren („Cannot redeclare“). Keine Verhaltensänderung.

= 1.2.0 =
* Stabiles Release nach 1.2.0-rc.15

= 1.1.0 =
* Öffentliche Buchung, Backoffice, Mailversand

== Hinweis zum Upgrade ==

= 1.2.0 =
Das Datenbank-Schema 2.6.0 wird beim Upgrade automatisch und idempotent angelegt.
