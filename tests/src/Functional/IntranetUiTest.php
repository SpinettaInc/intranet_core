<?php

declare(strict_types=1);

namespace Drupal\Tests\intranet_core\Functional;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\intranet_core\Entity\Unit;
use Drupal\intranet_core\Plugin\Field\FieldType\AudienceItemList;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the pages and forms of Intranet Core and Intranet Directory.
 */
#[Group('intranet_core')]
#[RunTestsInSeparateProcesses]
final class IntranetUiTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'help', 'block', 'field_ui', 'intranet_core', 'intranet_directory'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests managing the organization and what each kind of visitor sees.
   */
  public function testOrganization(): void {
    $assert = $this->assertSession();
    $admin = $this->drupalCreateUser([
      'administer intranet',
      'administer intranet organization',
      'access administration pages',
      'access help pages',
      'access user profiles',
    ]);
    $viewer = $this->drupalCreateUser(['view intranet organization', 'access user profiles']);
    $outsider = $this->drupalCreateUser(['access user profiles']);

    // Everything is entered through the forms.
    $this->drupalLogin($admin);
    $this->drupalGet('admin/intranet');
    $assert->linkExists('Organizational units');
    $this->drupalGet('admin/intranet/units/add/department');
    $this->submitForm(['name[0][value]' => 'R&D'], 'Save');
    $assert->pageTextContains('R&D has been saved.');
    $unit = Unit::load(1);
    self::assertNotNull($unit);

    $this->drupalGet('admin/intranet/units/add/team');
    $this->submitForm(['name[0][value]' => 'Lab', 'parent[0][target_id]' => 'R&D (1)'], 'Save');
    $this->drupalGet('admin/intranet/positions/add');
    $this->submitForm(['title[0][value]' => 'Head of Research', 'unit[0][target_id]' => 'R&D (1)'], 'Save');
    $assert->pageTextContains('Head of Research has been saved.');
    $this->drupalGet('admin/intranet/assignments/add');
    $this->submitForm([
      'uid[0][target_id]' => $viewer->getAccountName() . ' (' . $viewer->id() . ')',
      'position[0][target_id]' => 'Head of Research (1)',
      'is_acting[value]' => TRUE,
    ], 'Save');
    $assert->pageTextContains('has been saved.');

    // A unit cannot be moved under a unit below it.
    $this->drupalGet('admin/intranet/units/1/edit');
    $this->submitForm(['parent[0][target_id]' => 'Lab (2)'], 'Save');
    $assert->pageTextContains('cannot be placed under itself or under something that is below it');

    // A form opened before somebody else saved does not undo their change.
    $this->drupalGet('admin/intranet/units/2/edit');
    $lab = Unit::load(2);
    $lab->setChangedTime($lab->getChangedTime() + 100)->save();
    $this->submitForm(['name[0][value]' => 'Laboratory'], 'Save');
    $assert->pageTextContains('has either been modified by another user');

    // An edit in the form is kept as a revision.
    $this->drupalGet('admin/intranet/units/1/edit');
    $this->submitForm(['parent[0][target_id]' => '', 'weight[0][value]' => 3], 'Save');
    $this->drupalGet('admin/intranet/units/1/revisions');
    $assert->statusCodeEquals(200);
    $assert->elementsCount('css', 'table tbody tr', 2);
    $first = (int) $this->container->get('database')->query('SELECT MIN([revision_id]) FROM {intranet_unit_revision} WHERE [id] = 1')->fetchField();
    $this->drupalGet("admin/intranet/units/1/revisions/$first/revert");
    $this->submitForm([], 'Revert');
    $assert->pageTextContains('has been reverted');
    $assert->pageTextNotContains('cannot be restored');

    // A revision that points at a unit that is gone cannot be restored.
    $temporary = Unit::create(['type' => 'department', 'name' => 'Temporary']);
    $temporary->save();
    $moved = Unit::create(['type' => 'team', 'name' => 'Moved', 'parent' => $temporary->id()]);
    $moved->save();
    $earlier = $moved->getRevisionId();
    $moved->setNewRevision();
    $moved->set('parent', NULL)->save();
    $temporary->delete();
    $this->drupalGet('admin/intranet/units/' . $moved->id() . '/revisions/' . $earlier . '/revert');
    $this->submitForm([], 'Revert');
    $assert->pageTextContains('This revision cannot be restored');
    $moved->delete();

    // A unit type in use cannot be deleted, and the page says why.
    $this->drupalGet('admin/intranet/unit-types/department/delete');
    $assert->pageTextContains('Department is used by 1 unit.');
    $assert->buttonNotExists('Delete');
    $assert->linkExists('Back to the unit types');
    // A unit that holds something cannot be deleted either.
    $this->drupalGet('admin/intranet/units/1/delete');
    $assert->statusCodeEquals(403);

    // Fields can be added to all three entity types.
    $this->drupalPlaceBlock('local_tasks_block');
    $this->drupalLogin($this->drupalCreateUser([
      'administer intranet',
      'administer intranet_unit fields',
      'administer intranet_position fields',
      'administer intranet_assignment fields',
      'administer intranet_position display',
    ]));
    foreach (['unit-types/department', 'positions/settings', 'assignments/settings'] as $path) {
      $this->drupalGet("admin/intranet/$path/fields");
      $assert->statusCodeEquals(200);
    }
    $this->drupalGet('admin/intranet/positions/settings/display');
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Teaser');
    $this->drupalGet('admin/intranet/positions/settings');
    $assert->linkExists('Manage fields');
    $this->drupalLogin($admin);

    $this->drupalGet('admin/help/intranet_core');
    $assert->pageTextContains('Intranet Core models the organization');
    $this->drupalGet('admin/help/intranet_directory');
    $assert->statusCodeEquals(200);

    // The chart names each list, and shows a name with an ampersand once.
    $this->drupalLogin($viewer);
    $this->drupalGet('organization');
    $assert->statusCodeEquals(200);
    $assert->responseContains('R&amp;D</a>');
    $assert->responseNotContains('&amp;amp;');
    $assert->elementExists('css', 'ul[aria-label="Positions in R&D"]');
    $assert->elementExists('css', 'ul[aria-label="Units in R&D"]');
    $assert->elementTextContains('css', '.intranet-positions__position', 'Head of Research');
    $assert->elementTextContains('css', '.intranet-positions__holders', $viewer->getDisplayName());
    $assert->elementTextContains('css', '.intranet-positions__holders', '(acting)');
    $assert->linkExists('Lab');

    // The unit page lists its positions, and the profile the person's.
    $this->drupalGet('organization/unit/1');
    $assert->elementTextContains('css', '.intranet-positions', 'Head of Research');
    $assert->pageTextNotContains('External ID');
    $this->drupalGet('user/' . $viewer->id());
    $assert->elementTextContains('css', '.intranet-profile-positions', 'Head of Research, R&D (acting)');
    $assert->elementExists('css', '.intranet-profile-positions h2');
    $this->drupalGet('admin/intranet/units');
    $assert->statusCodeEquals(403);

    // Somebody without the permission sees none of it.
    $this->drupalLogin($outsider);
    $this->drupalGet('organization');
    $assert->statusCodeEquals(403);
    $this->drupalGet('organization/unit/1');
    $assert->statusCodeEquals(403);
    $this->drupalGet('user/' . $viewer->id());
    $assert->pageTextNotContains('Head of Research');

    // An inactive unit hides itself and what is below it from viewers.
    $unit->setUnpublished()->save();
    $this->drupalLogin($viewer);
    $this->drupalGet('organization');
    $assert->pageTextNotContains('R&D');
    $assert->pageTextNotContains('Lab');
    $assert->pageTextContains('No organizational units have been added yet.');
    $this->drupalGet('organization/unit/2');
    $assert->statusCodeEquals(403);
    $this->drupalGet('user/' . $viewer->id());
    $assert->pageTextNotContains('Head of Research');
  }

  /**
   * Tests the audience widget without JavaScript.
   */
  public function testAudienceWidget(): void {
    $assert = $this->assertSession();
    $this->drupalCreateContentType(['type' => 'page']);
    FieldStorageConfig::create([
      'field_name' => 'field_audience',
      'entity_type' => 'node',
      'type' => 'intranet_audience',
      'cardinality' => 2,
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_audience',
      'entity_type' => 'node',
      'bundle' => 'page',
      'label' => 'Who it is for',
    ])->save();
    $display_repository = $this->container->get('entity_display.repository');
    $display_repository->getFormDisplay('node', 'page')->setComponent('field_audience')->save();
    $display_repository->getViewDisplay('node', 'page')->setComponent('field_audience')->save();

    $open = Unit::create(['type' => 'department', 'name' => 'Finance']);
    $open->save();
    $closed = Unit::create(['type' => 'department', 'name' => 'Secret project', 'status' => 0]);
    $closed->save();
    $role = $this->drupalCreateRole([], 'press', 'Press office');

    $editor = $this->drupalCreateUser(['create page content', 'edit any page content', 'view intranet organization']);
    $this->drupalLogin($editor);
    $this->drupalGet('node/add/page');
    // Each value is a group that carries the field label.
    $assert->elementTextContains('css', 'fieldset legend', 'Who it is for');
    $assert->fieldExists('field_audience[0][plugin_id]');

    // A type that needs a target is refused without one, by name.
    $this->submitForm(['title[0][value]' => 'Budget', 'field_audience[0][plugin_id]' => 'unit'], 'Save');
    $assert->pageTextContains('the Unit field is required for this audience type.');

    // Text left in the target of another type is ignored.
    $this->submitForm([
      'field_audience[0][plugin_id]' => 'role',
      'field_audience[0][target_role]' => $role,
      'field_audience[0][target_unit]' => 'no such unit',
      'field_audience[1][plugin_id]' => 'unit',
      'field_audience[1][target_unit]' => 'Finance (' . $open->id() . ')',
      'field_audience[1][include_descendants]' => TRUE,
    ], 'Save');
    $assert->pageTextContains('page Budget has been created.');
    $assert->pageTextContains('Role: Press office');
    $assert->pageTextContains('Unit: Finance and the units below it');

    // A rule this editor may not see is kept, and its target is not shown.
    $node = $this->drupalGetNodeByTitle('Budget');
    $node->set('field_audience', [
      ['plugin_id' => 'unit', 'target_id' => $closed->id()],
      ['plugin_id' => 'role', 'target_id' => $role],
    ])->save();
    $this->drupalGet('node/' . $node->id() . '/edit');
    $assert->pageTextContains('This audience is restricted and you cannot change it.');
    $assert->responseNotContains('Secret project');
    $this->submitForm(['title[0][value]' => 'Budget 2'], 'Save');
    $assert->pageTextContains('A unit that is not available to you');
    $assert->pageTextContains('Role: Press office');
    $stored = $this->container->get('entity_type.manager')->getStorage('node')->loadUnchanged($node->id());
    $items = $stored->get('field_audience');
    assert($items instanceof AudienceItemList);
    self::assertSame((string) $closed->id(), $items->rules()[0]->targetId);
    self::assertCount(2, $items->rules());
  }

}
