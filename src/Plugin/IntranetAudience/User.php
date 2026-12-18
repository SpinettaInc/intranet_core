<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\IntranetAudience;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\intranet_core\Attribute\IntranetAudience;
use Drupal\intranet_core\AudienceRule;
use Drupal\intranet_core\OrganizationQuery;
use Drupal\intranet_core\Plugin\AudienceBase;
use Drupal\user\UserInterface;

/**
 * One named person.
 */
#[IntranetAudience(
  id: 'user',
  label: new TranslatableMarkup('Person'),
  weight: 20,
)]
class User extends AudienceBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected Connection $database,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected OrganizationQuery $organizationQuery,
    protected AccountInterface $currentUser,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public function requiresTarget(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function targetElement(?string $target_id): ?array {
    return [
      '#type' => 'entity_autocomplete',
      '#title' => $this->t('Person'),
      '#target_type' => 'user',
      '#selection_settings' => ['include_anonymous' => FALSE],
      '#default_value' => $this->load($target_id),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function targetExists(AudienceRule $rule): bool {
    return $this->load($rule->targetId) !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function targetAccess(AudienceRule $rule): bool {
    $user = $this->load($rule->targetId);
    if ($user === NULL) {
      return TRUE;
    }
    // A blocked account cannot be chosen by people who do not administer
    // users, so a rule that names one is kept as it is for them.
    return $user->access('view label')
      && ($user->isActive() || $this->currentUser->hasPermission('administer users'));
  }

  /**
   * {@inheritdoc}
   */
  public function matches(AccountInterface $account, AudienceRule $rule): bool {
    return $this->isUserId($rule->targetId) && (int) $rule->targetId === (int) $account->id();
  }

  /**
   * {@inheritdoc}
   */
  public function recipientQuery(AudienceRule $rule): ?SelectInterface {
    $query = $this->database->select($this->organizationQuery->table('user'), 'pu');
    $query->addField('pu', 'uid');
    $query->condition('pu.default_langcode', 1);
    $query->condition('pu.uid', $this->isUserId($rule->targetId) ? (int) $rule->targetId : 0);
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function summary(AudienceRule $rule): string|\Stringable {
    $user = $this->load($rule->targetId);
    // The same words whether the person is gone or hidden, so the summary
    // does not tell which user IDs exist.
    return $user !== NULL && $this->targetAccess($rule)
      ? $this->t('Person: @name', ['@name' => $user->getDisplayName()])
      : $this->t('A person who is not available to you');
  }

  /**
   * {@inheritdoc}
   */
  public function cacheability(AudienceRule $rule): CacheableMetadata {
    $cacheability = (new CacheableMetadata())->setCacheContexts(['user', 'user.permissions']);
    $user = $this->load($rule->targetId);
    return $user === NULL
      ? $cacheability->addCacheTags(['user_list'])
      : $cacheability->addCacheableDependency($user);
  }

  /**
   * Loads the user a target ID points at.
   */
  protected function load(?string $target_id): ?UserInterface {
    if (!$this->isUserId($target_id)) {
      return NULL;
    }
    $user = $this->entityTypeManager->getStorage('user')->load($target_id);
    return $user instanceof UserInterface ? $user : NULL;
  }

  /**
   * Checks that a target is the ID of a real account, not the anonymous one.
   */
  protected function isUserId(?string $target_id): bool {
    return $target_id !== NULL && ctype_digit($target_id) && (int) $target_id > 0;
  }

}
