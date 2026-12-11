<?php

use function Redaxo\Core\View\escape;

/** Fixture of a view file: returns a closure that emits the HTML (Helvetica keeps the text readable in the PDF). */
return static function (string $number, float $total): void { ?>
    <html lang="de">
        <head><title>Rechnung <?= escape($number) ?></title></head>
        <body style="font-family: Helvetica">
            <h1>Rechnung <?= escape($number) ?></h1>
            <p>Summe <?= number_format($total, 2, ',', '.') ?> EUR</p>
        </body>
    </html>
<?php };
