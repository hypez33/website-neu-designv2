# Tailwind CSS - Produktions-Setup

Dieses Projekt verwendet Tailwind CSS mit der standalone CLI für optimale Performance in der Produktion.

## Struktur

- `tailwind.config.js` - Tailwind-Konfiguration
- `htdocs/assets/css/tailwind-input.css` - Input-Datei mit Tailwind-Direktiven
- `htdocs/assets/css/tailwind.css` - Generierte, minifizierte CSS-Datei (wird in HTML/PHP eingebunden)
- `tailwindcss-linux-x64` - Tailwind CSS v3.4.1 CLI Standalone Binary

**Wichtig:** Dieses Projekt verwendet Tailwind CSS v3, nicht v4. Bei Updates darauf achten, dass v3 verwendet wird.

## CSS neu kompilieren

Nach Änderungen an HTML/PHP/JS-Dateien oder der Tailwind-Konfiguration:

```bash
./tailwindcss-linux-x64 -i ./htdocs/assets/css/tailwind-input.css -o ./htdocs/assets/css/tailwind.css --minify
```

## Development Mode (mit Auto-Reload)

Für die Entwicklung kann der Watch-Modus verwendet werden:

```bash
./tailwindcss-linux-x64 -i ./htdocs/assets/css/tailwind-input.css -o ./htdocs/assets/css/tailwind.css --watch
```

## Vorteile gegenüber CDN

- ✅ **Deutlich kleinere Dateigröße**: Nur verwendete Klassen werden inkludiert
- ✅ **Bessere Performance**: Keine externe Abhängigkeit, schnelleres Laden
- ✅ **Produktionsreif**: Minifiziert und optimiert
- ✅ **Keine Warnungen**: Browser-Console bleibt sauber
- ✅ **Offline-fähig**: Funktioniert ohne Internetverbindung

## Content-Pfade

Die Konfiguration scannt folgende Dateien nach Tailwind-Klassen:

- `./htdocs/**/*.{html,php,js}`
- `./htdocs/admin/**/*.{html,php,js}`

Bei Änderungen an der Ordnerstruktur muss `tailwind.config.js` angepasst werden.

## Alternative: Mit npm/Node.js

Falls npm installiert ist, können die Scripts aus `package.json` verwendet werden:

```bash
npm run build:css    # Einmalig kompilieren
npm run watch:css    # Watch-Modus
```
