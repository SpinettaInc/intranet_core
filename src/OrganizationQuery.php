<?php

declare(strict_types=1);

namespace Drupal\intranet_core;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Sql\SqlEntityStorageInterface;

/**
 * Builds the SQL that says which parts of the organization are in force.
 *
 * This is the one place that knows how units, positions and assignments are
 * stored and what "active" means, so that entity access, access checked
 * queries and audience queries cannot drift apart:
 * - a unit is active when it and every unit above it are active;
 * - a position is active when it is active and its unit is;
 * - an assignment is in force when it is active, the date falls inside its
 *   period, its position is active and the person's account is not blocked.
 *
 * Each query returns a single ID column and can be used as a subquery.
 *
 * @internal
 *   Other modules use OrganizationManagerInterface and
 *   AudienceResolverInterface. This class may change in a minor release.
 */
class OrganizationQuery {

  public function __construct(
    protected readonly Connection $database,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly EntityFieldManagerInterface $entityFieldManager,
    protected readonly OrganizationCalendar $calendar,
  ) {}

  /**
   * Gets the table that holds the field values of an entity type.
   *
   * @return string
   *   The data table, or the base table for an untranslatable entity type.
   */
  public function table(string $entity_type_id): string {
    $entity_type = $this->entityTypeManager->getDefinition($entity_type_id);
    $table = $entity_type->getDataTable() ?? $entity_type->getBaseTable();
    if ($table === NULL || !$this->entityTypeManager->getStorage($entity_type_id) instanceof SqlEntityStorageInterface) {
      throw new \LogicException(sprintf('Intranet Core needs SQL storage for the %s entity type.', $entity_type_id));
    }
    return $table;
  }

  /**
   * Gets the table and column that hold one property of a multi-value field.
   *
   * @return array{string, string}
   *   The table name and the column name.
   */
  public function fieldTable(string $entity_type_id, string $field_name, string $property): array {
    $storage = $this->entityTypeManager->getStorage($entity_type_id);
    if (!$storage instanceof SqlEntityStorageInterface) {
      throw new \LogicException(sprintf('Intranet Core needs SQL storage for the %s entity type.', $entity_type_id));
    }
    $mapping = $storage->getTableMapping();
    $definition = $this->entityFieldManager->getFieldStorageDefinitions($entity_type_id)[$field_name];
    return [$mapping->getFieldTableName($field_name), $mapping->getFieldColumnName($definition, $property)];
  }

  /**
   * Selects the IDs of the active units.
   *
   * The base table alias is "unit".
   */
  public function activeUnits(): SelectInterface {
    // Every unit that has an inactive unit above it, or is inactive itself.
    $inactive = $this->database->select(UnitHierarchyInterface::TABLE, 'hierarchy');
    $inactive->addField('hierarchy', 'descendant');
    $inactive->join($this->table('intranet_unit'), 'above', '[above].[id] = [hierarchy].[ancestor] AND [above].[default_langcode] = 1');
    $inactive->condition('above.status', 0);

    $query = $this->database->select($this->table('intranet_unit'), 'unit');
    $query->addField('unit', 'id');
    $query->condition('unit.default_langcode', 1)
      ->condition('unit.status', 1)
      ->condition('unit.id', $inactive, 'NOT IN');
    return $query;
  }

  /**
   * Selects the IDs of the active positions.
   *
   * The base table alias is "position".
   */
  public function activePositions(): SelectInterface {
    $query = $this->database->select($this->table('intranet_position'), 'position');
    $query->addField('position', 'id');
    $query->condition('position.default_langcode', 1)
      ->condition('position.status', 1)
      ->condition('position.unit', $this->activeUnits(), 'IN');
    return $query;
  }

  /**
   * Selects the IDs of the assignments in force on a date.
   *
   * The base table alias is "assignment".
   *
   * @param string|null $date
   *   A date in Y-m-d format. Defaults to today.
   */
  public function activeAssignments(?string $date = NULL): SelectInterface {
    $date ??= $this->calendar->today();
    $query = $this->database->select($this->table('intranet_assignment'), 'assignment');
    $query->addField('assignment', 'id');
    $query->join($this->table('user'), 'person', '[person].[uid] = [assignment].[uid] AND [person].[default_langcode] = 1');
    $query->condition('assignment.status', 1)
      ->condition('person.status', 1)
      ->condition($query->orConditionGroup()->isNull('assignment.start_date')->condition('assignment.start_date', $date, '<='))
      ->condition($query->orConditionGroup()->isNull('assignment.end_date')->condition('assignment.end_date', $date, '>='))
      ->condition('assignment.position', $this->activePositions(), 'IN');
    return $query;
  }

  /**
   * Checks whether a unit and every unit above it are active.
   */
  public function isUnitActive(int $unit_id): bool {
    return $this->exists($this->activeUnits()->condition('unit.id', $unit_id));
  }

  /**
   * Checks whether a position and its unit are active.
   */
  public function isPositionActive(int $position_id): bool {
    return $this->exists($this->activePositions()->condition('position.id', $position_id));
  }

  /**
   * Checks whether an assignment is in force on a date.
   */
  public function isAssignmentActive(int $assignment_id, ?string $date = NULL): bool {
    return $this->exists($this->activeAssignments($date)->condition('assignment.id', $assignment_id));
  }

  /**
   * Checks whether a query returns at least one row.
   */
  protected function exists(SelectInterface $query): bool {
    return (bool) $query->range(0, 1)->execute()->fetchField();
  }

}
