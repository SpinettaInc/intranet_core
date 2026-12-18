<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity\Storage;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorage;
use Drupal\intranet_core\Entity\UnitInterface;
use Drupal\intranet_core\HierarchyLockedException;
use Drupal\intranet_core\UnitHierarchyInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Storage for organizational units that keeps the unit tree consistent.
 *
 * Every save and delete runs inside the hierarchy lock, which is taken before
 * the storage transaction starts and released after it has ended. The checks
 * made here therefore see the committed result of every earlier change. When
 * the caller has opened a transaction of its own the lock is released before
 * that one commits, so code that moves units inside a larger transaction has
 * to wrap it in UnitHierarchyInterface::locked().
 */
class UnitStorage extends SqlContentEntityStorage implements UnitStorageInterface {

  /**
   * The unit hierarchy.
   */
  protected UnitHierarchyInterface $hierarchy;

  /**
   * The stored parent of the unit being saved, FALSE when it has none yet.
   */
  protected int|null|false $parentBefore = FALSE;

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    $instance = parent::createInstance($container, $entity_type);
    $instance->hierarchy = $container->get(UnitHierarchyInterface::class);
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function save(EntityInterface $entity) {
    return $this->locked(function () use ($entity) {
      try {
        return parent::save($entity);
      }
      finally {
        $this->parentBefore = FALSE;
      }
    });
  }

  /**
   * {@inheritdoc}
   */
  protected function doPreSave(EntityInterface $entity) {
    $id = parent::doPreSave($entity);
    // Checked here, after the presave hooks: a module can still turn a draft
    // into the default revision or change the parent in one of them. Forms
    // are stopped earlier by validation; this also stops code that saves
    // without validating. A revision that is not the default one does not
    // change the tree, so it is not checked.
    if ($this->changesTree($entity)) {
      $parent_id = $entity->getParentId();
      if ($parent_id !== NULL && $this->storedParentId($parent_id) === FALSE) {
        throw new EntityStorageException('An organizational unit cannot be placed under a unit that does not exist.');
      }
      if ($parent_id !== NULL && !$entity->isNew()) {
        $below = $this->hierarchy->getDescendantIds((int) $entity->id(), TRUE);
        if (in_array($parent_id, $below, TRUE)) {
          throw new EntityStorageException('An organizational unit cannot be placed under itself or under a unit below it.');
        }
      }
      // Read before the write: when a draft becomes the default revision
      // the entity carries no trace of the parent that was in force.
      $this->parentBefore = $entity->isNew() ? FALSE : $this->storedParentId((int) $entity->id());
    }
    return $id;
  }

  /**
   * {@inheritdoc}
   */
  protected function doPostSave(EntityInterface $entity, $update): void {
    if ($this->changesTree($entity) && (!$update || $this->parentBefore !== $entity->getParentId())) {
      // Done before the hooks run, so that they see the new tree.
      $this->hierarchy->update((int) $entity->id(), $entity->getParentId());
    }
    parent::doPostSave($entity, $update);
  }

  /**
   * Gets the parent a unit has in storage.
   *
   * @return int|null|false
   *   The ID of the parent, NULL for a unit at the top, FALSE when there is
   *   no such unit.
   */
  protected function storedParentId(int $unit_id): int|null|false {
    $mapping = $this->getTableMapping();
    $table = $mapping->getFieldTableName('parent');
    $column = $mapping->getFieldColumnName($this->fieldStorageDefinitions['parent'], 'target_id');
    $row = $this->database->select($table, 'unit')
      ->fields('unit', [$column])
      ->condition('unit.' . $this->idKey, $unit_id)
      ->range(0, 1)
      ->execute()
      ->fetchAssoc();
    if ($row === FALSE) {
      return FALSE;
    }
    return $row[$column] === NULL ? NULL : (int) $row[$column];
  }

  /**
   * {@inheritdoc}
   */
  public function delete(array $entities): void {
    if ($entities === []) {
      return;
    }
    $this->locked(function () use ($entities): void {
      // Deleting a unit that still holds units or positions would leave them
      // pointing at nothing, so it is refused here and not only in the UI.
      if ($this->isInUse(array_map(static fn (EntityInterface $entity): int => (int) $entity->id(), $entities))) {
        throw new EntityStorageException('An organizational unit that still contains units or positions cannot be deleted.');
      }
      parent::delete($entities);
    });
  }

  /**
   * Checks whether saving an entity can change the unit tree.
   *
   * Only the default revision of a unit is part of the tree. Saving any
   * other revision, a draft for example, leaves the tree as it is. A new
   * unit always joins the tree: its first revision is the default one
   * whatever it says.
   *
   * @phpstan-assert-if-true \Drupal\intranet_core\Entity\UnitInterface $entity
   */
  protected function changesTree(EntityInterface $entity): bool {
    return $entity instanceof UnitInterface && ($entity->isNew() || $entity->isDefaultRevision());
  }

  /**
   * Runs a callback inside the hierarchy lock.
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   *   When the lock cannot be taken, as storage methods promise.
   */
  protected function locked(callable $callback): mixed {
    try {
      return $this->hierarchy->locked($callback);
    }
    catch (HierarchyLockedException $e) {
      throw new EntityStorageException($e->getMessage(), $e->getCode(), $e);
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function doDelete($entities): void {
    // Checked again here: a predelete hook can still have put something in
    // one of these units.
    if ($this->isInUse(array_map(static fn (EntityInterface $entity): int => (int) $entity->id(), $entities))) {
      throw new EntityStorageException('An organizational unit that still contains units or positions cannot be deleted.');
    }
    parent::doDelete($entities);
    $this->hierarchy->remove(array_map(static fn (EntityInterface $entity): int => (int) $entity->id(), $entities));
  }

  /**
   * {@inheritdoc}
   */
  public function isInUse(array $unit_ids): bool {
    if ($unit_ids === []) {
      return FALSE;
    }
    $children = $this->getQuery()
      ->accessCheck(FALSE)
      ->condition('parent', $unit_ids, 'IN')
      ->condition('id', $unit_ids, 'NOT IN')
      ->range(0, 1)
      ->execute();
    if ($children !== []) {
      return TRUE;
    }
    $positions = $this->entityTypeManager->getStorage('intranet_position')->getQuery()
      ->accessCheck(FALSE)
      ->condition('unit', $unit_ids, 'IN')
      ->range(0, 1)
      ->execute();
    return $positions !== [];
  }

}
