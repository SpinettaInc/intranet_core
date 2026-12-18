<?php

declare(strict_types=1);

namespace Drupal\intranet_directory;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\intranet_core\Entity\PositionInterface;
use Drupal\intranet_core\OrganizationCalendar;
use Drupal\intranet_core\OrganizationManagerInterface;
use Drupal\intranet_core\OrganizationTranslation;

/**
 * Builds a list of positions with the people who hold each of them.
 */
class PositionListBuilder {

  public function __construct(
    protected readonly OrganizationManagerInterface $organization,
    protected readonly OrganizationCalendar $calendar,
    protected readonly OrganizationTranslation $translation,
  ) {}

  /**
   * Builds the list.
   *
   * @param \Drupal\intranet_core\Entity\PositionInterface[] $positions
   *   The positions, which the current user may view.
   * @param string|\Stringable $label
   *   What the list is, for people who cannot see where it sits on the page.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Collects what the result depends on.
   *
   * @return array
   *   A render array, empty when there are no positions.
   */
  public function build(array $positions, string|\Stringable $label, CacheableMetadata $cacheability): array {
    // Who holds a position changes with assignments and by date.
    $cacheability->addCacheableDependency($this->calendar->cacheability());
    if ($positions === []) {
      return [];
    }
    $position_ids = array_map(static fn (PositionInterface $position): int => (int) $position->id(), $positions);
    $holders = $this->organization->getHoldersMultiple(array_values($position_ids));

    $rows = [];
    foreach ($positions as $position) {
      $visible = $this->translation->visible($position, $cacheability);
      if ($visible === NULL) {
        continue;
      }
      $row = [
        'title' => $visible->label(),
        'holders' => [],
      ];
      foreach ($holders[(int) $position->id()] ?? [] as $assignment) {
        $user = $assignment->getUser();
        if ($user === NULL) {
          continue;
        }
        $cacheability->addCacheableDependency($user);
        $label_access = $user->access('view label', NULL, TRUE);
        $view_access = $user->access('view', NULL, TRUE);
        $cacheability->addCacheableDependency($label_access)->addCacheableDependency($view_access);
        if ($label_access->isAllowed()) {
          $row['holders'][] = [
            'name' => $user->getDisplayName(),
            'url' => $view_access->isAllowed() ? $user->toUrl()->toString() : NULL,
            'acting' => $assignment->isActing(),
          ];
        }
      }
      $rows[] = $row;
    }
    if ($rows === []) {
      return [];
    }
    return [
      '#theme' => 'intranet_directory_positions',
      '#label' => $label,
      '#positions' => $rows,
    ];
  }

}
