<?php

declare(strict_types=1);

namespace Drupal\Tests\intranet_import\Kernel;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\intranet_core\Entity\Position;
use Drupal\intranet_core\Entity\Unit;
use Drupal\intranet_import\CsvImporter;
use Drupal\intranet_import\ImportResult;
use Drupal\Tests\intranet_core\Kernel\IntranetKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests importing the organization from CSV files.
 */
#[Group('intranet_import')]
#[RunTestsInSeparateProcesses]
final class CsvImportTest extends IntranetKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['intranet_import'];

  /**
   * Tests a first import, a repeat, a change and files with problems.
   */
  public function testImport(): void {
    // The child comes before its parent: the order does not matter.
    $units = "external_id,name,type,parent\nPAY,Payroll,team,FIN\nFIN,Finance,department,\n";
    $dry = $this->import('units', $units, TRUE);
    self::assertSame([2, 0, 0, []], [$dry->created, $dry->updated, $dry->unchanged, $dry->errors]);
    self::assertSame([], $this->units());

    $result = $this->import('units', $units);
    self::assertSame([2, 0, 0, []], [$result->created, $result->updated, $result->unchanged, $result->errors]);
    self::assertSame(['FIN' => 'Finance (department) under -', 'PAY' => 'Payroll (team) under FIN'], $this->units());

    // The same file again changes nothing.
    $result = $this->import('units', $units);
    self::assertSame([0, 0, 2, []], [$result->created, $result->updated, $result->unchanged, $result->errors]);

    // A new name, the two units swapped, an unknown parent and a repeated
    // line. Then a loop, which is refused.
    $result = $this->import('units', "\u{FEFF}External_ID,Name,Parent\nPAY,Payroll and pensions,\nFIN,Finance,PAY\nHR,People,NOPE\nPAY,Twice,\n");
    self::assertSame([0, 2, 0], [$result->created, $result->updated, $result->unchanged]);
    self::assertSame([4, 5], array_keys($result->errors));
    self::assertSame(['FIN' => 'Finance (department) under PAY', 'PAY' => 'Payroll and pensions (team) under -'], $this->units());
    $result = $this->import('units', "external_id,name,parent\nPAY,Payroll and pensions,FIN\n");
    self::assertSame([2], array_keys($result->errors));
    self::assertSame('Payroll and pensions (team) under -', $this->units()['PAY']);

    // Positions, with a reporting line to a later line.
    $positions = "external_id,title,unit,reports_to\nP2,Clerk,PAY,P1\nP1,Head of finance,FIN,\nP3,Ghost,NOPE,\n";
    $result = $this->import('positions', $positions);
    self::assertSame([2, 0, 0], [$result->created, $result->updated, $result->unchanged]);
    self::assertSame([4], array_keys($result->errors));
    $clerk = $this->position('P2');
    self::assertSame('Head of finance', $clerk->get('reports_to')->entity?->label());
    $result = $this->import('positions', $positions);
    self::assertSame([0, 0, 2], [$result->created, $result->updated, $result->unchanged]);

    // Assignments, by user name or email address.
    $anna = $this->createUser([], 'anna');
    $ben = $this->createUser([], 'ben', FALSE, ['mail' => 'ben@example.com']);
    $assignments = "user,position,start_date,end_date,is_primary\nanna,P1,2020-01-01,,yes\nben@example.com,P2,2021-06-01,2021-01-01,no\nnobody,P2,2021-06-01,,\nanna,P1,2020-01-01,,yes\n";
    $result = $this->import('assignments', $assignments);
    self::assertSame([1, 0, 0], [$result->created, $result->updated, $result->unchanged]);
    // An end before the start, an unknown person and a repeated line.
    self::assertSame([3, 4, 5], array_keys($result->errors));
    $storage = $this->container->get('entity_type.manager')->getStorage('intranet_assignment');
    self::assertCount(1, $storage->loadByProperties(['uid' => $anna->id()]));
    self::assertCount(0, $storage->loadByProperties(['uid' => $ben->id()]));
    // Ending an assignment is an update of the same one.
    $result = $this->import('assignments', "user,position,start_date,end_date\nanna,P1,2020-01-01,2024-12-31\n");
    self::assertSame([0, 1, 0, []], [$result->created, $result->updated, $result->unchanged, $result->errors]);
    $storage->resetCache();
    $assignment = current($storage->loadByProperties(['uid' => $anna->id()]));
    assert($assignment instanceof ContentEntityInterface);
    self::assertSame('2024-12-31', $assignment->get('end_date')->value);

    // Files that cannot be used at all.
    self::assertSame([0], array_keys($this->import('units', "id,name\n1,One\n")->errors));
    self::assertSame([0], array_keys($this->import('units', '')->errors));
    self::assertSame([0], array_keys($this->import('rooms', "a\n")->errors));
    self::assertSame([2], array_keys($this->import('units', "external_id,name\nX\n")->errors));
  }

  /**
   * Imports the text of a file.
   */
  protected function import(string $kind, string $csv, bool $dry_run = FALSE): ImportResult {
    $path = $this->siteDirectory . '/import.csv';
    file_put_contents($path, $csv);
    foreach (['intranet_unit', 'intranet_position'] as $entity_type_id) {
      $this->container->get('entity_type.manager')->getStorage($entity_type_id)->resetCache();
    }
    return $this->container->get(CsvImporter::class)->import($kind, $path, $dry_run);
  }

  /**
   * Describes the units that exist, keyed by external ID.
   *
   * @return array<string, string>
   *   Name, type and the external ID of the unit above.
   */
  protected function units(): array {
    $storage = $this->container->get('entity_type.manager')->getStorage('intranet_unit');
    $storage->resetCache();
    $units = [];
    foreach ($storage->loadMultiple() as $unit) {
      assert($unit instanceof Unit);
      $parent = $unit->get('parent')->entity;
      $above = $parent instanceof Unit ? $parent->get('external_id')->value : '-';
      $units[$unit->get('external_id')->value] = sprintf('%s (%s) under %s', $unit->label(), $unit->bundle(), $above);
    }
    ksort($units);
    return $units;
  }

  /**
   * Loads a position by external ID.
   */
  protected function position(string $external_id): Position {
    $positions = $this->container->get('entity_type.manager')->getStorage('intranet_position')->loadByProperties(['external_id' => $external_id]);
    $position = reset($positions);
    assert($position instanceof Position);
    return $position;
  }

}
