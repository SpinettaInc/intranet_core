<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Prevents a self-referencing field from forming a loop.
 */
#[Constraint(
  id: 'IntranetNoCycle',
  label: new TranslatableMarkup('No cycle in a hierarchy', [], ['context' => 'Validation']),
)]
class NoCycleConstraint extends SymfonyConstraint {

  /**
   * The violation message.
   */
  public string $message = '%label cannot be placed under itself or under something that is below it.';

}
