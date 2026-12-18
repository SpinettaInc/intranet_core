<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\IntranetAudience;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\intranet_core\Attribute\IntranetAudience;
use Drupal\intranet_core\AudienceRule;
use Drupal\intranet_core\Entity\UnitInterface;
use Drupal\intranet_core\OrganizationCalendar;
use Drupal\intranet_core\OrganizationManagerInterface;
use Drupal\intranet_core\OrganizationQuery;
use Drupal\intranet_core\OrganizationTranslation;
use Drupal\intranet_core\Plugin\AudienceBase;
use Drupal\intranet_core\UnitHierarchyInterface;

/**
 * Everyone who holds a position in a unit, optionally with the units below.
 *
 * Only what is in force counts: an inactive unit is nobody's audience, and
 * neither is anything below it.
 */
#[IntranetAudience(
  id: 'unit',
  label: new TranslatableMarkup('Organizational unit'),
  weight: 0,
)]
class Unit extends AudienceBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected Connection $database,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityRepositoryInterface $entityRepository,
    protected OrganizationManagerInterface $organization,
    protected OrganizationQuery $organizationQuery,
    protected OrganizationCalendar $calendar,
    protected AccountInterface $currentUser,
    protected OrganizationTranslation $translation,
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
      '#title' => $this->t('Unit'),
      '#target_type' => 'intranet_unit',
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
    $unit = $this->load($rule->targetId);
    if ($unit === NULL || $this->currentUser->hasPermission('administer intranet organization')) {
      return TRUE;
    }
    // By the rule that decides which units can be chosen, and not by entity
    // access, which other modules can widen: a unit that is offered for
    // editing has to be one the autocomplete accepts.
    return $this->currentUser->hasPermission('view intranet organization')
      && $this->organizationQuery->isUnitActive((int) $unit->id())
      && $this->translation->visible($unit) !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function supportsDescendants(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function matches(AccountInterface $account, AudienceRule $rule): bool {
    if (!$this->isUnitId($rule->targetId) || !$this->organizationQuery->isUnitActive((int) $rule->targetId)) {
      return FALSE;
    }
    // A person is in "Finance and everything below" when Finance is one of
    // their own units or sits above one of them.
    $unit_ids = $this->organization->getUnitIds((int) $account->id(), $rule->includeDescendants);
    return in_array((int) $rule->targetId, $unit_ids, TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function recipientQuery(AudienceRule $rule): ?SelectInterface {
    $query = $this->database->select($this->organizationQuery->table('intranet_assignment'), 'a');
    $query->addField('a', 'uid');
    if (!$this->isUnitId($rule->targetId) || !$this->organizationQuery->isUnitActive((int) $rule->targetId)) {
      return $query->alwaysFalse();
    }
    $query->join($this->organizationQuery->table('intranet_position'), 'p', '[p].[id] = [a].[position] AND [p].[default_langcode] = 1');
    // Assignments in force are in active positions of active units only, so
    // nothing below an inactive unit comes back.
    $query->condition('a.id', $this->organizationQuery->activeAssignments(), 'IN');
    if ($rule->includeDescendants) {
      $query->join(UnitHierarchyInterface::TABLE, 'h', '[h].[descendant] = [p].[unit]');
      $query->condition('h.ancestor', (int) $rule->targetId);
    }
    else {
      $query->condition('p.unit', (int) $rule->targetId);
    }
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function summary(AudienceRule $rule): string|\Stringable {
    $unit = $this->load($rule->targetId);
    $unit = $unit === NULL ? NULL : $this->translation->visible($unit);
    // The same words whether the unit is gone or hidden, so the summary does
    // not tell which unit IDs exist.
    if ($unit === NULL) {
      return $rule->includeDescendants
        ? $this->t('A unit that is not available to you, and the units below it')
        : $this->t('A unit that is not available to you');
    }
    $arguments = ['@unit' => $unit->label()];
    return $rule->includeDescendants
      ? $this->t('Unit: @unit and the units below it', $arguments)
      : $this->t('Unit: @unit', $arguments);
  }

  /**
   * {@inheritdoc}
   */
  public function cacheability(AudienceRule $rule): CacheableMetadata {
    // Membership changes when assignments, positions, units or accounts
    // change, and when an assignment starts or ends by date.
    return (new CacheableMetadata())
      ->setCacheContexts(['user', 'languages:language_content'])
      ->setCacheTags(['intranet_position_list', 'intranet_unit_list', 'user_list'])
      ->merge($this->calendar->cacheability());
  }

  /**
   * Loads the unit a target ID points at.
   */
  protected function load(?string $target_id): ?UnitInterface {
    if (!$this->isUnitId($target_id)) {
      return NULL;
    }
    $unit = $this->entityTypeManager->getStorage('intranet_unit')->load($target_id);
    return $unit instanceof UnitInterface ? $unit : NULL;
  }

  /**
   * Checks that a target has the form of a unit ID.
   */
  protected function isUnitId(?string $target_id): bool {
    return $target_id !== NULL && ctype_digit($target_id);
  }

}
