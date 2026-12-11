<?php

namespace Klxm\Pdf\ExtensionPoint;

use Dompdf\Options;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;

/**
 * The dompdf options of a document, right before it is rendered – the last word on every option.
 *
 *     #[AsExtension]
 *     public static function pdfOptions(PdfOptions $ep): void
 *     {
 *         $ep->subject->setDpi(150);
 *     }
 *
 * @extends ExtensionPoint<Options>
 */
final class PdfOptions extends ExtensionPoint
{
    public const string NAME = 'PDF_OPTIONS';

    /** @internal */
    public function __construct(Options $options)
    {
        parent::__construct(self::NAME, $options);
    }
}
