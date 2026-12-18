<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity;

use Drupal\Core\Entity\RevisionLogInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\EntityPublishedInterface;

/**
 * Interface for positions.
 */
interface PositionInterface extends ContentEntityInterface, EntityChangedInterface, EntityPublishedInterface, RevisionLogInterface {

  /**
   * Gets the unit this position belongs to.
   */
  public function getUnit(): ?UnitInterface;

  /**
   * Gets the position this one reports to, if any.
   */
  public function getReportsTo(): ?PositionInterface;

}
