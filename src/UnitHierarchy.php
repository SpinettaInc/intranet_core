<?php

declare(strict_types=1);

namespace Drupal\intranet_core;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Default implementation of UnitHierarchyInterface.
 */
class UnitHierarchy implements UnitHierarchyInterface {

  /**
   * The name of the lock that serializes changes to the tree.
   */
  protected const LOCK = 'intranet_core.unit_hierarchy';

  /**
   * How long the lock is held without being renewed, in seconds.
   */
  protected const LOCK_TIMEOUT = 60.0;

  /**
   * The number of rows written in one insert statement.
   */
  protected const CHUNK = 500;

  /**
   * How many nested calls of locked() are running.
   */
  protected int $lockDepth = 0;

  public function __construct(
    protected readonly Connection $database,
    #[Autowire(service: 'lock')]
    protected readonly LockBackendInterface $lock,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function locked(callable $callback): mixed {
    if ($this->lockDepth === 0) {
      $attempts = 0;
      while (!$this->lock->acquire(self::LOCK, self::LOCK_TIMEOUT)) {
        if (++$attempts > 60) {
          throw new HierarchyLockedException('The unit hierarchy is locked by another process.');
        }
        $this->lock->wait(self::LOCK, 1);
      }
    }
    $this->lockDepth++;
    try {
      return $callback();
    }
    finally {
      $this->lockDepth--;
      if ($this->lockDepth === 0) {
        $this->lock->release(self::LOCK);
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function update(int $unit_id, ?int $parent_id): void {
    $this->locked(function () use ($unit_id, $parent_id): void {
      $transaction = $this->database->startTransaction();
      try {
        $this->doUpdate($unit_id, $parent_id);
      }
      catch (\Throwable $e) {
        $transaction->rollBack();
        throw $e;
      }
    });
  }

  /**
   * Does the work of update() inside the lock and a transaction.
   */
  protected function doUpdate(int $unit_id, ?int $parent_id): void {
    $subtree = $this->subtree($unit_id);
    if ($parent_id !== NULL && ($parent_id === $unit_id || isset($subtree[$parent_id]))) {
      throw new \InvalidArgumentException('A unit cannot be placed under itself or under a unit below it.');
    }
    if ($subtree === []) {
      $this->database->insert(self::TABLE)
        ->fields(['ancestor' => $unit_id, 'descendant' => $unit_id, 'depth' => 0])
        ->execute();
      $subtree = [$unit_id => 0];
    }

    // Cut the subtree loose from its old ancestors.
    $this->database->delete(self::TABLE)
      ->condition('descendant', array_keys($subtree), 'IN')
      ->condition('ancestor', array_keys($subtree), 'NOT IN')
      ->execute();

    if ($parent_id === NULL) {
      return;
    }

    // Attach it to the new parent and all of the parent's ancestors.
    $ancestors = $this->database->select(self::TABLE, 'h')
      ->fields('h', ['ancestor', 'depth'])
      ->condition('h.descendant', $parent_id)
      ->execute()
      ->fetchAllKeyed();
    if ($ancestors === []) {
      // The parent has no rows of its own, so the table is out of step with
      // the units. Build it again from the parent fields.
      $this->doRebuild();
      return;
    }
    $rows = [];
    foreach ($ancestors as $ancestor => $ancestor_depth) {
      foreach ($subtree as $descendant => $descendant_depth) {
        $rows[] = [
          'ancestor' => (int) $ancestor,
          'descendant' => $descendant,
          'depth' => (int) $ancestor_depth + $descendant_depth + 1,
        ];
      }
    }
    $this->insert($rows);
  }

  /**
   * {@inheritdoc}
   */
  public function remove(array $unit_ids): void {
    if ($unit_ids === []) {
      return;
    }
    $this->locked(function () use ($unit_ids): void {
      $or = $this->database->condition('OR')
        ->condition('ancestor', $unit_ids, 'IN')
        ->condition('descendant', $unit_ids, 'IN');
      $this->database->delete(self::TABLE)->condition($or)->execute();
    });
  }

  /**
   * {@inheritdoc}
   */
  public function getDescendantIds(int $unit_id, bool $include_self = FALSE): array {
    $query = $this->database->select(self::TABLE, 'h')
      ->fields('h', ['descendant'])
      ->condition('h.ancestor', $unit_id)
      ->orderBy('h.depth');
    if (!$include_self) {
      $query->condition('h.depth', 0, '>');
    }
    return array_map('intval', $query->execute()->fetchCol());
  }

  /**
   * {@inheritdoc}
   */
  public function getAncestorIds(int $unit_id, bool $include_self = FALSE): array {
    $query = $this->database->select(self::TABLE, 'h')
      ->fields('h', ['ancestor'])
      ->condition('h.descendant', $unit_id)
      ->orderBy('h.depth');
    if (!$include_self) {
      $query->condition('h.depth', 0, '>');
    }
    return array_map('intval', $query->execute()->fetchCol());
  }

  /**
   * {@inheritdoc}
   */
  public function rebuild(): int {
    return $this->locked(function (): int {
      $transaction = $this->database->startTransaction();
      try {
        $count = $this->doRebuild();
      }
      catch (\Throwable $e) {
        $transaction->rollBack();
        throw $e;
      }
      unset($transaction);
      // A rebuild follows a change made behind the entity system, so what
      // was loaded or rendered before it can no longer be relied on.
      $this->entityTypeManager->getStorage('intranet_unit')->resetCache();
      $this->entityTypeManager->getViewBuilder('intranet_unit')->resetCache();
      foreach (['intranet_unit', 'intranet_position', 'intranet_assignment'] as $entity_type_id) {
        $this->entityTypeManager->getAccessControlHandler($entity_type_id)->resetCache();
      }
      $this->cacheTagsInvalidator->invalidateTags([
        'intranet_unit_list',
        'intranet_position_list',
        'intranet_assignment_list',
      ]);
      return $count;
    });
  }

  /**
   * Does the work of rebuild() inside the lock and a transaction.
   */
  protected function doRebuild(): int {
    $entity_type = $this->entityTypeManager->getDefinition('intranet_unit');
    $parents = $this->database->select($entity_type->getDataTable() ?? (string) $entity_type->getBaseTable(), 'u')
      ->fields('u', ['id', 'parent'])
      ->condition('u.default_langcode', 1)
      ->execute()
      ->fetchAllKeyed();

    $this->database->delete(self::TABLE)->execute();
    $rows = [];
    foreach (array_keys($parents) as $id) {
      $depth = 0;
      $current = $id;
      $seen = [];
      // A loop in the parent fields, which only a direct database write can
      // make, ends the walk at the unit where it closes.
      while ($current !== NULL && !isset($seen[$current]) && array_key_exists($current, $parents)) {
        $seen[$current] = TRUE;
        $rows[] = ['ancestor' => (int) $current, 'descendant' => (int) $id, 'depth' => $depth];
        $depth++;
        $current = $parents[$current];
      }
      if (count($rows) >= self::CHUNK) {
        $this->insert($rows);
        $rows = [];
      }
    }
    $this->insert($rows);
    return count($parents);
  }

  /**
   * Writes rows in chunks, renewing the lock between them.
   *
   * @param array<int, array{ancestor: int, descendant: int, depth: int}> $rows
   *   The rows.
   */
  protected function insert(array $rows): void {
    foreach (array_chunk($rows, self::CHUNK) as $chunk) {
      $insert = $this->database->insert(self::TABLE)->fields(['ancestor', 'descendant', 'depth']);
      foreach ($chunk as $row) {
        $insert->values($row);
      }
      $insert->execute();
      if ($this->lockDepth > 0) {
        // Acquiring a lock that is already held extends it. If that fails
        // another process may be writing, so stop and let the transaction
        // roll back.
        if (!$this->lock->acquire(self::LOCK, self::LOCK_TIMEOUT)) {
          throw new HierarchyLockedException('The lock on the unit hierarchy was lost while writing.');
        }
      }
    }
  }

  /**
   * Gets a unit's subtree, itself included.
   *
   * @return array<int, int>
   *   Depth below the unit, keyed by unit ID.
   */
  protected function subtree(int $unit_id): array {
    return array_map('intval', $this->database->select(self::TABLE, 'h')
      ->fields('h', ['descendant', 'depth'])
      ->condition('h.ancestor', $unit_id)
      ->execute()
      ->fetchAllKeyed());
  }

}
