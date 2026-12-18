<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity\Storage;

use Drupal\Core\Entity\ContentEntityStorageInterface;

/**
 * Storage for organizational units.
 */
interface UnitStorageInterface extends ContentEntityStorageInterface {

  /**
   * Checks whether units still hold other units or positions.
   *
   * @param int[] $unit_ids
   *   The unit IDs. Units in this list do not count as content of each other.
   *
   * @return bool
   *   TRUE when deleting the units would leave something without a unit.
   */
  public function isInUse(array $unit_ids): bool;

}
