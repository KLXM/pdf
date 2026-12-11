<?php

namespace Klxm\Pdf;

use Intervention\Image\Format;
use Redaxo\Core\Filesystem\File;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\MediaManager\ImageManagerFactory;
use Redaxo\Core\MediaManager\MediaProcessor;
use Redaxo\Core\MediaManager\MediaTypeRegistry;
use RuntimeException;
use Throwable;

use function base64_encode;
use function basename;
use function class_exists;
use function filemtime;
use function hash;
use function html_entity_decode;
use function in_array;
use function is_array;
use function is_file;
use function is_string;
use function parse_str;
use function parse_url;
use function preg_match;
use function preg_replace_callback;
use function rawurldecode;
use function str_contains;

use const ENT_HTML5;
use const PHP_URL_PATH;
use const PHP_URL_QUERY;
use const ENT_QUOTES;

/**
 * Images of the media manager in `<img src>`: they only exist on request, so they are generated here with the media
 * type and embedded as data URI. Unknown types or failures fall back to the original file of the media pool.
 *
 * @internal
 */
final class MediaImages
{
    /** Formats dompdf can draw; other results (e.g. AVIF of a negotiating type) are rendered again as PNG */
    private const array READABLE = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];

    public static function inline(string $html): string
    {
        if (!str_contains($html, 'rex_media_type') && !str_contains($html, 'media/')) {
            return $html;
        }

        return (string) preg_replace_callback(
            '~(<img\b[^>]*?\bsrc\s*=\s*)(["\'])(.*?)\2~is',
            static function (array $m): string {
                $ref = self::parse(html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'), self::hasType(...));
                if (null === $ref) {
                    return $m[0];
                }
                $src = self::dataUri($ref[0], $ref[1]);

                return null === $src ? $m[0] : $m[1] . $m[2] . $src . $m[2];
            },
            $html,
        );
    }

    /**
     * Media type and file of a media manager URL: `index.php?rex_media_type=…&rex_media_file=…` or `/media/{type}/{file}`
     * (rewritten URLs; only when {type} is a registered media type).
     *
     * @param callable(string): bool $hasType
     * @return array{0: string, 1: string}|null
     */
    public static function parse(string $src, callable $hasType): ?array
    {
        $query = (string) parse_url($src, PHP_URL_QUERY);
        if ('' !== $query && str_contains($query, 'rex_media_type')) {
            parse_str($query, $params);
            $type = is_string($params['rex_media_type'] ?? null) ? basename($params['rex_media_type']) : '';
            $file = is_string($params['rex_media_file'] ?? null) ? basename($params['rex_media_file']) : '';

            return '' !== $type && '' !== $file && $hasType($type) ? [$type, $file] : null;
        }

        $path = (string) parse_url($src, PHP_URL_PATH);
        if (1 === preg_match('~(?:^|/)media/([^/]+)/([^/]+)$~', $path, $m) && $hasType(rawurldecode($m[1]))) {
            return [rawurldecode($m[1]), basename(rawurldecode($m[2]))];
        }

        return null;
    }

    private static function hasType(string $type): bool
    {
        return class_exists(MediaTypeRegistry::class) && MediaTypeRegistry::has($type);
    }

    /** Generated image as data URI (cached in the addon cache), the original file as fallback, null if missing */
    private static function dataUri(string $type, string $file): ?string
    {
        $source = Path::media($file);
        if (!is_file($source)) {
            return null;
        }

        $cache = Path::addonCache('pdf', 'media/' . hash('xxh128', $type . '|' . $file . '|' . filemtime($source) . '|' . MediaTypeRegistry::sourceHash($type)));
        $cached = File::getCache($cache, null);
        if (is_array($cached) && isset($cached['mime'], $cached['data'])) {
            return 'data:' . $cached['mime'] . ';base64,' . $cached['data'];
        }

        try {
            [$content, $mime] = self::render($type, $source, $file);
        } catch (Throwable) {
            return Pdf::dataUri($source);
        }
        File::putCache($cache, ['mime' => $mime, 'data' => base64_encode($content)]);

        return 'data:' . $mime . ';base64,' . base64_encode($content);
    }

    /**
     * MediaProcessor is internal to the core; there is no public API yet to render a media type into a file.
     *
     * @return array{0: string, 1: string}
     */
    private static function render(string $typeName, string $source, string $file): array
    {
        $type = MediaTypeRegistry::get($typeName) ?? throw new RuntimeException('Unknown media type');
        $manager = ImageManagerFactory::create();
        $result = new MediaProcessor($manager)->render($type, $source, $file);
        if (!in_array($result->mediaType, self::READABLE, true)) {
            $result = new MediaProcessor($manager)->render($type, $source, $file, Format::PNG);
        }

        $content = $result->isRaw() ? File::require((string) $result->sourcePath) : (string) $result->content;

        return [$content, $result->mediaType];
    }
}
