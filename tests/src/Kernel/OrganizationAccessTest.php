<?php

declare(strict_types=1);

namespace Drupal\Tests\intranet_core\Kernel;

use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\intranet_core\OrganizationCalendar;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests who may see which parts of the organization.
 *
 * Entity access and access checked queries have to give the same answer.
 */
#[Group('intranet_core')]
#[RunTestsInSeparateProcesses]
final class OrganizationAccessTest extends IntranetKernelTestBase {

  /**
   * Tests that people with the view permission see only what is in force.
   */
  public function testOnlyWhatIsInForceIsVisible(): void {
    $today = $this->container->get(OrganizationCalendar::class)->today();
    $yesterday = date('Y-m-d', strtotime($today . ' -1 day'));
    $tomorrow = date('Y-m-d', strtotime($today . ' +1 day'));

    $company = $this->createUnit('Company');
    $finance = $this->createUnit('Finance', $company);
    $closed = $this->createUnit('Closed branch', $company);
    $closed->setUnpublished()->save();
    $below_closed = $this->createUnit('Team in closed branch', $closed);

    $head = $this->createPosition('Head of Finance', $finance);
    $frozen = $this->createPosition('Frozen post', $finance);
    $frozen->setUnpublished()->save();
    $orphan = $this->createPosition('Post in closed branch', $below_closed);

    $anna = $this->createUser([], 'anna');
    $blocked = $this->createUser([], 'blocked', FALSE, ['status' => 0]);
    $current = $this->assign($anna, $head);
    $past = $this->assign($anna, $head, ['end_date' => $yesterday]);
    $future = $this->assign($anna, $head, ['start_date' => $tomorrow]);
    $off = $this->assign($anna, $head, ['status' => 0]);
    $on_frozen = $this->assign($anna, $frozen);
    $in_closed = $this->assign($anna, $orphan);
    $of_blocked = $this->assign($blocked, $head);

    $expected = [
      'intranet_unit' => [[$company, $finance], [$closed, $below_closed]],
      'intranet_position' => [[$head], [$frozen, $orphan]],
      'intranet_assignment' => [[$current], [$past, $future, $off, $on_frozen, $in_closed, $of_blocked]],
    ];
    $ids = static fn (array $entities): array => array_map(static fn ($entity): int => (int) $entity->id(), $entities);
    $entity_type_manager = $this->container->get('entity_type.manager');

    $viewer = $this->createUser(['view intranet organization']);
    $admin = $this->createUser(['administer intranet organization']);
    $nobody = $this->createUser();
    foreach ($expected as $entity_type_id => [$visible, $hidden]) {
      $storage = $entity_type_manager->getStorage($entity_type_id);
      foreach ($visible as $entity) {
        self::assertTrue($entity->access('view', $viewer), "$entity_type_id {$entity->id()} is visible.");
        self::assertFalse($entity->access('view', $nobody));
      }
      foreach ($hidden as $entity) {
        self::assertFalse($entity->access('view', $viewer), "$entity_type_id {$entity->id()} is hidden.");
        self::assertTrue($entity->access('view', $admin));
      }
      $query = fn ($account): array => array_map('intval', array_values(
        $storage->getQuery()->accessCheck(TRUE)->addMetaData('account', $account)->sort('id')->execute()
      ));
      self::assertSame($ids($visible), $query($viewer), "Query on $entity_type_id for a viewer.");
      self::assertSame([], $query($nobody));
      self::assertEqualsCanonicalizing($ids(array_merge($visible, $hidden)), $query($admin));
    }

    // A query on one type that joins another, as a view with a relationship
    // does, hides the rows whose joined record is not in force.
    $this->setCurrentUser($viewer);
    $query = $this->container->get('database')->select('intranet_assignment', 'a');
    $query->addField('a', 'id');
    $query->join('intranet_position_field_data', 'p', '[p].[id] = [a].[position]');
    $query->leftJoin('intranet_unit_field_data', 'u', '[u].[id] = [p].[unit]');
    $query->addTag('intranet_unit_access')->orderBy('a.id');
    self::assertSame($ids([$current]), array_map('intval', $query->execute()->fetchCol()));

    // The ID in the system of record is for administrators only.
    self::assertFalse($finance->get('external_id')->access('view', $viewer));
    self::assertTrue($finance->get('external_id')->access('view', $admin));

    // Access is not cached past midnight, and follows the site timezone.
    $access = $current->access('view', $viewer, TRUE);
    assert($access instanceof CacheableDependencyInterface);
    self::assertLessThanOrEqual(86400 + 3600, $access->getCacheMaxAge());
    self::assertContains('config:system.date', $access->getCacheTags());
    self::assertContains('intranet_date', $access->getCacheContexts());
  }

}
