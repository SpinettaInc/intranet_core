<?php

declare(strict_types=1);

namespace Drupal\Tests\intranet_core\Kernel;

use Drupal\Core\Database\Statement\FetchAs;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\intranet_core\Entity\Storage\UnitStorageInterface;
use Drupal\intranet_core\UnitHierarchyInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the closure table that mirrors the unit tree.
 */
#[Group('intranet_core')]
#[RunTestsInSeparateProcesses]
final class UnitHierarchyTest extends IntranetKernelTestBase {

  /**
   * Tests that the table follows units being created, moved and deleted.
   */
  public function testHierarchyFollowsUnits(): void {
    $hierarchy = $this->container->get(UnitHierarchyInterface::class);

    $company = $this->createUnit('Company');
    $finance = $this->createUnit('Finance', $company);
    $payroll = $this->createUnit('Payroll', $finance);
    $it = $this->createUnit('IT', $company);

    $ids = static fn (array $units): array => array_map(static fn ($unit): int => (int) $unit->id(), $units);

    self::assertEqualsCanonicalizing($ids([$finance, $payroll, $it]), $hierarchy->getDescendantIds((int) $company->id()));
    self::assertSame($ids([$finance, $company]), $hierarchy->getAncestorIds((int) $payroll->id()));
    self::assertSame($ids([$it]), $hierarchy->getDescendantIds((int) $it->id(), TRUE));

    // Moving Finance under IT takes Payroll with it.
    $finance->set('parent', $it->id())->save();
    self::assertSame($ids([$finance, $it, $company]), $hierarchy->getAncestorIds((int) $payroll->id()));
    self::assertEqualsCanonicalizing($ids([$finance, $payroll]), $hierarchy->getDescendantIds((int) $it->id()));

    // Making Finance a top level unit cuts it loose from the company.
    $finance->set('parent', NULL)->save();
    self::assertSame($ids([$finance]), $hierarchy->getAncestorIds((int) $payroll->id()));
    self::assertEqualsCanonicalizing($ids([$it]), $hierarchy->getDescendantIds((int) $company->id()));

    // A rebuild from the parent fields gives the same table.
    $rows = fn (): array => $this->container->get('database')
      ->query('SELECT ancestor, descendant, depth FROM {intranet_unit_hierarchy} ORDER BY ancestor, descendant')
      ->fetchAll(FetchAs::List);
    $before = $rows();
    self::assertSame(4, $hierarchy->rebuild());
    self::assertEquals($before, $rows());

    // A table that has lost rows repairs itself on the next move.
    $this->container->get('database')->delete('intranet_unit_hierarchy')->condition('descendant', $it->id())->execute();
    $payroll->set('parent', $it->id())->save();
    self::assertSame($ids([$it, $company]), $hierarchy->getAncestorIds((int) $payroll->id()));

    $payroll->delete();
    self::assertSame([], $hierarchy->getDescendantIds((int) $finance->id()));

    // Every change made in a form is kept as a revision, and reverting a
    // move puts the tree back.
    $storage = $this->container->get('entity_type.manager')->getStorage('intranet_unit');
    assert($storage instanceof UnitStorageInterface);
    $before_move = $it->getRevisionId();
    $it->setNewRevision();
    $it->set('parent', $finance->id())->save();
    self::assertNotSame($before_move, $it->getRevisionId());
    self::assertSame($ids([$finance]), $hierarchy->getAncestorIds((int) $it->id()));
    $reverted = $storage->createRevision($storage->loadRevision($before_move));
    $reverted->save();
    self::assertSame($ids([$company]), $hierarchy->getAncestorIds((int) $it->id()));
  }

  /**
   * Tests that a unit cannot be placed under itself or its own descendants.
   */
  public function testCycleIsRejected(): void {
    $this->setCurrentUser($this->createUser(['administer intranet organization']));
    $company = $this->createUnit('Company');
    $finance = $this->createUnit('Finance', $company);

    $company->set('parent', $finance->id());
    $violations = $company->validate();
    self::assertCount(1, $violations);
    self::assertSame('parent', $violations[0]->getPropertyPath());

    $finance->set('parent', $finance->id());
    self::assertCount(1, $finance->validate());

    $finance->set('parent', $company->id());
    self::assertCount(0, $finance->validate());

    // Saving without validating is refused as well, and changes nothing.
    $hierarchy = $this->container->get(UnitHierarchyInterface::class);
    foreach ([[$company, $finance], [$finance, $finance]] as [$unit, $parent]) {
      $unit->set('parent', $parent->id());
      try {
        $unit->save();
        self::fail('Saving a unit under itself or its own child should throw.');
      }
      catch (EntityStorageException) {
        self::assertSame([], $hierarchy->getAncestorIds((int) $company->id()));
        self::assertSame([(int) $company->id()], $hierarchy->getAncestorIds((int) $finance->id()));
      }
    }
    // So is asking the hierarchy for a loop directly.
    $this->expectException(\InvalidArgumentException::class);
    $hierarchy->update((int) $company->id(), (int) $finance->id());
  }

  /**
   * Tests that a unit in use cannot be deleted.
   */
  public function testUnitInUseCannotBeDeleted(): void {
    $admin = $this->createUser(['administer intranet organization']);
    $company = $this->createUnit('Company');
    $finance = $this->createUnit('Finance', $company);
    $position = $this->createPosition('Accountant', $finance);

    self::assertFalse($company->access('delete', $admin), 'A unit with child units cannot be deleted.');
    self::assertFalse($finance->access('delete', $admin), 'A unit with positions cannot be deleted.');

    // The same holds for code that does not ask for access first.
    try {
      $company->delete();
      self::fail('Deleting a unit with child units should throw.');
    }
    catch (EntityStorageException) {
      self::assertSame([(int) $company->id()], $this->container->get(UnitHierarchyInterface::class)->getAncestorIds((int) $finance->id()));
    }

    $position->delete();
    $this->container->get('entity_type.manager')->getAccessControlHandler('intranet_unit')->resetCache();
    self::assertTrue($finance->access('delete', $admin));
  }

  /**
   * Tests that access checked queries hide what the account may not view.
   */
  public function testQueryAccess(): void {
    $company = $this->createUnit('Company');
    $closed = $this->createUnit('Closed branch', $company);
    $closed->setUnpublished()->save();
    $storage = $this->container->get('entity_type.manager')->getStorage('intranet_unit');
    $visible = function (array $permissions) use ($storage): array {
      $this->setCurrentUser($this->createUser($permissions));
      return array_map('intval', array_values($storage->getQuery()->accessCheck(TRUE)->sort('id')->execute()));
    };

    self::assertSame([], $visible([]));
    self::assertSame([(int) $company->id()], $visible(['view intranet organization']));
    self::assertSame([(int) $company->id(), (int) $closed->id()], $visible(['administer intranet organization']));
  }

}
