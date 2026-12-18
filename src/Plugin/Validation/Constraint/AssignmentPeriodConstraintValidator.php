<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\Validation\Constraint;

use Drupal\intranet_core\Entity\AssignmentInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the IntranetAssignmentPeriod constraint.
 */
class AssignmentPeriodConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof AssignmentInterface || !$constraint instanceof AssignmentPeriodConstraint) {
      return;
    }
    $start = $value->get('start_date')->value;
    $end = $value->get('end_date')->value;
    if ($start !== NULL && $end !== NULL && $end < $start) {
      $this->context->buildViolation($constraint->message)->atPath('end_date')->addViolation();
    }
  }

}
