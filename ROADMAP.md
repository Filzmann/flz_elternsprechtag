# Roadmap: flz_elternsprechtag

## Prüfstatus

**Funktionsstand 1.2.0-rc.14 ohne offene P0-Befunde; Release-Gate in
Übernahmephase 5 bereit.** Deaktivierung,
geschützte CSV-Roundtrips, Testmail, Parallelbuchung, additive Legacy-Migration,
Datenschutz und Terminvalidierung sind im Code abgesichert. Komponenten-Smokes,
PHPCS, echte lokale Bestandsmigration und Aktivieren–Deaktivieren–Aktivieren
wurden geprüft. PR-/Main-CI, branchgleiche Shared-Plugins und die PHP-Ratsche
von 11,35 Prozent sind remote enforced. Der reproduzierbare ZIP-Builder ist
enforced; die isolierte Frischinstallation, das Upgrade aus RC.2 sowie
Deaktivierung, Reaktivierung und Shortcode-Rendern aus dem exakten Artefakt
wurden nachgewiesen. Das Protokoll liegt unter `docs/manual-acceptance.md`.

## P0

1. **Codevertrag erledigt:** Deaktivierung löscht keine Tabellen, Rollen oder
   Capabilities mehr; ein Komponenten-Smoke verhindert die destruktiven
   Aufrufe. Die Aktivieren–Deaktivieren–Aktivieren-Abnahme erhielt lokal
   85 Lehrkräfte, 5 Elternteile und 1004 Termine sowie Rolle und Capability.
2. **Codevertrag erledigt:** Lehrkräfte- und Terminexport verwenden einen
   Capability- und nonce-geschützten Direktdownload; der Elternsprechtag legt
   keine neuen Exportdateien im Upload-Verzeichnis an. Die beiden lokal
   vorhandenen Altdateien wurden entfernt und liefern anschließend HTTP 404.
3. **Erledigt:** Der Testmodus verwendet ausschließlich den reservierten,
   synthetischen Empfänger `private-test@example.test`; ein Smoke-Test sperrt
   Gmail-/Googlemail-Adressen. Eine visuelle Zustellungsabnahme in Mailpit
   bleibt offen.
4. **Codevertrag erledigt:** Elternspeicherung und Terminbelegung laufen in
   einer Transaktion; das Termin-Update greift atomar nur bei weiterhin leerer
   `parent_id`. Ein Konkurrenztest belegt Erfolgs- und Konfliktfall. Ein echter
   Zwei-Prozess-DDEV-Test bleibt als Integrationsnachweis offen.

## P1

1. **Codevertrag erledigt:** Lehrkräfte sowie Termine/Buchungen besitzen einen
   versionierten v1-Roundtrip mit obligatorischem Dry-Run, datei- und
   benutzergebundenem Prüfnachweis, Referenzprüfung und atomarem Import.
   Lehrkräfte werden nichtdestruktiv aktualisiert/ergänzt; Termine verlangen
   einen vollständigen Snapshot. Ein manueller Import mit synthetischem
   Komplettbestand, die Produktentscheidung zum früheren vier-spaltigen
   Vorbelegungsformat sowie ein Portabilitätspfad für Einstellungen bleiben
   offen.
2. **Erledigt:** DB-Version 2.0.0 und additive, idempotente Migration übernehmen
   Legacy-Bestände; Alt-Tabellen bleiben erhalten. Frischinstallation,
   Wiederholung, Konfliktabbruch und der reale lokale Bestand wurden geprüft.
3. **Erledigt:** Aufbewahrung ist standardmäßig aus, 24 Monate sind der
   konfigurierbare Vorschlag. WordPress-Exporter/-Eraser sowie bestätigte
   manuelle und optionale geplante Löschung sind vorhanden.
4. **Erledigt:** Absender und Empfänger werden validiert, der Absender ist
   konfigurierbar, verwendete Tokens werden entfernt und Logs enthalten weder
   Personen- noch Tokenwerte.
5. **Erledigt:** Direkte Includes aus Geschwister-Plugins entfernt; verzögerter
   Bootstrap prüft beide öffentlichen APIs und Mindestversionen defensiv.
6. PHPUnit-Runner bereitstellen und Allow-/Deny-Tests für Adminaktionen,
   CSV-Import, öffentliche Buchung, Tokenbestätigung und Fehlernebenwirkungen
   ergänzen.

## P2

1. Controllerfunktionen, Buchungsservice, Datenzugriff und Templates trennen;
   globale, uneinheitlich benannte Funktionen schrittweise präfixen.
2. Sämtliche UI-Texte mit der komponenteneigenen Textdomain übersetzbar machen
   und `Text Domain` im Plugin-Header ergänzen.
3. **Erledigt:** Terminrahmen und Slotlänge werden fachlich validiert; die
   Berechnung verwendet die WordPress-Zeitzone und ist strikt begrenzt.
4. Öffentliche Mehrschrittbuchung in DDEV per Tastatur, mobil, mit sichtbaren
   Fehlern und abgelaufenen/manipulierten Links prüfen.

## Veröffentlichungsreife (erstes Vertriebsprodukt)

Marktanalyse: `docs/market-analysis/` im Parent-Workspace (weißer Raum auf
wordpress.org, Vertriebsrang 1; Details in `07-swot-strategy-roadmap.md`).

1. Release-Artefakt für den exakten Ziel-Commit bauen und doppelt bytegleich
   verifizieren (aktuell 1.2.0-rc.16 @ `c39c573`); Zwischenstand 2026-12-06:
   `build/pub-ready-20261206/flz_elternsprechtag/` im Workspace (verifiziert).
2. `docs/manual-acceptance.md` auf den Ziel-Commit fortschreiben (EST-01…EST-10
   gegen das exakte ZIP in DDEV: Installation, Upgrade, Deaktivierung, Rückbau,
   Mail, sichtbare UI, Datenschutz); das Protokoll deckt derzeit rc.2/rc.14 ab.
3. **Erledigt 2026-12-07:** i18n — `load_plugin_textdomain()` auf `init` +
   POT-Katalog unter `languages/` (`tests/i18n-contract-smoke.php`).
4. Screenreader-/Kontrastnachweis der öffentlichen Buchung schließen (P2-Punkt 4);
   technischer Runtime-Nachweis siehe `docs/accessibility-check-20261207.md`.
5. **Teilweise erledigt 2026-12-07:** `readme.txt` im Verzeichnisformat liegt
   vor (Stable tag 1.2.0); Slug-, Plugin-Assets- und Guideline-Selfcheck
   stehen noch aus; neutrale Branding-Smokes sind vorhanden
   (`tests/neutral-demo-smoke.php`). SVN-Commit selbst erfordert das
   wordpress.org-Konto des Betreibers.
6. Abhängigkeiten (`flz_wpdb_objects`, `flz_ui_components`) müssen öffentlich
   verfügbar sein — Verzeichnis-Einreichung oder Bundle-Download auf eigener Seite.
7. **Teilweise erledigt 2026-12-07:** Warteliste, Eltern-Self-Service-Storno
   und read-only REST-API v1 (`flz/v1/elternsprechtag`) sind implementiert und
   getestet; Lehrkraft-Ansicht bleibt offen (Vergleich in
   `docs/market-analysis/03-feature-matrices.md`).
8. Tag, Push, SVN-Commit, Staging und Produktion nur mit ausdrücklicher Freigabe.
