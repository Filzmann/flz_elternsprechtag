# Regeln für flz_elternsprechtag

Dieses Repository enthält ausschließlich das Fachplugin
`flz-elternsprechtag`. Es verwaltet Lehrkräfte, Eltern, Kinder und Termine.
Personenbezogene Daten, Terminvergabe, CSV, E-Mail, Tokens, Rollen,
Capabilities und Schemaänderungen sind Risikogrenzen.

Die öffentlichen, versionierten Verträge von `flz_db_objects` und
`flz_ui_components` werden als vendored Kopien unter `lib/` mitgeführt
(kanonische Quellen: `repositories/flz_db_objects` und
`repositories/flz_ui_components`; Sync über `scripts/sync-vendored-libs`,
Drift-Check über `tests/check-vendored-libs-sync.sh`). `lib/loader.php` lädt sie
nur, wenn nicht bereits eine andere Kopie aktiv ist; die defensiven
Klassen-/Funktions-/Versionsprüfungen bleiben bestehen. Ein
`Requires Plugins`-Header wird bewusst nicht gesetzt — die Shared-Slugs werden
nicht ins wordpress.org-Verzeichnis eingereicht (Ablehnung 2026-12-07). Interne
Dateien anderer Repositories werden nie direkt eingebunden.

- Admin-Schreibpfade prüfen Capability und Nonce; öffentliche Buchungen prüfen
  Nonce, Eingaben, freien Slot und Nebenläufigkeit serverseitig.
- Buchung und Import sind atomar; ein Slot kann nicht doppelt belegt werden.
- Deaktivierung löscht keine Daten. Uninstall ist ein eigener genehmigter Pfad.
- Lehrkräfte sowie Termine/Buchungen besitzen versionierten CSV-Import und
  -Export mit Dry-Run; Exporte werden geschützt direkt gestreamt.
- Aufbewahrung, Auskunft, Anonymisierung und Löschung sind dokumentiert und
  testbar. Logs enthalten keine Personen- oder Tokenwerte.
- Übersetzbare Texte verwenden `flz-elternsprechtag`.

Beobachtbare Änderungen testgetrieben umsetzen. Sicherheitsgrenzen brauchen
Allow-/Deny-Fälle und das Ausbleiben verbotener Nebenwirkungen. Den vorhandenen
PHPUnit-Test sowie `./scripts/check-fast` ausführen; fehlenden Runner und
WordPress-/DDEV-Prüfung ehrlich benennen. Keine Commits, Pushes, Aktivierungen,
Imports oder Deployments ohne ausdrückliche Freigabe; nie `git add .` verwenden.

## Commit-, Coverage- und Release-Gates

- Der aktuelle Übernahmestand ist Phase 5: PR-/Main-CI, branchgleiche
  Provider-Checkouts, die PHP-Coverage-Ratsche, die Abnahme und der
  reproduzierbare Artefaktnachweis sind remote beziehungsweise lokal belegt.
  Normale Produktcommits brauchen das enforced Commit-Gate; ein Release bleibt
  nur für den explizit freigegebenen Delivery-Schritt zulässig.
- Vor jedem normalen Commit sind Status, Diff-Statistik und vollständige
  Dateiliste zu zeigen; fokussierte Tests, `./scripts/check-fast`, Shared-
  Provider-/Consumer-Tests, CI und Coverage-Gates müssen grün sein. Dateien
  werden einzeln gestaged; `git add .` bleibt verboten.
- PHP-Line-Coverage wird gegen eine gemessene No-Regression-Baseline geprüft.
  Neuer oder wesentlich geänderter Code erreicht mindestens 85 Prozent;
  Sicherheits-, Datenschutz-, Migrations- und Nebenläufigkeitsinvarianten sind
  unabhängig davon vollständig abgedeckt.
- Der PHPCOV-/Xdebug-Messjob erzwingt eine PHP-Baseline von 11,35 Prozent; das
  separate Ziel für neuen oder wesentlich geänderten Code bleibt 85 Prozent.
- `scripts/build-release` erzeugt über den kanonischen Workspace-Builder ein
  reproduzierbares Ein-Wurzel-ZIP mit Manifest und SHA-256. Das Artefakt-Gate
  ist nach der Prüfung des exakten ZIP in WordPress `enforced`.
- Ein Fast- oder Diagnosecheck ist kein Releaseurteil. Ein Release braucht ein
  sauberes Repository, konsistente Version/Changelog/Lizenz, vollständig
  ausgefülltes `docs/manual-acceptance.md`, ein reproduzierbares Ein-Wurzel-
  Archiv, Manifest und SHA-256 sowie geprüfte Installation, Upgrade,
  Deaktivierung, Datenschutz, Mail, sichtbare UI und Rückbau aus dem Artefakt.
- Bauen, Signieren, Taggen, Pushen, Publizieren und Deployen bleiben getrennte,
  ausdrücklich zu autorisierende Aktionen.

## Parent-Governance-Vertrag: 1

- Die für dieses Komponenten-Repository anwendbaren Regeln des
  Parent-Workspaces sind verbindlich. Dazu gehören insbesondere gemeinsame
  Architektur-, Sicherheits-, Plugin- und Theme-Verträge,
  Repositorygrenzen sowie Workspace-, Quality-, Delivery- und Release-Gates.
- Diese lokale `AGENTS.md` und die lokalen Skills bleiben die vollständige,
  ohne Parent-Checkout arbeitsfähige Repository-Steuerung. Die anwendbaren
  Parent-Regeln werden dafür hier oder in den lokalen Skills mitgeführt.
- Vor Arbeit an der Komponente ist der lokale Skill
  `work-in-wordpress-extension` zu verwenden. Für beobachtbare Änderungen
  gilt zusätzlich der lokale Skill `test-driven-wordpress-change`.
- Repository-lokale Regeln dürfen Parent-Verträge konkretisieren und
  verschärfen, aber nicht abschwächen oder umgehen.
- Bei einem Widerspruch gilt bis zur Klärung die strengere Regel. Die Arbeit
  stoppt, bis die kanonische Quelle bestimmt, die Regelprojektionen
  synchronisiert und eine erforderliche Entscheidung dokumentiert ist.
- Ist der Parent-Workspace nicht verfügbar, bleibt die lokale Steuerung
  wirksam. Vor Cross-Component-, Release- oder Delivery-Arbeit muss ein
  vermuteter neuerer Parent-Stand oder eine Regelungslücke zuerst gegen den
  Parent geprüft werden.
