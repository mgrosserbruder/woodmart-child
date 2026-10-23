# woodmart-child

Das im Shop aktive **WoodMart-Child-Theme** von kreativrohlinge.de. Das Parent-Theme
WoodMart wird **nicht** ins Repository übernommen oder verändert.

```
woodmart-child/
├── style.css            # Child-Theme-Header (Template: woodmart)
├── functions.php        # Laden der Assets, Mindestbestellwert 40 € (bestehend)
├── screenshot.png
└── assets/
    ├── css/             # base (Tokens), header, home, shop, product, footer
    └── js/footer.js     # Footer-Akkordeon mobil
```

- Werte (Farben, Radien, Abstände) stammen aus `docs/design/design-tokens.md`.
- Eigene Klassen beginnen mit `kr-`; WoodMart-Klassen werden nur ergänzt, nicht ersetzt.
- HTML-Vorlagen für WoodMart-HTML-Blöcke liegen in `docs/design/vorlagen/`.
- Einspielen und Prüfen: `docs/design/staging-anleitung.md` (zuerst Staging, mit Backup).
