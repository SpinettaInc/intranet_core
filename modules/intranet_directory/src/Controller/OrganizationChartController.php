<?php

declare(strict_types=1);

namespace Drupal\intranet_directory\Controller;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\intranet_core\Entity\PositionInterface;
use Drupal\intranet_core\Entity\UnitInterface;
use Drupal\intranet_core\OrganizationTranslation;
use Drupal\intranet_directory\PositionListBuilder;

/**
 * Shows the organization as a nested list of units, positions and people.
 *
 * The chart is plain nested lists so it works with a keyboard, a screen
 * reader and any theme. Every unit the visitor may see is on the page. The
 * positions and their holders are left out once there are more of them than
 * POSITION_LIMIT; each unit then links to its own page, which lists them.
 */
final class OrganizationChartController extends ControllerBase {

  use AutowireTrait;

  /**
   * The number of positions up to which the chart shows them.
   */
  public const POSITION_LIMIT = 300;

  public function __construct(
    private readonly PositionListBuilder $positionListBuilder,
    private readonly OrganizationTranslation $translation,
  ) {}

  /**
   * Builds the chart.
   */
  public function chart(): array {
    $cacheability = (new CacheableMetadata())
      ->setCacheContexts(['user.permissions', 'languages:language_content'])
      ->setCacheTags(['intranet_unit_list', 'intranet_position_list']);

    // Access checked queries return only what is in force for this visitor.
    $children = [];
    $unit_storage = $this->entityTypeManager()->getStorage('intranet_unit');
    $ids = $unit_storage->getQuery()->accessCheck(TRUE)->sort('weight')->sort('name')->execute();
    foreach ($unit_storage->loadMultiple($ids) as $unit) {
      assert($unit instanceof UnitInterface);
      $children[$unit->getParentId() ?? 0][] = $unit;
    }

    $positions = [];
    $position_storage = $this->entityTypeManager()->getStorage('intranet_position');
    $count = (int) $position_storage->getQuery()->accessCheck(TRUE)->count()->execute();
    $show_positions = $count <= self::POSITION_LIMIT;
    if ($show_positions) {
      $ids = $position_storage->getQuery()->accessCheck(TRUE)->sort('title')->execute();
      foreach ($position_storage->loadMultiple($ids) as $position) {
        assert($position instanceof PositionInterface);
        $positions[(int) $position->get('unit')->target_id][] = $position;
      }
    }

    $build = [
      '#theme' => 'intranet_directory_chart',
      '#units' => $this->buildUnits($children, $positions, 0, $cacheability),
      '#positions_hidden' => !$show_positions,
    ];
    $cacheability->applyTo($build);
    return $build;
  }

  /**
   * Builds the units under a parent.
   *
   * @param array<int, \Drupal\intranet_core\Entity\UnitInterface[]> $children
   *   Units keyed by parent ID, 0 for top level units.
   * @param array<int, \Drupal\intranet_core\Entity\PositionInterface[]> $positions
   *   Positions keyed by unit ID.
   * @param int $parent_id
   *   The parent unit ID, or 0 for the top level.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Collects what the result depends on.
   *
   * @return array
   *   One render array per unit.
   */
  private function buildUnits(array $children, array $positions, int $parent_id, CacheableMetadata $cacheability): array {
    $items = [];
    foreach ($children[$parent_id] ?? [] as $unit) {
      // A unit of which this person may see no translation is left out,
      // with what is below it.
      $unit = $this->translation->visible($unit, $cacheability);
      if ($unit === NULL) {
        continue;
      }
      $name = $unit->label();
      $items[] = [
        '#theme' => 'intranet_directory_chart_unit',
        '#name' => $name,
        '#link' => $unit->toLink()->toRenderable(),
        '#positions' => $this->positionListBuilder->build(
          $positions[(int) $unit->id()] ?? [],
          $this->t('Positions in @unit', ['@unit' => $name]),
          $cacheability,
        ),
        '#children' => $this->buildUnits($children, $positions, (int) $unit->id(), $cacheability),
      ];
    }
    return $items;
  }

}
