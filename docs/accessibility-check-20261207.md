# Accessibility-Check — FLZ Elternsprechtag (2026-12-07)

Automatisierter, lesender Runtime-Nachweis in der lokalen DDEV-Instanz
(`tagore-local`, nur lesende Requests, keine Zustandsänderungen). Kein
Screenreader- und kein Kontrastmesswerkzeug — siehe „Offene manuelle Prüfungen".

## Gemessene Evidenz (öffentliche Buchungsseite `/elternsprechtag/`, page_id 15373)

| Prüfpunkt | Ergebnis |
|---|---|
| HTTP-Status | 200 |
| `html lang` | `de` |
| Formulare | 2 |
| `<label>`-Elemente | 6, davon 5 mit `for`-Attribut |
| Pflichtfelder | 3 mit `required` |
| ARIA-Attribute im Seitenmarkup | `aria-describedby`, `aria-live`, `aria-label`, `aria-labelledby`, `aria-controls`, `aria-expanded`, `aria-haspopup`, `aria-hidden`, `aria-modal`, `aria-current` |
| flz-ui-Komponentenklassen | `flz-ui-form`, `flz-ui-field`, `flz-ui-label`, `flz-ui-input`, `flz-ui-select`, `flz-ui-button`/`flz-ui-submit-on-change` |
| flz-ui-CSS (`flz-ui-components.css`, HTTP 200) | 7 Regeln mit `:focus-visible`, 1 Regel `.flz-ui-sr-only` |

Gleiche Messungen für die öffentlichen Seiten der Schwesterplugins siehe deren
Repositories (`flz_probeunterricht`, `flz_ags`, gleiches Datum).

## Offene manuelle Prüfungen (noch nicht nachgewiesen)

- Screenreader-Durchlauf (NVDA/VoiceOver) der kompletten Buchung inkl. Fehlerfälle
- Kontrastmessung der flz-ui-Farben gegen WCAG 2.1 AA (4,5:1 Text, 3:1 UI)
- Komplette Buchung per Tastatur allein (Fokus-Reihenfolge, sichtbarer Fokus)
- Mobile Viewports (ab 320 px) und Zoom 200 %
- `prefers-reduced-motion` und `forced-colors` sind im flz-ui-CSS derzeit
  nicht abgedeckt —Gap für die Roadmap (P2-Punkt 4)
