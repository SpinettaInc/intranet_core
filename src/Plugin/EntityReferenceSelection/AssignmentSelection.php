<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\EntityReferenceSelection;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\Attribute\EntityReferenceSelection;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Default selection of assignments for entity reference fields.
 *
 * An assignment has no name of its own. It is found by the name of the
 * person or the title of the position, and offered as "person as position".
 */
#[EntityReferenceSelection(
  id: 'default:intranet_assignment',
  label: new TranslatableMarkup('Assignment selection'),
  group: 'default',
  weight: 1,
  entity_types: ['intranet_assignment'],
)]
class AssignmentSelection extends OrganizationSelectionBase {

  /**
   * {@inheritdoc}
   */
  protected function buildEntityQuery($match = NULL, $match_operator = 'CONTAINS') {
    // The parent cannot match text for an entity type without a label key.
    $query = parent::buildEntityQuery(NULL, $match_operator);
    if ($match !== NULL && $match !== '') {
      $query->condition($query->orConditionGroup()
        ->condition('uid.entity:user.name', $match, $match_operator)
        ->condition('position.entity:intranet_position.title', $match, $match_operator));
    }
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function getReferenceableEntities($match = NULL, $match_operator = 'CONTAINS', $limit = 0) {
    $query = $this->buildEntityQuery($match, $match_operator);
    if ($limit > 0) {
      $query->range(0, $limit);
    }
    $ids = $query->execute();
    $options = [];
    foreach ($this->entityTypeManager->getStorage('intranet_assignment')->loadMultiple($ids) as $id => $assignment) {
      // The label holds the name of the person and the title of the
      // position as this person may see it.
      $shown = (string) $assignment->label();
      if ($assignment->access('view', $this->currentUser) && $this->matches($shown, $match, 'CONTAINS')) {
        $options[$assignment->bundle()][$id] = Html::escape($shown);
      }
    }
    return $options;
  }

}
