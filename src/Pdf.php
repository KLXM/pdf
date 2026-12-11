<?php

namespace Klxm\Pdf;

use Closure;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use Klxm\Pdf\ExtensionPoint\PdfOptions;
use Redaxo\Core\Exception\InvalidArgumentException;
use Redaxo\Core\Exception\RuntimeException;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\Filesystem\Dir;
use Redaxo\Core\Filesystem\File;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Html;
use Redaxo\Core\View\Renderable;
use Symfony\Component\HttpFoundation\HeaderUtils;

use function array_unique;
use function array_values;
use function base64_encode;
use function basename;
use function dirname;
use function iconv;
use function in_array;
use function is_file;
use function preg_replace;
use function realpath;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function strtolower;
use function strtr;
use function trim;

/**
 * A PDF document from HTML, rendered with dompdf.
 *
 *     Pdf::fromHtml($html)->title('Rechnung 2026-042')->pageNumbers()->send('rechnung-2026-042.pdf');
 *     $bytes = Pdf::fromView(__DIR__ . '/invoice.view.php', ['invoice' => $invoice])->paper('A4', 'landscape')->output();
 *
 * Secure by default: no files from the network, no PHP or JavaScript in the HTML, local files only from the
 * public folder (media, assets) and the font directories. SVG (also inline `<svg>`) is embedded as vector graphics.
 *
 * Order of the options: defaults, settings in code ({@see AsPdfSettings}), the methods of the builder, then the
 * extension point {@see PdfOptions} (`PDF_OPTIONS`).
 */
final class Pdf
{
    /** @var array<string, array<string, string>> */
    private static array $fonts = [];

    /** @var array<string, mixed> */
    private array $options = [];

    /** @var array<string, string> */
    private array $info = [];

    /** @var array{text: string|null, align: 'left'|'center'|'right', size: float}|null */
    private ?array $pageNumbers = null;

    private function __construct(
        private readonly string $html,
    ) {}

    /** Document from HTML: a full document or a fragment, a string or a {@see Renderable} of the view system. */
    public static function fromHtml(string|Renderable $html): self
    {
        return new self($html instanceof Renderable ? (string) $html->render() : $html);
    }

    /**
     * Document from a view file of the view system: the file returns a closure, which is called with the arguments
     * (named by string keys) and emits the HTML.
     *
     *     // invoice.view.php
     *     return static function (Invoice $invoice): void { ?>
     *         <h1>Rechnung <?= escape($invoice->number) ?></h1>
     *     <?php };
     *
     * @param array<array-key, mixed> $args
     */
    public static function fromView(string $file, array $args = []): self
    {
        if (!is_file($file)) {
            throw new InvalidArgumentException(sprintf('View file "%s" not found.', $file));
        }
        $closure = require $file;
        if (!$closure instanceof Closure) {
            throw new InvalidArgumentException(sprintf('View file "%s" must return a closure.', $file));
        }

        return new self((string) Html::capture(static function () use ($closure, $args): void {
            $closure(...$args);
        }));
    }

    /**
     * Registers a font family for all documents; afterwards it is usable in CSS (`font-family`) and as `default_font`.
     * Only TrueType files (.ttf); umlauts and other characters need the matching glyphs in the file. The directory
     * of each file is added to the readable directories.
     *
     *     Pdf::registerFont('Lato', ['normal' => $dir . '/Lato-Regular.ttf', 'bold' => $dir . '/Lato-Bold.ttf']);
     *
     * @param array<'normal'|'bold'|'italic'|'bold_italic', string> $files Path of the file for each variant
     */
    public static function registerFont(string $family, array $files): void
    {
        $files = Settings::fontFiles($family, $files);
        if (!isset($files['normal'])) {
            throw new InvalidArgumentException(sprintf('Font "%s" needs at least the variant "normal".', $family));
        }
        self::$fonts[$family] = $files;
    }

    /**
     * Path of a file of the media pool for `src`/`url()` – it is read from the disk, never over HTTP.
     *
     * @throws InvalidArgumentException if the file does not exist
     */
    public static function media(string $filename): string
    {
        $path = Path::media(basename($filename));
        if ('' === trim($filename) || !is_file($path)) {
            throw new InvalidArgumentException(sprintf('Media file "%s" not found.', $filename));
        }

        return $path;
    }

    /** Data URI of a local file (image, font …), e.g. for files outside of the readable directories. */
    public static function dataUri(string $file, ?string $mimeType = null): string
    {
        $content = File::require($file);
        $mimeType ??= File::mimeType($file) ?? 'application/octet-stream';

        return 'data:' . $mimeType . ';base64,' . base64_encode($content);
    }

    /**
     * `<img>` with an SVG document as data URI – for SVG strings such as maps from `Maps::static()`. Width and height
     * are CSS lengths (a plain number means px) and default to those of the SVG.
     *
     * @param string|null $alt Text alternative; `null` takes `aria-label` or `<title>` of the SVG
     */
    public static function svg(string $svg, ?string $width = null, ?string $height = null, ?string $alt = null): string
    {
        return Svg::img($svg, $width, $height, $alt);
    }

    /**
     * Paper size and orientation; CSS `@page { size: … }` in the document wins over it.
     *
     * @param string|array{float, float} $size A name like 'A4', 'A5', 'letter', or width and height in pt
     * @param 'portrait'|'landscape' $orientation
     */
    public function paper(string|array $size = 'A4', string $orientation = 'portrait'): self
    {
        $paper = Settings::paper($size) ?? throw new InvalidArgumentException('Invalid paper size.');
        if (!in_array($orientation, ['portrait', 'landscape'], true)) {
            throw new InvalidArgumentException(sprintf('Invalid orientation "%s", expected portrait or landscape.', $orientation));
        }

        return $this->option('defaultPaperSize', $paper)->option('defaultPaperOrientation', $orientation);
    }

    /**
     * Sets a dompdf option (see {@see Options}), e.g. `dpi`, `defaultFont` or `isFontSubsettingEnabled`.
     *
     * Options that weaken the defaults (`isRemoteEnabled`, `isPhpEnabled`, `isJavascriptEnabled`, `chroot`) are
     * possible, but only with content that is fully under your control.
     */
    public function option(string $name, mixed $value): self
    {
        $this->options[$name] = $value;

        return $this;
    }

    /** Title of the document (metadata, shown by PDF viewers); otherwise `<title>` of the HTML. */
    public function title(string $title): self
    {
        return $this->info('Title', $title);
    }

    /**
     * A metadata entry of the document.
     *
     * @param 'Title'|'Author'|'Subject'|'Keywords'|'Creator' $key
     */
    public function info(string $key, string $value): self
    {
        $this->info[$key] = $value;

        return $this;
    }

    /**
     * Page numbers at the bottom of each page.
     *
     * @param string|null $text With the placeholders `{PAGE_NUM}` and `{PAGE_COUNT}`; `null` = „Seite 1 von 3“ in the
     *     language of the backend (lang key `pdf_page_numbers`)
     * @param 'left'|'center'|'right' $align
     */
    public function pageNumbers(?string $text = null, string $align = 'right', float $size = 8): self
    {
        if (!in_array($align, ['left', 'center', 'right'], true)) {
            throw new InvalidArgumentException(sprintf('Invalid alignment "%s", expected left, center or right.', $align));
        }
        $this->pageNumbers = ['text' => $text, 'align' => $align, 'size' => $size];

        return $this;
    }

    /** The PDF document. */
    public function output(): string
    {
        return (string) $this->render()->output();
    }

    /** Saves the PDF document to a file. */
    public function save(string $file): void
    {
        if (!File::put($file, $this->output())) {
            throw new RuntimeException(sprintf('Unable to write PDF file "%s".', $file));
        }
    }

    /**
     * Sends the PDF document to the client and ends the request: inline (shown in the browser) or as download.
     * Never cached by proxies; not indexed by search engines.
     */
    public function send(string $filename, bool $inline = true): never
    {
        $content = $this->output();

        Response::cleanOutputBuffers();
        Response::setHeader('Content-Disposition', self::contentDisposition($filename, $inline));
        Response::setHeader('X-Robots-Tag', 'noindex');
        Response::sendCacheControl('private, no-store');
        Response::sendContent($content, 'application/pdf');

        exit;
    }

    /**
     * The dompdf options of this document, including settings and the extension point `PDF_OPTIONS`.
     *
     * @internal
     */
    public function createOptions(): Options
    {
        $settings = PdfAddon::settings();
        $fontDir = self::cacheDir('fonts');
        $fontDirs = [];
        foreach (self::fonts() as $files) {
            foreach ($files as $file) {
                $fontDirs[] = dirname((string) realpath($file));
            }
        }

        $options = new Options();
        $options
            ->setIsRemoteEnabled(false)
            ->setIsPhpEnabled(false)
            ->setIsJavascriptEnabled(false)
            ->setChroot(array_values(array_unique([
                Path::frontend(),
                $fontDir,
                ...$fontDirs,
                ...Settings::value('chroot', $settings),
            ])))
            ->setFontDir($fontDir)
            ->setFontCache($fontDir)
            ->setTempDir(self::cacheDir('tmp'))
            ->setDefaultPaperSize(Settings::value('paper', $settings))
            ->setDefaultPaperOrientation(Settings::value('orientation', $settings))
            ->setDefaultFont(Settings::value('default_font', $settings))
            ->setDefaultMediaType(Settings::value('media_type', $settings))
            ->setDpi(Settings::value('dpi', $settings))
            ->setIsFontSubsettingEnabled(Settings::value('font_subsetting', $settings));

        foreach ($this->options as $name => $value) {
            $options->set($name, $value);
        }

        $options = Extension::dispatch(new PdfOptions($options));
        if (!$options instanceof Options) {
            throw new RuntimeException(sprintf('Extension point %s must return an instance of %s.', PdfOptions::NAME, Options::class));
        }

        return $options;
    }

    private function render(): Dompdf
    {
        $dompdf = new Dompdf($this->createOptions());
        $dompdf->setProtocol('file://');
        $dompdf->setBasePath(Path::frontend());

        $metrics = $dompdf->getFontMetrics();
        foreach (self::fonts() as $family => $files) {
            foreach ($files as $variant => $file) {
                [$weight, $style] = Settings::FONT_VARIANTS[$variant];
                $metrics->registerFont(['family' => $family, 'weight' => $weight, 'style' => $style], 'file://' . realpath($file));
            }
        }

        $dompdf->loadHtml(Svg::inline(MediaImages::inline($this->html)), 'UTF-8');
        foreach ($this->info as $key => $value) {
            $dompdf->addInfo($key, $value);
        }
        $dompdf->render();

        if (null !== $this->pageNumbers) {
            $this->addPageNumbers($dompdf, $this->pageNumbers);
        }

        return $dompdf;
    }

    /** @param array{text: string|null, align: 'left'|'center'|'right', size: float} $config */
    private function addPageNumbers(Dompdf $dompdf, array $config): void
    {
        $text = $config['text'] ?? (I18n::hasMsg('pdf_page_numbers') ? I18n::rawMsg('pdf_page_numbers') : 'Page {PAGE_NUM} of {PAGE_COUNT}');
        $family = $dompdf->getOptions()->getDefaultFont();
        $size = $config['size'];
        $align = $config['align'];

        $dompdf->getCanvas()->page_script(static function (int $page, int $count, Canvas $canvas, FontMetrics $metrics) use ($text, $family, $size, $align): void {
            $font = $metrics->getFont($family) ?? $metrics->getFont('DejaVu Sans') ?? 'Helvetica';
            $line = strtr($text, ['{PAGE_NUM}' => (string) $page, '{PAGE_COUNT}' => (string) $count]);
            $width = $metrics->getTextWidth($line, $font, $size);
            $margin = 42.0; // 15 mm
            $x = match ($align) {
                'left' => $margin,
                'center' => ($canvas->get_width() - $width) / 2,
                'right' => $canvas->get_width() - $margin - $width,
            };
            $canvas->text($x, $canvas->get_height() - 28, $line, $font, $size, [0.4, 0.4, 0.4]);
        });
    }

    /**
     * Registered fonts: from {@see self::registerFont()}, otherwise from the settings.
     *
     * @return array<string, array<string, string>>
     */
    private static function fonts(): array
    {
        /** @var array<string, array<string, string>> $fonts */
        $fonts = Settings::value('fonts', PdfAddon::settings());

        return [...$fonts, ...self::$fonts];
    }

    /** @return non-empty-string */
    private static function cacheDir(string $name): string
    {
        $dir = Path::addonCache('pdf', $name);
        if (!Dir::create($dir)) {
            throw new RuntimeException(sprintf('Unable to create directory "%s".', $dir));
        }

        return $dir;
    }

    /** `Content-Disposition` with an ASCII fallback and the UTF-8 name (RFC 6266). */
    private static function contentDisposition(string $filename, bool $inline): string
    {
        $filename = trim((string) preg_replace('~[\x00-\x1f\x7f/\\\\]+~', '-', $filename), ' .-');
        if ('' === $filename) {
            $filename = 'document.pdf';
        }
        if (!str_ends_with(strtolower($filename), '.pdf')) {
            $filename .= '.pdf';
        }
        $fallback = (string) preg_replace('~[^A-Za-z0-9._-]+~', '-', (string) iconv('UTF-8', 'ASCII//TRANSLIT', $filename));
        if (str_contains($fallback, '%') || '' === trim($fallback, '-.')) {
            $fallback = 'document.pdf';
        }

        return HeaderUtils::makeDisposition($inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT, $filename, $fallback);
    }
}
