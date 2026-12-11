<?php

namespace Klxm\Pdf;

/**
 * Base of the settings in code ({@see AsPdfSettings}).
 *
 * settings() may return these keys (see {@see Settings::DEFAULTS}), unknown keys and invalid values are ignored:
 * - paper (string|array{float, float}): paper size, a name like 'A4' or 'letter', or width and height in pt
 * - orientation (string): 'portrait' or 'landscape'
 * - default_font (string): font family for text without `font-family` (default 'DejaVu Sans', with umlauts)
 * - dpi (int): resolution for images and px lengths (72–600)
 * - media_type (string): CSS media type of the document, 'print' or 'screen'
 * - font_subsetting (bool): embed only the used glyphs of a font (smaller files)
 * - chroot (list<string>): further directories files may be read from (media, assets and fonts are always allowed)
 * - fonts (array<string, array<string, string>>): font families, each variant (normal, bold, italic, bold_italic)
 *     to the path of a TrueType file, see {@see Pdf::registerFont()}
 */
abstract class PdfSettings
{
    /** @return array<string, mixed> */
    public function settings(): array
    {
        return [];
    }
}
