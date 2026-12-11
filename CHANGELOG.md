# Changelog

## 1.0.0-beta.1 – unveröffentlicht

Erste Version: PDF-Dokumente aus HTML mit dompdf 3 für REDAXO 6 – ohne Backend-Seiten, Konfiguration im Code.

- Bilder des Media Managers (`/media/typ/datei.jpg`, `index.php?rex_media_type=…`) werden beim Rendern mit dem Typ
  erzeugt und eingebettet (zwischengespeichert); Formate, die dompdf nicht kann (z. B. AVIF), als PNG.
- `Pdf::fromHtml()` (String oder `Renderable` des View-Systems) und `Pdf::fromView()` (View-Datei mit Closure),
  dazu `paper()`, `title()`, `info()`, `pageNumbers()`, `option()`, `output()`, `save()` und `send()` (inline oder
  Download, Dateiname nach RFC 6266, nie zwischengespeichert, `noindex`).
- Sicher voreingestellt: nichts aus dem Netz, kein PHP und kein JavaScript im HTML, lokale Dateien nur aus `public/`
  und den Schriftordnern, Schrift- und Temp-Dateien im Cache des AddOns.
- SVG: `<svg>` im HTML wird automatisch als Vektorgrafik eingebettet und am Rand abgeschnitten; `Pdf::svg()` für
  SVG-Strings wie Karten aus klxm/maps. Unterstützte und nicht unterstützte SVG-Funktionen im README.
- Bilder: `Pdf::media()` und `Pdf::dataUri()`, Adressen wie `/media/logo.svg` funktionieren direkt.
- Schriften: DejaVu Sans als Standard (mit Umlauten), eigene TrueType-Schriften über `Pdf::registerFont()`.
- Einstellungen in Code über `#[AsPdfSettings]`, Extension Point `PDF_OPTIONS` (`PdfOptions`) für die Optionen von
  dompdf.
