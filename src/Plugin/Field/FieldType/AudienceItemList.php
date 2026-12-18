<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\Field\FieldType;

use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemList;
use Drupal\Core\Form\FormStateInterface;

/**
 * Item list for audience fields.
 *
 * An audience field has no default value. A default would be stored in
 * configuration by unit or user ID, and those IDs point at different things
 * on another environment. So the form offers none, and a default that
 * arrives through a configuration import is ignored.
 */
class AudienceItemList extends FieldItemList {

  /**
   * {@inheritdoc}
   */
  public function defaultValuesForm(array &$form, FormStateInterface $form_state): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function defaultValuesFormSubmit(array $element, array &$form, FormStateInterface $form_state): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public static function processDefaultValue($default_value, FieldableEntityInterface $entity, FieldDefinitionInterface $definition): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getConstraints(): array {
    $constraints = parent::getConstraints();
    $constraints[] = $this->getTypedDataManager()->getValidationConstraintManager()->create('IntranetAudienceRules', []);
    return $constraints;
  }

  /**
   * Gets the field values as audience rules.
   *
   * @return \Drupal\intranet_core\AudienceRule[]
   *   The rules.
   */
  public function rules(): array {
    $rules = [];
    foreach ($this->list as $item) {
      if ($item instanceof AudienceItem && !$item->isEmpty()) {
        $rules[] = $item->toRule();
      }
    }
    return $rules;
  }

}
