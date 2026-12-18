<?php

declare(strict_types=1);

namespace Drupal\intranet_import;

/**
 * What an import did, or would do.
 */
final class ImportResult {

  /**
   * Rows that created something.
   */
  public int $created = 0;

  /**
   * Rows that changed something.
   */
  public int $updated = 0;

  /**
   * Rows that matched what was already there.
   */
  public int $unchanged = 0;

  /**
   * Problems keyed by line number in the file; 0 is the file as a whole.
   *
   * @var array<int, string[]>
   */
  public array $errors = [];

  /**
   * Records a problem with a line.
   */
  public function error(int $line, string|\Stringable $message): void {
    $this->errors[$line][] = (string) $message;
  }

  /**
   * Whether a line has a problem.
   */
  public function failed(int $line): bool {
    return isset($this->errors[$line]);
  }

}
