<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity\Handlers;

use Drupal\views\EntityViewsData;

/**
 * Views data for units, positions and assignments.
 */
class OrganizationViewsData extends EntityViewsData {

  /**
   * {@inheritdoc}
   */
  public function getViewsData(): array {
    $data = parent::getViewsData();
    // Core tags the queries of a view of revisions only for entity types
    // with its own access system. Without the tag such a view would list
    // drafts and earlier revisions to anyone who may use it.
    $tables = [$this->entityType->getRevisionTable(), $this->entityType->getRevisionDataTable()];
    foreach (array_filter($tables) as $table) {
      if (isset($data[$table]['table']['base'])) {
        $data[$table]['table']['base']['access query tag'] = $this->entityType->id() . '_access';
      }
    }
    foreach ($data as &$fields) {
      // The field handler checks field access; filters, sorts and contextual
      // filters do not, and the external ID is for administrators.
      unset($fields['external_id']['filter'], $fields['external_id']['sort'], $fields['external_id']['argument']);
      // Core's contextual filter for references prints the label of its
      // target in summaries and titles without checking access to it. The
      // plain numeric one filters just the same and prints the ID.
      foreach (['parent', 'unit', 'reports_to', 'position'] as $reference) {
        if (isset($fields[$reference]['argument'])) {
          $fields[$reference]['argument'] = ['id' => 'numeric'];
        }
      }
    }
    return $data;
  }

}
