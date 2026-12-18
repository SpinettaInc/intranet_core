<?php

declare(strict_types=1);

namespace Drupal\intranet_core;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\intranet_core\Entity\AssignmentInterface;
use Drupal\intranet_core\Entity\PositionInterface;

/**
 * Default implementation of OrganizationManagerInterface.
 */
class OrganizationManager implements OrganizationManagerInterface {

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly UnitHierarchyInterface $hierarchy,
    protected readonly OrganizationQuery $query,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getAssignments(int $uid, ?string $date = NULL): array {
    $ids = $this->query->activeAssignments($date)
      ->condition('assignment.uid', $uid)
      ->orderBy('assignment.is_primary', 'DESC')
      ->orderBy('assignment.id')
      ->execute()
      ->fetchCol();
    return $this->loadAssignments($ids);
  }

  /**
   * {@inheritdoc}
   */
  public function getHolders(int $position_id, ?string $date = NULL): array {
    return $this->getHoldersMultiple([$position_id], $date)[$position_id] ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function getHoldersMultiple(array $position_ids, ?string $date = NULL): array {
    if ($position_ids === []) {
      return [];
    }
    $ids = $this->query->activeAssignments($date)
      ->condition('assignment.position', $position_ids, 'IN')
      ->orderBy('assignment.is_acting')
      ->orderBy('assignment.id')
      ->execute()
      ->fetchCol();
    $holders = [];
    foreach ($this->loadAssignments($ids) as $assignment) {
      $holders[(int) $assignment->get('position')->target_id][] = $assignment;
    }
    return $holders;
  }

  /**
   * {@inheritdoc}
   */
  public function getUnitIds(int $uid, bool $include_ancestors = FALSE): array {
    $unit_ids = [];
    foreach ($this->getAssignments($uid) as $assignment) {
      $unit_id = $this->position($assignment)?->get('unit')->target_id;
      if ($unit_id === NULL) {
        continue;
      }
      $unit_ids[(int) $unit_id] = (int) $unit_id;
      if ($include_ancestors) {
        foreach ($this->hierarchy->getAncestorIds((int) $unit_id) as $ancestor_id) {
          $unit_ids[$ancestor_id] = $ancestor_id;
        }
      }
    }
    return array_values($unit_ids);
  }

  /**
   * {@inheritdoc}
   */
  public function getManagerIds(int $uid): array {
    $manager_ids = [];
    foreach ($this->getAssignments($uid) as $assignment) {
      $reports_to = $this->position($assignment)?->get('reports_to')->target_id;
      if ($reports_to === NULL) {
        continue;
      }
      foreach ($this->getHolders((int) $reports_to) as $holder) {
        $manager_id = (int) $holder->get('uid')->target_id;
        if ($manager_id !== $uid) {
          $manager_ids[$manager_id] = $manager_id;
        }
      }
    }
    return array_values($manager_ids);
  }

  /**
   * Gets the position of an assignment as it is now.
   *
   * The assignment may hold a copy of its position that was loaded before
   * the position was changed elsewhere in this request.
   */
  protected function position(AssignmentInterface $assignment): ?PositionInterface {
    $position = $assignment->get('position')->isEmpty()
      ? NULL
      : $this->entityTypeManager->getStorage('intranet_position')->load($assignment->get('position')->target_id);
    return $position instanceof PositionInterface ? $position : NULL;
  }

  /**
   * Loads assignments, keeping the order of the IDs.
   *
   * @param array<int|string> $ids
   *   Assignment IDs.
   *
   * @return \Drupal\intranet_core\Entity\AssignmentInterface[]
   *   The assignments.
   */
  protected function loadAssignments(array $ids): array {
    $loaded = $this->entityTypeManager->getStorage('intranet_assignment')->loadMultiple($ids);
    $assignments = [];
    foreach ($ids as $id) {
      if (($loaded[$id] ?? NULL) instanceof AssignmentInterface) {
        $assignments[] = $loaded[$id];
      }
    }
    return $assignments;
  }

}
