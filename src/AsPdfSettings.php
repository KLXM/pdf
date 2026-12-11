<?php

namespace Klxm\Pdf;

use Attribute;

/**
 * Settings of the PDF documents in code – on a class extending {@see PdfSettings}.
 *
 *     #[AsPdfSettings]
 *     final class Pdf extends PdfSettings
 *     {
 *         public function settings(): array
 *         {
 *             return [
 *                 'paper' => 'A4',
 *                 'default_font' => 'Lato',
 *                 'fonts' => ['Lato' => ['normal' => __DIR__ . '/fonts/Lato-Regular.ttf', 'bold' => __DIR__ . '/fonts/Lato-Bold.ttf']],
 *             ];
 *         }
 *     }
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsPdfSettings {}
