<?php declare(strict_types=1);

namespace Oasys\Pdf;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Generates PDF files from HTML using Chrome/Chromium
 */
final class ChromePdf
{
  private const RESERVED_FLAGS = [
    'headless',
    'print-to-pdf',
    'no-pdf-header-footer',
    'print-to-pdf-no-header'
  ];

  /**
   * @var string Chrome/Chromium executable path or command name
   */
  private string $binary;

  /**
   * @var array Additional Chrome flags
   */
  private array $flags;

  /**
   * Class constructor
   *
   * @param string $binary Chrome/Chromium executable path or command name
   * @param array  $flags  Additional Chrome flags
   *
   * @throws InvalidArgumentException on empty binary
   */
  public function __construct(string $binary = 'google-chrome', array $flags = [])
  {
    if ($binary === '') {
      throw new InvalidArgumentException('Chrome binary must not be empty');
    }

    $this->binary = $binary;
    $this->flags  = $flags;
  }

  /**
   * Generate a PDF at the given output path
   *
   * @param string $html   HTML source
   * @param string $output Output PDF path
   *
   * @return void
   *
   * @throws InvalidArgumentException on empty output path
   */
  public function save(string $html, string $output): void
  {
    if ($output === '') {
      throw new InvalidArgumentException('Output path must not be empty');
    }

    $this->generate($html, $output);
  }

  /**
   * Generate a PDF and return its base64-encoded contents
   *
   * @param string $html HTML source
   *
   * @return string Base64-encoded PDF contents
   *
   * @throws RuntimeException on unreadable output file
   */
  public function base64(string $html): string
  {
    $output   = $this->tempPath($html);
    $contents = file_get_contents($output);

    @unlink($output);

    if ($contents === false) {
      throw new RuntimeException('Cannot read the output file.');
    }

    return base64_encode($contents);
  }

  /**
   * Generate a PDF and return its temporary file path
   *
   * The caller is responsible for deleting the returned file
   *
   * @param string $html HTML source
   *
   * @return string Temporary PDF file path
   */
  public function tempPath(string $html): string
  {
    $output = $this->createTempFile('pdf');

    try {
      $this->generate($html, $output);

      return $output;
    } catch (Throwable $exception) {
      @unlink($output);

      throw $exception;
    }
  }

  /**
   * Generate a PDF file from HTML
   *
   * @param string $html   HTML source
   * @param string $output Output PDF path
   *
   * @return void
   *
   * @throws RuntimeException on exec function unavailable
   * @throws RuntimeException on command failure
   * @throws RuntimeException on missing, empty, or unreadable output file
   */
  private function generate(string $html, string $output): void
  {
    $source = $this->createHtmlFile($html);

    try {
      $log  = [];
      $code = 0;

      $command = $this->buildCommand($source, $output);

      if (! function_exists('exec')) {
        throw new RuntimeException('Function exec is not available.');
      }

      exec($command . ' 2>&1', $log, $code);

      if ($code !== 0) {
        throw new RuntimeException(sprintf(
          "Chrome failed while generating PDF.\n\nCommand:\n%s\n\nOutput:\n%s",
          $command,
          implode("\n", $log),
        ));
      }

      $size = is_file($output) && is_readable($output)
        ? filesize($output)
        : false;

      if ($size === false || $size === 0) {
        throw new RuntimeException('Chrome finished, but PDF file was not created or is not readable.');
      }
    } finally {
      @unlink($source);
    }
  }

  /**
   * Build the escaped shell command
   *
   * @param string $source Source HTML path
   * @param string $output Output PDF path
   *
   * @return string Escaped shell command
   */
  private function buildCommand(string $source, string $output): string
  {
    $command = [
      $this->binary,
      ...$this->buildFlags(),
      '--headless',
      '--no-pdf-header-footer',
      '--print-to-pdf=' . $output,
      $this->toFileUrl($source)
    ];

    return implode(' ', array_map(
      'escapeshellarg',
      $command
    ));
  }

  /**
   * Create a temporary HTML file
   *
   * @param string $html HTML source
   *
   * @return string Temporary HTML file path
   *
   * @throws RuntimeException on unwritable temporary file
   */
  private function createHtmlFile(string $html): string
  {
    $source = $this->createTempFile('html');

    if (file_put_contents($source, $html, LOCK_EX) === false) {
      @unlink($source);

      throw new RuntimeException('Cannot write temporary HTML file.');
    }

    return $source;
  }

  /**
   * Create a temporary file with the given extension
   *
   * @param string $extension File extension
   *
   * @return string Temporary file path
   *
   * @throws RuntimeException on uncreatable temporary file
   */
  private function createTempFile(string $extension): string
  {
    $temp = tempnam(sys_get_temp_dir(), 'pdf-');

    if ($temp === false) {
      throw new RuntimeException('Cannot create temporary file.');
    }

    $path = $temp . '.' . $extension;

    if (! rename($temp, $path)) {
      @unlink($temp);

      throw new RuntimeException('Cannot create temporary file.');
    }

    return $path;
  }

  /**
   * Build additional Chrome flags
   *
   * @return array Chrome flags
   *
   * @throws InvalidArgumentException on invalid flag argument
   */
  private function buildFlags(): array
  {
    $flags = [];

    foreach ($this->flags as $key => $value) {
      if ($value === false || $value === null) {
        continue;
      }

      if (is_int($key) && ! is_string($value)) {
        throw new InvalidArgumentException(sprintf(
          'Chrome flag must be a string, %s given.',
          get_debug_type($value)
        ));
      }

      $name = is_int($key)
        ? $value
        : $key;

      $name = '--' . ltrim($name, '-');

      if ($name === '--') {
        throw new InvalidArgumentException('Chrome flag must not be empty.');
      }

      $this->ensureNotReserved($name);

      if (is_int($key) || $value === true) {
        $flags[] = $name;

        continue;
      }

      if (is_array($value)) {
        if (! $this->isScalarArray($value)) {
          throw new InvalidArgumentException(sprintf(
            'Chrome flag "%s" array values must be scalar.',
            $key
          ));
        }

        $value = implode(',', $value);
      }

      if (! is_scalar($value)) {
        throw new InvalidArgumentException(sprintf(
          'Chrome flag "%s" must be scalar.',
          $key
        ));
      }

      $flags[] = $name . '=' . $value;
    }

    return $flags;
  }

  /**
   * Ensure a Chrome flag is allowed
   *
   * @param string $flag Chrome flag
   *
   * @return void
   *
   * @throws InvalidArgumentException on reserved flag
   */
  private function ensureNotReserved(string $flag): void
  {
    $name = ltrim($flag, '-');
    $name = explode('=', $name, 2)[0];

    if (in_array($name, self::RESERVED_FLAGS, true)) {
      throw new InvalidArgumentException(sprintf(
        'Chrome flag "%s" is controlled by %s.',
        $name,
        self::class
      ));
    }
  }

  /**
   * Convert a local file path to a file URL
   *
   * @param string $path Local file path
   *
   * @return string File URL
   */
  private function toFileUrl(string $path): string
  {
    $path = str_replace('\\', '/', $path);
    $path = ltrim($path, '/');

    return 'file:///' . $path;
  }

  /**
   * Check if an array has scalar-only values
   *
   * @param array $array Input array
   *
   * @return bool Whether an array is scalar-only
   */
  private function isScalarArray(array $array): bool
  {
    return array_filter(
      $array,
      fn (mixed $item): bool => ! is_scalar($item)
    ) === [];
  }
}
