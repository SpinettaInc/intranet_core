<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Controller;

use Drupal\Core\Controller\ControllerBase;

/**
 * Settings pages for positions and assignments.
 *
 * Positions and assignments have no types. These pages give the Field UI a
 * place for its "Manage fields", "Manage form display" and "Manage display"
 * tabs, so that fields can be added to both.
 */
final class SettingsController extends ControllerBase {

  /**
   * Builds the settings page of an entity type.
   */
  public function page(string $entity_type_id): array {
    $entity_type = $this->entityTypeManager()->getDefinition($entity_type_id);
    return [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('Use the tabs to add fields to @label and to arrange how they are entered and shown. The tabs need the Field UI module.', [
        '@label' => $entity_type->getPluralLabel(),
      ]),
    ];
  }

}
