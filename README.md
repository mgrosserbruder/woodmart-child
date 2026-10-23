# woodmart-child (Platzhalter)

Hier entstehen später die **updatefähigen Anpassungen** für das WoodMart-Theme
in Form eines Child-Themes. Das Parent-Theme WoodMart wird **nicht** ins
Repository übernommen oder verändert.

Noch ist hier bewusst kein lauffähiges Theme angelegt. Der Shop ist nicht mit
Claude Code verbunden; Änderungen werden ausschließlich per Pull Request
vorbereitet und anschließend manuell (zuerst auf Staging, mit Backup) eingespielt.

Geplante Struktur:

```
woodmart-child/
├── style.css            # Child-Theme-Header (Template: woodmart)
├── functions.php        # Laden der Assets, Hooks und Filter
├── assets/
│   ├── css/             # nach Bereichen getrennt: base, header, footer, home, shop, product
│   ├── js/
│   └── fonts/           # lokal eingebundene Schriften (DSGVO)
└── woocommerce/         # Template-Overrides nur, wenn unvermeidbar
```

Prüft zuerst, ob im Shop bereits ein WoodMart-Child-Theme aktiv ist – dann wird
dessen Stand hier übernommen, statt ein neues anzulegen.
