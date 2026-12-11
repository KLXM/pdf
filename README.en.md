# PDF for REDAXO 6

PDF documents from HTML – invoices, property exposés, directions – with [dompdf](https://github.com/dompdf/dompdf).
A thin layer written as if it were part of the core: classes, methods and configuration in code, **no backend pages**.
Secure by default (nothing from the network, no PHP and no JavaScript in the HTML, files only from the public folder)
and made for SVG – for instance maps from [klxm/maps](https://github.com/KLXM/maps).

[Deutsche Version](README.md)

## Installation

```bash
composer require klxm/pdf
```

dompdf comes as a dependency. Raster images (PNG, JPEG, GIF, WebP) need the PHP extension `gd`.

## Quick start

```php
use Klxm\Pdf\Pdf;

// show in the browser (inline) – ends the request
Pdf::fromHtml($html)->title('Invoice 2026-042')->send('Invoice 2026-042.pdf');

// as download
Pdf::fromHtml($html)->send('Exposé Example Street 1.pdf', inline: false);

// save as file or pass on the bytes (e.g. as mail attachment)
Pdf::fromHtml($html)->save(Path::addonData('shop', 'invoices/2026-042.pdf'));
$bytes = Pdf::fromHtml($html)->paper('A5', 'landscape')->pageNumbers()->output();
```

`send()` sets `Content-Type: application/pdf`, the file name (umlauts included, RFC 6266),
`Cache-Control: private, no-store` and `X-Robots-Tag: noindex`, and delivers via the core's `Response::sendContent()`.

### From a view file

Like the components of the core: the file returns a closure that emits the HTML. Arguments are passed by name.

```php
// invoice.view.php
use function Redaxo\Core\View\escape;

return static function (Invoice $invoice): void { ?>
    <html lang="en">
    <head>
        <title>Invoice <?= escape($invoice->number) ?></title>
        <style>
            @page { margin: 20mm 18mm 25mm; }
            body { font-size: 10pt; }
        </style>
    </head>
    <body>
        <h1>Invoice <?= escape($invoice->number) ?></h1>
        …
    </body>
    </html>
<?php };
```

```php
Pdf::fromView(__DIR__ . '/invoice.view.php', ['invoice' => $invoice])->pageNumbers()->send('invoice.pdf');
```

`fromHtml()` also takes anything `Renderable` (components and `Html` of the view system). Fragments (`Fragment`) are
deliberately not supported – the core marks them as deprecated.

## Methods

| Method | Purpose |
|---|---|
| `Pdf::fromHtml(string\|Renderable $html)` | document from HTML (full document or snippet) |
| `Pdf::fromView(string $file, array $args = [])` | document from a view file (closure) |
| `->paper('A4', 'portrait')` | paper size (name or `[width, height]` in pt) and orientation; `@page { size: … }` in the CSS wins |
| `->title(string)`, `->info('Author', …)` | metadata (`Title`, `Author`, `Subject`, `Keywords`, `Creator`) |
| `->pageNumbers(?string $text, 'right', 8)` | page numbers at the bottom; placeholders `{PAGE_NUM}`, `{PAGE_COUNT}`; default “Page 1 of 3” |
| `->option(string $name, mixed $value)` | a dompdf option, e.g. `dpi`, `defaultFont`, `isFontSubsettingEnabled` |
| `->output(): string` | the PDF bytes |
| `->save(string $file)` | save as file |
| `->send(string $filename, bool $inline = true): never` | send to the browser and end the request |
| `Pdf::registerFont(string $family, array $files)` | register a font family from TrueType files |
| `Pdf::media(string $filename)` | path of a media pool file for `src`/`url()` |
| `Pdf::dataUri(string $file)` | data URI of a local file |
| `Pdf::svg(string $svg, ?string $width, ?string $height, ?string $alt)` | SVG code as embedded image |

## Images and media

Images are always read from the disk, never over HTTP. Allowed are the public folder (`public/` with `media/` and
`assets/`) and the font directories, so the addresses of the website work as they are:

```html
<img src="/media/logo.svg" alt="">
<img src="<?= escape(Pdf::media($article->getValue('art_image'))) ?>" alt="">
<img src="<?= Pdf::dataUri(Path::addonData('shop', 'stamp.png')) ?>" alt="">   <!-- file outside of public/ -->
```

Media Manager images work too (`/media/type/file.jpg` or `index.php?rex_media_type=…&rex_media_file=…`): the addon
generates them while rendering with the media type and embeds them (cached in the addon cache). Formats dompdf can't
draw (e.g. AVIF) are generated as PNG; without a matching type the original is used.

## SVG and maps

SVG is embedded as vector graphics – sharp at any zoom and small. dompdf draws SVG only from `<img>`, so the addon turns
every `<svg>` of the HTML into an `<img>` with a data URI (keeping width, height, `class`, `style` and
`aria-label`/`<title>` as text alternative) and clips at the edge of the graphic like a browser does.

```php
use Klxm\Maps\Maps;
use Klxm\Pdf\Pdf;

$map = Maps::static(…);   // SVG string from klxm/maps

// right in the HTML …
$html = '<h2>Directions</h2>' . $map . '<p>Parking in the courtyard.</p>';

// … or with its own size and text alternative
$html = '<h2>Directions</h2>' . Pdf::svg($map, '170mm', '100mm', 'Site plan Example Street 1');

Pdf::fromHtml($html)->title('Directions')->send('directions.pdf');
```

SVG files work like any image: `<img src="/media/plan.svg" style="width: 120mm">`.

### What dompdf (php-svg-lib 1.0) supports in SVG

| Works | Does not work |
|---|---|
| `path` (all commands incl. arcs), `rect` (also `rx`), `circle`, `ellipse`, `line`, `polyline`, `polygon` | `clipPath` (ignored – only the outer edge is clipped by the addon) |
| fill, stroke, `fill-rule="evenodd"`, `stroke-dasharray`, `stroke-linecap`/`-linejoin` | gradients (`linearGradient`, `radialGradient`) – the area turns black |
| `opacity`, `fill-opacity`, `stroke-opacity`, `rgba()` | `pattern` (black), `mask`, `filter`, `marker` |
| `transform` (translate, rotate, scale, skew, matrix) – also on text | `textPath` (text ends up in the wrong place), `tspan` (no own colour/weight) |
| `<text>` with `font-size`, `text-anchor`, umlauts and €, rotated | stroke on text (no text halos) |
| `<style>` with classes, `style` attribute, `currentColor` | `font-family`, `font-weight`, `font-style` on text: all in **one** font (the document's) |
| `<g>`, `<use>` of elements, `<image>` with data URI | `<symbol>` with its own `viewBox`, nested `<svg>` (wrong scale) |
| `<a>` (drawn) | `hsl()` colours (wrong colour – use hex or `rgb()`) |

So for documents: hex/`rgb()` colours, flat fills instead of gradients, no text halos, geometry instead of `clipPath`.

**Render time** (PHP 8.5, dompdf 3.1.6, one map of 600 × 400 px with areas, lines and 30 labels):

| Nodes in the SVG | SVG | Time | PDF |
|---:|---:|---:|---:|
| 1,000 | 14 KB | 40–75 ms | 19 KB |
| 5,000 | 63 KB | 41 ms | 38 KB |
| 20,000 | 246 KB | 85 ms | 111 KB |
| 50,000 | 612 KB | 154 ms | 257 KB |
| 100,000 | 1.2 MB | 311 ms | 499 KB |
| 200,000 | 2.4 MB | 630 ms | 983 KB |

Memory stayed below 45 MB, so a map with some ten thousand nodes is no problem.

## Fonts

The default is **DejaVu Sans** (ships with dompdf, with umlauts and many more characters); also available are DejaVu
Serif, DejaVu Sans Mono and the PDF base fonts Helvetica, Times and Courier (these with Western European characters
only). Own fonts as TrueType files:

```php
Pdf::registerFont('Lato', [
    'normal' => $dir . '/Lato-Regular.ttf',
    'bold' => $dir . '/Lato-Bold.ttf',
    'italic' => $dir . '/Lato-Italic.ttf',
    'bold_italic' => $dir . '/Lato-BoldItalic.ttf',
]);
```

Afterwards `font-family: Lato` works in the CSS. The directory of the files becomes readable automatically. dompdf
keeps the prepared fonts in the cache of the addon (`var/cache/addons/pdf/fonts`); after `cache:clear` this happens
again with the next document. Only the used glyphs are embedded.

## Configuration in code

No settings page: values for all documents live in a class with `#[AsPdfSettings]` (in the project or in an addon),
everything else has a default.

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
            'paper' => 'A4',                 // name or [width, height] in pt
            'orientation' => 'portrait',     // portrait | landscape
            'default_font' => 'Lato',        // default: DejaVu Sans
            'dpi' => 96,                     // 72–600
            'media_type' => 'print',         // CSS media type: print | screen
            'font_subsetting' => true,       // embed only the used glyphs
            'chroot' => [],                  // further readable directories
            'fonts' => [
                'Lato' => ['normal' => $fonts . '/Lato-Regular.ttf', 'bold' => $fonts . '/Lato-Bold.ttf'],
            ],
        ];
    }
}
```

Order: defaults → `#[AsPdfSettings]` → methods of the document (`paper()`, `option()` …) → extension point.

### Extension point `PDF_OPTIONS`

Receives the final `Dompdf\Options` of each document right before rendering and has the last word:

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

## Security

| dompdf option | Value | Meaning |
|---|---|---|
| `isRemoteEnabled` | `false` | no images, stylesheets or fonts over HTTP(S) |
| `isPhpEnabled` | `false` | no `<script type="text/php">` |
| `isJavascriptEnabled` | `false` | no JavaScript in the PDF |
| `chroot` | `public/`, font directories | local files only from there (not `/etc/passwd`, not `var/`) |
| `fontDir`, `fontCache`, `tempDir` | cache of the addon | no writes to the vendor folder or the system temp |

Loosen one of these with `option()` or the extension point only for content you fully control. Content of editors or
visitors belongs escaped into the HTML, as always.

## Development

```bash
composer install
vendor/bin/phpunit -c phpunit.dist.xml
vendor/bin/phpstan analyse -c phpstan.dist.neon
```

The tests run without a REDAXO installation (the core paths point to a temporary directory).

## License

MIT, see [LICENSE](LICENSE). dompdf and its libraries are licensed under LGPL-2.1 or their own licenses.
