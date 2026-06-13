# Oasys Chrome PDF

[![Tests](https://github.com/kweensey/oasys-chrome-pdf/actions/workflows/tests.yml/badge.svg)](https://github.com/kweensey/oasys-chrome-pdf/actions/workflows/tests.yml)
[![Latest Stable Version](https://img.shields.io/packagist/v/oasys/chrome-pdf)](https://packagist.org/packages/oasys/chrome-pdf)
[![PHP Version Require](https://img.shields.io/packagist/php-v/oasys/chrome-pdf)](https://packagist.org/packages/oasys/chrome-pdf)
[![License](https://img.shields.io/packagist/l/oasys/chrome-pdf)](https://packagist.org/packages/oasys/chrome-pdf)

Minimal Chrome/Chromium PHP wrapper for generating PDF files from HTML using headless mode

- Save PDF to the filesystem
- Get PDF contents as base64
- Get PDF temporary file path
- Uses local Chrome/Chromium
- Configurable Chrome flags

---

## Requirements

- PHP 8.2+
- Chrome or Chromium installed on the system

---

## Installation

```bash
composer require oasys/chrome-pdf
```

---

## Quick start

```php
<?php declare(strict_types=1);

use Oasys\Pdf\ChromePdf;

$pdf = new ChromePdf();

$pdf->save(
    html: '<h1>Hello world</h1>',
    output: __DIR__ . '/document.pdf'
);
```

---

## Binary

By default, the package uses `google-chrome`

```php
$pdf = new ChromePdf();
```

On systems using Chromium:

```php
$pdf = new ChromePdf(
    binary: 'chromium'
);
```

On Windows, pass the full executable path

```php
$pdf = new ChromePdf(
    binary: 'C:\Program Files\Google\Chrome\Application\chrome.exe'
);
```

---

## Chrome flags

Additional Chrome flags can be passed through the constructor

```php
$pdf = new ChromePdf(
    flags: [
        'disable-gpu'   => true,
        'user-data-dir' => '/tmp/chrome'
    ]
);
```

---

Flags with `true` values are rendered as standalone flags

```php
[
    'no-sandbox' => true
]
```

```bash
--no-sandbox
```

---

Standalone flags can also be passed as list values

```php
[
    'no-sandbox',
    'disable-gpu'
]
```

```bash
--no-sandbox
--disable-gpu
```

---

Flags with scalar values are rendered as `--key=value`

```php
[
    'user-data-dir' => '/tmp/chrome'
]
```

```bash
--user-data-dir=/tmp/chrome
```

---

Flags with array values are joined with commas

```php
[
    'window-size' => [1280, 720]
]
```

```bash
--window-size=1280,720
```

---

Flags with `false` or `null` values are skipped

```php
[
    'no-sandbox'  => false,
    'disable-gpu' => null
]
```

---

The following Chrome flags are controlled internally and cannot be passed manually:

- `headless`
- `print-to-pdf`
- `no-pdf-header-footer`
- `print-to-pdf-no-header`

---

## Output methods

### Save to file

```php
$pdf->save(
    '<h1>Invoice</h1>',
    __DIR__ . '/invoice.pdf'
);
```

---

### Base64

```php
$base64 = $pdf->base64(
    '<h1>Invoice</h1>'
);
```

```php
"JVBERi0xLj...CiUlRU9GCg=="
```

---

### Temporary path

```php
$path = $pdf->tempPath(
    '<h1>Invoice</h1>'
);
```

```php
"/tmp/pdf-abc123.pdf"
```

The caller is responsible for deleting the returned file

```php
@unlink($path);
```

---

## Print CSS

Use standard print CSS to control page layout

```html
<style>
    @page {
        size: A4;
        margin: 12mm;
    }

    body {
        font-family: sans-serif;
    }
</style>

<h1>Invoice</h1>
```

---

## Design notes

- Chrome/Chromium must be installed separately
- HTML is written to a temporary `.html` file before rendering
- Temporary HTML files are deleted automatically
- Temporary PDF files from `base64()` are deleted automatically
- Raw Chrome flags are also accepted, e.g. `flags: ['--no-sandbox']`
- Header and footer generation is disabled
