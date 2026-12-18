<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\user\UserInterface;

/**
 * Interface for assignments of a person to a position.
 */
interface AssignmentInterface extends ContentEntityInterface, EntityChangedInterface, EntityPublishedInterface {

  /**
   * Gets the person.
   */
  public function getUser(): ?UserInterface;

  /**
   * Gets the position.
   */
  public function getPosition(): ?PositionInterface;

  /**
   * Whether this is the person's main position.
   */
  public function isPrimary(): bool;

  /**
   * Whether the person holds the position on an acting basis.
   */
  public function isActing(): bool;

  /**
   * Whether the assignment is active and a date falls inside its period.
   *
   * This looks at the assignment alone. Whether it is in force also depends
   * on its position, the unit of that position and the account, which
   * \Drupal\intranet_core\OrganizationManagerInterface takes into account.
   *
   * @param string $date
   *   A date in Y-m-d format.
   */
  public function isActiveOn(string $date): bool;

}
