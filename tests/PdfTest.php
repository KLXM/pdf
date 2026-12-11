<?php

namespace Klxm\Pdf\Tests;

use Klxm\Pdf\ExtensionPoint\PdfOptions;
use Klxm\Pdf\Pdf;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Redaxo\Core\Exception\InvalidArgumentException;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\View\Html;
use ReflectionMethod;

use function base64_decode;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function gzuncompress;
use function is_file;
use function mb_convert_encoding;
use function preg_match_all;
use function proc_open;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;
use function usleep;

use const PHP_BINARY;

/**
 * @internal
 */
final class PdfTest extends TestCase
{
    /** 1×1 PNG */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /** Fill colour #cc3333 as PDF operator */
    private const string RED_FILL = '0.800 0.200 0.200 rg';

    private const string SVG = '<svg width="120" height="60" viewBox="0 0 120 60"><rect width="120" height="60" fill="#cc3333"/></svg>';

    private static ?int $dpi = null;

    public static function setUpBeforeClass(): void
    {
        Extension::register(PdfOptions::NAME, static function (PdfOptions $ep): void {
            if (null !== self::$dpi) {
                $ep->subject->setDpi(self::$dpi);
            }
        });
    }

    public function testOutput(): void
    {
        $pdf = Pdf::fromHtml('<h1>Grüße äöü ß €</h1>')->title('Test-Dokument')->output();

        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertStringContainsString('/Title (' . self::utf16('Test-Dokument') . ')', $pdf);
        self::assertStringContainsString('DejaVuSans', $pdf);
    }

    public function testSecureDefaults(): void
    {
        $options = Pdf::fromHtml('')->createOptions();

        self::assertFalse($options->getIsRemoteEnabled());
        self::assertFalse($options->getIsPhpEnabled());
        self::assertFalse($options->getIsJavascriptEnabled());
        self::assertNotContains('phar://', array_keys($options->getAllowedProtocols()));
        self::assertSame([Path::frontend(), Path::addonCache('pdf', 'fonts')], $options->getChroot());
        self::assertSame(Path::addonCache('pdf', 'fonts'), $options->getFontDir());
        self::assertSame(Path::addonCache('pdf', 'fonts'), $options->getFontCache());
        self::assertSame(Path::addonCache('pdf', 'tmp'), $options->getTempDir());
        self::assertSame('A4', $options->getDefaultPaperSize());
        self::assertSame('DejaVu Sans', $options->getDefaultFont());
        self::assertSame('print', $options->getDefaultMediaType());
    }

    public function testBuilderOptionsAndExtensionPoint(): void
    {
        $options = Pdf::fromHtml('')->paper('A5', 'landscape')->option('dpi', 120)->createOptions();
        self::assertSame('A5', $options->getDefaultPaperSize());
        self::assertSame('landscape', $options->getDefaultPaperOrientation());
        self::assertSame(120, $options->getDpi());

        self::$dpi = 150;
        try {
            self::assertSame(150, Pdf::fromHtml('')->option('dpi', 120)->createOptions()->getDpi());
        } finally {
            self::$dpi = null;
        }
    }

    public function testPaper(): void
    {
        $pdf = Pdf::fromHtml('<p>A5</p>')->paper('A5', 'landscape')->output();
        self::assertStringContainsString('/MediaBox [0.000 0.000 595.280 419.530]', $pdf);

        $this->expectException(InvalidArgumentException::class);
        Pdf::fromHtml('')->paper('A99');
    }

    public function testRemoteResourcesAreNotFetched(): void
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'pdf-test-log');
        $port = random_int(20000, 40000);
        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/fixtures/router.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['PDF_TEST_LOG' => $log],
        );
        self::assertIsResource($server);

        try {
            $url = 'http://127.0.0.1:' . $port;
            for ($i = 0; $i < 50 && false === @file_get_contents($url . '/ready'); ++$i) {
                usleep(50_000);
            }
            file_put_contents($log, '');

            $html = '<html><head><link rel="stylesheet" href="' . $url . '/style.css"><style>@import url("' . $url . '/import.css");'
                . '@font-face { font-family: Remote; src: url("' . $url . '/font.ttf"); }</style></head>'
                . '<body style="font-family: Remote; background-image: url(' . $url . '/bg.png)"><img src="' . $url . '/img.png">'
                . '<img src="//127.0.0.1:' . $port . '/relative.png"></body></html>';

            Pdf::fromHtml($html)->output();
            self::assertSame('', file_get_contents($log), 'No request to the web server');

            // the server works: with remote access switched on explicitly, dompdf requests the files
            Pdf::fromHtml($html)
                ->option('isRemoteEnabled', true)
                ->output();
            self::assertStringContainsString('/img.png', (string) file_get_contents($log));
        } finally {
            proc_terminate($server);
            proc_close($server);
            unlink($log);
        }
    }

    public function testLocalFilesOnlyFromChroot(): void
    {
        $outside = sys_get_temp_dir() . '/pdf-test-outside.png';
        file_put_contents($outside, base64_decode(self::PNG));
        file_put_contents(Path::media('pdf-test.png'), base64_decode(self::PNG));

        try {
            self::assertStringNotContainsString('/Subtype /Image', Pdf::fromHtml('<img src="' . $outside . '">')->output());
            self::assertStringNotContainsString('/Subtype /Image', Pdf::fromHtml('<img src="file://' . $outside . '">')->output());

            self::assertStringContainsString('/Subtype /Image', Pdf::fromHtml('<img src="' . Pdf::media('pdf-test.png') . '">')->output());
            self::assertStringContainsString('/Subtype /Image', Pdf::fromHtml('<img src="/media/pdf-test.png">')->output());
            self::assertStringContainsString('/Subtype /Image', Pdf::fromHtml('<img src="media/pdf-test.png">')->output());
            self::assertStringContainsString('/Subtype /Image', Pdf::fromHtml('<img src="' . Pdf::dataUri($outside) . '">')->output());
        } finally {
            unlink($outside);
            unlink(Path::media('pdf-test.png'));
        }
    }

    public function testMediaNotFound(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Pdf::media('../../etc/passwd');
    }

    #[DataProvider('provideSvg')]
    public function testSvg(string $html): void
    {
        $content = self::content(Pdf::fromHtml($html)->output());

        self::assertStringContainsString(self::RED_FILL, $content);
    }

    /** @return iterable<string, array{string}> */
    public static function provideSvg(): iterable
    {
        yield 'inline <svg>' => ['<p>Karte</p>' . self::SVG];
        yield 'Pdf::svg()' => ['<p>Karte</p>' . Pdf::svg(self::SVG, '60mm')];
        yield '<img> with data URI' => ['<img src="data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="#cc3333"/></svg>') . '">'];
    }

    public function testInlineSvgIsNotText(): void
    {
        $content = self::content(Pdf::fromHtml('<div style="font-family: Helvetica"><svg width="10" height="10"><title>Geheim</title><rect width="10" height="10" fill="#cc3333"/></svg>Sichtbar</div>')->output());

        self::assertStringContainsString('Sichtbar', $content);
        self::assertStringNotContainsString('Geheim', $content);
    }

    public function testFromView(): void
    {
        $pdf = Pdf::fromView(__DIR__ . '/fixtures/invoice.view.php', ['number' => '2026-042', 'total' => 1234.5])->output();

        self::assertStringContainsString('/Title (' . self::utf16('Rechnung 2026-042') . ')', $pdf);
        $content = self::content($pdf);
        self::assertStringContainsString('Rechnung 2026-042', $content);
        self::assertStringContainsString('Summe 1.234,50 EUR', $content);
    }

    public function testFromRenderable(): void
    {
        $content = self::content(Pdf::fromHtml(Html::raw('<p style="font-family: Helvetica">Aus dem View-System</p>'))->output());

        self::assertStringContainsString('Aus dem View-System', $content);
    }

    public function testFromViewWithoutClosure(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Pdf::fromView(__DIR__ . '/fixtures/no.view.php');
    }

    public function testPageNumbers(): void
    {
        $pdf = Pdf::fromHtml('<p>1</p><div style="page-break-before: always">2</div>')
            ->option('defaultFont', 'Helvetica')
            ->pageNumbers('Seite {PAGE_NUM} von {PAGE_COUNT}', 'center')
            ->output();
        $content = self::content($pdf);

        self::assertStringContainsString('Seite 1 von 2', $content);
        self::assertStringContainsString('Seite 2 von 2', $content);
    }

    public function testRegisterFont(): void
    {
        $dir = dirname(__DIR__) . '/vendor/dompdf/dompdf/lib/fonts/';
        Pdf::registerFont('Test Serif', ['normal' => $dir . 'DejaVuSerif.ttf', 'bold' => $dir . 'DejaVuSerif-Bold.ttf']);

        $pdf = Pdf::fromHtml('<p style="font-family: \'Test Serif\'">Serif <b>fett</b></p>')->output();
        self::assertStringContainsString('DejaVuSerif', $pdf);
        self::assertStringContainsString('DejaVuSerif-Bold', $pdf);
        self::assertContains($dir . '', array_map(static fn (string $d): string => $d . '/', Pdf::fromHtml('')->createOptions()->getChroot()));

        $this->expectException(InvalidArgumentException::class);
        Pdf::registerFont('Only Bold', ['bold' => $dir . 'DejaVuSerif-Bold.ttf']);
    }

    public function testSave(): void
    {
        $file = Path::cache('pdf-test/dokument.pdf');
        Pdf::fromHtml('<p>Gespeichert</p>')->save($file);

        self::assertTrue(is_file($file));
        self::assertStringStartsWith('%PDF-', (string) file_get_contents($file));
        unlink($file);
    }

    public function testContentDisposition(): void
    {
        $method = new ReflectionMethod(Pdf::class, 'contentDisposition');

        self::assertSame('inline; filename=rechnung-2026.pdf', $method->invoke(null, 'rechnung-2026.pdf', true));
        self::assertSame('attachment; filename=Expose-Haus.pdf; filename*=utf-8\'\'Expos%C3%A9%20Haus.pdf', $method->invoke(null, 'Exposé Haus', false));
        self::assertSame('attachment; filename=etc-passwd.pdf', $method->invoke(null, "../etc/passwd\r\n", false));
        self::assertSame('inline; filename=document.pdf', $method->invoke(null, '', true));
    }

    /** A text string of the PDF metadata (UTF-16 with byte order mark) */
    private static function utf16(string $text): string
    {
        return "\xfe\xff" . mb_convert_encoding($text, 'UTF-16BE', 'UTF-8');
    }

    /** Uncompressed content streams of a PDF (text of core fonts like Helvetica is readable there) */
    private static function content(string $pdf): string
    {
        preg_match_all('~stream\r?\n(.*?)\r?\nendstream~s', $pdf, $matches);
        $content = '';
        foreach ($matches[1] as $stream) {
            $content .= @gzuncompress($stream) ?: $stream;
        }

        return $content;
    }
}
