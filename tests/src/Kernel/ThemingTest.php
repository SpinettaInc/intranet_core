<?php

declare(strict_types=1);

namespace Drupal\Tests\intranet_core\Kernel;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\intranet_core\Entity\UnitInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that every entity takes fields and is rendered through a template.
 */
#[Group('intranet_core')]
#[RunTestsInSeparateProcesses]
final class ThemingTest extends IntranetKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['text'];

  /**
   * Tests fields, view modes, templates and template suggestions.
   */
  public function testFieldsAndTemplates(): void {
    $unit = $this->createUnit('Finance');
    $position = $this->createPosition('Clerk', $unit);
    $assignment = $this->assign($this->createUser([], 'anna'), $position);
    $entities = [
      'intranet_unit' => $unit,
      'intranet_position' => $position,
      'intranet_assignment' => $assignment,
    ];
    $entity_type_manager = $this->container->get('entity_type.manager');
    $renderer = $this->container->get('renderer');
    $this->setCurrentUser($this->createUser(['administer intranet organization']));

    foreach ($entities as $entity_type_id => $entity) {
      // A field can be added to each of the three.
      FieldStorageConfig::create([
        'field_name' => 'field_note',
        'entity_type' => $entity_type_id,
        'type' => 'string',
      ])->save();
      FieldConfig::create([
        'field_name' => 'field_note',
        'entity_type' => $entity_type_id,
        'bundle' => $entity->bundle(),
        'label' => 'Note',
      ])->save();
      EntityViewDisplay::create([
        'targetEntityType' => $entity_type_id,
        'bundle' => $entity->bundle(),
        'mode' => 'default',
        'status' => TRUE,
      ])->setComponent('field_note')->save();
      $entity = $entity_type_manager->getStorage($entity_type_id)->load($entity->id());
      assert($entity instanceof ContentEntityInterface);
      $entity->set('field_note', 'Second floor')->save();

      // It is rendered through the template of its entity type.
      $build = $entity_type_manager->getViewBuilder($entity_type_id)->view($entity, 'teaser');
      self::assertSame($entity_type_id, $build['#theme']);
      $html = (string) $renderer->renderRoot($build);
      $class = strtr($entity_type_id, '_', '-');
      self::assertStringContainsString('class="' . $class . ' ' . $class . '--teaser"', $html);
      self::assertStringContainsString('Second floor', $html);

      // Themes can target the view mode, the bundle and the single entity.
      $suggestions = $this->container->get('module_handler')->invokeAll(
        'theme_suggestions_' . $entity_type_id,
        [['elements' => ['#' . $entity_type_id => $entity, '#view_mode' => 'teaser']]],
      );
      self::assertSame($entity_type_id . '__teaser', $suggestions[0]);
      self::assertSame($entity_type_id . '__' . $entity->id() . '__teaser', end($suggestions));
    }
    self::assertContains('intranet_unit__department__teaser', $this->container->get('module_handler')->invokeAll(
      'theme_suggestions_intranet_unit',
      [['elements' => ['#intranet_unit' => $unit, '#view_mode' => 'teaser']]],
    ));

    // An inactive unit says so, for themes that grey it out.
    $unit = $entity_type_manager->getStorage('intranet_unit')->load($unit->id());
    assert($unit instanceof UnitInterface);
    $unit->setUnpublished()->save();
    $build = $entity_type_manager->getViewBuilder('intranet_unit')->view($unit);
    self::assertStringContainsString('intranet-unit--inactive', (string) $renderer->renderRoot($build));
  }

}
