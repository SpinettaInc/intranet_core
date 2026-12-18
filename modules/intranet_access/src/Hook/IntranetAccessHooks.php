<?php

declare(strict_types=1);

namespace Drupal\intranet_access\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\field\FieldConfigInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\intranet_access\AudienceGrants;
use Drupal\intranet_core\AudienceResolverInterface;
use Drupal\node\NodeInterface;

/**
 * Hook implementations for Intranet Access.
 */
class IntranetAccessHooks {

  use StringTranslationTrait;

  /**
   * Grants held by people in an audience.
   */
  public const REALM = 'intranet_access';

  /**
   * Grants held by the author of restricted content.
   */
  public const REALM_AUTHOR = 'intranet_access_author';

  /**
   * Grants held by people who see content whatever its audience.
   */
  public const REALM_BYPASS = 'intranet_access_bypass';

  public function __construct(
    protected readonly AudienceGrants $grants,
    protected readonly AudienceResolverInterface $resolver,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name): ?string {
    if ($route_name !== 'help.page.intranet_access') {
      return NULL;
    }
    return '<p>' . $this->t('Add an Audience field to a content type. Content with an audience can only be opened, and only shows up in lists, search results and feeds, for the people in that audience, its author and people with the permission to view content whatever its audience. Content with no audience is not affected. Files are protected when they are stored in the private file system.') . '</p>';
  }

  /**
   * Implements hook_node_access_records().
   */
  #[Hook('node_access_records')]
  public function nodeAccessRecords(NodeInterface $node): array {
    $records = [];
    // Unpublished content is left to core, like in any other module.
    foreach ($node->getTranslationLanguages() as $langcode => $language) {
      $translation = $node->getTranslation($langcode);
      $rules = $this->grants->rules($translation);
      if ($rules === [] || !$translation->isPublished()) {
        if ($rules === [] && $translation->isPublished()) {
          // Core only adds its "everyone" record when no module returns
          // one, so an unrestricted translation of restricted content has
          // to get it here.
          $records[] = $this->record('all', 0, $langcode);
        }
        continue;
      }
      foreach ($this->grants->ids($rules) as $id) {
        $records[] = $this->record(self::REALM, $id, $langcode);
      }
      $records[] = $this->record(self::REALM_AUTHOR, (int) $translation->getOwnerId(), $langcode);
      $records[] = $this->record(self::REALM_BYPASS, 1, $langcode);
    }
    // Nothing restricted: say nothing, and core does what it always does.
    $restricted = array_filter($records, static fn (array $record): bool => $record['realm'] !== 'all');
    return $restricted === [] ? [] : $records;
  }

  /**
   * Implements hook_node_grants().
   */
  #[Hook('node_grants')]
  public function nodeGrants(AccountInterface $account, string $operation): array {
    if ($operation !== 'view') {
      return [];
    }
    $grants = [];
    $ids = $this->grants->matching($account);
    if ($ids !== []) {
      $grants[self::REALM] = $ids;
    }
    if ($account->isAuthenticated()) {
      $grants[self::REALM_AUTHOR] = [(int) $account->id()];
    }
    if ($account->hasPermission('bypass intranet audience restrictions')) {
      $grants[self::REALM_BYPASS] = [1];
    }
    return $grants;
  }

  /**
   * Implements hook_ENTITY_TYPE_access() for nodes.
   *
   * Lists are covered by the grants. This covers content that is opened,
   * edited or deleted directly, including unpublished content.
   */
  #[Hook('node_access')]
  public function nodeAccess(NodeInterface $node, string $operation, AccountInterface $account): AccessResultInterface {
    $rules = $this->grants->rules($node);
    $result = AccessResult::neutral()->addCacheableDependency($node);
    if ($rules === []) {
      return $result;
    }
    $result->addCacheContexts(['user'])->addCacheableDependency($this->resolver->cacheability($rules));
    if ($account->hasPermission('bypass intranet audience restrictions')
      || ($account->isAuthenticated() && (int) $node->getOwnerId() === (int) $account->id())
      || $this->resolver->matches($account, $rules)) {
      return $result;
    }
    return AccessResult::forbidden('The content is limited to an audience.')
      ->addCacheableDependency($result);
  }

  /**
   * Implements hook_ENTITY_TYPE_insert() for field_config.
   */
  #[Hook('field_config_insert')]
  #[Hook('field_config_delete')]
  public function fieldConfigChange(FieldConfigInterface $field): void {
    // Content of this type has to be looked at again.
    if ($field->getTargetEntityTypeId() === 'node' && $field->getType() === 'intranet_audience' && !$field->isSyncing()) {
      node_access_needs_rebuild(TRUE);
    }
  }

  /**
   * Builds a view-only grant record.
   *
   * @return array<string, int|string>
   *   The record.
   */
  protected function record(string $realm, int $gid, string $langcode): array {
    return [
      'realm' => $realm,
      'gid' => $gid,
      'grant_view' => 1,
      'grant_update' => 0,
      'grant_delete' => 0,
      'langcode' => $langcode,
    ];
  }

}
