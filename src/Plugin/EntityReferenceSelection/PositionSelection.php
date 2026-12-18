<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\EntityReferenceSelection;

use Drupal\Core\Entity\Attribute\EntityReferenceSelection;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Default selection of positions for entity reference fields.
 */
#[EntityReferenceSelection(
  id: 'default:intranet_position',
  label: new TranslatableMarkup('Position selection'),
  group: 'default',
  weight: 1,
  entity_types: ['intranet_position'],
)]
class PositionSelection extends OrganizationSelectionBase {}
