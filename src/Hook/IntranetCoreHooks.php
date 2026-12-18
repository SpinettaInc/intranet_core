<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Hook;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\RevisionLogInterface;
use Drupal\Core\Entity\RevisionableStorageInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\intranet_core\Entity\PositionInterface;
use Drupal\intranet_core\OrganizationCalendar;
use Drupal\intranet_core\OrganizationQuery;
use Drupal\intranet_core\UnitHierarchyInterface;
use Drupal\user\UserInterface;
use Drupal\views\Plugin\views\query\QueryPluginBase;
use Drupal\views\Plugin\views\query\Sql;
use Drupal\views\ViewExecutable;

/**
 * Hook implementations for Intranet Core.
 */
final class IntranetCoreHooks {

  use StringTranslationTrait;

  /**
   * The state key that remembers the date cron last saw.
   */
  public const STATE_DATE = 'intranet_core.assignments_date';

  /**
   * The entity types of the organization.
   */
  private const ENTITY_TYPES = ['intranet_unit', 'intranet_position', 'intranet_assignment'];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly OrganizationCalendar $calendar,
    private readonly OrganizationQuery $organizationQuery,
    private readonly StateInterface $state,
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    private readonly AccountInterface $currentUser,
    private readonly Connection $database,
    private readonly TimeInterface $time,
    private readonly UnitHierarchyInterface $hierarchy,
    private readonly RendererInterface $renderer,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?array {
    if ($route_name !== 'help.page.intranet_core') {
      return NULL;
    }
    return [
      'about' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Intranet Core models the organization as units, positions and assignments, and provides the Audience field, which records who a piece of content is for.'),
      ],
      'uses' => [
        '#theme' => 'item_list',
        '#title' => $this->t('Uses'),
        '#items' => [
          $this->t('Add units, then positions, then assignments under Administration > Intranet.'),
          $this->t('Give the "View the organization" permission to the roles that may see who holds which position.'),
          $this->t('Add an Audience field to a content type to target content at a unit, a role, a person or everyone.'),
          $this->t('An inactive unit hides itself and everything below it, and nobody in it is in an audience.'),
        ],
      ],
    ];
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    $hooks = [];
    foreach (self::ENTITY_TYPES as $entity_type_id) {
      $hooks[$entity_type_id] = [
        'render element' => 'elements',
        'initial preprocess' => self::class . ':preprocessEntity',
      ];
    }
    return $hooks;
  }

  /**
   * Prepares variables for the unit, position and assignment templates.
   *
   * Default templates: intranet-unit.html.twig, intranet-position.html.twig
   * and intranet-assignment.html.twig.
   *
   * @param array $variables
   *   An associative array containing:
   *   - elements: An array of elements to display in view mode, with the
   *     entity under the key named after its entity type.
   */
  public function preprocessEntity(array &$variables): void {
    $elements = $variables['elements'];
    foreach (self::ENTITY_TYPES as $entity_type_id) {
      $entity = $elements['#' . $entity_type_id] ?? NULL;
      if ($entity instanceof ContentEntityInterface) {
        break;
      }
    }
    if (!isset($entity) || !$entity instanceof ContentEntityInterface) {
      return;
    }
    $variables['entity'] = $entity;
    $variables['view_mode'] = $elements['#view_mode'] ?? 'full';
    $variables['bundle'] = $entity->bundle();
    $variables['label'] = $entity->label();
    $variables['active'] = !$entity instanceof EntityPublishedInterface || $entity->isPublished();
    $variables['url'] = !$entity->isNew() && $entity->hasLinkTemplate('canonical')
      ? $entity->toUrl('canonical')->toString()
      : NULL;
    $variables['content'] = [];
    foreach (Element::children($elements) as $key) {
      $variables['content'][$key] = $elements[$key];
    }
  }

  /**
   * Implements hook_theme_suggestions_HOOK() for the three entity types.
   *
   * From least to most specific: the view mode, the bundle, the bundle with
   * the view mode, the ID, the ID with the view mode.
   */
  #[Hook('theme_suggestions_intranet_unit')]
  #[Hook('theme_suggestions_intranet_position')]
  #[Hook('theme_suggestions_intranet_assignment')]
  public function themeSuggestions(array $variables): array {
    $suggestions = [];
    foreach (self::ENTITY_TYPES as $entity_type_id) {
      $entity = $variables['elements']['#' . $entity_type_id] ?? NULL;
      if (!$entity instanceof ContentEntityInterface) {
        continue;
      }
      $view_mode = strtr($variables['elements']['#view_mode'] ?? 'full', '.', '_');
      $suggestions[] = $entity_type_id . '__' . $view_mode;
      if ($entity->getEntityType()->hasKey('bundle')) {
        $suggestions[] = $entity_type_id . '__' . $entity->bundle();
        $suggestions[] = $entity_type_id . '__' . $entity->bundle() . '__' . $view_mode;
      }
      if (!$entity->isNew()) {
        $suggestions[] = $entity_type_id . '__' . $entity->id();
        $suggestions[] = $entity_type_id . '__' . $entity->id() . '__' . $view_mode;
      }
    }
    return $suggestions;
  }

  /**
   * Implements hook_cron().
   *
   * Assignments start and end by date without anything being saved, so
   * cached results that depend on them are cleared when the date changes.
   */
  #[Hook('cron')]
  public function cron(): void {
    $today = $this->calendar->today();
    if ($this->state->get(self::STATE_DATE) !== $today) {
      $this->cacheTagsInvalidator->invalidateTags(['intranet_assignment_list']);
      $this->state->set(self::STATE_DATE, $today);
    }
  }

  /**
   * Implements hook_query_TAG_alter() for intranet_unit_access.
   */
  #[Hook('query_intranet_unit_access_alter')]
  public function unitQueryAccess(AlterableInterface $query): void {
    $this->restrictQuery($query);
  }

  /**
   * Implements hook_query_TAG_alter() for intranet_position_access.
   */
  #[Hook('query_intranet_position_access_alter')]
  public function positionQueryAccess(AlterableInterface $query): void {
    $this->restrictQuery($query);
  }

  /**
   * Implements hook_query_TAG_alter() for intranet_assignment_access.
   */
  #[Hook('query_intranet_assignment_access_alter')]
  public function assignmentQueryAccess(AlterableInterface $query): void {
    $this->restrictQuery($query);
  }

  /**
   * Makes an access checked query return only what the account may view.
   *
   * This mirrors OrganizationAccessControlHandler for lists, autocomplete
   * suggestions and Views: administrators see everything, people with the
   * view permission see what is in force, and everybody else sees nothing.
   *
   * A view tags its query for the base table only, so the tables of all
   * three entity types are filtered wherever they appear in the query, as
   * the base table or through a relationship. A table that is required
   * limits the whole query; an optional one only comes up empty.
   */
  private function restrictQuery(AlterableInterface $query): void {
    if (!$query instanceof SelectInterface) {
      return;
    }
    $account = $query->getMetaData('account');
    if (!$account instanceof AccountInterface) {
      $account = $this->currentUser;
    }
    if ($account->hasPermission('administer intranet organization')) {
      return;
    }
    $operation = $query->getMetaData('op') ?: 'view';
    $may_view = $operation === 'view' && $account->hasPermission('view intranet organization');

    $filters = $this->tableFilters();

    // The restrictions have to hold whatever the query asks for, also when
    // its own conditions are alternatives, as with getQuery('OR').
    $this->groupConditions($query);
    $by_date = FALSE;
    $tables = &$query->getTables();
    foreach ($tables as $alias => $info) {
      if (!is_string($info['table']) || !isset($filters[$info['table']])) {
        continue;
      }
      [$method, $column, $base_table] = $filters[$info['table']];
      if ($method === 'activeAssignments') {
        $by_date = TRUE;
      }
      $visible = NULL;
      if ($may_view) {
        $visible = $this->organizationQuery->{$method}();
        if ($base_table !== NULL) {
          $current = $this->database->select($base_table, 'current_revision')->fields('current_revision', [$column]);
          $current->condition('current_revision.id', $visible, 'IN');
          $visible = $current;
        }
      }
      if (stripos((string) ($info['join type'] ?? ''), 'LEFT') === 0) {
        // A condition on a left joined table would also drop the rows of
        // the table it is joined to. Join only what may be seen instead.
        $joined = $this->database->select($info['table'], 'in_force')->fields('in_force');
        if ($visible === NULL) {
          $joined->alwaysFalse();
        }
        else {
          $joined->condition('in_force.' . $column, $visible, 'IN');
        }
        $tables[$alias]['table'] = $joined;
      }
      elseif ($visible === NULL) {
        $query->alwaysFalse();
      }
      else {
        $query->condition($alias . '.' . $column, $visible, 'IN');
      }
    }
    unset($tables);
    // Which assignments are in force changes with the date. A list that
    // comes back empty has no entity to say so, so the query says it, as
    // core does for node grants.
    if ($by_date && $this->renderer->hasRenderContext()) {
      $build = [];
      $this->calendar->cacheability()->applyTo($build);
      $this->renderer->render($build);
    }
  }

  /**
   * Implements hook_form_alter() for the revision revert forms.
   *
   * These forms use one name as form ID and as base form ID, so a hook for
   * that name would be found twice. Hence the general hook.
   *
   * Core reverts without validating. An earlier revision can point at a unit
   * or a position that has since been deleted, or bring back a parent that
   * would now make a loop, so it is validated first. Storage would refuse
   * such a revision anyway; this says why in the form.
   */
  #[Hook('form_alter')]
  public function revertFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    if (in_array($form_id, ['intranet_unit_revision_revert', 'intranet_position_revision_revert'], TRUE)) {
      $form['#validate'][] = [self::class, 'validateRevert'];
    }
  }

  /**
   * Form validation handler for the revision revert forms.
   */
  public static function validateRevert(array &$form, FormStateInterface $form_state): void {
    $form_object = $form_state->getFormObject();
    $revision = $form_object instanceof EntityFormInterface ? $form_object->getEntity() : NULL;
    if (!$revision instanceof ContentEntityInterface) {
      return;
    }
    // Validate it as what it would become, built the way the form builds it
    // on submit, without touching the original.
    $storage = \Drupal::entityTypeManager()->getStorage($revision->getEntityTypeId());
    if (!$storage instanceof RevisionableStorageInterface) {
      return;
    }
    $candidate = $storage->createRevision(clone $revision);
    $time = \Drupal::time()->getRequestTime();
    if ($candidate instanceof EntityChangedInterface) {
      // An earlier revision carries an earlier time, which would read as
      // somebody else having saved since.
      $candidate->setChangedTime($time);
    }
    if ($candidate instanceof RevisionLogInterface) {
      // The form makes the person reverting the author of the new revision.
      // Whoever wrote the earlier one may no longer have an account.
      $candidate->setRevisionCreationTime($time)->setRevisionUserId((int) \Drupal::currentUser()->id());
    }
    foreach ($candidate->validate() as $delta => $violation) {
      // One name per message: a second error under the same name is dropped.
      $form_state->setErrorByName('revision_' . $delta, new TranslatableMarkup('This revision cannot be restored: @reason', [
        '@reason' => $violation->getMessage(),
      ]));
    }
  }

  /**
   * Gets how each table of the organization is limited to what is in force.
   *
   * @return array<string, array{string, string, string|null}>
   *   Keyed by table name: the method of OrganizationQuery that selects what
   *   is in force, the column that identifies it, and for a revision table
   *   the base table that says which revision is current.
   */
  private function tableFilters(): array {
    $filters = [];
    $methods = [
      'intranet_unit' => 'activeUnits',
      'intranet_position' => 'activePositions',
      'intranet_assignment' => 'activeAssignments',
    ];
    foreach ($methods as $entity_type_id => $method) {
      $entity_type = $this->entityTypeManager->getDefinition($entity_type_id);
      foreach (array_filter([$entity_type->getBaseTable(), $entity_type->getDataTable()]) as $table) {
        $filters[$table] = [$method, 'id', NULL];
      }
      // Of the revisions only the current one of something in force is
      // shown. Earlier revisions and drafts are for administrators.
      foreach (array_filter([$entity_type->getRevisionTable(), $entity_type->getRevisionDataTable()]) as $table) {
        $filters[$table] = [$method, (string) $entity_type->getKey('revision'), $entity_type->getBaseTable()];
      }
    }
    return $filters;
  }

  /**
   * Implements hook_views_query_alter().
   *
   * Views tags a query for access when the view is based on one of the
   * three entity types or reaches one through an ordinary relationship. It
   * does not for a reverse relationship, so the tag is added whenever one
   * of the tables is in the query.
   */
  #[Hook('views_query_alter')]
  public function viewsQueryAlter(ViewExecutable $view, QueryPluginBase $query): void {
    if (!$query instanceof Sql || !empty($query->options['disable_sql_rewrite'])) {
      return;
    }
    $filters = $this->tableFilters();
    foreach ($query->getTableQueue() as $info) {
      if (isset($filters[$info['table']])) {
        $query->addTag('intranet_unit_access');
        return;
      }
    }
  }

  /**
   * Implements hook_entity_type_build().
   *
   * The organization is not staged in workspaces. The unit tree, access and
   * audiences all describe the live organization, so a change to a unit, a
   * position or an assignment applies at once whatever workspace is active.
   */
  #[Hook('entity_type_build')]
  public function entityTypeBuild(array &$entity_types): void {
    $handler = 'Drupal\\workspaces\\Entity\\Handler\\IgnoredWorkspaceHandler';
    foreach (self::ENTITY_TYPES as $entity_type_id) {
      if (isset($entity_types[$entity_type_id]) && class_exists($handler)) {
        $entity_types[$entity_type_id]->setHandlerClass('workspace', $handler);
      }
    }
  }

  /**
   * Makes the conditions of a query one group, so that more can be required.
   *
   * A query whose conditions are joined by OR would otherwise treat every
   * restriction added to it as one more alternative.
   */
  private function groupConditions(SelectInterface $query): void {
    $where = &$query->conditions();
    $conjunction = $where['#conjunction'] ?? 'AND';
    if ($conjunction === 'AND') {
      return;
    }
    $group = $this->database->condition($conjunction);
    $grouped = &$group->conditions();
    foreach ($where as $key => $condition) {
      if ($key !== '#conjunction') {
        $grouped[] = $condition;
        unset($where[$key]);
      }
    }
    $where['#conjunction'] = 'AND';
    if (count($grouped) > 1) {
      $query->condition($group);
    }
  }

  /**
   * Implements hook_jsonapi_ENTITY_TYPE_filter_access().
   *
   * Lets JSON:API filter on fields of the three entity types. What comes
   * back is still limited by entity access and by the query alter above.
   */
  #[Hook('jsonapi_intranet_unit_filter_access')]
  #[Hook('jsonapi_intranet_position_filter_access')]
  #[Hook('jsonapi_intranet_assignment_filter_access')]
  public function jsonApiFilterAccess(EntityTypeInterface $entity_type, AccountInterface $account): array {
    return [
      // The values of \Drupal\jsonapi\JsonApiFilter::AMONG_ALL and
      // AMONG_PUBLISHED, without needing that module.
      'filter_among_all' => AccessResult::allowedIfHasPermission($account, 'administer intranet organization'),
      'filter_among_published' => AccessResult::allowedIfHasPermission($account, 'view intranet organization'),
    ];
  }

  /**
   * Implements hook_entity_insert(), hook_entity_update(), hook_entity_delete().
   *
   * Whether something is in force depends on other records: a unit on the
   * units above it, a position on its unit, an assignment on its position
   * and on the account. Access handlers remember their answers for the rest
   * of the request, so those are dropped when any of them changes.
   */
  #[Hook('entity_insert')]
  #[Hook('entity_update')]
  #[Hook('entity_delete')]
  public function resetAccess(EntityInterface $entity): void {
    if (in_array($entity->getEntityTypeId(), [...self::ENTITY_TYPES, 'user'], TRUE)) {
      foreach (self::ENTITY_TYPES as $entity_type_id) {
        $this->entityTypeManager->getAccessControlHandler($entity_type_id)->resetCache();
      }
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_update() for users.
   *
   * Blocking or unblocking an account changes which assignments are in
   * force without an assignment being saved.
   */
  #[Hook('user_update')]
  public function userUpdate(UserInterface $user): void {
    $original = $user->getOriginal();
    if ($original instanceof UserInterface && $original->isActive() !== $user->isActive()) {
      $this->cacheTagsInvalidator->invalidateTags(['intranet_assignment_list']);
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_delete() for users.
   */
  #[Hook('user_delete')]
  public function userDelete(UserInterface $user): void {
    $uid = (int) $user->id();
    // Invalidated here, with the delete, so that it takes effect when the
    // delete is committed.
    $this->cacheTagsInvalidator->invalidateTags(['intranet_assignment_list']);
    // The assignments go after the delete has been committed, and not
    // inside its transaction: on a database that reads from a snapshot the
    // transaction may not see an assignment that was moved to somebody else
    // in the meantime, and would delete it.
    $transactions = $this->database->transactionManager();
    if (!$transactions->inTransaction()) {
      $this->deleteAssignments('uid', $uid);
      return;
    }
    $transactions->addPostTransactionCallback(function (bool $success) use ($uid): void {
      if ($success) {
        $this->deleteAssignments('uid', $uid);
      }
    });
  }

  /**
   * Implements hook_ENTITY_TYPE_delete() for positions.
   */
  #[Hook('intranet_position_delete')]
  public function positionDelete(PositionInterface $position): void {
    $this->deleteAssignments('position', (int) $position->id());

    // Positions that reported to the deleted one now report to nobody.
    $storage = $this->entityTypeManager->getStorage('intranet_position');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('reports_to', $position->id())->execute();
    foreach ($storage->loadMultiple($ids) as $subordinate) {
      assert($subordinate instanceof PositionInterface);
      // As a new revision, so that the earlier one still shows who this
      // position reported to.
      $subordinate->setNewRevision();
      $subordinate->setRevisionLogMessage('The position this one reported to was deleted.');
      $subordinate->setRevisionCreationTime($this->time->getRequestTime());
      $subordinate->setRevisionUserId((int) $this->currentUser->id());
      $subordinate->set('reports_to', NULL)->save();
    }
  }

  /**
   * Deletes the assignments that reference a deleted entity.
   */
  private function deleteAssignments(string $field, int $id): void {
    // Inside the lock that assignment saves use, so that an assignment
    // being saved or moved at this moment is seen as it ends up.
    $this->hierarchy->locked(function () use ($field, $id): void {
      if ($field === 'uid') {
        // The delete may have been undone, by a savepoint that was rolled
        // back for example. Only an account that is really gone loses its
        // assignments.
        $accounts = $this->entityTypeManager->getStorage('user')->getQuery()
          ->accessCheck(FALSE)
          ->condition('uid', $id)
          ->count()
          ->execute();
        if ((int) $accounts > 0) {
          return;
        }
      }
      $storage = $this->entityTypeManager->getStorage('intranet_assignment');
      $storage->resetCache();
      $ids = $storage->getQuery()->accessCheck(FALSE)->condition($field, $id)->execute();
      if ($ids !== []) {
        $storage->delete($storage->loadMultiple($ids));
        // Said again here: after a delete that ran once the surrounding
        // transaction had ended, nothing else passes it on.
        $this->cacheTagsInvalidator->invalidateTags(['intranet_assignment_list']);
      }
    });
  }

}
