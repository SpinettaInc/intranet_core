<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Drush\Commands;

use Drupal\intranet_core\UnitHierarchyInterface;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for Intranet Core.
 */
final class IntranetCoreCommands extends DrushCommands {

  use AutowireTrait;

  public function __construct(
    private readonly UnitHierarchyInterface $hierarchy,
  ) {
    parent::__construct();
  }

  /**
   * Rebuilds the unit hierarchy table from the parent field of the units.
   */
  #[CLI\Command(name: 'intranet:rebuild-hierarchy')]
  #[CLI\Usage(name: 'drush intranet:rebuild-hierarchy', description: 'Use after importing units directly into the database.')]
  public function rebuildHierarchy(): void {
    $count = $this->hierarchy->rebuild();
    $this->logger()->success(dt('The hierarchy has been rebuilt. Units processed: @count.', ['@count' => $count]));
  }

}
