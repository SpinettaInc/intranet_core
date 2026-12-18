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
use Drupal\user\RoleInterface;

/**
 * Everyone who has a role.
 */
#[IntranetAudience(
  id: 'role',
  label: new TranslatableMarkup('Role'),
  weight: 10,
)]
class Role extends AudienceBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected Connection $database,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected OrganizationQuery $organizationQuery,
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
    $options = [];
    foreach ($this->entityTypeManager->getStorage('user_role')->loadMultiple() as $role) {
      if (!$this->isBuiltIn((string) $role->id())) {
        $options[$role->id()] = $role->label();
      }
    }
    return [
      '#type' => 'select',
      '#title' => $this->t('Role'),
      '#options' => $options,
      '#empty_option' => $this->t('- Select -'),
      '#default_value' => $target_id,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function targetExists(AudienceRule $rule): bool {
    // "Everyone" has its own kind of audience, and anonymous visitors are
    // never in one.
    return $rule->targetId !== NULL
      && !$this->isBuiltIn($rule->targetId)
      && $this->entityTypeManager->getStorage('user_role')->load($rule->targetId) !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function matches(AccountInterface $account, AudienceRule $rule): bool {
    return $rule->targetId !== NULL
      && !$this->isBuiltIn($rule->targetId)
      && in_array($rule->targetId, $account->getRoles(TRUE), TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function recipientQuery(AudienceRule $rule): ?SelectInterface {
    [$table, $column] = $this->organizationQuery->fieldTable('user', 'roles', 'target_id');
    $query = $this->database->select($table, 'r');
    $query->addField('r', 'entity_id', 'uid');
    // The built-in roles are not stored per user, so they match no rows.
    $query->condition('r.' . $column, (string) $rule->targetId);
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function summary(AudienceRule $rule): string|\Stringable {
    $role = $rule->targetId === NULL ? NULL : $this->entityTypeManager->getStorage('user_role')->load($rule->targetId);
    return $role === NULL
      ? $this->t('A role that no longer exists')
      : $this->t('Role: @role', ['@role' => $role->label()]);
  }

  /**
   * {@inheritdoc}
   */
  public function cacheability(AudienceRule $rule): CacheableMetadata {
    return (new CacheableMetadata())
      ->setCacheContexts(['user.roles'])
      ->setCacheTags(['config:user_role_list']);
  }

  /**
   * Checks whether a role is one of the two that every site has.
   */
  protected function isBuiltIn(string $role_id): bool {
    return in_array($role_id, [RoleInterface::ANONYMOUS_ID, RoleInterface::AUTHENTICATED_ID], TRUE);
  }

}
