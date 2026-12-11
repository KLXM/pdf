<?php

namespace Klxm\Pdf\Tests;

use Klxm\Pdf\MediaImages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Media manager URLs in <img src>.
 * @internal
 */
final class MediaImagesTest extends TestCase
{
    /** @param array{0: string, 1: string}|null $expected */
    #[DataProvider('provideParse')]
    public function testParse(string $src, ?array $expected): void
    {
        self::assertSame($expected, MediaImages::parse($src, static fn (string $type): bool => 'rex_small' === $type));
    }

    /** @return iterable<string, array{string, array{0: string, 1: string}|null}> */
    public static function provideParse(): iterable
    {
        yield 'query' => ['index.php?rex_media_type=rex_small&rex_media_file=bild.jpg&buster=abc', ['rex_small', 'bild.jpg']];
        yield 'query absolute' => ['https://example.org/index.php?rex_media_file=bild.jpg&rex_media_type=rex_small', ['rex_small', 'bild.jpg']];
        yield 'rewritten' => ['/media/rex_small/bild.jpg', ['rex_small', 'bild.jpg']];
        yield 'rewritten encoded' => ['/media/rex_small/mein%20bild.jpg', ['rex_small', 'mein bild.jpg']];
        yield 'path traversal' => ['index.php?rex_media_type=rex_small&rex_media_file=../../etc/passwd', ['rex_small', 'passwd']];
        yield 'unknown type' => ['/media/other/bild.jpg', null];
        yield 'plain media file' => ['/media/bild.jpg', null];
        yield 'missing file' => ['index.php?rex_media_type=rex_small', null];
        yield 'data uri' => ['data:image/png;base64,AAAA', null];
    }
}
