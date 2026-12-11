<?php

namespace Klxm\Pdf;

use Dompdf\Adapter\CPDF;
use Redaxo\Core\Exception\InvalidArgumentException;

use function array_filter;
use function array_is_list;
use function array_key_exists;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function is_bool;
use function is_dir;
use function is_file;
use function is_numeric;
use function is_string;
use function max;
use function min;
use function preg_match;
use function strtolower;

/**
 * Settings of the addon: defaults and cleaning. Values from code ({@see AsPdfSettings}) win over DEFAULTS.
 * Pure functions – usable without REDAXO (tests).
 *
 * @internal
 */
final class Settings
{
    public const array DEFAULTS = [
        'paper' => 'A4',
        'orientation' => 'portrait',
        'default_font' => 'DejaVu Sans',
        'dpi' => 96,
        'media_type' => 'print',
        'font_subsetting' => true,
        'chroot' => [],
        'fonts' => [],
    ];

    /** Font variants as accepted by {@see Pdf::registerFont()}, each to its CSS weight and style */
    public const array FONT_VARIANTS = [
        'normal' => ['normal', 'normal'],
        'bold' => ['bold', 'normal'],
        'italic' => ['normal', 'italic'],
        'bold_italic' => ['bold', 'italic'],
    ];

    /**
     * Only known keys with valid values; everything else is dropped.
     *
     * @param array<mixed> $settings
     * @return array<string, mixed>
     */
    public static function clean(array $settings): array
    {
        $clean = [];
        if (array_key_exists('paper', $settings) && null !== $paper = self::paper($settings['paper'])) {
            $clean['paper'] = $paper;
        }
        if (array_key_exists('orientation', $settings) && in_array($settings['orientation'], ['portrait', 'landscape'], true)) {
            $clean['orientation'] = $settings['orientation'];
        }
        if (array_key_exists('default_font', $settings) && is_string($settings['default_font']) && self::isFamily($settings['default_font'])) {
            $clean['default_font'] = $settings['default_font'];
        }
        if (array_key_exists('dpi', $settings) && is_numeric($settings['dpi'])) {
            $clean['dpi'] = max(72, min(600, (int) $settings['dpi']));
        }
        if (array_key_exists('media_type', $settings) && in_array($settings['media_type'], ['print', 'screen'], true)) {
            $clean['media_type'] = $settings['media_type'];
        }
        if (array_key_exists('font_subsetting', $settings) && is_bool($settings['font_subsetting'])) {
            $clean['font_subsetting'] = $settings['font_subsetting'];
        }
        if (array_key_exists('chroot', $settings) && is_array($settings['chroot'])) {
            $clean['chroot'] = array_values(array_filter($settings['chroot'], static fn (mixed $dir): bool => is_string($dir) && '' !== $dir && is_dir($dir)));
        }
        if (array_key_exists('fonts', $settings) && is_array($settings['fonts'])) {
            $fonts = [];
            foreach ($settings['fonts'] as $family => $files) {
                if (is_string($family) && is_array($files) && [] !== $files = self::fontFiles($family, $files, false)) {
                    $fonts[$family] = $files;
                }
            }
            $clean['fonts'] = $fonts;
        }

        return $clean;
    }

    /**
     * Value of a setting: from code, otherwise the default.
     *
     * @param array<string, mixed> $fixed cleaned settings from code
     */
    public static function value(string $key, array $fixed): mixed
    {
        return array_key_exists($key, $fixed) ? $fixed[$key] : self::DEFAULTS[$key] ?? null;
    }

    /**
     * Paper size: a name known to dompdf (case-insensitive) or width and height in pt; `null` if invalid.
     *
     * @return string|array{float, float}|null
     */
    public static function paper(mixed $paper): string|array|null
    {
        if (is_string($paper)) {
            return 1 === preg_match('/^[a-z0-9-]{1,30}$/i', $paper) && isset(CPDF::$PAPER_SIZES[strtolower($paper)]) ? $paper : null;
        }
        if (is_array($paper) && array_is_list($paper) && 2 === count($paper) && is_numeric($paper[0]) && is_numeric($paper[1]) && $paper[0] > 0 && $paper[1] > 0) {
            return [(float) $paper[0], (float) $paper[1]];
        }

        return null;
    }

    /** A font family name usable in CSS without quoting issues */
    public static function isFamily(string $family): bool
    {
        return 1 === preg_match('/^[\p{L}\p{N}][\p{L}\p{N} _-]{0,62}$/u', $family);
    }

    /**
     * Font files by variant (normal, bold, italic, bold_italic) – existing files only. With `$strict` an invalid
     * family, variant or file throws instead of being dropped.
     *
     * @param array<mixed> $files
     * @return array<string, string>
     */
    public static function fontFiles(string $family, array $files, bool $strict = true): array
    {
        if (!self::isFamily($family)) {
            return $strict ? throw new InvalidArgumentException('Invalid font family "' . $family . '".') : [];
        }

        $clean = [];
        foreach ($files as $variant => $file) {
            if (!is_string($variant) || !isset(self::FONT_VARIANTS[$variant])) {
                if ($strict) {
                    throw new InvalidArgumentException('Invalid font variant "' . $variant . '", expected one of normal, bold, italic, bold_italic.');
                }
                continue;
            }
            if (!is_string($file) || !is_file($file)) {
                if ($strict) {
                    throw new InvalidArgumentException('Font file for "' . $family . '" (' . $variant . ') not found.');
                }
                continue;
            }
            $clean[$variant] = $file;
        }

        return $clean;
    }
}
