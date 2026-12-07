=== FLZ Elternsprechtag ===
Contributors: filzmann
Tags: elternsprechtag, terminbuchung, schule, warteliste, Elternsprechtag
Requires at least: 6.5
Tested up to: 6.8
Requires PHP: 8.1
Requires Plugins: flz_wpdb_objects, flz_ui_components
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Schulunabhängige Terminverwaltung für Elternsprechtage: Buchung, Warteliste, Eltern-Storno per Token, Benachrichtigungsmails.

== Description ==

FLZ Elternsprechtag ist eine eigenständige Fachanwendung zur Organisation von
Elternsprechtagen — ohne Schulbezug im Code, übertragbar auf andere
Organisationen (Vereine, Bildungsträger, Beratungseinrichtungen).

Funktionen:

* Terminraster pro Lehrkraft mit konfigurierbaren Slot-Längen
* Öffentliche Buchung durch Eltern (Shortcode `[flzest]` und Block), ohne Login
* Warteliste bei ausgebuchten Lehrkräften mit automatischer Nachrückung
* Self-Service-Storno der Eltern über einen signierten Link in der
  Bestätigungsmail (kein Login, kein Admin-Eingriff nötig)
* Bestätigungs- und Erinnerungsmails mit Platzhaltern (inkl. Storno-Link)
* Rollenbasierte Backoffice-Ansicht für Verwaltung und Lehrkräfte
* Read-only REST-API v1 (`flz/v1/elternsprechtag/teachers`,
  `flz/v1/elternsprechtag/availability`) für Integrationen
* Übersetzbar (Textdomain `flz-elternsprechtag`, POT-Katalog im Paket)
* Datensparsam: nur Name und E-Mail der buchenden Person, keine Konten

Abhängigkeiten: `flz_wpdb_objects` (Datenbankzugriff) und `flz_ui_components`
(Frontend-Komponenten) müssen aktiv sein. Für eine Einreichung im offiziellen
WordPress-Verzeichnis müssen diese gemeinsamen Komponenten ebenfalls im
Verzeichnis verfügbar sein oder über einen eigenen Download bereitgestellt
werden (siehe Roadmap, Punkt 6).

== Installation ==

1. `flz_wpdb_objects` und `flz_ui_components` installieren und aktivieren.
2. FLZ Elternsprechtag installieren und aktivieren.
3. Im Admin unter „FLZ Elternsprechtag“ Lehrkräfte, Zeitfenster und Mailtexte
   konfigurieren.
4. Seite mit Shortcode `[flzest]` oder dem Block „FLZ Elternsprechtag“ anlegen.

== Frequently Asked Questions ==

= Werden personenbezogene Daten gespeichert? =
Nur Name und E-Mail-Adresse der buchenden Person sowie Termindaten. Keine
Konten, keine Tracking-Daten.

= Funktioniert das Plugin ohne Schulbezug? =
Ja. Alle Texte und Datenmodelle sind schulneutral formuliert.

== Changelog ==

= 1.2.0 =
* Warteliste mit automatischer Nachrückung
* Eltern-Storno per signiertem Link (Self-Service)
* Read-only REST-API v1
* Textdomain wird auf `init` geladen, POT-Katalog beigelegt

= 1.1.0 =
* Öffentliche Buchung, Backoffice, Mailversand

== Upgrade Notice ==

= 1.2.0 =
Datenbankschema 2.7.0 (Wartelisten-Tabelle) wird beim Upgrade automatisch und
idempotent angelegt.
