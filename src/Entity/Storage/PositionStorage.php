<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity\Storage;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorage;
use Drupal\intranet_core\Entity\PositionInterface;
use Drupal\intranet_core\HierarchyLockedException;
use Drupal\intranet_core\UnitHierarchyInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Storage for positions that keeps reporting lines consistent.
 *
 * Forms are stopped by validation. This also stops code that saves without
 * validating: a position cannot report to itself, directly or through
 * others, and cannot point at a unit or a position that does not exist.
 *
 * Saves run inside the lock that unit saves use, so the checks see the
 * committed result of every earlier change to the organization.
 */
class PositionStorage extends SqlContentEntityStorage {

  /**
   * The unit hierarchy, for its lock.
   */
  protected UnitHierarchyInterface $hierarchy;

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
    try {
      return $this->hierarchy->locked(fn () => parent::save($entity));
    }
    catch (HierarchyLockedException $e) {
      throw new EntityStorageException($e->getMessage(), $e->getCode(), $e);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function delete(array $entities): void {
    if ($entities === []) {
      return;
    }
    // Inside the lock, so that no position is saved as reporting to one of
    // these between the delete and the clean up that follows it.
    try {
      $this->hierarchy->locked(function () use ($entities): void {
        parent::delete($entities);
      });
    }
    catch (HierarchyLockedException $e) {
      throw new EntityStorageException($e->getMessage(), $e->getCode(), $e);
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function doPreSave(EntityInterface $entity) {
    $id = parent::doPreSave($entity);
    // Checked after the presave hooks, which can still change the entity.
    // Only the default revision is part of the organization.
    if ($entity instanceof PositionInterface && ($entity->isNew() || $entity->isDefaultRevision())) {
      $this->check($entity);
    }
    return $id;
  }

  /**
   * Checks the unit and the reporting line of a position about to be saved.
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  protected function check(PositionInterface $position): void {
    if (!$position->get('unit')->isEmpty()) {
      $units = $this->entityTypeManager->getStorage('intranet_unit')->getQuery()
        ->accessCheck(FALSE)
        ->condition('id', $position->get('unit')->target_id)
        ->count()
        ->execute();
      if ((int) $units === 0) {
        throw new EntityStorageException('A position cannot be placed in a unit that does not exist.');
      }
    }

    $next = $position->get('reports_to')->isEmpty() ? NULL : (int) $position->get('reports_to')->target_id;
    $first = TRUE;
    $seen = [];
    while ($next !== NULL) {
      if (!$position->isNew() && $next === (int) $position->id()) {
        throw new EntityStorageException('A position cannot report to itself, directly or through other positions.');
      }
      if (isset($seen[$next])) {
        break;
      }
      $seen[$next] = TRUE;
      $above = $this->storedReportsTo($next);
      if ($above === FALSE) {
        if ($first) {
          throw new EntityStorageException('A position cannot report to a position that does not exist.');
        }
        break;
      }
      $first = FALSE;
      $next = $above;
    }
  }

  /**
   * Gets the position a position reports to in storage.
   *
   * @return int|null|false
   *   The ID, NULL for a position that reports to nobody, FALSE when there
   *   is no such position.
   */
  protected function storedReportsTo(int $position_id): int|null|false {
    $mapping = $this->getTableMapping();
    $table = $mapping->getFieldTableName('reports_to');
    $column = $mapping->getFieldColumnName($this->fieldStorageDefinitions['reports_to'], 'target_id');
    $row = $this->database->select($table, 'position')
      ->fields('position', [$column])
      ->condition('position.' . $this->idKey, $position_id)
      ->range(0, 1)
      ->execute()
      ->fetchAssoc();
    if ($row === FALSE) {
      return FALSE;
    }
    return $row[$column] === NULL ? NULL : (int) $row[$column];
  }

}
