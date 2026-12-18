<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\EntityReferenceSelection;

use Drupal\Core\Entity\Attribute\EntityReferenceSelection;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Default selection of organizational units for entity reference fields.
 */
#[EntityReferenceSelection(
  id: 'default:intranet_unit',
  label: new TranslatableMarkup('Organizational unit selection'),
  group: 'default',
  weight: 1,
  entity_types: ['intranet_unit'],
)]
class UnitSelection extends OrganizationSelectionBase {}
