<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBundleBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\intranet_core\Entity\Form\UnitTypeDeleteForm;
use Drupal\intranet_core\Entity\Form\UnitTypeForm;
use Drupal\intranet_core\Entity\Handlers\UnitTypeListBuilder;

/**
 * Defines the organizational unit type entity.
 */
#[ConfigEntityType(
  id: 'intranet_unit_type',
  label: new TranslatableMarkup('Unit type'),
  label_collection: new TranslatableMarkup('Unit types'),
  label_singular: new TranslatableMarkup('unit type'),
  label_plural: new TranslatableMarkup('unit types'),
  config_prefix: 'unit_type',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
  ],
  handlers: [
    'list_builder' => UnitTypeListBuilder::class,
    'form' => [
      'add' => UnitTypeForm::class,
      'edit' => UnitTypeForm::class,
      'delete' => UnitTypeDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  links: [
    'add-form' => '/admin/intranet/unit-types/add',
    'edit-form' => '/admin/intranet/unit-types/{intranet_unit_type}',
    'delete-form' => '/admin/intranet/unit-types/{intranet_unit_type}/delete',
    'collection' => '/admin/intranet/unit-types',
  ],
  admin_permission: 'administer intranet',
  bundle_of: 'intranet_unit',
  config_export: [
    'id',
    'label',
    'description',
  ],
)]
class UnitType extends ConfigEntityBundleBase implements UnitTypeInterface {

  /**
   * The machine name.
   */
  protected string $id;

  /**
   * The label.
   */
  protected string $label;

  /**
   * The description, or NULL when there is none.
   */
  protected ?string $description = NULL;

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return $this->description ?? '';
  }

  /**
   * {@inheritdoc}
   */
  public function setDescription(?string $description): static {
    $description = trim((string) $description);
    $this->description = $description === '' ? NULL : $description;
    return $this;
  }

  /**
   * {@inheritdoc}
   *
   * A change to a unit made in a form is kept as a new revision.
   */
  public function shouldCreateNewRevision(): bool {
    return TRUE;
  }

}
