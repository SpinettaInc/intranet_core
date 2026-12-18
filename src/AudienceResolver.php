<?php

declare(strict_types=1);

namespace Drupal\intranet_core;

use Drupal\Component\Plugin\Exception\PluginException;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\intranet_core\Plugin\AudienceInterface;
use Drupal\user\UserInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Default implementation of AudienceResolverInterface.
 */
class AudienceResolver implements AudienceResolverInterface {

  use StringTranslationTrait;

  public function __construct(
    protected readonly AudienceManager $audienceManager,
    protected readonly Connection $database,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly OrganizationQuery $organizationQuery,
    #[Autowire(service: 'logger.channel.intranet_core')]
    protected readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function matches(AccountInterface $account, iterable $rules): bool {
    if (!$this->isActive($account)) {
      return FALSE;
    }
    foreach ($rules as $rule) {
      if ($this->plugin($rule)?->matches($account, $rule)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function cacheability(iterable $rules): CacheableMetadata {
    // Blocking an account takes it out of every audience.
    $cacheability = (new CacheableMetadata())->setCacheContexts(['user']);
    foreach ($rules as $rule) {
      $plugin = $this->plugin($rule);
      if ($plugin !== NULL) {
        $cacheability = $cacheability->merge($plugin->cacheability($rule));
      }
    }
    return $cacheability;
  }

  /**
   * {@inheritdoc}
   */
  public function recipients(iterable $rules, int $limit = 500, int $after = 0): array {
    if ($limit < 1) {
      return [];
    }
    $query = $this->database->select($this->organizationQuery->table('user'), 'u');
    $query->addField('u', 'uid');
    $query->condition('u.default_langcode', 1)
      ->condition('u.status', 1)
      ->condition('u.uid', max(0, $after), '>')
      ->orderBy('u.uid')
      ->range(0, $limit);

    $any = $query->orConditionGroup();
    $everyone = FALSE;
    $has_rules = FALSE;
    foreach ($rules as $rule) {
      $plugin = $this->plugin($rule);
      if ($plugin === NULL) {
        continue;
      }
      $subquery = $plugin->recipientQuery($rule);
      if ($subquery === NULL) {
        $everyone = TRUE;
        break;
      }
      $any->condition('u.uid', $subquery, 'IN');
      $has_rules = TRUE;
    }
    if (!$everyone) {
      if (!$has_rules) {
        return [];
      }
      $query->condition($any);
    }
    return array_map('intval', $query->execute()->fetchCol());
  }

  /**
   * {@inheritdoc}
   */
  public function summaries(iterable $rules): array {
    $summaries = [];
    foreach ($rules as $rule) {
      $summaries[] = $this->plugin($rule)?->summary($rule)
        ?? $this->t('An audience type that is no longer available');
    }
    return $summaries;
  }

  /**
   * Checks that an account is logged in and not blocked.
   */
  protected function isActive(AccountInterface $account): bool {
    if (!$account->isAuthenticated()) {
      return FALSE;
    }
    $user = $account instanceof UserInterface
      ? $account
      : $this->entityTypeManager->getStorage('user')->load($account->id());
    return $user instanceof UserInterface && $user->isActive();
  }

  /**
   * Gets the plugin for a rule, or NULL when it is not available.
   */
  protected function plugin(AudienceRule $rule): ?AudienceInterface {
    try {
      $plugin = $this->audienceManager->createInstance($rule->pluginId);
      return $plugin instanceof AudienceInterface ? $plugin : NULL;
    }
    catch (PluginException) {
      $this->logger->warning('Audience plugin %id is not available; rules using it match nobody.', ['%id' => $rule->pluginId]);
      return NULL;
    }
  }

}
