<?php

declare(strict_types=1);

namespace Drupal\intranet_core;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Session\AccountInterface;

/**
 * Evaluates lists of audience rules.
 *
 * Rules in a list are alternatives: a person is in the audience when any one
 * rule matches. Everything fails closed:
 * - an empty list matches nobody; callers decide what "no audience set"
 *   means for them;
 * - a rule whose plugin is missing matches nobody, so content never becomes
 *   visible because a module was uninstalled;
 * - anonymous visitors and blocked accounts are never in an audience.
 *
 * matches() and recipients() give the same answer for the same rules.
 */
interface AudienceResolverInterface {

  /**
   * Checks whether an account is in the audience.
   *
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account.
   * @param iterable<\Drupal\intranet_core\AudienceRule> $rules
   *   The rules.
   */
  public function matches(AccountInterface $account, iterable $rules): bool;

  /**
   * Gets what the result of matches() and of summaries() depends on.
   *
   * @param iterable<\Drupal\intranet_core\AudienceRule> $rules
   *   The rules.
   */
  public function cacheability(iterable $rules): CacheableMetadata;

  /**
   * Gets one page of the people in the audience.
   *
   * Call repeatedly, passing the last returned ID as $after, until the
   * result is empty.
   *
   * @param iterable<\Drupal\intranet_core\AudienceRule> $rules
   *   The rules.
   * @param int $limit
   *   The page size.
   * @param int $after
   *   Return user IDs greater than this one.
   *
   * @return int[]
   *   User IDs in ascending order, without duplicates.
   */
  public function recipients(iterable $rules, int $limit = 500, int $after = 0): array;

  /**
   * Describes each rule in plain words.
   *
   * @param iterable<\Drupal\intranet_core\AudienceRule> $rules
   *   The rules.
   *
   * @return array<int, string|\Stringable>
   *   One line per rule: translatable markup, or a plain string that the
   *   caller has to escape.
   */
  public function summaries(iterable $rules): array;

}
