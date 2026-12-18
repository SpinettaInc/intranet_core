<?php

declare(strict_types=1);

namespace Drupal\intranet_directory\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\intranet_core\Entity\PositionInterface;
use Drupal\intranet_core\Entity\UnitInterface;
use Drupal\intranet_core\OrganizationCalendar;
use Drupal\intranet_core\OrganizationManagerInterface;
use Drupal\intranet_core\OrganizationTranslation;
use Drupal\intranet_directory\PositionListBuilder;
use Drupal\user\UserInterface;

/**
 * Hook implementations for Intranet Directory.
 */
final class IntranetDirectoryHooks {

  use StringTranslationTrait;

  public function __construct(
    private readonly OrganizationManagerInterface $organization,
    private readonly OrganizationCalendar $calendar,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityTypeBundleInfoInterface $bundleInfo,
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly PositionListBuilder $positionListBuilder,
    private readonly AccountInterface $currentUser,
    private readonly OrganizationTranslation $translation,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?array {
    if ($route_name !== 'help.page.intranet_directory') {
      return NULL;
    }
    return [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('Intranet Directory adds an organization chart at /organization, lists the positions of a unit on its page and shows the positions a person holds on their profile. The two lists are shown or hidden under "Manage display" of unit types and of user accounts.'),
    ];
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'intranet_directory_chart' => [
        'variables' => ['units' => [], 'positions_hidden' => FALSE],
      ],
      'intranet_directory_chart_unit' => [
        'variables' => ['name' => '', 'link' => NULL, 'positions' => [], 'children' => []],
      ],
      'intranet_directory_positions' => [
        'variables' => ['label' => '', 'positions' => []],
      ],
      'intranet_directory_profile_positions' => [
        'variables' => ['title' => '', 'positions' => []],
      ],
    ];
  }

  /**
   * Implements hook_entity_extra_field_info().
   */
  #[Hook('entity_extra_field_info')]
  public function entityExtraFieldInfo(): array {
    $extra['user']['user']['display']['intranet_positions'] = [
      'label' => $this->t('Positions'),
      'description' => $this->t('The positions the person holds and the unit of each.'),
      'weight' => 0,
    ];
    foreach (array_keys($this->bundleInfo->getBundleInfo('intranet_unit')) as $bundle) {
      $extra['intranet_unit'][$bundle]['display']['intranet_positions'] = [
        'label' => $this->t('Positions'),
        'description' => $this->t('The positions in the unit and who holds each of them.'),
        'weight' => 10,
      ];
    }
    return $extra;
  }

  /**
   * Implements hook_ENTITY_TYPE_view() for users.
   */
  #[Hook('user_view')]
  public function userView(array &$build, UserInterface $user, EntityViewDisplayInterface $display): void {
    if (!$display->getComponent('intranet_positions')) {
      return;
    }
    $cacheability = CacheableMetadata::createFromRenderArray($build)
      ->addCacheContexts(['user.permissions', 'languages:language_content'])
      ->addCacheTags(['intranet_position_list', 'intranet_unit_list'])
      ->addCacheableDependency($this->calendar->cacheability());

    $positions = [];
    if ($this->currentUser->hasPermission('view intranet organization')) {
      foreach ($this->organization->getAssignments((int) $user->id()) as $assignment) {
        $position = $assignment->getPosition();
        $unit = $position?->getUnit();
        if ($position === NULL || $unit === NULL) {
          continue;
        }
        // In the language of the page where that translation may be seen,
        // in another one otherwise.
        $position = $this->translation->visible($position, $cacheability);
        $unit = $this->translation->visible($unit, $cacheability);
        if ($position !== NULL && $unit !== NULL) {
          $positions[] = [
            'title' => $position->label(),
            'unit' => $unit->label(),
            'unit_url' => $unit->toUrl()->toString(),
            'acting' => $assignment->isActing(),
          ];
        }
      }
    }
    if ($positions !== []) {
      $build['intranet_positions'] = [
        '#theme' => 'intranet_directory_profile_positions',
        '#title' => $this->t('Positions'),
        '#positions' => $positions,
      ];
    }
    $cacheability->applyTo($build);
  }

  /**
   * Implements hook_ENTITY_TYPE_view() for organizational units.
   */
  #[Hook('intranet_unit_view')]
  public function unitView(array &$build, UnitInterface $unit, EntityViewDisplayInterface $display): void {
    if (!$display->getComponent('intranet_positions')) {
      return;
    }
    $cacheability = CacheableMetadata::createFromRenderArray($build)
      ->addCacheContexts(['user.permissions', 'languages:language_content'])
      ->addCacheTags(['intranet_position_list', 'intranet_unit_list']);

    $storage = $this->entityTypeManager->getStorage('intranet_position');
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('unit', $unit->id())
      ->sort('title')
      ->execute();
    $build['intranet_positions'] = $this->positionListBuilder->build(
      array_filter($storage->loadMultiple($ids), static fn ($position): bool => $position instanceof PositionInterface),
      $this->t('Positions in @unit', ['@unit' => $this->entityRepository->getTranslationFromContext($unit)->label()]),
      $cacheability,
    );
    $cacheability->applyTo($build);
  }

}
