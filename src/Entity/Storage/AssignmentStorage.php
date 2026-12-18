<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity\Storage;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorage;
use Drupal\intranet_core\Entity\AssignmentInterface;
use Drupal\intranet_core\HierarchyLockedException;
use Drupal\intranet_core\UnitHierarchyInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Storage for assignments that refuses a position or account that is gone.
 *
 * Saves run inside the lock that position deletes use. A position cannot
 * disappear between the check made here and the write, which would leave
 * an assignment that the clean up after the delete never saw.
 */
class AssignmentStorage extends SqlContentEntityStorage {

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
  protected function doPreSave(EntityInterface $entity) {
    $id = parent::doPreSave($entity);
    if ($entity instanceof AssignmentInterface && !$entity->get('position')->isEmpty()) {
      $positions = $this->entityTypeManager->getStorage('intranet_position')->getQuery()
        ->accessCheck(FALSE)
        ->condition('id', $entity->get('position')->target_id)
        ->count()
        ->execute();
      if ((int) $positions === 0) {
        throw new EntityStorageException('An assignment cannot be made for a position that does not exist.');
      }
    }
    if ($entity instanceof AssignmentInterface && !$entity->get('uid')->isEmpty()) {
      $uid = (int) $entity->get('uid')->target_id;
      $accounts = $uid < 1 ? 0 : $this->entityTypeManager->getStorage('user')->getQuery()
        ->accessCheck(FALSE)
        ->condition('uid', $uid)
        ->count()
        ->execute();
      if ((int) $accounts === 0) {
        throw new EntityStorageException('An assignment cannot be made for an account that does not exist.');
      }
    }
    return $id;
  }

}
