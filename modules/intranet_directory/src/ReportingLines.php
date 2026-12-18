<?php

declare(strict_types=1);

namespace Drupal\intranet_directory;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\intranet_core\OrganizationManagerInterface;

/**
 * Works out who a person reports to and who reports to them.
 *
 * Reporting lines run between positions. People follow from who holds the
 * positions today.
 */
class ReportingLines {

  public function __construct(
    protected readonly OrganizationManagerInterface $organization,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Gets the people a person reports to.
   *
   * @return int[]
   *   User IDs.
   */
  public function managers(int $uid): array {
    return $this->organization->getManagerIds($uid);
  }

  /**
   * Gets the people who report to a person.
   *
   * @return int[]
   *   User IDs.
   */
  public function directReports(int $uid): array {
    $position_ids = [];
    foreach ($this->organization->getAssignments($uid) as $assignment) {
      $position_ids[] = (int) $assignment->get('position')->target_id;
    }
    if ($position_ids === []) {
      return [];
    }
    // Access checked, so only positions in force come back.
    $reporting = $this->entityTypeManager->getStorage('intranet_position')->getQuery()
      ->accessCheck(TRUE)
      ->condition('reports_to', $position_ids, 'IN')
      ->execute();
    $uids = [];
    foreach ($this->organization->getHoldersMultiple(array_map('intval', $reporting)) as $holders) {
      foreach ($holders as $holder) {
        $holder_id = (int) $holder->get('uid')->target_id;
        if ($holder_id !== $uid) {
          $uids[$holder_id] = $holder_id;
        }
      }
    }
    return array_values($uids);
  }

}
