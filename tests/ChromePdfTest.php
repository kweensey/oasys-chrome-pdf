<?php declare(strict_types=1);

namespace Oasys\Pdf\Tests;

use Oasys\Pdf\ChromePdf;
use PHPUnit\Framework\TestCase;
use InvalidArgumentException;
use ReflectionClass;
use RuntimeException;
use stdClass;

final class ChromePdfTest extends TestCase
{
  public function testItRejectsEmptyBinary(): void
  {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Chrome binary must not be empty');

    new ChromePdf('');
  }

  public function testItRejectsEmptyOutputPath(): void
  {
    $pdf = new ChromePdf();

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Output path must not be empty');

    $pdf->save('<h1>Hello</h1>', '');
  }

  public function testItBuildsBooleanFlags(): void
  {
    $pdf = new ChromePdf(flags: [
      'no-sandbox' => true,
      'disable-gpu' => true
    ]);

    $flags = $this->call($pdf, 'buildFlags');

    self::assertSame([
      '--no-sandbox',
      '--disable-gpu'
    ], $flags);
  }

  public function testItBuildsScalarFlags(): void
  {
    $pdf = new ChromePdf(flags: [
      'user-data-dir' => '/tmp/chrome',
      'force-device-scale-factor' => 2
    ]);

    $flags = $this->call($pdf, 'buildFlags');

    self::assertSame([
      '--user-data-dir=/tmp/chrome',
      '--force-device-scale-factor=2'
    ], $flags);
  }

  public function testItBuildsArrayFlags(): void
  {
    $pdf = new ChromePdf(flags: [
      'window-size' => [1280, 720]
    ]);

    $flags = $this->call($pdf, 'buildFlags');

    self::assertSame([
      '--window-size=1280,720'
    ], $flags);
  }

  public function testItSkipsFalseAndNullFlags(): void
  {
    $pdf = new ChromePdf(flags: [
      'no-sandbox' => false,
      'disable-gpu' => null,
      'user-data-dir' => '/tmp/chrome'
    ]);

    $flags = $this->call($pdf, 'buildFlags');

    self::assertSame([
      '--user-data-dir=/tmp/chrome'
    ], $flags);
  }

  public function testItNormalizesRawFlags(): void
  {
    $pdf = new ChromePdf(flags: [
      'no-sandbox',
      '--disable-gpu'
    ]);

    $flags = $this->call($pdf, 'buildFlags');

    self::assertSame([
      '--no-sandbox',
      '--disable-gpu'
    ], $flags);
  }

  public function testItRejectsEmptyRawFlags(): void
  {
    $pdf = new ChromePdf(flags: [
      ''
    ]);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Chrome flag must not be empty.');

    $this->call($pdf, 'buildFlags');
  }

  public function testItRejectsEmptyNamedFlags(): void
  {
    $pdf = new ChromePdf(flags: [
      '' => true
    ]);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Chrome flag must not be empty.');

    $this->call($pdf, 'buildFlags');
  }

  public function testItRejectsNonStringRawFlags(): void
  {
    $pdf = new ChromePdf(flags: [
      123
    ]);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Chrome flag must be a string, int given.');

    $this->call($pdf, 'buildFlags');
  }

  public function testItRejectsReservedFlags(): void
  {
    $pdf = new ChromePdf(flags: [
      'print-to-pdf' => '/tmp/output.pdf'
    ]);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Chrome flag "print-to-pdf" is controlled');

    $this->call($pdf, 'buildFlags');
  }

  public function testItRejectsReservedRawFlags(): void
  {
    $pdf = new ChromePdf(flags: [
      '--headless'
    ]);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Chrome flag "headless" is controlled');

    $this->call($pdf, 'buildFlags');
  }

  public function testItRejectsReservedFlagsWithValues(): void
  {
    $pdf = new ChromePdf(flags: [
      '--print-to-pdf=/tmp/output.pdf'
    ]);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Chrome flag "print-to-pdf" is controlled');

    $this->call($pdf, 'buildFlags');
  }

  public function testItRejectsNonScalarFlagValues(): void
  {
    $pdf = new ChromePdf(flags: [
      'invalid' => new stdClass()
    ]);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Chrome flag "invalid" must be scalar.');

    $this->call($pdf, 'buildFlags');
  }

  public function testItRejectsNonScalarArrayFlagValues(): void
  {
    $pdf = new ChromePdf(flags: [
      'window-size' => [1280, new stdClass()]
    ]);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Chrome flag "window-size" array values must be scalar.');

    $this->call($pdf, 'buildFlags');
  }

  public function testItBuildsCommand(): void
  {
    $pdf = new ChromePdf(
      binary: 'google-chrome',
      flags: [
        'no-sandbox' => true,
        'user-data-dir' => '/tmp/chrome'
      ]
    );

    $command = $this->call(
      $pdf,
      'buildCommand',
      '/tmp/source.html',
      '/tmp/output.pdf'
    );

    self::assertStringContainsString('google-chrome', $command);
    self::assertStringContainsString('--no-sandbox', $command);
    self::assertStringContainsString('--user-data-dir=/tmp/chrome', $command);
    self::assertStringContainsString('--headless', $command);
    self::assertStringContainsString('--no-pdf-header-footer', $command);
    self::assertStringContainsString('--print-to-pdf=/tmp/output.pdf', $command);
    self::assertStringContainsString('file:///tmp/source.html', $command);
  }

  public function testItConvertsUnixPathToFileUrl(): void
  {
    $pdf = new ChromePdf();

    $url = $this->call($pdf, 'toFileUrl', '/tmp/source.html');

    self::assertSame('file:///tmp/source.html', $url);
  }

  public function testItConvertsWindowsPathToFileUrl(): void
  {
    $pdf = new ChromePdf();

    $url = $this->call($pdf, 'toFileUrl', 'C:\Temp\source.html');

    self::assertSame('file:///C:/Temp/source.html', $url);
  }

  public function testItCreatesTemporaryFileWithExtension(): void
  {
    $pdf = new ChromePdf();

    $path = $this->call($pdf, 'createTempFile', 'pdf');

    try {
      self::assertFileExists($path);
      self::assertStringEndsWith('.pdf', $path);
    } finally {
      @unlink($path);
    }
  }

  public function testItCreatesTemporaryHtmlFile(): void
  {
    $pdf = new ChromePdf();

    $path = $this->call($pdf, 'createHtmlFile', '<h1>Hello</h1>');

    try {
      self::assertFileExists($path);
      self::assertStringEndsWith('.html', $path);
      self::assertSame('<h1>Hello</h1>', file_get_contents($path));
    } finally {
      @unlink($path);
    }
  }

  public function testItThrowsWhenChromeCommandFails(): void
  {
    $pdf = new ChromePdf(binary: 'missing-chrome-command');

    $output = $this->call($pdf, 'createTempFile', 'pdf');

    try {
      $this->expectException(RuntimeException::class);
      $this->expectExceptionMessage('Chrome failed while generating PDF.');

      $this->call($pdf, 'generate', '<h1>Hello</h1>', $output);
    } finally {
      @unlink($output);
    }
  }

  private function call(object $object, string $method, mixed ...$arguments): mixed
  {
    $reflection = new ReflectionClass($object);
    $method     = $reflection->getMethod($method);

    $method->setAccessible(true);

    return $method->invokeArgs($object, $arguments);
  }
}
