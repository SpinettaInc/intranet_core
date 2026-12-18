<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Drupal\Core\Entity\Plugin\Validation\Constraint\CompositeConstraintBase;

/**
 * Requires an assignment to end on or after the day it starts.
 */
#[Constraint(
  id: 'IntranetAssignmentPeriod',
  label: new TranslatableMarkup('Assignment period', [], ['context' => 'Validation']),
  type: ['entity:intranet_assignment'],
)]
class AssignmentPeriodConstraint extends CompositeConstraintBase {

  /**
   * The violation message.
   */
  public string $message = 'The end date cannot be before the start date.';

  /**
   * {@inheritdoc}
   */
  public function coversFields(): array {
    return ['start_date', 'end_date'];
  }

}
