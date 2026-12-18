<?php

declare(strict_types=1);

namespace Drupal\intranet_access;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\intranet_core\AudienceResolverInterface;
use Drupal\intranet_core\AudienceRule;
use Drupal\intranet_core\OrganizationCalendar;
use Drupal\intranet_core\Plugin\Field\FieldType\AudienceItemList;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Translates audiences into the numbers that node grants work with.
 *
 * Every distinct rule in use on content gets a number. A piece of content
 * lists the numbers of its rules, and a person holds the numbers of the
 * rules they match. Who matches is worked out when it is asked, so a change
 * in the organization takes effect without saving the content again.
 */
class AudienceGrants {

  /**
   * The table of rules in use.
   */
  public const TABLE = 'intranet_access_rule';

  /**
   * The cache tag of the list of rules in use.
   */
  public const CACHE_TAG = 'intranet_access_rules';

  public function __construct(
    protected readonly Connection $database,
    protected readonly AudienceResolverInterface $resolver,
    protected readonly OrganizationCalendar $calendar,
    #[Autowire(service: 'cache.default')]
    protected readonly CacheBackendInterface $cache,
  ) {}

  /**
   * Gets the audience rules set on an entity, from all its audience fields.
   *
   * @return \Drupal\intranet_core\AudienceRule[]
   *   The rules. Empty when the entity is not restricted.
   */
  public function rules(FieldableEntityInterface $entity): array {
    $rules = [];
    foreach ($entity->getFields(FALSE) as $items) {
      if ($items instanceof AudienceItemList) {
        array_push($rules, ...$items->rules());
      }
    }
    return $rules;
  }

  /**
   * Gets the numbers of some rules, giving new rules a number.
   *
   * @param \Drupal\intranet_core\AudienceRule[] $rules
   *   The rules.
   *
   * @return int[]
   *   The rule numbers.
   */
  public function ids(array $rules): array {
    $ids = [];
    $added = FALSE;
    foreach ($rules as $rule) {
      $id = $this->find($rule);
      if ($id === NULL) {
        try {
          $this->database->insert(self::TABLE)->fields($this->row($rule))->execute();
          $added = TRUE;
        }
        catch (IntegrityConstraintViolationException) {
          // Another request added the same rule a moment ago.
        }
        $id = $this->find($rule);
      }
      if ($id !== NULL) {
        $ids[$id] = $id;
      }
    }
    if ($added) {
      Cache::invalidateTags([self::CACHE_TAG]);
    }
    return array_values($ids);
  }

  /**
   * Gets the numbers of the rules in use that an account matches.
   *
   * @return int[]
   *   The rule numbers. Empty for anonymous visitors and blocked accounts.
   */
  public function matching(AccountInterface $account): array {
    if ($account->isAnonymous()) {
      return [];
    }
    // The date is part of the key because assignments start and end by date.
    $cid = 'intranet_access:' . $account->id() . ':' . $this->calendar->today();
    $cached = $this->cache->get($cid);
    if ($cached !== FALSE) {
      return $cached->data;
    }
    $rules = [];
    foreach ($this->database->select(self::TABLE, 'r')->fields('r')->execute() as $row) {
      $rules[(int) $row->rid] = new AudienceRule($row->plugin, $row->target_id === '' ? NULL : $row->target_id, (bool) $row->descendants);
    }
    $ids = [];
    foreach ($rules as $id => $rule) {
      if ($this->resolver->matches($account, [$rule])) {
        $ids[] = $id;
      }
    }
    $tags = Cache::mergeTags(
      $this->resolver->cacheability($rules)->getCacheTags(),
      [self::CACHE_TAG, 'user:' . $account->id()],
    );
    $this->cache->set($cid, $ids, time() + $this->calendar->secondsUntilTomorrow(), $tags);
    return $ids;
  }

  /**
   * Finds the number of a rule.
   */
  protected function find(AudienceRule $rule): ?int {
    $query = $this->database->select(self::TABLE, 'r')->fields('r', ['rid']);
    foreach ($this->row($rule) as $field => $value) {
      $query->condition('r.' . $field, $value);
    }
    $id = $query->execute()->fetchField();
    return $id === FALSE ? NULL : (int) $id;
  }

  /**
   * Gets a rule as a table row.
   *
   * @return array{plugin: string, target_id: string, descendants: int}
   *   The row.
   */
  protected function row(AudienceRule $rule): array {
    return [
      'plugin' => $rule->pluginId,
      'target_id' => (string) $rule->targetId,
      'descendants' => (int) $rule->includeDescendants,
    ];
  }

}
