<?php

declare(strict_types=1);

namespace Drupal\intranet_core;

/**
 * Answers questions about who sits where in the organization.
 *
 * Everything here is about what is in force: active units, active positions
 * and assignments whose period includes the date, held by accounts that are
 * not blocked. See OrganizationQuery for the exact rules.
 */
interface OrganizationManagerInterface {

  /**
   * Gets the assignments a person holds on a date.
   *
   * @param int $uid
   *   The user ID.
   * @param string|null $date
   *   A date in Y-m-d format. Defaults to today.
   *
   * @return \Drupal\intranet_core\Entity\AssignmentInterface[]
   *   The assignments in force, main position first.
   */
  public function getAssignments(int $uid, ?string $date = NULL): array;

  /**
   * Gets the people who hold a position on a date.
   *
   * @return \Drupal\intranet_core\Entity\AssignmentInterface[]
   *   The assignments in force, substantive holders before acting ones.
   */
  public function getHolders(int $position_id, ?string $date = NULL): array;

  /**
   * Gets the people who hold each of several positions on a date.
   *
   * @param int[] $position_ids
   *   The position IDs.
   * @param string|null $date
   *   A date in Y-m-d format. Defaults to today.
   *
   * @return array<int, \Drupal\intranet_core\Entity\AssignmentInterface[]>
   *   Assignments in force keyed by position ID, substantive holders before
   *   acting ones.
   */
  public function getHoldersMultiple(array $position_ids, ?string $date = NULL): array;

  /**
   * Gets the units a person belongs to.
   *
   * @param int $uid
   *   The user ID.
   * @param bool $include_ancestors
   *   Also return every unit above the ones the person sits in.
   *
   * @return int[]
   *   Unit IDs.
   */
  public function getUnitIds(int $uid, bool $include_ancestors = FALSE): array;

  /**
   * Gets the people a person reports to.
   *
   * @return int[]
   *   User IDs of whoever holds the positions that the person's positions
   *   report to.
   */
  public function getManagerIds(int $uid): array;

}
