<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\EntityReferenceSelection;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\Plugin\EntityReferenceSelection\DefaultSelection;
use Drupal\intranet_core\OrganizationTranslation;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Base class for choosing units, positions and assignments.
 *
 * What can be chosen is what the person may view, which the access check on
 * the query takes care of. The name offered is that of a translation the
 * person may view, and never that of one that is unpublished on its own.
 */
abstract class OrganizationSelectionBase extends DefaultSelection {

  /**
   * Picks the translation to show.
   */
  protected OrganizationTranslation $translation;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->translation = $container->get(OrganizationTranslation::class);
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getReferenceableEntities($match = NULL, $match_operator = 'CONTAINS', $limit = 0) {
    $query = $this->buildEntityQuery($match, $match_operator);
    if ($limit > 0) {
      $query->range(0, $limit);
    }
    $ids = $query->execute();
    if (empty($ids)) {
      return [];
    }
    $options = [];
    $storage = $this->entityTypeManager->getStorage($this->getConfiguration()['target_type']);
    foreach ($storage->loadMultiple($ids) as $id => $entity) {
      $visible = $entity instanceof ContentEntityInterface ? $this->translation->visible($entity) : NULL;
      if ($visible !== NULL && $this->matches((string) $visible->label(), $match, $match_operator)) {
        $options[$entity->bundle()][$id] = Html::escape((string) $visible->label());
      }
    }
    return $options;
  }

  /**
   * Checks the text that was searched for against what will be shown.
   *
   * The query also finds an entity by a translation the person may not see.
   * Offering it under another name would confirm the hidden one.
   */
  protected function matches(string $label, ?string $match, string $match_operator): bool {
    if ($match === NULL || $match === '') {
      return TRUE;
    }
    $label = mb_strtolower($label);
    $match = mb_strtolower($match);
    return match ($match_operator) {
      'STARTS_WITH' => str_starts_with($label, $match),
      'ENDS_WITH' => str_ends_with($label, $match),
      '=' => $label === $match,
      default => str_contains($label, $match),
    };
  }

}
