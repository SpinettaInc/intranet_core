<?php

declare(strict_types=1);

namespace Drupal\Tests\intranet_core\Kernel;

use Drupal\Core\Session\AnonymousUserSession;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\intranet_core\AudienceResolverInterface;
use Drupal\intranet_core\AudienceRule;
use Drupal\intranet_core\OrganizationCalendar;
use Drupal\intranet_core\OrganizationManagerInterface;
use Drupal\intranet_core\Plugin\Field\FieldType\AudienceItemList;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests audience rules, both per account and as recipient queries.
 */
#[Group('intranet_core')]
#[RunTestsInSeparateProcesses]
final class AudienceTest extends IntranetKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['entity_test'];

  /**
   * Tests that matching one account and listing recipients agree.
   */
  public function testRulesMatchAndListTheSamePeople(): void {
    $resolver = $this->container->get(AudienceResolverInterface::class);
    $today = $this->container->get(OrganizationCalendar::class)->today();
    $yesterday = date('Y-m-d', strtotime($today . ' -1 day'));
    $tomorrow = date('Y-m-d', strtotime($today . ' +1 day'));

    $company = $this->createUnit('Company');
    $finance = $this->createUnit('Finance', $company);
    $payroll = $this->createUnit('Payroll', $finance);
    $it = $this->createUnit('IT', $company);

    $head = $this->createPosition('Head of Finance', $finance);
    $clerk = $this->createPosition('Payroll clerk', $payroll, $head);
    $engineer = $this->createPosition('Engineer', $it);

    $this->createRole([], 'editor');
    $anna = $this->createUser([], 'anna');
    $ben = $this->createUser([], 'ben');
    $cara = $this->createUser([], 'cara');
    $dan = $this->createUser([], 'dan');
    $eve = $this->createUser([], 'eve');
    $fred = $this->createUser([], 'fred', FALSE, ['status' => 0]);
    $cara->addRole('editor')->save();

    $this->assign($anna, $head);
    $this->assign($ben, $clerk);
    $this->assign($cara, $engineer);
    // Dan left payroll yesterday, Eve joins tomorrow.
    $this->assign($dan, $clerk, ['end_date' => $yesterday]);
    $this->assign($eve, $clerk, ['start_date' => $tomorrow]);
    // Fred holds a post but the account is blocked.
    $this->assign($fred, $clerk);

    $everyone = [$anna, $ben, $cara, $dan, $eve, $fred];
    $ids = static fn (array $users): array => array_map(static fn ($user): int => (int) $user->id(), $users);
    $cases = [
      'unit only' => [[new AudienceRule('unit', (string) $finance->id())], [$anna]],
      'unit and below' => [[new AudienceRule('unit', (string) $finance->id(), TRUE)], [$anna, $ben]],
      'whole company' => [[new AudienceRule('unit', (string) $company->id(), TRUE)], [$anna, $ben, $cara]],
      'role' => [[new AudienceRule('role', 'editor')], [$cara]],
      'person' => [[new AudienceRule('user', (string) $dan->id())], [$dan]],
      'unit or role' => [
        [new AudienceRule('unit', (string) $payroll->id()), new AudienceRule('role', 'editor')],
        [$ben, $cara],
      ],
      'missing plugin' => [[new AudienceRule('gone', '1')], []],
      'no rules' => [[], []],
    ];
    foreach ($cases as $label => [$rules, $expected]) {
      $expected_ids = array_map(static fn ($user): int => (int) $user->id(), $expected);
      self::assertSame($expected_ids, $resolver->recipients($rules), "Recipients for: $label");
      foreach ($everyone as $user) {
        self::assertSame(
          in_array((int) $user->id(), $expected_ids, TRUE),
          $resolver->matches($user, $rules),
          "Match of {$user->getAccountName()} for: $label",
        );
      }
    }

    // Everyone means every active account, in pages.
    $all = [new AudienceRule('authenticated')];
    $active = $resolver->recipients($all);
    self::assertContains((int) $anna->id(), $active);
    self::assertNotContains((int) $fred->id(), $active);
    self::assertNotContains(0, $active);
    $first_page = $resolver->recipients($all, 2);
    self::assertCount(2, $first_page);
    self::assertSame(array_slice($active, 2, 2), $resolver->recipients($all, 2, end($first_page)));

    // Two unit rules in one list are evaluated independently, in any order.
    $two_units = [new AudienceRule('unit', (string) $it->id()), new AudienceRule('unit', (string) $finance->id(), TRUE)];
    self::assertSame($ids([$anna, $ben, $cara]), $resolver->recipients($two_units));
    self::assertSame($ids([$anna, $ben, $cara]), $resolver->recipients(array_reverse($two_units)));

    // People in a unit that has been made inactive are no longer reached.
    $payroll->setUnpublished()->save();
    $below_finance = [new AudienceRule('unit', (string) $finance->id(), TRUE)];
    self::assertSame($ids([$anna]), $resolver->recipients($below_finance));
    self::assertFalse($resolver->matches($ben, $below_finance));
    $payroll->setPublished()->save();

    // An inactive unit takes everything below it out of use: it is nobody's
    // audience, and the people below it are in no audience above it either.
    $finance->setUnpublished()->save();
    foreach ([$two_units, array_reverse($two_units)] as $rules) {
      self::assertSame($ids([$cara]), $resolver->recipients($rules));
      self::assertFalse($resolver->matches($anna, $rules));
      self::assertFalse($resolver->matches($ben, $rules));
      self::assertTrue($resolver->matches($cara, $rules));
    }
    $whole_company = [new AudienceRule('unit', (string) $company->id(), TRUE)];
    self::assertSame($ids([$cara]), $resolver->recipients($whole_company));
    self::assertFalse($resolver->matches($ben, $whole_company));
    $finance->setPublished()->save();

    // A blocked account is in no audience, however it is asked.
    foreach ([[new AudienceRule('authenticated')], [new AudienceRule('user', (string) $fred->id())], $whole_company] as $rules) {
      self::assertFalse($resolver->matches($fred, $rules));
      self::assertNotContains((int) $fred->id(), $resolver->recipients($rules));
    }
    self::assertFalse($resolver->matches(new AnonymousUserSession(), [new AudienceRule('authenticated')]));

    // The built-in roles are not audiences of the role type.
    self::assertSame([], $resolver->recipients([new AudienceRule('role', 'authenticated')]));
    self::assertFalse($resolver->matches($anna, [new AudienceRule('role', 'authenticated')]));

    // Nothing that depends on assignments is cached past midnight.
    $max_age = $resolver->cacheability($below_finance)->getCacheMaxAge();
    self::assertGreaterThan(0, $max_age);
    self::assertLessThanOrEqual(86400 + 3600, $max_age);

    // An assignment cannot end before it starts.
    $backwards = $this->assign($eve, $engineer, ['start_date' => $tomorrow, 'end_date' => $yesterday]);
    $violations = $backwards->validate();
    self::assertCount(1, $violations);
    self::assertSame('end_date', $violations[0]->getPropertyPath());
    $backwards->delete();

    // Reporting lines run between positions.
    self::assertSame([(int) $anna->id()], $this->container->get(OrganizationManagerInterface::class)->getManagerIds((int) $ben->id()));
  }

  /**
   * Tests that rules survive being stored in a field.
   */
  public function testAudienceField(): void {
    $this->installEntitySchema('entity_test');
    FieldStorageConfig::create([
      'field_name' => 'audience',
      'entity_type' => 'entity_test',
      'type' => 'intranet_audience',
      'cardinality' => -1,
    ])->save();
    FieldConfig::create(['field_name' => 'audience', 'entity_type' => 'entity_test', 'bundle' => 'entity_test'])->save();

    $unit = $this->createUnit('Finance');
    $entity = EntityTest::create([
      'audience' => [
        ['plugin_id' => 'unit', 'target_id' => $unit->id(), 'include_descendants' => 1],
        ['plugin_id' => 'authenticated'],
        ['plugin_id' => ''],
      ],
    ]);
    $entity->save();
    $entity = EntityTest::load($entity->id());

    $items = $entity->get('audience');
    assert($items instanceof AudienceItemList);
    $rules = $items->rules();
    self::assertCount(2, $rules);
    self::assertSame('unit', $rules[0]->pluginId);
    self::assertSame((string) $unit->id(), $rules[0]->targetId);
    self::assertTrue($rules[0]->includeDescendants);
    self::assertNull($rules[1]->targetId);
    // Stored values have one form.
    $row = $this->container->get('database')
      ->query('SELECT audience_target_id, audience_include_descendants FROM {entity_test__audience} WHERE delta = 1')
      ->fetchAssoc();
    self::assertSame(['audience_target_id' => NULL, 'audience_include_descendants' => 0], array_map(static fn ($value) => $value === NULL ? NULL : (int) $value, $row));

    // The unit is named only for readers who may see the organization.
    $resolver = $this->container->get(AudienceResolverInterface::class);
    $summaries = fn (): array => array_map('strval', $resolver->summaries($rules));
    $this->setCurrentUser($this->createUser());
    self::assertSame(['A unit that is not available to you, and the units below it', 'Everyone'], $summaries());
    $this->container->get('entity_type.manager')->getAccessControlHandler('intranet_unit')->resetCache();
    $this->setCurrentUser($this->createUser(['view intranet organization']));
    self::assertSame(['Unit: Finance and the units below it', 'Everyone'], $summaries());

    // A name is escaped once, not twice.
    $unit->set('name', 'R&D')->save();
    self::assertSame('Unit: R&amp;D and the units below it', $summaries()[0]);

    // A default value never applies, even one that arrives in configuration.
    $field = FieldConfig::loadByName('entity_test', 'entity_test', 'audience');
    assert($field instanceof FieldConfig);
    $field->setDefaultValue([['plugin_id' => 'authenticated']])->save();
    self::assertTrue(EntityTest::create()->get('audience')->isEmpty());
  }

  /**
   * Tests that rules are validated however they are submitted.
   */
  public function testAudienceFieldValidation(): void {
    $this->installEntitySchema('entity_test');
    FieldStorageConfig::create([
      'field_name' => 'audience',
      'entity_type' => 'entity_test',
      'type' => 'intranet_audience',
      'cardinality' => -1,
    ])->save();
    FieldConfig::create(['field_name' => 'audience', 'entity_type' => 'entity_test', 'bundle' => 'entity_test'])->save();
    $this->createRole([], 'editor');
    $open = $this->createUnit('Open');
    $closed = $this->createUnit('Closed');
    $closed->setUnpublished()->save();

    $this->setCurrentUser($this->createUser(['view intranet organization']));
    $violations = static function (array $values, ?EntityTest $entity = NULL): array {
      $entity ??= EntityTest::create();
      $messages = [];
      foreach ($entity->set('audience', $values)->validate()->getByFields(['audience']) as $violation) {
        $messages[] = strip_tags((string) $violation->getMessage());
      }
      return $messages;
    };

    self::assertSame([], $violations([
      ['plugin_id' => 'unit', 'target_id' => $open->id(), 'include_descendants' => TRUE],
      ['plugin_id' => 'role', 'target_id' => 'editor'],
      ['plugin_id' => 'authenticated'],
    ]));
    self::assertSame(['The audience type gone does not exist.'], $violations([['plugin_id' => 'gone']]));
    self::assertSame(
      ['The audience type unit needs a target, or was given one it does not use.'],
      $violations([['plugin_id' => 'unit']]),
    );
    self::assertSame(
      ['The audience type authenticated needs a target, or was given one it does not use.'],
      $violations([['plugin_id' => 'authenticated', 'target_id' => '1']]),
    );
    self::assertSame(
      ['The audience type role has nothing below it to include.'],
      $violations([['plugin_id' => 'role', 'target_id' => 'editor', 'include_descendants' => TRUE]]),
    );
    // A hidden unit and one that does not exist get the same answer.
    $unavailable = ['The chosen audience is not available.'];
    self::assertSame($unavailable, $violations([['plugin_id' => 'unit', 'target_id' => $closed->id()]]));
    self::assertSame($unavailable, $violations([['plugin_id' => 'unit', 'target_id' => '9999']]));
    self::assertSame($unavailable, $violations([['plugin_id' => 'role', 'target_id' => 'authenticated']]));
    self::assertSame($unavailable, $violations([['plugin_id' => 'user', 'target_id' => '0']]));

    // A stored rule that this person may not see has to stay as it is.
    $entity = EntityTest::create([
      'audience' => [
        ['plugin_id' => 'unit', 'target_id' => $closed->id()],
        ['plugin_id' => 'role', 'target_id' => 'editor'],
      ],
    ]);
    $entity->save();
    $kept = ['plugin_id' => 'unit', 'target_id' => (string) $closed->id(), 'include_descendants' => FALSE];
    self::assertSame([], $violations([$kept, ['plugin_id' => 'authenticated']], EntityTest::load($entity->id())));
    $restricted = ['This field holds an audience that you are not allowed to change or remove.'];
    self::assertSame($restricted, $violations([['plugin_id' => 'authenticated']], EntityTest::load($entity->id())));
    // Altering it is refused twice over: the new rule points at something
    // hidden, and the stored one is gone.
    self::assertSame(array_merge($unavailable, $restricted), $violations([['include_descendants' => TRUE] + $kept], EntityTest::load($entity->id())));
    // Someone who may see it can remove it.
    $this->setCurrentUser($this->createUser(['administer intranet organization']));
    self::assertSame([], $violations([['plugin_id' => 'authenticated']], EntityTest::load($entity->id())));
  }

}
