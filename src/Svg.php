<?php

namespace Klxm\Pdf;

use function base64_encode;
use function count;
use function html_entity_decode;
use function htmlspecialchars;
use function implode;
use function is_numeric;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function preg_replace;
use function preg_split;
use function str_replace;
use function strlen;
use function strtolower;
use function substr;
use function trim;

use const ENT_HTML5;
use const ENT_QUOTES;
use const ENT_SUBSTITUTE;
use const PREG_OFFSET_CAPTURE;
use const PREG_SET_ORDER;

/**
 * Inline `<svg>` elements as images: dompdf draws SVG only from `<img>`, so each top-level `<svg>` of the HTML
 * becomes an `<img>` with a data URI (see {@see self::img()}).
 * Pure functions – usable without REDAXO (tests).
 *
 * @internal
 */
final class Svg
{
    private const string NS = 'http://www.w3.org/2000/svg';
    private const string NS_XLINK = 'http://www.w3.org/1999/xlink';
    private const string SVG_TAG = '~<svg\\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~i';

    /** Replaces every top-level `<svg>…</svg>` (nested ones included in their parent) by an `<img>`. */
    public static function inline(string $html): string
    {
        if (!preg_match_all('~<svg\b|</svg\s*>~i', $html, $matches, PREG_OFFSET_CAPTURE)) {
            return $html;
        }

        $out = '';
        $pos = 0;
        $depth = 0;
        $start = 0;
        foreach ($matches[0] as [$token, $offset]) {
            if ('/' !== $token[1]) {
                if (0 === $depth++) {
                    $start = $offset;
                }
                continue;
            }
            if (0 === $depth || 0 !== --$depth) {
                continue;
            }
            $end = $offset + strlen($token);
            $out .= substr($html, $pos, $start - $pos) . self::img(substr($html, $start, $end - $start));
            $pos = $end;
        }

        return $out . substr($html, $pos);
    }

    /**
     * `<img>` for an SVG document, as data URI, in a `<span>` that clips like the viewport of an SVG (dompdf draws
     * beyond the image box otherwise). Width and height (CSS lengths, a plain number means px) default to those of
     * the SVG, then to its `viewBox`; `class` and `style` of the SVG go to the `<span>`.
     *
     * @param string|null $alt Text alternative; `null` takes `aria-label` or `<title>` of the SVG
     */
    public static function img(string $svg, ?string $width = null, ?string $height = null, ?string $alt = null): string
    {
        $attr = self::attributes(preg_match(self::SVG_TAG, $svg, $match) ? $match[0] : '');
        $viewBox = preg_split('~[\s,]+~', trim($attr['viewbox'] ?? '')) ?: [];
        if (4 === count($viewBox) && is_numeric($viewBox[2]) && is_numeric($viewBox[3]) && $viewBox[2] > 0 && $viewBox[3] > 0) {
            $width ??= $attr['width'] ?? $viewBox[2];
            $height ??= $attr['height'] ?? $viewBox[3];
        } else {
            $width ??= $attr['width'] ?? null;
            $height ??= $attr['height'] ?? null;
        }

        $style = ['display: inline-block', 'overflow: hidden'];
        if (null !== $width) {
            $style[] = 'width: ' . self::length($width);
        }
        if (null !== $height) {
            $style[] = 'height: ' . self::length($height);
        }
        if (isset($attr['style'])) {
            $style[] = trim($attr['style'], " ;\t\n");
        }
        $class = isset($attr['class']) ? ' class="' . self::escape($attr['class']) . '"' : '';
        $alt ??= $attr['aria-label'] ?? (preg_match('~<title\b[^>]*>(.*?)</title>~is', $svg, $title) ? html_entity_decode($title[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '');

        return '<span' . $class . ' style="' . self::escape(implode('; ', $style)) . '">'
            . '<img src="' . self::dataUri($svg) . '" alt="' . self::escape($alt) . '" style="display: block; width: 100%' . (null !== $height ? '; height: 100%' : '') . '">'
            . '</span>';
    }

    /** Data URI of an SVG document; adds the SVG (and xlink) namespace, which HTML allows to omit. */
    public static function dataUri(string $svg): string
    {
        if (preg_match(self::SVG_TAG, $svg, $match)) {
            $tag = $match[0];
            $new = $tag;
            if (!preg_match('~\sxmlns\s*=~i', $tag)) {
                $new = substr($new, 0, 4) . ' xmlns="' . self::NS . '"' . substr($new, 4);
            }
            if (!preg_match('~\sxmlns:xlink\s*=~i', $tag) && preg_match('~\sxlink:~i', $svg)) {
                $new = substr($new, 0, 4) . ' xmlns:xlink="' . self::NS_XLINK . '"' . substr($new, 4);
            }
            if ($new !== $tag) {
                $svg = (string) preg_replace('~' . preg_quote($tag, '~') . '~', str_replace(['\\', '$'], ['\\\\', '\\$'], $new), $svg, 1);
            }
        }

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /** @return array<string, string> */
    private static function attributes(string $tag): array
    {
        preg_match_all('~\s([a-z][a-z0-9:-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $tag, $matches, PREG_SET_ORDER);
        $attributes = [];
        foreach ($matches as $m) {
            $attributes[strtolower($m[1])] = html_entity_decode(($m[2] ?? '') . ($m[3] ?? '') . ($m[4] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $attributes;
    }

    /** A plain number is a length in px, like the `width` attribute of HTML. */
    private static function length(string $length): string
    {
        $length = trim($length);

        return preg_match('~^\d+(\.\d+)?$~', $length) ? $length . 'px' : $length;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
