<?php

declare(strict_types=1);

namespace Drupal\Tests\intranet_core\Kernel;

use Drupal\intranet_core\Entity\Assignment;
use Drupal\intranet_core\Entity\Position;
use Drupal\intranet_core\Entity\Unit;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\user\UserInterface;

/**
 * Base class for Intranet Core kernel tests.
 */
abstract class IntranetKernelTestBase extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'datetime',
    'intranet_core',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('intranet_unit');
    $this->installEntitySchema('intranet_position');
    $this->installEntitySchema('intranet_assignment');
    $this->installSchema('user', ['users_data']);
    $this->installSchema('intranet_core', ['intranet_unit_hierarchy']);
    $this->installConfig(['system', 'intranet_core']);
    // User 1 bypasses access checks, so keep it out of the way.
    $this->createUser();
  }

  /**
   * Creates a unit.
   */
  protected function createUnit(string $name, ?Unit $parent = NULL): Unit {
    $unit = Unit::create(['type' => 'department', 'name' => $name, 'parent' => $parent?->id()]);
    $unit->save();
    return $unit;
  }

  /**
   * Creates a position in a unit.
   */
  protected function createPosition(string $title, Unit $unit, ?Position $reports_to = NULL): Position {
    $position = Position::create(['title' => $title, 'unit' => $unit->id(), 'reports_to' => $reports_to?->id()]);
    $position->save();
    return $position;
  }

  /**
   * Assigns a person to a position.
   */
  protected function assign(UserInterface $user, Position $position, array $values = []): Assignment {
    $assignment = Assignment::create(['uid' => $user->id(), 'position' => $position->id()] + $values);
    $assignment->save();
    return $assignment;
  }

}
