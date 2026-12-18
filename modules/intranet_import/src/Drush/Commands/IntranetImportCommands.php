<?php

declare(strict_types=1);

namespace Drupal\intranet_import\Drush\Commands;

use Drupal\intranet_import\CsvImporter;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for Intranet Import.
 */
final class IntranetImportCommands extends DrushCommands {

  use AutowireTrait;

  public function __construct(
    private readonly CsvImporter $importer,
  ) {
    parent::__construct();
  }

  /**
   * Imports units, positions or assignments from a CSV file.
   */
  #[CLI\Command(name: 'intranet:import')]
  #[CLI\Argument(name: 'kind', description: 'What the file contains: units, positions or assignments.')]
  #[CLI\Argument(name: 'file', description: 'The path of the CSV file.')]
  #[CLI\Option(name: 'dry-run', description: 'Check the file and report what would happen, without saving.')]
  #[CLI\Usage(name: 'drush intranet:import units units.csv', description: 'Creates or updates units, matched on the external ID.')]
  public function import(string $kind, string $file, array $options = ['dry-run' => FALSE]): int {
    $result = $this->importer->import($kind, $file, (bool) $options['dry-run']);
    foreach ($result->errors as $line => $messages) {
      foreach ($messages as $message) {
        $arguments = ['@line' => $line, '@message' => $message];
        $this->logger()->error($line === 0 ? $message : dt('Line @line: @message', $arguments));
      }
    }
    $this->logger()->success(dt('Created @created, updated @updated, unchanged @unchanged.@dry', [
      '@created' => $result->created,
      '@updated' => $result->updated,
      '@unchanged' => $result->unchanged,
      '@dry' => $options['dry-run'] ? ' ' . dt('Nothing was saved.') : '',
    ]));
    return $result->errors === [] ? self::EXIT_SUCCESS : self::EXIT_FAILURE;
  }

}
