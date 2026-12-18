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
use Drupal\intranet_core\Entity\Storage\PositionStorage;

/**
 * Defines the position entity.
 *
 * A position is a post in the organization ("Head of Finance"). It exists
 * whether or not somebody holds it. Who holds it, and when, is recorded in
 * assignments. Reporting lines run between positions, not between people, so
 * they survive staff changes.
 *
 * A position is in use only while it and its unit are active. Positions keep
 * revisions, so changes to titles and reporting lines can be traced.
 */
#[ContentEntityType(
  id: 'intranet_position',
  label: new TranslatableMarkup('Position'),
  label_collection: new TranslatableMarkup('Positions'),
  label_singular: new TranslatableMarkup('position'),
  label_plural: new TranslatableMarkup('positions'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'title',
    'langcode' => 'langcode',
    'published' => 'status',
    'revision' => 'revision_id',
  ],
  handlers: [
    'storage' => PositionStorage::class,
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
    'canonical' => '/organization/position/{intranet_position}',
    'add-form' => '/admin/intranet/positions/add',
    'edit-form' => '/admin/intranet/positions/{intranet_position}/edit',
    'delete-form' => '/admin/intranet/positions/{intranet_position}/delete',
    'collection' => '/admin/intranet/positions',
    'version-history' => '/admin/intranet/positions/{intranet_position}/revisions',
    'revision' => '/admin/intranet/positions/{intranet_position}/revisions/{intranet_position_revision}/view',
    'revision-revert-form' => '/admin/intranet/positions/{intranet_position}/revisions/{intranet_position_revision}/revert',
    'revision-delete-form' => '/admin/intranet/positions/{intranet_position}/revisions/{intranet_position_revision}/delete',
  ],
  admin_permission: 'administer intranet organization',
  base_table: 'intranet_position',
  data_table: 'intranet_position_field_data',
  revision_table: 'intranet_position_revision',
  revision_data_table: 'intranet_position_field_revision',
  translatable: TRUE,
  show_revision_ui: TRUE,
  label_count: [
    'singular' => '@count position',
    'plural' => '@count positions',
  ],
  revision_metadata_keys: [
    'revision_user' => 'revision_user',
    'revision_created' => 'revision_created',
    'revision_log_message' => 'revision_log_message',
  ],
  list_cache_contexts: ['user.permissions'],
  field_ui_base_route: 'entity.intranet_position.settings',
)]
class Position extends RevisionableContentEntityBase implements PositionInterface {

  use EntityChangedTrait;
  use EntityPublishedTrait;

  /**
   * {@inheritdoc}
   */
  public function getUnit(): ?UnitInterface {
    $unit = $this->get('unit')->entity;
    return $unit instanceof UnitInterface ? $unit : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getReportsTo(): ?PositionInterface {
    $position = $this->get('reports_to')->entity;
    return $position instanceof PositionInterface ? $position : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::publishedBaseFieldDefinitions($entity_type);

    $fields['title'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Title'))
      ->setDescription(new TranslatableMarkup('The job title, for example "Head of Finance".'))
      ->setRequired(TRUE)
      ->setTranslatable(TRUE)
      ->setRevisionable(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -10])
      ->setDisplayOptions('view', ['type' => 'string', 'label' => 'hidden', 'weight' => -10])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['unit'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Unit'))
      ->setRequired(TRUE)
      ->setRevisionable(TRUE)
      ->setSetting('target_type', 'intranet_unit')
      ->setDisplayOptions('form', ['type' => 'entity_reference_autocomplete', 'weight' => -5])
      ->setDisplayOptions('view', ['type' => 'entity_reference_label', 'label' => 'inline', 'weight' => -5])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['reports_to'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Reports to'))
      ->setDescription(new TranslatableMarkup('The position this one reports to. Leave empty for the top of the organization.'))
      ->setRevisionable(TRUE)
      ->setSetting('target_type', 'intranet_position')
      ->addConstraint('IntranetNoCycle')
      ->setDisplayOptions('form', ['type' => 'entity_reference_autocomplete', 'weight' => 0])
      ->setDisplayOptions('view', ['type' => 'entity_reference_label', 'label' => 'inline', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['external_id'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('External ID'))
      ->setDescription(new TranslatableMarkup('The ID of this position in the system it is synchronized from, if any. Only people who can administer the organization see it.'))
      ->setRevisionable(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayConfigurable('form', TRUE);

    assert($fields['status'] instanceof BaseFieldDefinition);
    // A position is active or not for everyone; it is not a per language
    // choice.
    $fields['status']
      ->setTranslatable(FALSE)
      ->setLabel(new TranslatableMarkup('Active'))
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
    // Whether an assignment is in force depends on its position.
    return array_merge(parent::getListCacheTagsToInvalidate(), ['intranet_assignment_list']);
  }

}
