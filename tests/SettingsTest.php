<?php

namespace Klxm\Pdf\Tests;

use Klxm\Pdf\Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Redaxo\Core\Exception\InvalidArgumentException;

use function dirname;

/**
 * Settings: cleaning and defaults.
 * @internal
 */
final class SettingsTest extends TestCase
{
    public function testClean(): void
    {
        $font = dirname(__DIR__) . '/vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf';

        self::assertSame([
            'paper' => 'a5',
            'orientation' => 'landscape',
            'default_font' => 'Lato',
            'dpi' => 600,
            'media_type' => 'screen',
            'font_subsetting' => false,
            'chroot' => [__DIR__],
            'fonts' => ['Test Sans' => ['normal' => $font]],
        ], Settings::clean([
            'paper' => 'a5',
            'orientation' => 'landscape',
            'default_font' => 'Lato',
            'dpi' => '9999',
            'media_type' => 'screen',
            'font_subsetting' => false,
            'chroot' => [__DIR__, '/does/not/exist', 42],
            'fonts' => ['Test Sans' => ['normal' => $font, 'heavy' => $font, 'bold' => '/does/not/exist.ttf'], 'Bad;Font' => ['normal' => $font]],
            'unknown' => 'x',
        ]));

        self::assertSame([], Settings::clean([
            'paper' => 'B99',
            'orientation' => 'diagonal',
            'default_font' => '"; color: red',
            'media_type' => 'tv',
            'font_subsetting' => 'yes',
        ]));
    }

    public function testValue(): void
    {
        self::assertSame('A4', Settings::value('paper', []));
        self::assertSame('letter', Settings::value('paper', ['paper' => 'letter']));
        self::assertNull(Settings::value('unknown', []));
    }

    /** @param string|array{float, float}|null $expected */
    #[DataProvider('providePaper')]
    public function testPaper(mixed $paper, string|array|null $expected): void
    {
        self::assertSame($expected, Settings::paper($paper));
    }

    /** @return iterable<array{mixed, string|array{float, float}|null}> */
    public static function providePaper(): iterable
    {
        yield ['A4', 'A4'];
        yield ['letter', 'letter'];
        yield [[100, 200.5], [100.0, 200.5]];
        yield ['A99', null];
        yield [[100], null];
        yield [[0, 100], null];
        yield [['a' => 1, 'b' => 2], null];
        yield [42, null];
    }

    public function testFontFilesStrict(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Settings::fontFiles('Test Sans', ['heavy' => __FILE__]);
    }

    public function testFontFilesMissingFile(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Settings::fontFiles('Test Sans', ['normal' => '/does/not/exist.ttf']);
    }
}
