<?php

declare(strict_types=1);

namespace Drupal\intranet_import;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Plugin\Validation\Constraint\ValidReferenceConstraint;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Imports the organization from CSV files.
 *
 * Importing the same file twice changes nothing the second time: units and
 * positions are matched on their external ID, assignments on the person, the
 * position and the start date. Rows are checked the way a form checks them,
 * and a row with a problem is left out while the rest goes in.
 */
class CsvImporter {

  use StringTranslationTrait;

  /**
   * The columns of each kind of file; the first ones listed are required.
   */
  public const COLUMNS = [
    'units' => ['external_id', 'name', 'type', 'parent', 'weight', 'status'],
    'positions' => ['external_id', 'title', 'unit', 'reports_to', 'status'],
    'assignments' => ['user', 'position', 'start_date', 'end_date', 'is_primary', 'is_acting'],
  ];

  /**
   * The columns a file cannot do without.
   */
  public const REQUIRED = [
    'units' => ['external_id', 'name'],
    'positions' => ['external_id', 'title', 'unit'],
    'assignments' => ['user', 'position', 'start_date'],
  ];

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Imports a file.
   *
   * @param string $kind
   *   One of "units", "positions" or "assignments".
   * @param string $path
   *   The file.
   * @param bool $dry_run
   *   Check the file and count what would happen without saving anything.
   *   Rows that refer to rows earlier in the same file are counted as if
   *   those had been saved.
   */
  public function import(string $kind, string $path, bool $dry_run = FALSE): ImportResult {
    $result = new ImportResult();
    if (!isset(self::COLUMNS[$kind])) {
      $result->error(0, $this->t('Unknown kind of import: @kind.', ['@kind' => $kind]));
      return $result;
    }
    $rows = $this->read($kind, $path, $result);
    if ($rows === NULL) {
      return $result;
    }
    match ($kind) {
      'units' => $this->importUnits($rows, $result, $dry_run),
      'positions' => $this->importPositions($rows, $result, $dry_run),
      'assignments' => $this->importAssignments($rows, $result, $dry_run),
    };
    ksort($result->errors);
    return $result;
  }

  /**
   * Reads a file into rows keyed by line number.
   *
   * @return array<int, array<string, string>>|null
   *   The rows, or NULL when the file cannot be used.
   */
  protected function read(string $kind, string $path, ImportResult $result): ?array {
    $handle = @fopen($path, 'r');
    if ($handle === FALSE) {
      $result->error(0, $this->t('The file cannot be read.'));
      return NULL;
    }
    $header = fgetcsv($handle, NULL, ',', '"', '');
    if (!is_array($header)) {
      fclose($handle);
      $result->error(0, $this->t('The file is empty.'));
      return NULL;
    }
    // Spreadsheets like to put a byte order mark in front of the first name.
    $header = array_map(static fn (?string $name): string => strtolower(trim((string) $name, " \t\u{FEFF}")), $header);
    $unknown = array_diff($header, self::COLUMNS[$kind]);
    $missing = array_diff(self::REQUIRED[$kind], $header);
    if ($unknown !== [] || $missing !== [] || count($header) !== count(array_unique($header))) {
      fclose($handle);
      $result->error(0, $this->t('The first line has to name the columns. Required: @required. Optional: @optional.', [
        '@required' => implode(', ', self::REQUIRED[$kind]),
        '@optional' => implode(', ', array_diff(self::COLUMNS[$kind], self::REQUIRED[$kind])),
      ]));
      return NULL;
    }
    $rows = [];
    $line = 1;
    while (($values = fgetcsv($handle, NULL, ',', '"', '')) !== FALSE) {
      $line++;
      if ($values === [NULL]) {
        continue;
      }
      if (count($values) !== count($header)) {
        $result->error($line, $this->t('The line has @found values where @expected are expected.', [
          '@found' => count($values),
          '@expected' => count($header),
        ]));
        continue;
      }
      $row = array_map(static fn (?string $value): string => trim((string) $value), array_combine($header, $values));
      foreach (self::REQUIRED[$kind] as $column) {
        if ($row[$column] === '') {
          $result->error($line, $this->t('"@column" is empty.', ['@column' => $column]));
        }
      }
      if (!$result->failed($line)) {
        $rows[$line] = $row;
      }
    }
    fclose($handle);
    return $rows;
  }

  /**
   * Imports units: first each unit, then where it sits.
   *
   * @param array<int, array<string, string>> $rows
   *   The rows.
   * @param \Drupal\intranet_import\ImportResult $result
   *   The result.
   * @param bool $dry_run
   *   Whether nothing is saved.
   */
  protected function importUnits(array $rows, ImportResult $result, bool $dry_run): void {
    $rows = $this->withoutDuplicates($rows, 'external_id', $result);
    $in_file = array_column($rows, 'external_id', 'external_id');
    $types = $this->entityTypeManager->getStorage('intranet_unit_type')->loadMultiple();
    $changed = [];
    foreach ($rows as $line => $row) {
      $unit = $this->findByExternalId('intranet_unit', $row['external_id']);
      $type = ($row['type'] ?? '') !== '' ? $row['type'] : ($unit?->bundle() ?? (string) array_key_first($types));
      if (!isset($types[$type])) {
        $result->error($line, $this->t('There is no unit type "@type".', ['@type' => $type]));
        continue;
      }
      if ($unit !== NULL && $unit->bundle() !== $type) {
        $result->error($line, $this->t('The type of an existing unit cannot be changed.'));
        continue;
      }
      $values = ['name' => $row['name']];
      if (($row['weight'] ?? '') !== '') {
        $values['weight'] = (int) $row['weight'];
      }
      if (($row['status'] ?? '') !== '') {
        $values['status'] = $this->boolean($row['status']);
      }
      if (($row['parent'] ?? '') !== '' && !isset($in_file[$row['parent']]) && $this->findByExternalId('intranet_unit', $row['parent']) === NULL) {
        $result->error($line, $this->t('There is no unit with the external ID "@id".', ['@id' => $row['parent']]));
        continue;
      }
      $unit ??= $this->create('intranet_unit', ['type' => $type, 'external_id' => $row['external_id']]);
      $changed[$line] = $this->apply($unit, $values, $line, $result, $dry_run, isset($row['parent']));
    }
    // Parents in a second round, so the order of the lines does not matter.
    foreach ($rows as $line => $row) {
      if (!isset($row['parent']) || $result->failed($line)) {
        continue;
      }
      $unit = $this->findByExternalId('intranet_unit', $row['external_id']);
      $parent = $row['parent'] === '' ? NULL : $this->findByExternalId('intranet_unit', $row['parent']);
      if ($unit === NULL || ($row['parent'] !== '' && $parent === NULL)) {
        // Only in a dry run, or when the row of the parent failed.
        if (!$dry_run) {
          $result->error($line, $this->t('The unit above this one could not be imported.'));
        }
        elseif (isset($changed[$line])) {
          // Nothing was saved, so the row it refers to is not there to
          // check against. Count what the first step found.
          $result->{$changed[$line]}++;
        }
        continue;
      }
      $this->apply($unit, ['parent' => $parent?->id()], $line, $result, $dry_run, FALSE, $changed[$line] ?? NULL);
    }
  }

  /**
   * Imports positions: first each position, then who it reports to.
   *
   * @param array<int, array<string, string>> $rows
   *   The rows.
   * @param \Drupal\intranet_import\ImportResult $result
   *   The result.
   * @param bool $dry_run
   *   Whether nothing is saved.
   */
  protected function importPositions(array $rows, ImportResult $result, bool $dry_run): void {
    $rows = $this->withoutDuplicates($rows, 'external_id', $result);
    $in_file = array_column($rows, 'external_id', 'external_id');
    $changed = [];
    foreach ($rows as $line => $row) {
      $unit = $this->findByExternalId('intranet_unit', $row['unit']);
      if ($unit === NULL) {
        $result->error($line, $this->t('There is no unit with the external ID "@id".', ['@id' => $row['unit']]));
        continue;
      }
      if (($row['reports_to'] ?? '') !== '' && !isset($in_file[$row['reports_to']]) && $this->findByExternalId('intranet_position', $row['reports_to']) === NULL) {
        $result->error($line, $this->t('There is no position with the external ID "@id".', ['@id' => $row['reports_to']]));
        continue;
      }
      $values = ['title' => $row['title'], 'unit' => $unit->id()];
      if (($row['status'] ?? '') !== '') {
        $values['status'] = $this->boolean($row['status']);
      }
      $position = $this->findByExternalId('intranet_position', $row['external_id'])
        ?? $this->create('intranet_position', ['external_id' => $row['external_id']]);
      $changed[$line] = $this->apply($position, $values, $line, $result, $dry_run, isset($row['reports_to']));
    }
    foreach ($rows as $line => $row) {
      if (!isset($row['reports_to']) || $result->failed($line)) {
        continue;
      }
      $position = $this->findByExternalId('intranet_position', $row['external_id']);
      $manager = $row['reports_to'] === '' ? NULL : $this->findByExternalId('intranet_position', $row['reports_to']);
      if ($position === NULL || ($row['reports_to'] !== '' && $manager === NULL)) {
        if (!$dry_run) {
          $result->error($line, $this->t('The position this one reports to could not be imported.'));
        }
        elseif (isset($changed[$line])) {
          // Nothing was saved, so the row it refers to is not there to
          // check against. Count what the first step found.
          $result->{$changed[$line]}++;
        }
        continue;
      }
      $this->apply($position, ['reports_to' => $manager?->id()], $line, $result, $dry_run, FALSE, $changed[$line] ?? NULL);
    }
  }

  /**
   * Imports assignments.
   *
   * @param array<int, array<string, string>> $rows
   *   The rows.
   * @param \Drupal\intranet_import\ImportResult $result
   *   The result.
   * @param bool $dry_run
   *   Whether nothing is saved.
   */
  protected function importAssignments(array $rows, ImportResult $result, bool $dry_run): void {
    $storage = $this->entityTypeManager->getStorage('intranet_assignment');
    $seen = [];
    foreach ($rows as $line => $row) {
      $uid = $this->findAccount($row['user']);
      $position = $this->findByExternalId('intranet_position', $row['position']);
      if ($uid === NULL) {
        $result->error($line, $this->t('There is no account with the name or email address "@user".', ['@user' => $row['user']]));
      }
      if ($position === NULL) {
        $result->error($line, $this->t('There is no position with the external ID "@id".', ['@id' => $row['position']]));
      }
      if ($uid === NULL || $position === NULL) {
        continue;
      }
      $key = $uid . ':' . $position->id() . ':' . $row['start_date'];
      if (isset($seen[$key])) {
        $result->error($line, $this->t('Line @line has the same person, position and start date.', ['@line' => $seen[$key]]));
        continue;
      }
      $seen[$key] = $line;
      $ids = $storage->getQuery()->accessCheck(FALSE)
        ->condition('uid', $uid)
        ->condition('position', $position->id())
        ->condition('start_date', $row['start_date'])
        ->range(0, 1)
        ->execute();
      $assignment = $ids === [] ? $this->create('intranet_assignment', [
        'uid' => $uid,
        'position' => $position->id(),
        'start_date' => $row['start_date'],
      ]) : $storage->load(reset($ids));
      assert($assignment instanceof ContentEntityInterface);
      $values = [];
      if (isset($row['end_date'])) {
        $values['end_date'] = $row['end_date'] === '' ? NULL : $row['end_date'];
      }
      foreach (['is_primary', 'is_acting'] as $flag) {
        if (($row[$flag] ?? '') !== '') {
          $values[$flag] = $this->boolean($row[$flag]);
        }
      }
      $this->apply($assignment, $values, $line, $result, $dry_run);
    }
  }

  /**
   * Sets values on an entity, checks it, saves it and counts the outcome.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param array<string, mixed> $values
   *   The values to set.
   * @param int $line
   *   The line the values come from.
   * @param \Drupal\intranet_import\ImportResult $result
   *   The result.
   * @param bool $dry_run
   *   Whether nothing is saved.
   * @param bool $more_follows
   *   Whether a second step for the same line follows, which does the
   *   counting.
   * @param string|null $before
   *   What the first step for the same line did: "created", "updated" or
   *   "unchanged".
   *
   * @return string|null
   *   What happened, or NULL when the line failed.
   */
  protected function apply(ContentEntityInterface $entity, array $values, int $line, ImportResult $result, bool $dry_run, bool $more_follows = FALSE, ?string $before = NULL): ?string {
    $outcome = $entity->isNew() ? 'created' : 'unchanged';
    foreach ($values as $field => $value) {
      $current = $entity->get($field)->isEmpty() ? NULL : $entity->get($field)->first()?->getValue();
      $current = is_array($current) ? reset($current) : $current;
      $same = is_bool($value) ? (bool) $current === $value : (string) $current === (string) $value;
      if (!$same) {
        $entity->set($field, $value);
        $outcome = $entity->isNew() ? 'created' : 'updated';
      }
    }
    if ($outcome !== 'unchanged') {
      foreach ($entity->validate() as $violation) {
        // Whether a reference may be chosen depends on who is signed in,
        // and an import from the command line has nobody. That the unit,
        // position or account exists was checked above.
        if ($violation->getConstraint() instanceof ValidReferenceConstraint) {
          continue;
        }
        $result->error($line, strip_tags((string) $violation->getMessage()));
      }
      if ($result->failed($line)) {
        return NULL;
      }
      if (!$dry_run) {
        try {
          $entity->save();
        }
        catch (\Exception $exception) {
          $result->error($line, $this->t('The row could not be saved: @message', ['@message' => $exception->getMessage()]));
          return NULL;
        }
      }
    }
    // A line counts once: as created when its first step created it, as
    // updated when either step changed something.
    $outcome = match (TRUE) {
      $before === 'created' => 'created',
      $before === 'updated' => 'updated',
      default => $outcome,
    };
    if (!$more_follows) {
      $result->{$outcome}++;
    }
    return $outcome;
  }

  /**
   * Leaves out lines that repeat a value that has to be unique in the file.
   *
   * @param array<int, array<string, string>> $rows
   *   The rows.
   * @param string $column
   *   The column.
   * @param \Drupal\intranet_import\ImportResult $result
   *   The result.
   *
   * @return array<int, array<string, string>>
   *   The rows that are left.
   */
  protected function withoutDuplicates(array $rows, string $column, ImportResult $result): array {
    $seen = [];
    foreach ($rows as $line => $row) {
      if (isset($seen[$row[$column]])) {
        $result->error($line, $this->t('Line @line has the same @column.', [
          '@line' => $seen[$row[$column]],
          '@column' => $column,
        ]));
        unset($rows[$line]);
        continue;
      }
      $seen[$row[$column]] = $line;
    }
    return $rows;
  }

  /**
   * Creates an entity that is not saved yet.
   *
   * @param string $entity_type_id
   *   The entity type.
   * @param array<string, mixed> $values
   *   The values.
   */
  protected function create(string $entity_type_id, array $values): ContentEntityInterface {
    $entity = $this->entityTypeManager->getStorage($entity_type_id)->create($values);
    assert($entity instanceof ContentEntityInterface);
    return $entity;
  }

  /**
   * Finds a unit or a position by its external ID.
   */
  protected function findByExternalId(string $entity_type_id, string $external_id): ?ContentEntityInterface {
    $storage = $this->entityTypeManager->getStorage($entity_type_id);
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('external_id', $external_id)->range(0, 1)->execute();
    $entity = $ids === [] ? NULL : $storage->load(reset($ids));
    return $entity instanceof ContentEntityInterface ? $entity : NULL;
  }

  /**
   * Finds an account by user name or email address.
   */
  protected function findAccount(string $name): ?int {
    $storage = $this->entityTypeManager->getStorage('user');
    foreach (['name', 'mail'] as $field) {
      $ids = $storage->getQuery()->accessCheck(FALSE)->condition($field, $name)->condition('uid', 0, '>')->range(0, 1)->execute();
      if ($ids !== []) {
        return (int) reset($ids);
      }
    }
    return NULL;
  }

  /**
   * Reads yes and no the way people type them.
   */
  protected function boolean(string $value): bool {
    return in_array(strtolower($value), ['1', 'yes', 'y', 'true', 'active'], TRUE);
  }

}
