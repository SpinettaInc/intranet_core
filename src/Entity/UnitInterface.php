<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity;

use Drupal\Core\Entity\RevisionLogInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\EntityPublishedInterface;

/**
 * Interface for organizational units.
 */
interface UnitInterface extends ContentEntityInterface, EntityChangedInterface, EntityPublishedInterface, RevisionLogInterface {

  /**
   * Gets the parent unit, if any.
   */
  public function getParent(): ?UnitInterface;

  /**
   * Gets the parent unit ID, if any.
   */
  public function getParentId(): ?int;

}
