# Automatisierte Prüffälle – flz_elternsprechtag

Generiert aus `tests/acceptance/cases.php` (alleinige Quelle der Wahrheit).
Nicht manuell editieren; regenerieren mit `php scripts/acceptance/generate-docs.php`
aus dem Workspace `tagore-plugins`.

Automatisierte Ausführung in der lokalen DDEV-Instanz `tagore-local`:

```bash
cd ../tagore-local && bash ../tagore-plugins/scripts/check-acceptance --only flz_elternsprechtag
```

Alle Fälle verwenden ausschließlich synthetische Daten und räumen ihre
Artefakte nach dem Lauf wieder auf.


## Lebenszyklus

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| EST-01 | Plugin aktivieren, danach erneut aktivieren; Tabellen prüfen. | Beide Aktivierungen laufen fehlerfrei; alle Modell-Tabellen existieren. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| EST-02 | Lehrkraft anlegen, Plugin deaktivieren und wieder aktivieren, Bestand prüfen. | Lehrkraft und Termine bleiben nach Deaktivierung und Reaktivierung erhalten. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Admin-Seiten

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| EST-03 | Die Seiten Termine, Lehrer und Einstellungen als Administrator aufrufen. | Alle drei Seiten liefern nicht-leere Ausgaben ohne Exception. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| EST-04 | Admin-Seite als Subscriber aufrufen. | Der Aufruf wird per wp_die (keine Berechtigung) abgewiesen. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## CSV

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| EST-05 | admin_post flzest_export_teachers_csv mit gültigem Nonce (allow) und ohne Nonce (deny) aufrufen. | Allow: CSV-Ausgabe mit Lehrkraft. Deny: wp_die, keine Ausgabe. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| EST-06 | admin_post flzest_export_appointments_csv ohne Nonce aufrufen. | wp_die; keine CSV-Ausgabe. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Frontend

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| EST-07 | Shortcode ohne POST-Kontext aufrufen. | Das Formular wird gerendert; keine Fehlermeldung. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Frontend-Buchung

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| EST-08 | Buchungsformular mit gültigem Nonce, Lehrkraft, Termin und Elternangaben absenden. | Der Termin erhält eine Elternzuordnung und Bestätigungsdaten; danach Redirect/Fehler nur noch wegen Danke-Seite. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| EST-09 | Buchungsformular mit falschem Nonce absenden. | Fehlerseite mit Nonce-Hinweis; der Termin bleibt unbelegt. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| EST-10 | Zwei Buchungen für denselben Termin mit je gültigem Nonce senden. | Die zweite Buchung wird als belegt abgelehnt; nur eine Elternzuordnung existiert. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| EST-11 | Buchung anlegen, danach Aktivierungs-GET mit appointment_id und token ausführen. | Der Termin wird bestätigt (isConfirmed) und die Bestätigungsseite meldet Erfolg. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| EST-12 | Buchung anlegen, danach Stornierungs-GET mit appointment_id und cancel-token ausführen. | Der Termin ist danach wieder frei (kein Elternobjekt). | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## REST

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| EST-13 | Routen registrieren; teachers abrufen; availability mit gültiger und ungültiger teacher_id prüfen. | teachers liefert JSON mit Lehrkräften; availability lehnt teacher_id=0 per validate_callback ab. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Datenschutz

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| EST-14 | Buchung mit synthetischer E-Mail anlegen; Exporter und Eraser ausführen. | Der Exporter liefert die Buchung; der Eraser entfernt Eltern- und Termindaten und meldet done. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| EST-15 | admin_post flzest_delete_expired_bookings ohne Bestätigung (deny) und mit gültigem Nonce plus Bestätigung (allow) aufrufen. | Deny: wp_die ohne Löschung. Allow: abgelaufene Buchungen werden gelöscht. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
