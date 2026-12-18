<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Checks the rules of an audience field, however they were submitted.
 *
 * The widget only offers valid choices. This constraint holds the same line
 * for values that arrive through JSON:API, REST or code that validates.
 */
#[Constraint(
  id: 'IntranetAudienceRules',
  label: new TranslatableMarkup('Valid audience rules', [], ['context' => 'Validation']),
)]
class AudienceRulesConstraint extends SymfonyConstraint {

  /**
   * Shown for an audience type that does not exist.
   */
  public string $unknownType = 'The audience type %type does not exist.';

  /**
   * Shown when a target is missing, or given where none is used.
   */
  public string $targetMismatch = 'The audience type %type needs a target, or was given one it does not use.';

  /**
   * Shown for a target that does not exist or that the user may not see.
   *
   * The two cases share one message so that it does not tell which IDs
   * exist.
   */
  public string $unavailableTarget = 'The chosen audience is not available.';

  /**
   * Shown when "and the units below" is set on a flat audience type.
   */
  public string $noDescendants = 'The audience type %type has nothing below it to include.';

  /**
   * Shown when a rule the user may not see was removed or altered.
   */
  public string $restrictedChanged = 'This field holds an audience that you are not allowed to change or remove.';

}
