<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity;

use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\RevisionableEntityBundleInterface;

/**
 * Interface for organizational unit types.
 */
interface UnitTypeInterface extends ConfigEntityInterface, RevisionableEntityBundleInterface {

  /**
   * Gets the description.
   */
  public function getDescription(): string;

  /**
   * Sets the description.
   *
   * @param string|null $description
   *   The description. An empty one is stored as NULL.
   *
   * @return $this
   */
  public function setDescription(?string $description): static;

}
