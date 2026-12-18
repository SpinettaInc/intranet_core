<?php

declare(strict_types=1);

namespace Drupal\Tests\intranet_core\Kernel;

use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\RevisionableStorageInterface;
use Drupal\intranet_core\Entity\Assignment;
use Drupal\intranet_core\Entity\PositionInterface;
use Drupal\intranet_core\Entity\Unit;
use Drupal\intranet_core\Entity\Storage\UnitStorageInterface;
use Drupal\intranet_core\UnitHierarchyInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that drafts and earlier revisions stay with administrators.
 */
#[Group('intranet_core')]
#[RunTestsInSeparateProcesses]
final class RevisionAccessTest extends IntranetKernelTestBase {

  /**
   * Tests revisions that are not the default one, and joins on what is hidden.
   */
  public function testRevisionsAndJoins(): void {
    $company = $this->createUnit('Company');
    $finance = $this->createUnit('Finance', $company);
    $digital = $this->createUnit('Digital', $company);
    $viewer = $this->createUser(['view intranet organization']);
    $admin = $this->createUser(['administer intranet organization']);
    $storage = $this->container->get('entity_type.manager')->getStorage('intranet_unit');
    assert($storage instanceof UnitStorageInterface);
    $hierarchy = $this->container->get(UnitHierarchyInterface::class);

    // A draft that moves a unit leaves the tree as it is.
    $draft = $storage->createRevision($finance, FALSE);
    $draft->set('parent', $digital->id())->save();
    self::assertSame([(int) $company->id()], $hierarchy->getAncestorIds((int) $finance->id()));

    // The draft itself is not for viewers, the unit still is.
    self::assertFalse($draft->access('view', $viewer));
    self::assertTrue($draft->access('view', $admin));
    self::assertTrue($storage->load($finance->id())->access('view', $viewer));

    // A query over revisions finds the current one of each unit, not the
    // draft, and a query that only sorts by revision still finds the units.
    $revisions = static fn ($account): array => $storage->getQuery()
      ->allRevisions()
      ->accessCheck(TRUE)
      ->addMetaData('account', $account)
      ->execute();
    self::assertCount(3, $revisions($viewer));
    self::assertArrayNotHasKey($draft->getRevisionId(), $revisions($viewer));
    self::assertCount(4, $revisions($admin));
    self::assertCount(3, $storage->getQuery()
      ->accessCheck(TRUE)
      ->addMetaData('account', $viewer)
      ->sort('revision_created')
      ->execute());
    self::assertSame([], $revisions($this->createUser()));
    self::assertFalse($company->access('delete', $viewer, TRUE)->isForbidden());

    // Refusing to delete a unit in use is not cached past the unit emptying.
    $access = $company->access('delete', $admin, TRUE);
    self::assertFalse($access->isAllowed());
    assert($access instanceof CacheableDependencyInterface);
    self::assertContains('intranet_unit_list', $access->getCacheTags());
    self::assertContains('intranet_position_list', $access->getCacheTags());
    $access = $digital->access('delete', $admin, TRUE);
    self::assertTrue($access->isAllowed());
    assert($access instanceof CacheableDependencyInterface);
    self::assertContains('intranet_unit_list', $access->getCacheTags());

    // A left join on something hidden keeps the row it is joined to: a
    // position whose only assignment has ended is listed as vacant.
    $post = $this->createPosition('Clerk', $finance);
    $ended = $this->assign($this->createUser(), $post, ['end_date' => '2001-01-01']);
    $this->setCurrentUser($viewer);
    $query = $this->container->get('database')->select('intranet_position_field_data', 'p');
    $query->addField('p', 'id', 'position');
    $query->leftJoin('intranet_assignment', 'a', '[a].[position] = [p].[id]');
    $query->addField('a', 'id', 'assignment');
    $query->addTag('intranet_position_access');
    $rows = $query->execute()->fetchAll();
    self::assertCount(1, $rows);
    self::assertSame((int) $post->id(), (int) $rows[0]->position);
    self::assertNull($rows[0]->assignment);
    self::assertNotNull($ended->id());
  }

  /**
   * Tests what storage refuses and repairs when nothing was validated.
   */
  public function testStorageKeepsTheOrganizationConsistent(): void {
    $company = $this->createUnit('Company');
    $finance = $this->createUnit('Finance', $company);
    $digital = $this->createUnit('Digital', $company);
    $unit_storage = $this->container->get('entity_type.manager')->getStorage('intranet_unit');
    assert($unit_storage instanceof UnitStorageInterface);
    $position_storage = $this->container->get('entity_type.manager')->getStorage('intranet_position');
    $hierarchy = $this->container->get(UnitHierarchyInterface::class);
    $viewer = $this->createUser(['view intranet organization']);
    $nobody = $this->createUser();

    // A draft that moved a unit takes effect when it becomes the default.
    $draft = $unit_storage->createRevision($finance, FALSE);
    $draft->set('parent', $digital->id())->save();
    $draft->isDefaultRevision(TRUE);
    $draft->save();
    self::assertEqualsCanonicalizing(
      [(int) $company->id(), (int) $digital->id()],
      $hierarchy->getAncestorIds((int) $finance->id()),
    );

    // A unit cannot go under a unit that is gone.
    $orphan = $this->createUnit('Orphan');
    $orphan->set('parent', 999);
    try {
      $orphan->save();
      self::fail('A unit was saved under a unit that does not exist.');
    }
    catch (EntityStorageException $e) {
      self::assertStringContainsString('does not exist', $e->getMessage());
    }

    // Reporting lines cannot loop, and cannot point at nothing.
    $head = $this->createPosition('Head', $finance);
    $deputy = $this->createPosition('Deputy', $finance, $head);
    $clerk = $this->createPosition('Clerk', $finance, $deputy);
    foreach ([[$head, $clerk->id()], [$head, $head->id()], [$clerk, 999]] as [$position, $reports_to]) {
      $position = $position_storage->load($position->id());
      assert($position instanceof PositionInterface);
      try {
        $position->set('reports_to', $reports_to)->save();
        self::fail('A broken reporting line was saved.');
      }
      catch (EntityStorageException) {
        // Expected.
      }
    }
    $position = $position_storage->load($clerk->id());
    assert($position instanceof PositionInterface);
    $position->set('unit', 999);
    try {
      $position->save();
      self::fail('A position was saved in a unit that does not exist.');
    }
    catch (EntityStorageException) {
      // Expected.
    }

    // An assignment cannot be made for a position that is gone, and a new
    // unit joins the tree even when it claims not to be the default revision.
    try {
      Assignment::create(['uid' => $viewer->id(), 'position' => 999])->save();
      self::fail('An assignment was saved for a position that does not exist.');
    }
    catch (EntityStorageException) {
      // Expected.
    }
    $odd = Unit::create(['type' => 'department', 'name' => 'Odd', 'parent' => $company->id()]);
    $odd->isDefaultRevision(FALSE);
    $odd->save();
    self::assertSame([(int) $company->id()], $hierarchy->getAncestorIds((int) $odd->id()));

    // An answer about access does not outlive a change to what it rests on.
    $child = $this->createUnit('Child', $digital);
    self::assertTrue($child->access('view', $viewer));
    $digital->setUnpublished()->save();
    self::assertFalse($child->access('view', $viewer));
    $digital->setPublished()->save();

    // Nobody holds a position as the anonymous user.
    try {
      Assignment::create(['uid' => 0, 'position' => $clerk->id()])->save();
      self::fail('An assignment was saved for the anonymous user.');
    }
    catch (EntityStorageException) {
      // Expected.
    }

    // Deleting a position clears the reporting line of those under it in a
    // new revision, so the earlier one still shows who they reported to.
    $deputy = $position_storage->load($deputy->id());
    assert($deputy instanceof PositionInterface);
    $before = $deputy->getRevisionId();
    $position_storage->delete([$position_storage->load($head->id())]);
    $position_storage->resetCache();
    $deputy = $position_storage->load($deputy->id());
    assert($deputy instanceof PositionInterface && $position_storage instanceof RevisionableStorageInterface);
    self::assertTrue($deputy->get('reports_to')->isEmpty());
    self::assertNotSame($before, $deputy->getRevisionId());
    $earlier = $position_storage->loadRevision($before);
    assert($earlier instanceof PositionInterface);
    self::assertSame((int) $head->id(), (int) $earlier->get('reports_to')->target_id);
    $head = $this->createPosition('New head', $finance);

    // Restrictions hold for a query whose own conditions are alternatives.
    $hidden = $this->createUnit('Hidden', $company);
    $hidden->setUnpublished()->save();
    $either = static fn ($account): array => array_map('intval', array_values($unit_storage->getQuery('OR')
      ->accessCheck(TRUE)
      ->addMetaData('account', $account)
      ->condition('id', $hidden->id())
      ->condition('id', $company->id())
      ->execute()));
    self::assertSame([(int) $company->id()], $either($viewer));
    self::assertSame([], $either($nobody));

    // An optional join on the organization does not empty a query for
    // somebody who may not see the organization.
    $this->setCurrentUser($nobody);
    $query = $this->container->get('database')->select('users_field_data', 'u');
    $query->addField('u', 'uid');
    $query->leftJoin('intranet_assignment', 'a', '[a].[uid] = [u].[uid]');
    $query->addField('a', 'id', 'assignment');
    $query->condition('u.uid', $viewer->id());
    $query->addTag('intranet_assignment_access');
    $this->assign($viewer, $head);
    $rows = $query->execute()->fetchAll();
    self::assertCount(1, $rows);
    self::assertNull($rows[0]->assignment);

    // Blocking an account, or closing a unit, clears what depends on it.
    $invalidations = $this->container->get('cache_tags.invalidator.checksum');
    $before = $invalidations->getCurrentChecksum(['intranet_assignment_list']);
    $viewer->block()->save();
    $blocked = $invalidations->getCurrentChecksum(['intranet_assignment_list']);
    self::assertNotSame($before, $blocked);
    $company->setUnpublished()->save();
    self::assertNotSame($blocked, $invalidations->getCurrentChecksum(['intranet_assignment_list']));
  }

}
