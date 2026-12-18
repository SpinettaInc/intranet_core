<?php

declare(strict_types=1);

namespace Drupal\Tests\intranet_access\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\intranet_core\Kernel\IntranetKernelTestBase;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that content is limited to its audience.
 */
#[Group('intranet_access')]
#[RunTestsInSeparateProcesses]
final class AudienceAccessTest extends IntranetKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'text', 'filter', 'intranet_access'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('intranet_access', ['intranet_access_rule']);
    $this->installConfig(['node', 'filter']);
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_audience',
      'entity_type' => 'node',
      'type' => 'intranet_audience',
      'cardinality' => -1,
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_audience',
      'entity_type' => 'node',
      'bundle' => 'page',
      'label' => 'Audience',
    ])->save();
  }

  /**
   * Tests pages, lists, authors, the bypass and changes in the organization.
   */
  public function testAudienceLimitsContent(): void {
    $finance = $this->createUnit('Finance');
    $payroll = $this->createUnit('Payroll', $finance);
    $clerk = $this->createPosition('Clerk', $payroll);
    $author = $this->createUser(['access content']);
    $insider = $this->createUser(['access content']);
    $outsider = $this->createUser(['access content', 'edit any page content']);
    $auditor = $this->createUser(['access content', 'bypass intranet audience restrictions']);
    $assignment = $this->assign($insider, $clerk);

    $open = $this->createNode('Open', $author, []);
    $limited = $this->createNode('Limited', $author, [
      ['plugin_id' => 'unit', 'target_id' => $finance->id(), 'include_descendants' => 1],
    ]);
    $draft = $this->createNode('Draft', $author, [
      ['plugin_id' => 'unit', 'target_id' => $finance->id(), 'include_descendants' => 1],
    ], FALSE);

    // Content without an audience is what it always was.
    foreach ([$author, $insider, $outsider, $auditor] as $account) {
      self::assertTrue($open->access('view', $account));
    }
    self::assertSame(['Open'], $this->listed($this->createUser()));

    // The audience, the author and the auditor get in. Nobody else does,
    // not even with the permission to edit that kind of content.
    self::assertTrue($limited->access('view', $insider));
    self::assertTrue($limited->access('view', $author));
    self::assertTrue($limited->access('view', $auditor));
    self::assertFalse($limited->access('view', $outsider));
    self::assertFalse($limited->access('update', $outsider));
    self::assertFalse($limited->access('view', $this->createUser()));
    self::assertFalse($draft->access('view', $insider));

    // Lists say the same.
    self::assertSame(['Limited', 'Open'], $this->listed($insider));
    self::assertSame(['Limited', 'Open'], $this->listed($author));
    self::assertSame(['Limited', 'Open'], $this->listed($auditor));
    self::assertSame(['Open'], $this->listed($outsider));

    // Somebody who joins the unit gets in without the content being saved
    // again, and somebody who leaves is out.
    $second = $this->assign($outsider, $clerk);
    $this->resetAccess();
    self::assertTrue($limited->access('view', $outsider));
    self::assertSame(['Limited', 'Open'], $this->listed($outsider));
    $second->delete();
    $assignment->set('end_date', '2001-01-01')->set('start_date', '2000-01-01')->save();
    $this->resetAccess();
    self::assertFalse($limited->access('view', $insider));
    self::assertSame(['Open'], $this->listed($insider));
    self::assertSame(['Open'], $this->listed($outsider));

    // Taking the audience off opens the content again.
    $limited->set('field_audience', [])->save();
    $this->resetAccess();
    self::assertTrue($limited->access('view', $insider));
    self::assertSame(['Limited', 'Open'], $this->listed($insider));

    // A rule of a kind that is no longer installed matches nobody.
    $limited->set('field_audience', [['plugin_id' => 'gone', 'target_id' => '1']])->save();
    $this->resetAccess();
    self::assertFalse($limited->access('view', $insider));
    self::assertSame(['Open'], $this->listed($insider));
    self::assertSame(['Limited', 'Open'], $this->listed($author));
  }

  /**
   * Creates a page.
   *
   * @param string $title
   *   The title.
   * @param \Drupal\user\UserInterface $author
   *   The author.
   * @param array<int, array<string, mixed>> $audience
   *   The audience field values.
   * @param bool $published
   *   Whether the page is published.
   */
  protected function createNode(string $title, UserInterface $author, array $audience, bool $published = TRUE): NodeInterface {
    $node = Node::create([
      'type' => 'page',
      'title' => $title,
      'uid' => $author->id(),
      'status' => $published,
      'field_audience' => $audience,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Gets the titles of the published pages a person finds in a list.
   *
   * @return string[]
   *   The titles in alphabetical order.
   */
  protected function listed(UserInterface $account): array {
    $this->setCurrentUser($account);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(TRUE)->condition('status', 1)->sort('title')->execute();
    return array_values(array_map(static fn (NodeInterface $node): string => (string) $node->label(), $storage->loadMultiple($ids)));
  }

  /**
   * Forgets access results worked out earlier in the request.
   */
  protected function resetAccess(): void {
    $this->container->get('entity_type.manager')->getAccessControlHandler('node')->resetCache();
    drupal_static_reset('node_access_grants');
  }

}
