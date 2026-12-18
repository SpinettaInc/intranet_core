<?php

declare(strict_types=1);

namespace Drupal\intranet_core;

/**
 * Maintains and queries the closure table of organizational units.
 *
 * The parent field on the unit is the source of truth. This table is derived
 * from it and holds one row for every (ancestor, descendant) pair, including
 * each unit with itself at depth 0. It answers "this unit and everything
 * below it" without recursion, which is what audience queries need.
 *
 * Units are saved and deleted through UnitStorage, which holds the lock of
 * this class from before its transaction starts until after it has ended.
 * That way a second move cannot check for loops against a tree that the
 * first move has not committed yet.
 */
interface UnitHierarchyInterface {

  /**
   * The name of the closure table.
   */
  public const TABLE = 'intranet_unit_hierarchy';

  /**
   * Runs a callback while holding the hierarchy lock.
   *
   * Calls can be nested: only the outermost one takes and releases the lock.
   *
   * @param callable $callback
   *   The work to do.
   *
   * @return mixed
   *   Whatever the callback returns.
   *
   * @throws \Drupal\intranet_core\HierarchyLockedException
   *   When another process holds the lock for too long.
   */
  public function locked(callable $callback): mixed;

  /**
   * Places a unit, with everything below it, under a parent.
   *
   * @param int $unit_id
   *   The unit that was created or moved.
   * @param int|null $parent_id
   *   Its parent, or NULL for a top level unit.
   *
   * @throws \InvalidArgumentException
   *   When the parent is the unit itself or a unit below it.
   */
  public function update(int $unit_id, ?int $parent_id): void;

  /**
   * Removes deleted units from the table.
   *
   * @param int[] $unit_ids
   *   The deleted unit IDs.
   */
  public function remove(array $unit_ids): void;

  /**
   * Gets the IDs of all units below a unit.
   *
   * @return int[]
   *   Unit IDs, nearest first.
   */
  public function getDescendantIds(int $unit_id, bool $include_self = FALSE): array;

  /**
   * Gets the IDs of all units above a unit.
   *
   * @return int[]
   *   Unit IDs, nearest first.
   */
  public function getAncestorIds(int $unit_id, bool $include_self = FALSE): array;

  /**
   * Rebuilds the whole table from the parent field of the units.
   *
   * @return int
   *   The number of units processed.
   */
  public function rebuild(): int;

}
