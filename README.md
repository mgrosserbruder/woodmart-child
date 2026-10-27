# woodmart-child

Das im Shop aktive **WoodMart-Child-Theme** von kreativrohlinge.de. Das Parent-Theme
WoodMart wird **nicht** ins Repository übernommen oder verändert.

```
woodmart-child/
├── style.css            # Child-Theme-Header (Template: woodmart)
├── functions.php        # Laden der Assets, Mindestbestellwert 30 €, Mindermengenzuschlag 4,95 € unter 50 €
├── screenshot.png
└── assets/
    ├── css/             # base (Tokens), header, home, shop, product, footer
    └── js/footer.js     # Footer-Akkordeon mobil
```

- Werte (Farben, Radien, Abstände) stammen aus `docs/design/design-tokens.md`.
- Eigene Klassen beginnen mit `kr-`; WoodMart-Klassen werden nur ergänzt, nicht ersetzt.
- HTML-Vorlagen für WoodMart-HTML-Blöcke liegen in `docs/design/vorlagen/`.
- Einspielen und Prüfen: `docs/design/staging-anleitung.md` (zuerst Staging, mit Backup).

## Version 1.2.0 (2026-10-24)

- Farben aus dem Logo (Dunkelbraun/Kupfer), WoodMart-Farbvariablen per `base.css` überschrieben.
- Lesbare Germanized-Pflichtangaben in Produktkarten, deutscher Footer (HTML-Block 1072).
- `functions.php`: Elementor-Daten von HTML-Blöcken (`cms_block`) per REST für Bearbeiter freigegeben.
- Einspielen und Aktivieren: `docs/design/freigabe-shopdesign-2026-10-24.md`, Abschnitt 2.
  Auf Staging ist der aktive Ordner `woodmart-child-backup` – das ZIP ersetzt das inaktive `woodmart-child`.

## Auslieferung auf Staging
Seit 1.2.2 automatisch über GitHub → Theme-Repository `woodmart-child` → Git Updater
(siehe `docs/deployment/README.md`). Keine Änderungen direkt auf dem Server – der Theme-Datei-Editor ist gesperrt.
