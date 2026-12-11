# PDF für REDAXO 6

PDF-Dokumente aus HTML – Rechnungen, Exposés, Anfahrtsbeschreibungen – mit [dompdf](https://github.com/dompdf/dompdf).
Eine dünne Schicht, geschrieben wie ein Teil des Cores: Klassen, Methoden und Konfiguration im Code, **keine
Backend-Seiten**. Sicher voreingestellt (nichts aus dem Netz, kein PHP und kein JavaScript im HTML, Dateien nur aus dem
öffentlichen Ordner) und für SVG gemacht – zum Beispiel für Karten aus [klxm/maps](https://github.com/KLXM/maps).

[English version](README.en.md)

## Installation

```bash
composer require klxm/pdf
```

dompdf kommt als Abhängigkeit mit. Für Rasterbilder (PNG, JPEG, GIF, WebP) braucht PHP die Erweiterung `gd`.

## Schnellstart

```php
use Klxm\Pdf\Pdf;

// im Browser anzeigen (inline) – beendet die Anfrage
Pdf::fromHtml($html)->title('Rechnung 2026-042')->send('Rechnung 2026-042.pdf');

// als Download
Pdf::fromHtml($html)->send('Exposé Musterstraße 1.pdf', inline: false);

// als Datei speichern oder als Bytes weitergeben (z. B. als Mail-Anhang)
Pdf::fromHtml($html)->save(Path::addonData('shop', 'rechnungen/2026-042.pdf'));
$bytes = Pdf::fromHtml($html)->paper('A5', 'landscape')->pageNumbers()->output();
```

`send()` setzt `Content-Type: application/pdf`, den Dateinamen (auch mit Umlauten, RFC 6266),
`Cache-Control: private, no-store` und `X-Robots-Tag: noindex` und liefert über `Response::sendContent()` des Cores aus.

### Aus einer View-Datei

Wie die Komponenten des Cores: Die Datei gibt eine Closure zurück, die das HTML ausgibt. Die Argumente werden über
ihre Namen übergeben.

```php
// invoice.view.php
use function Redaxo\Core\View\escape;

return static function (Invoice $invoice): void { ?>
    <html lang="de">
    <head>
        <title>Rechnung <?= escape($invoice->number) ?></title>
        <style>
            @page { margin: 20mm 18mm 25mm; }
            body { font-size: 10pt; }
        </style>
    </head>
    <body>
        <h1>Rechnung <?= escape($invoice->number) ?></h1>
        …
    </body>
    </html>
<?php };
```

```php
Pdf::fromView(__DIR__ . '/invoice.view.php', ['invoice' => $invoice])->pageNumbers()->send('rechnung.pdf');
```

`fromHtml()` nimmt auch alles, was `Renderable` ist (Komponenten und `Html` des View-Systems). Fragmente
(`Fragment`) unterstützt das AddOn bewusst nicht – sie sind im Core als veraltet markiert.

## Methoden

| Methode | Zweck |
|---|---|
| `Pdf::fromHtml(string\|Renderable $html)` | Dokument aus HTML (ganzes Dokument oder Ausschnitt) |
| `Pdf::fromView(string $file, array $args = [])` | Dokument aus einer View-Datei (Closure) |
| `->paper('A4', 'portrait')` | Papierformat (Name oder `[breite, höhe]` in pt) und Ausrichtung; `@page { size: … }` im CSS geht vor |
| `->title(string)`, `->info('Author', …)` | Metadaten (`Title`, `Author`, `Subject`, `Keywords`, `Creator`) |
| `->pageNumbers(?string $text, 'right', 8)` | Seitenzahlen unten; Platzhalter `{PAGE_NUM}`, `{PAGE_COUNT}`; Standard „Seite 1 von 3“ |
| `->option(string $name, mixed $value)` | eine Option von dompdf, z. B. `dpi`, `defaultFont`, `isFontSubsettingEnabled` |
| `->output(): string` | die PDF-Bytes |
| `->save(string $file)` | als Datei speichern |
| `->send(string $filename, bool $inline = true): never` | an den Browser senden und die Anfrage beenden |
| `Pdf::registerFont(string $family, array $files)` | Schriftfamilie aus TrueType-Dateien anmelden |
| `Pdf::media(string $filename)` | Pfad einer Datei des Medienpools für `src`/`url()` |
| `Pdf::dataUri(string $file)` | Data-URI einer lokalen Datei |
| `Pdf::svg(string $svg, ?string $width, ?string $height, ?string $alt)` | SVG-Code als eingebettetes Bild |

## Bilder und Medien

Bilder werden immer von der Festplatte gelesen, nie über HTTP. Erlaubt ist der öffentliche Ordner (`public/` mit
`media/` und `assets/`) sowie die Schriftordner. Deshalb funktionieren die Adressen der Website direkt:

```html
<img src="/media/logo.svg" alt="">
<img src="<?= escape(Pdf::media($article->getValue('art_image'))) ?>" alt="">
<img src="<?= Pdf::dataUri(Path::addonData('shop', 'stempel.png')) ?>" alt="">   <!-- Datei außerhalb von public/ -->
```

Bilder des Media Managers gehen ebenfalls (`/media/typ/datei.jpg` oder `index.php?rex_media_type=…&rex_media_file=…`):
Das AddOn erzeugt sie beim Rendern mit dem Media-Manager-Typ und bettet sie ein (zwischengespeichert im AddOn-Cache).
Formate, die dompdf nicht kann (z. B. AVIF), werden als PNG erzeugt; ohne passenden Typ wird das Original genommen.

## SVG und Karten

SVG wird als Vektorgrafik eingebettet – scharf in jedem Zoom und klein. dompdf zeichnet SVG nur aus `<img>`; das AddOn
wandelt deshalb jedes `<svg>` im HTML automatisch in ein `<img>` mit Data-URI um (Breite, Höhe, `class`, `style` und
`aria-label`/`<title>` als Alternativtext bleiben erhalten) und schneidet wie ein Browser am Rand der Grafik ab.

```php
use Klxm\Maps\Maps;
use Klxm\Pdf\Pdf;

$map = Maps::static(…);   // SVG-String aus klxm/maps

// direkt im HTML …
$html = '<h2>Anfahrt</h2>' . $map . '<p>Parkplätze im Hof.</p>';

// … oder mit eigener Größe und Alternativtext
$html = '<h2>Anfahrt</h2>' . Pdf::svg($map, '170mm', '100mm', 'Lageplan Musterstraße 1');

Pdf::fromHtml($html)->title('Anfahrt')->send('anfahrt.pdf');
```

SVG-Dateien gehen wie jedes Bild: `<img src="/media/plan.svg" style="width: 120mm">`.

### Was dompdf (php-svg-lib 1.0) bei SVG kann

| Funktioniert | Funktioniert nicht |
|---|---|
| `path` (alle Befehle inkl. Bögen), `rect` (auch `rx`), `circle`, `ellipse`, `line`, `polyline`, `polygon` | `clipPath` (wird ignoriert – nur der äußere Rand wird vom AddOn abgeschnitten) |
| Füllung, Kontur, `fill-rule="evenodd"`, `stroke-dasharray`, `stroke-linecap`/`-linejoin` | Verläufe (`linearGradient`, `radialGradient`) – Fläche wird schwarz |
| `opacity`, `fill-opacity`, `stroke-opacity`, `rgba()` | `pattern` (schwarz), `mask`, `filter`, `marker` |
| `transform` (translate, rotate, scale, skew, matrix) – auch bei Text | `textPath` (Text landet an falscher Stelle), `tspan` (ohne eigene Farbe/Stärke) |
| `<text>` mit `font-size`, `text-anchor`, Umlauten und €, gedreht | Kontur bei Text (`stroke` → keine Schrift-Halos) |
| `<style>` mit Klassen, `style`-Attribut, `currentColor` | `font-family`, `font-weight`, `font-style` bei Text: alles in **einer** Schrift (der des Dokuments) |
| `<g>`, `<use>` auf Elemente, `<image>` mit Data-URI | `<symbol>` mit eigener `viewBox`, verschachtelte `<svg>` (falsch skaliert) |
| `<a>` (wird gezeichnet) | `hsl()`-Farben (falsche Farbe – Hex oder `rgb()` verwenden) |

Darum für Dokumente: Hex-/`rgb()`-Farben, flache Flächen statt Verläufe, keine Text-Halos, Geometrie statt `clipPath`.

**Renderzeit** (PHP 8.5, dompdf 3.1.6, eine Karte 600 × 400 px mit Flächen, Linien und 30 Beschriftungen):

| Knoten im SVG | SVG | Zeit | PDF |
|---:|---:|---:|---:|
| 1.000 | 14 KB | 40–75 ms | 19 KB |
| 5.000 | 63 KB | 41 ms | 38 KB |
| 20.000 | 246 KB | 85 ms | 111 KB |
| 50.000 | 612 KB | 154 ms | 257 KB |
| 100.000 | 1,2 MB | 311 ms | 499 KB |
| 200.000 | 2,4 MB | 630 ms | 983 KB |

Der Speicherbedarf blieb unter 45 MB. Eine Karte mit einigen zehntausend Knoten ist also problemlos.

## Schriften

Standard ist **DejaVu Sans** (liegt dompdf bei, mit Umlauten und vielen weiteren Zeichen); außerdem DejaVu Serif,
DejaVu Sans Mono sowie die PDF-Grundschriften Helvetica, Times und Courier (diese nur mit westeuropäischen Zeichen).
Eigene Schriften als TrueType-Dateien:

```php
Pdf::registerFont('Lato', [
    'normal' => $dir . '/Lato-Regular.ttf',
    'bold' => $dir . '/Lato-Bold.ttf',
    'italic' => $dir . '/Lato-Italic.ttf',
    'bold_italic' => $dir . '/Lato-BoldItalic.ttf',
]);
```

Danach gilt `font-family: Lato` im CSS. Der Ordner der Dateien wird automatisch lesbar. dompdf legt die aufbereiteten
Schriften im Cache des AddOns ab (`var/cache/addons/pdf/fonts`); nach `cache:clear` geschieht das beim nächsten
Dokument erneut. Es werden nur die verwendeten Zeichen eingebettet.

## Konfiguration im Code

Keine Einstellungsseite: Werte für alle Dokumente stehen in einer Klasse mit `#[AsPdfSettings]` (im Projekt oder in
einem AddOn), alles andere hat einen Standard.

```php
namespace Project\Pdf;

use Klxm\Pdf\AsPdfSettings;
use Klxm\Pdf\PdfSettings;

#[AsPdfSettings]
final class Settings extends PdfSettings
{
    public function settings(): array
    {
        $fonts = __DIR__ . '/fonts';

        return [
            'paper' => 'A4',                 // Name oder [breite, höhe] in pt
            'orientation' => 'portrait',     // portrait | landscape
            'default_font' => 'Lato',        // Standard: DejaVu Sans
            'dpi' => 96,                     // 72–600
            'media_type' => 'print',         // CSS-Medientyp: print | screen
            'font_subsetting' => true,       // nur verwendete Zeichen einbetten
            'chroot' => [],                  // weitere lesbare Ordner
            'fonts' => [
                'Lato' => ['normal' => $fonts . '/Lato-Regular.ttf', 'bold' => $fonts . '/Lato-Bold.ttf'],
            ],
        ];
    }
}
```

Reihenfolge: Standard → `#[AsPdfSettings]` → Methoden des Dokuments (`paper()`, `option()` …) → Extension Point.

### Extension Point `PDF_OPTIONS`

Bekommt die fertigen `Dompdf\Options` jedes Dokuments direkt vor dem Rendern und hat das letzte Wort:

```php
use Klxm\Pdf\ExtensionPoint\PdfOptions;
use Redaxo\Core\ExtensionPoint\AsExtension;

final class PdfExtensions
{
    #[AsExtension]
    public static function pdfOptions(PdfOptions $ep): void
    {
        $ep->subject->setDpi(150);
    }
}
```

## Sicherheit

| Option von dompdf | Wert | Bedeutung |
|---|---|---|
| `isRemoteEnabled` | `false` | keine Bilder, Stylesheets oder Schriften über HTTP(S) |
| `isPhpEnabled` | `false` | kein `<script type="text/php">` |
| `isJavascriptEnabled` | `false` | kein JavaScript im PDF |
| `chroot` | `public/`, Schriftordner | lokale Dateien nur von dort (nicht `/etc/passwd`, nicht `var/`) |
| `fontDir`, `fontCache`, `tempDir` | Cache des AddOns | keine Schreibzugriffe im Vendor-Ordner oder im System-Temp |

Wer eine dieser Optionen mit `option()` oder über den Extension Point lockert, darf das nur mit Inhalten tun, die er
vollständig kontrolliert. Inhalte von Redakteuren oder Besuchern gehören wie immer escaped ins HTML.

## Entwicklung

```bash
composer install
vendor/bin/phpunit -c phpunit.dist.xml
vendor/bin/phpstan analyse -c phpstan.dist.neon
```

Die Tests laufen ohne REDAXO-Installation (Pfade des Cores zeigen auf ein temporäres Verzeichnis).

## Lizenz

MIT, siehe [LICENSE](LICENSE). dompdf und seine Bibliotheken stehen unter LGPL-2.1 bzw. eigenen Lizenzen.
