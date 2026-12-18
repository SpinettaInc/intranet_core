<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity;

use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityPublishedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItem;
use Drupal\intranet_core\Entity\Form\OrganizationEntityForm;
use Drupal\intranet_core\Entity\Handlers\OrganizationAccessControlHandler;
use Drupal\intranet_core\Entity\Handlers\OrganizationListBuilder;
use Drupal\intranet_core\Entity\Handlers\OrganizationViewsData;
use Drupal\intranet_core\Entity\Storage\AssignmentStorage;
use Drupal\intranet_core\OrganizationTranslation;
use Drupal\user\UserInterface;

/**
 * Defines the assignment entity.
 *
 * An assignment says that a person holds a position, optionally between two
 * dates. A person can hold several positions, and a position can be vacant.
 * Past assignments are kept as history, which is why assignments have no
 * revisions of their own.
 *
 * An assignment is in force while it is active, today falls inside its
 * period, its position and unit are active and the person's account is not
 * blocked. Only assignments in force are shown to people without the
 * administer permission.
 */
#[ContentEntityType(
  id: 'intranet_assignment',
  label: new TranslatableMarkup('Assignment'),
  label_collection: new TranslatableMarkup('Assignments'),
  label_singular: new TranslatableMarkup('assignment'),
  label_plural: new TranslatableMarkup('assignments'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'published' => 'status',
  ],
  handlers: [
    'storage' => AssignmentStorage::class,
    'access' => OrganizationAccessControlHandler::class,
    'list_builder' => OrganizationListBuilder::class,
    'views_data' => OrganizationViewsData::class,
    'form' => [
      'default' => OrganizationEntityForm::class,
      'add' => OrganizationEntityForm::class,
      'edit' => OrganizationEntityForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  links: [
    'add-form' => '/admin/intranet/assignments/add',
    'edit-form' => '/admin/intranet/assignments/{intranet_assignment}/edit',
    'delete-form' => '/admin/intranet/assignments/{intranet_assignment}/delete',
    'collection' => '/admin/intranet/assignments',
  ],
  admin_permission: 'administer intranet organization',
  base_table: 'intranet_assignment',
  constraints: ['IntranetAssignmentPeriod' => []],
  label_count: [
    'singular' => '@count assignment',
    'plural' => '@count assignments',
  ],
  list_cache_contexts: ['user.permissions', 'intranet_date'],
  field_ui_base_route: 'entity.intranet_assignment.settings',
)]
class Assignment extends ContentEntityBase implements AssignmentInterface {

  use EntityChangedTrait;
  use EntityPublishedTrait;

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    $label = new TranslatableMarkup('@person as @position', [
      '@person' => $this->getUser()?->getDisplayName() ?? new TranslatableMarkup('Unknown person'),
      '@position' => $this->positionTitle() ?? new TranslatableMarkup('a position'),
    ]);
    // Plain text, as every entity label is: whatever shows it escapes it.
    return PlainTextOutput::renderFromHtml($label);
  }

  /**
   * Gets the title of the position in a translation the person may see.
   */
  protected function positionTitle(): ?string {
    $position = $this->getPosition();
    if ($position === NULL) {
      return NULL;
    }
    $visible = \Drupal::service(OrganizationTranslation::class)->visible($position);
    return $visible === NULL ? NULL : (string) $visible->label();
  }

  /**
   * {@inheritdoc}
   */
  public function getUser(): ?UserInterface {
    $user = $this->get('uid')->entity;
    return $user instanceof UserInterface ? $user : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getPosition(): ?PositionInterface {
    // Loaded from storage and not through the field, which can hold a copy
    // from before the position was last saved in this request.
    $position = $this->get('position')->isEmpty()
      ? NULL
      : $this->entityTypeManager()->getStorage('intranet_position')->load($this->get('position')->target_id);
    return $position instanceof PositionInterface ? $position : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function isPrimary(): bool {
    return (bool) $this->get('is_primary')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function isActing(): bool {
    return (bool) $this->get('is_acting')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function isActiveOn(string $date): bool {
    if (!$this->isPublished()) {
      return FALSE;
    }
    $start = $this->get('start_date')->value;
    $end = $this->get('end_date')->value;
    return ($start === NULL || $start <= $date) && ($end === NULL || $end >= $date);
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::publishedBaseFieldDefinitions($entity_type);

    $fields['uid'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Person'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'user')
      ->setSetting('handler_settings', ['include_anonymous' => FALSE])
      ->addPropertyConstraints('target_id', ['Range' => ['min' => 1]])
      ->setDisplayOptions('form', ['type' => 'entity_reference_autocomplete', 'weight' => -10])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', ['type' => 'entity_reference_label', 'label' => 'inline', 'weight' => -10])
      ->setDisplayConfigurable('view', TRUE);

    $fields['position'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Position'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'intranet_position')
      ->setDisplayOptions('form', ['type' => 'entity_reference_autocomplete', 'weight' => -5])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', ['type' => 'entity_reference_label', 'label' => 'inline', 'weight' => -5])
      ->setDisplayConfigurable('view', TRUE);

    $fields['is_primary'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Main position'))
      ->setDescription(new TranslatableMarkup('The position shown first for this person.'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE);

    $fields['is_acting'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Acting'))
      ->setDescription(new TranslatableMarkup('The person fills the position temporarily.'))
      ->setDefaultValue(FALSE)
      ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 1])
      ->setDisplayConfigurable('form', TRUE);

    $fields['start_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(new TranslatableMarkup('Start date'))
      ->setDescription(new TranslatableMarkup('Leave empty if the assignment has no known start.'))
      ->setSetting('datetime_type', DateTimeItem::DATETIME_TYPE_DATE)
      ->setDisplayOptions('form', ['type' => 'datetime_default', 'weight' => 5])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', ['type' => 'datetime_default', 'label' => 'inline', 'weight' => 5])
      ->setDisplayConfigurable('view', TRUE);

    $fields['end_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(new TranslatableMarkup('End date'))
      ->setDescription(new TranslatableMarkup('The last day of the assignment. Leave empty if it is open ended.'))
      ->setSetting('datetime_type', DateTimeItem::DATETIME_TYPE_DATE)
      ->setDisplayOptions('form', ['type' => 'datetime_default', 'weight' => 6])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', ['type' => 'datetime_default', 'label' => 'inline', 'weight' => 6])
      ->setDisplayConfigurable('view', TRUE);

    assert($fields['status'] instanceof BaseFieldDefinition);
    $fields['status']
      ->setLabel(new TranslatableMarkup('Active'))
      ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 30])
      ->setDisplayConfigurable('form', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'));

    return $fields;
  }

}
