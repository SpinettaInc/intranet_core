<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\intranet_core\AudienceRule;

/**
 * Interface for audience plugins.
 *
 * A plugin has to answer the same question two ways: for one account
 * ("is this person in the audience?") and as a query ("who is in the
 * audience?"). The query form is what keeps notifications and reports from
 * loading every user. Both answers must agree.
 *
 * The caller has already left out anonymous and blocked accounts, so a
 * plugin does not have to check for them.
 *
 * @see \Drupal\intranet_core\Attribute\IntranetAudience
 * @see \Drupal\intranet_core\Plugin\AudienceBase
 * @see \Drupal\intranet_core\AudienceResolverInterface
 * @see plugin_api
 */
interface AudienceInterface extends PluginInspectionInterface {

  /**
   * Gets the label of this kind of audience.
   */
  public function label(): string|\Stringable;

  /**
   * Whether a rule of this kind has to point at something.
   */
  public function requiresTarget(): bool;

  /**
   * Builds the form element used to pick the target.
   *
   * @param string|null $target_id
   *   The currently stored target, if any.
   *
   * @return array|null
   *   A form element whose submitted value is the target ID, or NULL when
   *   this kind of audience needs no target.
   */
  public function targetElement(?string $target_id): ?array;

  /**
   * Whether the target of a rule exists and can be used as an audience.
   */
  public function targetExists(AudienceRule $rule): bool;

  /**
   * Whether the current user may know what a rule points at.
   *
   * A rule that fails this is shown without its target and cannot be changed
   * by that user.
   */
  public function targetAccess(AudienceRule $rule): bool;

  /**
   * Whether the target is hierarchical, so "and everything below" applies.
   */
  public function supportsDescendants(): bool;

  /**
   * Checks whether an account is in the audience described by a rule.
   */
  public function matches(AccountInterface $account, AudienceRule $rule): bool;

  /**
   * Builds a query for the user IDs in the audience described by a rule.
   *
   * @return \Drupal\Core\Database\Query\SelectInterface|null
   *   A select query returning a single uid column, or NULL when the rule
   *   covers every active account. Values go in conditions, never in the
   *   arguments of a join, because several of these queries are combined
   *   into one statement.
   */
  public function recipientQuery(AudienceRule $rule): ?SelectInterface;

  /**
   * Describes a rule in plain words, for example "Unit: Finance".
   *
   * @return string|\Stringable
   *   Translatable markup, or a plain string that the caller escapes. The
   *   target is named only when the current user may see it.
   */
  public function summary(AudienceRule $rule): string|\Stringable;

  /**
   * Gets what the result of matches() and of summary() depends on.
   */
  public function cacheability(AudienceRule $rule): CacheableMetadata;

}
