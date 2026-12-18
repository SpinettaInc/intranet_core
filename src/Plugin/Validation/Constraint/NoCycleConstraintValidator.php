<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\Validation\Constraint;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Field\EntityReferenceFieldItemListInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the IntranetNoCycle constraint.
 */
class NoCycleConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof EntityReferenceFieldItemListInterface || !$constraint instanceof NoCycleConstraint) {
      return;
    }
    $entity = $value->getEntity();
    if ($entity->isNew()) {
      return;
    }
    $field_name = $value->getFieldDefinition()->getName();
    $seen = [$entity->id() => TRUE];
    $current = $value->entity;
    while ($current instanceof ContentEntityInterface) {
      if (isset($seen[$current->id()])) {
        $this->context->addViolation($constraint->message, ['%label' => $entity->label()]);
        return;
      }
      $seen[$current->id()] = TRUE;
      $current = $current->get($field_name)->entity;
    }
  }

}
