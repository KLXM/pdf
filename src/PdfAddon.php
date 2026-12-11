<?php

namespace Klxm\Pdf;

use Redaxo\Core\Addon\Addon;
use Redaxo\Core\ClassDiscovery;

use function array_keys;
use function array_replace;

/**
 * PDF documents from HTML with dompdf: no backend pages, configuration in code ({@see AsPdfSettings}).
 */
final class PdfAddon extends Addon
{
    /** @var array<string, mixed>|null */
    private static ?array $settings = null;

    /**
     * Settings from code (#[AsPdfSettings]), cleaned; empty outside of a REDAXO installation with this addon.
     *
     * @return array<string, mixed>
     *
     * @internal
     */
    public static function settings(): array
    {
        if (null !== self::$settings) {
            return self::$settings;
        }
        if (!Addon::exists('pdf')) {
            return [];
        }

        $settings = [];
        foreach (array_keys(ClassDiscovery::getInstance()->discoverByAttribute(AsPdfSettings::class, PdfSettings::class)) as $class) {
            $settings = array_replace($settings, new $class()->settings());
        }

        return self::$settings = Settings::clean($settings);
    }
}
