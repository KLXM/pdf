<?php

namespace Klxm\Pdf\Tests;

use Klxm\Pdf\Svg;
use PHPUnit\Framework\TestCase;

use function base64_decode;
use function substr;

/**
 * Inline SVG to <img> with data URI.
 * @internal
 */
final class SvgTest extends TestCase
{
    public function testInlineWithoutSvg(): void
    {
        $html = '<p>No <b>svg</b> here</p>';
        self::assertSame($html, Svg::inline($html));
    }

    public function testInline(): void
    {
        $html = '<p>A</p><svg class="map" width="200" height="100" viewBox="0 0 200 100" aria-label="Karte"><rect width="10" height="10"/></svg><p>B</p><SVG viewBox="0 0 4 3"><title>Zweite</title><svg x="1"><circle r="1"/></svg></SVG><p>C</p>';
        $result = Svg::inline($html);

        self::assertStringStartsWith('<p>A</p><span class="map" style="display: inline-block; overflow: hidden; width: 200px; height: 100px"><img src="data:image/svg+xml;base64,', $result);
        self::assertStringContainsString('alt="Karte"', $result);
        self::assertStringContainsString('alt="Zweite"', $result);
        self::assertStringContainsString('width: 4px; height: 3px', $result);
        self::assertStringEndsWith('</span><p>C</p>', $result);
        self::assertStringNotContainsString('<svg', $result);
        self::assertStringNotContainsString('<SVG', $result);
        self::assertSame(2, substr_count($result, '<img '));
        self::assertStringContainsString('</span><p>B</p><span', $result);
    }

    public function testImgOverridesSize(): void
    {
        $img = Svg::img('<svg width="200" height="100" style="border: 1px solid red"></svg>', '80mm', null, 'Lageplan');

        self::assertStringContainsString('style="display: inline-block; overflow: hidden; width: 80mm; height: 100px; border: 1px solid red"', $img);
        self::assertStringContainsString('alt="Lageplan"', $img);
    }

    public function testUnclosedSvgStaysUntouched(): void
    {
        $html = '<p><svg width="10"><rect/></p>';
        self::assertSame($html, Svg::inline($html));
    }

    public function testDataUriAddsNamespaces(): void
    {
        $uri = Svg::dataUri('<svg viewBox="0 0 1 1"><use xlink:href="#a"/></svg>');

        self::assertStringStartsWith('data:image/svg+xml;base64,', $uri);
        self::assertSame(
            '<svg xmlns:xlink="http://www.w3.org/1999/xlink" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><use xlink:href="#a"/></svg>',
            base64_decode(substr($uri, 26)),
        );

        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><rect/></svg>';
        self::assertSame($svg, base64_decode(substr(Svg::dataUri($svg), 26)));
    }
}
