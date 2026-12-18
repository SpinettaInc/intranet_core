<?php

declare(strict_types=1);

namespace Drupal\intranet_directory\Controller;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\intranet_core\Entity\UnitInterface;
use Drupal\intranet_core\OrganizationCalendar;
use Drupal\intranet_core\OrganizationManagerInterface;
use Drupal\intranet_core\OrganizationQuery;
use Drupal\intranet_core\OrganizationTranslation;
use Drupal\intranet_core\UnitHierarchyInterface;
use Drupal\intranet_directory\Form\PeopleFilterForm;
use Symfony\Component\HttpFoundation\Request;

/**
 * Lists the people of the organization, with a search by name and by unit.
 */
final class PeopleDirectoryController extends ControllerBase {

  use AutowireTrait;

  /**
   * The number of people on a page.
   */
  public const PAGE_SIZE = 50;

  public function __construct(
    private readonly Connection $database,
    private readonly OrganizationQuery $organizationQuery,
    private readonly OrganizationManagerInterface $organization,
    private readonly OrganizationTranslation $translation,
    private readonly OrganizationCalendar $calendar,
  ) {}

  /**
   * Builds the directory.
   */
  public function page(Request $request): array {
    $cacheability = (new CacheableMetadata())
      ->setCacheContexts(['user.permissions', 'languages:language_content', 'url.query_args'])
      ->setCacheTags(['user_list', 'intranet_unit_list', 'intranet_position_list', 'intranet_assignment_list'])
      ->addCacheableDependency($this->calendar->cacheability());

    $units = $this->units($cacheability);
    $name = trim((string) $request->query->get('name', ''));
    $name = mb_substr($name, 0, 60);
    $unit = $request->query->get('unit');
    $unit = is_scalar($unit) && isset($units[(int) $unit]) ? (int) $unit : NULL;

    $users = $this->entityTypeManager()->getStorage('user');
    $people = [];
    foreach ($users->loadMultiple($this->find($name, $unit)) as $account) {
      $access = $account->access('view', NULL, TRUE);
      $cacheability->addCacheableDependency($access);
      if (!$access->isAllowed()) {
        continue;
      }
      $people[] = [
        'name' => $account->getDisplayName(),
        'url' => $account->toUrl()->toString(),
        'positions' => $this->positions((int) $account->id(), $cacheability),
      ];
    }

    $build = [
      '#theme' => 'intranet_directory_people',
      '#form' => $this->formBuilder()->getForm(PeopleFilterForm::class, $units, $name, $unit),
      '#people' => $people,
      '#searched' => $name !== '' || $unit !== NULL,
      '#pager' => ['#type' => 'pager'],
    ];
    $cacheability->applyTo($build);
    return $build;
  }

  /**
   * Finds one page of active accounts.
   *
   * @return int[]
   *   User IDs, ordered by name.
   */
  private function find(string $name, ?int $unit): array {
    $query = $this->database->select($this->organizationQuery->table('user'), 'u')
      ->extend(PagerSelectExtender::class);
    assert($query instanceof PagerSelectExtender);
    $query->limit(self::PAGE_SIZE);
    $query->addField('u', 'uid');
    $query->condition('u.default_langcode', 1)
      ->condition('u.status', 1)
      ->condition('u.uid', 0, '>')
      ->orderBy('u.name');
    if ($name !== '') {
      $query->condition('u.name', '%' . $this->database->escapeLike($name) . '%', 'LIKE');
    }
    if ($unit !== NULL) {
      // Everyone who holds a position in force in the unit or below it.
      $members = $this->database->select($this->organizationQuery->table('intranet_assignment'), 'a');
      $members->addField('a', 'uid');
      $members->join($this->organizationQuery->table('intranet_position'), 'p', '[p].[id] = [a].[position] AND [p].[default_langcode] = 1');
      $members->join(UnitHierarchyInterface::TABLE, 'h', '[h].[descendant] = [p].[unit]');
      $members->condition('h.ancestor', $unit)
        ->condition('a.id', $this->organizationQuery->activeAssignments(), 'IN');
      $query->condition('u.uid', $members, 'IN');
    }
    return array_map('intval', $query->execute()->fetchCol());
  }

  /**
   * Gets the positions a person holds, as the visitor may see them.
   *
   * @return array<int, array{title: string, unit: string, acting: bool}>
   *   The positions.
   */
  private function positions(int $uid, CacheableMetadata $cacheability): array {
    $positions = [];
    foreach ($this->organization->getAssignments($uid) as $assignment) {
      $position = $assignment->getPosition();
      $unit = $position?->getUnit();
      $position = $position === NULL ? NULL : $this->translation->visible($position, $cacheability);
      $unit = $unit === NULL ? NULL : $this->translation->visible($unit, $cacheability);
      if ($position !== NULL && $unit !== NULL) {
        $positions[] = [
          'title' => (string) $position->label(),
          'unit' => (string) $unit->label(),
          'acting' => $assignment->isActing(),
        ];
      }
    }
    return $positions;
  }

  /**
   * Gets the units the visitor can filter by.
   *
   * @return array<int, string>
   *   Unit names keyed by ID, in alphabetical order.
   */
  private function units(CacheableMetadata $cacheability): array {
    $storage = $this->entityTypeManager()->getStorage('intranet_unit');
    $units = [];
    foreach ($storage->loadMultiple($storage->getQuery()->accessCheck(TRUE)->execute()) as $unit) {
      assert($unit instanceof UnitInterface);
      $visible = $this->translation->visible($unit, $cacheability);
      if ($visible !== NULL) {
        $units[(int) $unit->id()] = (string) $visible->label();
      }
    }
    natcasesort($units);
    return $units;
  }

}
