<?php

declare(strict_types=1);

namespace Drupal\Tests\intranet_core\Kernel;

use Drupal\intranet_core\AudienceManager;
use Drupal\intranet_core\AudienceRule;
use Drupal\intranet_core\OrganizationTranslation;
use Drupal\intranet_core\Plugin\EntityReferenceSelection\AssignmentSelection;
use Drupal\intranet_core\Plugin\EntityReferenceSelection\UnitSelection;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests translations unpublished on their own, and choosing by reference.
 */
#[Group('intranet_core')]
#[RunTestsInSeparateProcesses]
final class TranslationAndSelectionTest extends IntranetKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language', 'content_translation'];

  /**
   * Tests which name is shown and what can be chosen.
   */
  public function testTranslationsAndSelection(): void {
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    // Content Translation adds its fields once a type is made translatable.
    $this->container->get('content_translation.manager')->setEnabled('intranet_unit', 'department', TRUE);
    $viewer = $this->createUser(['view intranet organization']);
    $translation = $this->container->get(OrganizationTranslation::class);

    // The original language of a unit is unpublished, French is not.
    $unit = $this->createUnit('Treasury');
    $unit->addTranslation('fr', ['name' => 'Finances'])->save();
    self::assertTrue($unit->hasField('content_translation_status'));
    $unit->set('content_translation_status', FALSE)->save();
    self::assertFalse($unit->access('view', $viewer));
    self::assertTrue($unit->getTranslation('fr')->access('view', $viewer));
    self::assertSame('Finances', $translation->visible($unit, NULL, $viewer)?->label());

    // With both unpublished there is nothing to show.
    $hidden = $this->createUnit('Audit');
    $hidden->set('content_translation_status', FALSE)->save();
    self::assertNull($translation->visible($hidden, NULL, $viewer));
    $this->setCurrentUser($viewer);
    $plugin = $this->container->get(AudienceManager::class)->createInstance('unit');
    self::assertFalse($plugin->targetAccess(new AudienceRule('unit', (string) $hidden->id())));

    // Choosing a unit offers the name the person may see, and no unit of
    // which they may see none.
    $this->setCurrentUser($viewer);
    $selection = $this->container->get('plugin.manager.entity_reference_selection');
    $units = $selection->getInstance(['target_type' => 'intranet_unit']);
    self::assertInstanceOf(UnitSelection::class, $units);
    self::assertSame(['department' => [$unit->id() => 'Finances']], $units->getReferenceableEntities());
    // Searching for the hidden name finds nothing.
    self::assertSame([], $units->getReferenceableEntities('Treasury'));
    self::assertSame([], $units->getReferenceableEntities('Audit'));
    $summary = $this->container->get(AudienceManager::class)->createInstance('unit')
      ->summary(new AudienceRule('unit', (string) $unit->id()));
    self::assertSame('Unit: Finances', (string) $summary);

    // A unit that cannot be chosen is not offered for editing either.
    $closed = $this->createUnit('Closed');
    $closed->setUnpublished()->save();
    $plugin = $this->container->get(AudienceManager::class)->createInstance('unit');
    self::assertFalse($plugin->targetAccess(new AudienceRule('unit', (string) $closed->id())));
    self::assertTrue($plugin->targetAccess(new AudienceRule('unit', (string) $unit->id())));

    // An assignment is found by person or position, and by nothing else.
    $position = $this->createPosition('Head of R&D', $unit);
    $anna = $this->createUser([], 'anna');
    $assignment = $this->assign($anna, $position);
    self::assertSame('anna as Head of R&D', $assignment->label());
    $assignments = $selection->getInstance(['target_type' => 'intranet_assignment']);
    self::assertInstanceOf(AssignmentSelection::class, $assignments);
    $expected = ['intranet_assignment' => [$assignment->id() => 'anna as Head of R&amp;D']];
    self::assertSame($expected, $assignments->getReferenceableEntities('ann'));
    self::assertSame($expected, $assignments->getReferenceableEntities('R&D'));
    self::assertSame([], $assignments->getReferenceableEntities('nobody'));

    // Deleting the account takes its assignments with it, once the delete
    // itself has been committed.
    $anna->delete();
    $storage = $this->container->get('entity_type.manager')->getStorage('intranet_assignment');
    $storage->resetCache();
    self::assertNull($storage->load($assignment->id()));
  }

}
