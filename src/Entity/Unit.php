<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityPublishedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Form\RevisionDeleteForm;
use Drupal\Core\Entity\Form\RevisionRevertForm;
use Drupal\Core\Entity\RevisionableContentEntityBase;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Entity\Routing\RevisionHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\intranet_core\Entity\Form\OrganizationEntityForm;
use Drupal\intranet_core\Entity\Handlers\OrganizationAccessControlHandler;
use Drupal\intranet_core\Entity\Handlers\OrganizationListBuilder;
use Drupal\intranet_core\Entity\Handlers\OrganizationStorageSchema;
use Drupal\intranet_core\Entity\Handlers\OrganizationViewsData;
use Drupal\intranet_core\Entity\Storage\UnitStorage;

/**
 * Defines the organizational unit entity.
 *
 * A unit is a department, team or any other part of the organization. Units
 * nest through the parent field. The nesting is mirrored in a closure table
 * so that "this unit and everything below it" is a single indexed lookup;
 * UnitStorage keeps the two in step.
 *
 * Making a unit inactive takes it and everything below it out of use: they
 * are hidden from people without the administer permission, and nobody in
 * them is in an audience.
 *
 * Units keep revisions, so a reorganization can be traced and undone.
 */
#[ContentEntityType(
  id: 'intranet_unit',
  label: new TranslatableMarkup('Organizational unit'),
  label_collection: new TranslatableMarkup('Organizational units'),
  label_singular: new TranslatableMarkup('organizational unit'),
  label_plural: new TranslatableMarkup('organizational units'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'bundle' => 'type',
    'label' => 'name',
    'langcode' => 'langcode',
    'published' => 'status',
    'revision' => 'revision_id',
  ],
  handlers: [
    'storage' => UnitStorage::class,
    'storage_schema' => OrganizationStorageSchema::class,
    'access' => OrganizationAccessControlHandler::class,
    'list_builder' => OrganizationListBuilder::class,
    'views_data' => OrganizationViewsData::class,
    'form' => [
      'default' => OrganizationEntityForm::class,
      'add' => OrganizationEntityForm::class,
      'edit' => OrganizationEntityForm::class,
      'delete' => ContentEntityDeleteForm::class,
      'revision-delete' => RevisionDeleteForm::class,
      'revision-revert' => RevisionRevertForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
      'revision' => RevisionHtmlRouteProvider::class,
    ],
  ],
  links: [
    'canonical' => '/organization/unit/{intranet_unit}',
    'add-page' => '/admin/intranet/units/add',
    'add-form' => '/admin/intranet/units/add/{intranet_unit_type}',
    'edit-form' => '/admin/intranet/units/{intranet_unit}/edit',
    'delete-form' => '/admin/intranet/units/{intranet_unit}/delete',
    'collection' => '/admin/intranet/units',
    'version-history' => '/admin/intranet/units/{intranet_unit}/revisions',
    'revision' => '/admin/intranet/units/{intranet_unit}/revisions/{intranet_unit_revision}/view',
    'revision-revert-form' => '/admin/intranet/units/{intranet_unit}/revisions/{intranet_unit_revision}/revert',
    'revision-delete-form' => '/admin/intranet/units/{intranet_unit}/revisions/{intranet_unit_revision}/delete',
  ],
  admin_permission: 'administer intranet organization',
  bundle_entity_type: 'intranet_unit_type',
  bundle_label: new TranslatableMarkup('Unit type'),
  base_table: 'intranet_unit',
  data_table: 'intranet_unit_field_data',
  revision_table: 'intranet_unit_revision',
  revision_data_table: 'intranet_unit_field_revision',
  translatable: TRUE,
  show_revision_ui: TRUE,
  label_count: [
    'singular' => '@count organizational unit',
    'plural' => '@count organizational units',
  ],
  field_ui_base_route: 'entity.intranet_unit_type.edit_form',
  revision_metadata_keys: [
    'revision_user' => 'revision_user',
    'revision_created' => 'revision_created',
    'revision_log_message' => 'revision_log_message',
  ],
  list_cache_contexts: ['user.permissions'],
)]
class Unit extends RevisionableContentEntityBase implements UnitInterface {

  use EntityChangedTrait;
  use EntityPublishedTrait;

  /**
   * {@inheritdoc}
   */
  public function getParent(): ?UnitInterface {
    $parent = $this->get('parent')->entity;
    return $parent instanceof UnitInterface ? $parent : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getParentId(): ?int {
    $parent = $this->get('parent');
    return $parent->isEmpty() ? NULL : (int) $parent->target_id;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::publishedBaseFieldDefinitions($entity_type);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Name'))
      ->setRequired(TRUE)
      ->setTranslatable(TRUE)
      ->setRevisionable(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -10])
      ->setDisplayOptions('view', ['type' => 'string', 'label' => 'hidden', 'weight' => -10])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['parent'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Parent unit'))
      ->setDescription(new TranslatableMarkup('Leave empty for a top level unit.'))
      ->setRevisionable(TRUE)
      ->setSetting('target_type', 'intranet_unit')
      ->addConstraint('IntranetNoCycle')
      ->setDisplayOptions('form', ['type' => 'entity_reference_autocomplete', 'weight' => -5])
      ->setDisplayOptions('view', ['type' => 'entity_reference_label', 'label' => 'inline', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['weight'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Weight'))
      ->setDescription(new TranslatableMarkup('Units with a lower weight are listed first among their siblings.'))
      ->setRevisionable(TRUE)
      ->setDefaultValue(0)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 20])
      ->setDisplayConfigurable('form', TRUE);

    $fields['external_id'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('External ID'))
      ->setDescription(new TranslatableMarkup('The ID of this unit in the system it is synchronized from, if any. Only people who can administer the organization see it.'))
      ->setRevisionable(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayConfigurable('form', TRUE);

    assert($fields['status'] instanceof BaseFieldDefinition);
    // A unit is active or not for everyone; it is not a per language choice.
    $fields['status']
      ->setTranslatable(FALSE)
      ->setLabel(new TranslatableMarkup('Active'))
      ->setDescription(new TranslatableMarkup('An inactive unit, and everything below it, is hidden and is in no audience.'))
      ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 30])
      ->setDisplayConfigurable('form', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'))
      ->setTranslatable(TRUE);
    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'))
      ->setTranslatable(TRUE)
      ->setRevisionable(TRUE);

    return $fields;
  }

  /**
   * {@inheritdoc}
   */
  protected function getListCacheTagsToInvalidate(): array {
    // Whether positions and assignments are in force depends on their unit.
    return array_merge(parent::getListCacheTagsToInvalidate(), ['intranet_position_list', 'intranet_assignment_list']);
  }

}
