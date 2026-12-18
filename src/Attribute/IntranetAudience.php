<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines an audience plugin.
 *
 * An audience plugin knows one way of describing a set of people: everyone
 * in a role, everyone in a unit, one person, and so on.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class IntranetAudience extends Plugin {

  /**
   * Constructs an audience attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label shown when choosing an audience.
   * @param int $weight
   *   Position in the list of audience types.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    public readonly string $id,
    public readonly TranslatableMarkup $label,
    public readonly int $weight = 0,
    public readonly ?string $deriver = NULL,
  ) {}

}
