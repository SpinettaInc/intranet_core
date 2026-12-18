<?php

declare(strict_types=1);

namespace Drupal\intranet_core;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Picks the translation of a unit or position that a person may see.
 *
 * With Content Translation a translation can be unpublished on its own. The
 * one for the current language is used when the person may view it, another
 * one that they may view otherwise. Entity access decides, so this works the
 * same without that module.
 *
 * @internal
 *   Used by this module and its submodules. Other modules should check
 *   access on the translation they show.
 */
class OrganizationTranslation {

  public function __construct(
    protected readonly EntityRepositoryInterface $entityRepository,
  ) {}

  /**
   * Gets the translation to show to an account.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity, in any language.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface|null $cacheability
   *   Collects what the answer depends on, also when it is "none".
   * @param \Drupal\Core\Session\AccountInterface|null $account
   *   The account, or NULL for the current user.
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface|null
   *   The translation, or NULL when the account may view none of them.
   */
  public function visible(ContentEntityInterface $entity, ?RefinableCacheableDependencyInterface $cacheability = NULL, ?AccountInterface $account = NULL): ?ContentEntityInterface {
    $cacheability?->addCacheableDependency($entity)->addCacheContexts(['languages:language_content']);
    $preferred = $this->entityRepository->getTranslationFromContext($entity);
    $candidates = [$preferred->language()->getId() => $preferred];
    foreach (array_keys($entity->getTranslationLanguages()) as $langcode) {
      $candidates += [$langcode => $entity->getTranslation($langcode)];
    }
    foreach ($candidates as $candidate) {
      $access = $candidate->access('view', $account, TRUE);
      $cacheability?->addCacheableDependency($access);
      if ($access->isAllowed()) {
        return $candidate;
      }
    }
    return NULL;
  }

}
