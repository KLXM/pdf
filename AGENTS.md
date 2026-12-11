# AGENTS.md – Regeln für Beiträge (Menschen und KI)

**klxm/pdf** – PDF-Dokumente aus HTML für REDAXO 6 mit dompdf. Dünne Schicht, geschrieben wie ein Teil des Cores:
keine Backend-Seiten, keine gespeicherte Konfiguration.

## Aufbau

- `src/Pdf.php` – öffentliche API: `fromHtml`, `fromView`, Builder (`paper`, `option`, `title`, `pageNumbers` …),
  `output`/`save`/`send`, `registerFont`, `media`, `dataUri`, `svg`. Baut die dompdf-Optionen (`createOptions`).
- `src/Svg.php` – inline `<svg>` → `<img>` mit Data-URI im abschneidenden `<span>` (intern, ohne REDAXO testbar).
- `src/MediaImages.php` – Media-Manager-Bilder in `<img src>` beim Rendern erzeugen und als Data-URI einbetten (intern).
- `src/Settings.php` – Standardwerte und Bereinigung (intern, rein); `src/AsPdfSettings.php` + `src/PdfSettings.php` –
  Einstellungen in Code; `src/PdfAddon.php` – AddOn-Klasse, sammelt die Einstellungen (ClassDiscovery).
- `src/ExtensionPoint/PdfOptions.php` – Extension Point `PDF_OPTIONS` (Subject `Dompdf\Options`).
- `tests/` – PHPUnit ohne REDAXO (`TestPathProvider` setzt die Pfade des Cores auf ein temporäres Verzeichnis).

## Regeln

- Stil des Cores (REDAXO 6): php-cs-fixer-Konfiguration `Redaxo\PhpCsFixerConfig\Config::redaxo6()`, `use function`,
  phpdoc wie im Core, neue Klassen und Mitglieder `@internal`, wenn sie nicht zur API gehören.
- Werkzeuge des Cores verwenden: `Path`, `File`, `Dir`, `Response`, `ExtensionPoint`, `I18n`, View-System (`Html`,
  `Renderable`). Keine Fragmente (im Core veraltet).
- Sicherheit: `isRemoteEnabled`, `isPhpEnabled`, `isJavascriptEnabled` bleiben aus; `chroot` nur `public/`, Schrift-
  ordner und ausdrücklich konfigurierte Ordner. Jede Lockerung braucht eine Begründung und einen Test.
- Texte nur über `lang/de_de.lang` und `lang/en_gb.lang`.
- Code-Kommentare und Commits englisch (Conventional Commits), CHANGELOG/README deutsch (README.en.md englisch).
- Neue SVG-Erkenntnisse (was dompdf/php-svg-lib kann) in beiden READMEs nachtragen.
- Tags nie verschieben, Version hochzählen (`1.0.0-beta.N`), Release nur mit Freigabe, Text aus CHANGELOG.
- GitHub-Beschreibung beginnt mit „REDAXO 6 AddOn :: “.

## Prüfen vor dem Commit

- `php -l` (PHP 8.5), `vendor/bin/phpunit -c phpunit.dist.xml` (Deprecations lassen die Tests scheitern),
  `vendor/bin/phpstan analyse -c phpstan.dist.neon`.
- Bei Änderungen an SVG oder Layout ein Beispiel-PDF erzeugen und ansehen (z. B. `pdftoppm -png`).
