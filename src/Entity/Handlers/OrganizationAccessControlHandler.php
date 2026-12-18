<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity\Handlers;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityHandlerInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\RevisionableInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\intranet_core\Entity\AssignmentInterface;
use Drupal\intranet_core\Entity\PositionInterface;
use Drupal\intranet_core\Entity\Storage\UnitStorageInterface;
use Drupal\intranet_core\Entity\UnitInterface;
use Drupal\intranet_core\OrganizationCalendar;
use Drupal\intranet_core\OrganizationQuery;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Access control shared by units, positions and assignments.
 *
 * People with the administer permission can do everything. People with the
 * view permission can view what is in force, as OrganizationQuery defines
 * it. The same rules are applied to access checked queries in
 * IntranetCoreHooks.
 */
class OrganizationAccessControlHandler extends EntityAccessControlHandler implements EntityHandlerInterface {

  /**
   * The cache tags of everything that decides what is in force.
   */
  protected const LIST_TAGS = ['intranet_unit_list', 'intranet_position_list', 'intranet_assignment_list', 'user_list'];

  public function __construct(
    EntityTypeInterface $entity_type,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected OrganizationQuery $organizationQuery,
    protected OrganizationCalendar $calendar,
  ) {
    parent::__construct($entity_type);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get('entity_type.manager'),
      $container->get(OrganizationQuery::class),
      $container->get(OrganizationCalendar::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    // The parent grants everything to the administer permission, and refuses
    // to delete what has not been saved.
    $admin = parent::checkAccess($entity, $operation, $account);

    if ($operation === 'view') {
      $view = AccessResult::allowedIf($account->hasPermission('view intranet organization') && $this->isInForce($entity))
        ->cachePerPermissions()
        ->addCacheableDependency($entity)
        ->addCacheTags(self::LIST_TAGS);
      if ($entity instanceof AssignmentInterface) {
        // Assignments start and end by date.
        $view->addCacheableDependency($this->calendar->cacheability());
      }
      return $admin->orIf($view);
    }

    if ($operation === 'delete' && $entity instanceof UnitInterface && !$entity->isNew()) {
      // Somebody who may not delete units is not told what a unit holds.
      // Deleting a translation leaves the unit where it is.
      if (!$admin->isAllowed() || !$entity->isDefaultTranslation()) {
        return $admin;
      }
      // Deleting a unit that still has units or positions under it would
      // leave them without a place in the hierarchy. Move them first.
      $storage = $this->entityTypeManager->getStorage('intranet_unit');
      $in_use = $storage instanceof UnitStorageInterface && $storage->isInUse([(int) $entity->id()]);
      // Either answer changes when a unit or position is added or moved. The
      // tags go on the result itself: orIf() keeps only what a forbidden
      // result carries.
      $result = $in_use
        ? AccessResult::forbidden('The unit still contains units or positions.')->addCacheableDependency($admin)
        : AccessResult::allowed()->addCacheableDependency($admin);
      return $result->addCacheTags(['intranet_unit_list', 'intranet_position_list']);
    }

    return $admin;
  }

  /**
   * {@inheritdoc}
   */
  protected function checkFieldAccess($operation, FieldDefinitionInterface $field_definition, AccountInterface $account, ?FieldItemListInterface $items = NULL): AccessResultInterface {
    if ($field_definition->getName() === 'external_id') {
      // The ID in the system of record says nothing to the people on the
      // intranet and can be sensitive.
      return AccessResult::allowedIfHasPermission($account, (string) $this->entityType->getAdminPermission());
    }
    return parent::checkFieldAccess($operation, $field_definition, $account, $items);
  }

  /**
   * Checks whether a unit, position or assignment is in force today.
   */
  protected function isInForce(EntityInterface $entity): bool {
    // Earlier revisions and drafts are for administrators.
    if ($entity->isNew() || ($entity instanceof RevisionableInterface && !$entity->isDefaultRevision())) {
      return FALSE;
    }
    // With Content Translation a translation can be unpublished on its own.
    // That one is hidden; the others and the entity itself stay in force.
    if ($entity instanceof ContentEntityInterface
      && $entity->hasField('content_translation_status')
      && !$entity->get('content_translation_status')->isEmpty()
      && !$entity->get('content_translation_status')->value) {
      return FALSE;
    }
    $id = (int) $entity->id();
    return match (TRUE) {
      $entity instanceof UnitInterface => $this->organizationQuery->isUnitActive($id),
      $entity instanceof PositionInterface => $this->organizationQuery->isPositionActive($id),
      $entity instanceof AssignmentInterface => $this->organizationQuery->isAssignmentActive($id),
      default => FALSE,
    };
  }

}
