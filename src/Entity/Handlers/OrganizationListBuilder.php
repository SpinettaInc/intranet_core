<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity\Handlers;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityPublishedInterface;

/**
 * List builder shared by units, positions and assignments.
 */
class OrganizationListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  protected $limit = 50;

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    $header['label'] = $this->t('Name');
    if ($this->entityType->hasKey('bundle')) {
      $header['type'] = $this->t('Type');
    }
    $header['status'] = $this->t('Status');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    $row['label'] = $entity->hasLinkTemplate('canonical') ? $entity->toLink() : $entity->label();
    if ($this->entityType->hasKey('bundle') && $entity instanceof ContentEntityInterface) {
      $row['type'] = $entity->get($this->entityType->getKey('bundle'))->entity?->label() ?? $entity->bundle();
    }
    $row['status'] = $entity instanceof EntityPublishedInterface && !$entity->isPublished() ? $this->t('Inactive') : $this->t('Active');
    return $row + parent::buildRow($entity);
  }

}
