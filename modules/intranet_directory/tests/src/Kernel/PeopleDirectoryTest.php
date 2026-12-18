<?php

declare(strict_types=1);

namespace Drupal\Tests\intranet_directory\Kernel;

use Drupal\Core\Url;
use Drupal\intranet_directory\ReportingLines;
use Drupal\Tests\intranet_core\Kernel\IntranetKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the people directory and the reporting lines.
 */
#[Group('intranet_directory')]
#[RunTestsInSeparateProcesses]
final class PeopleDirectoryTest extends IntranetKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['intranet_directory'];

  /**
   * Tests who is listed, the filters, the profile and who gets in.
   */
  public function testDirectory(): void {
    $finance = $this->createUnit('Finance');
    $payroll = $this->createUnit('Payroll', $finance);
    $legal = $this->createUnit('Legal');
    $head = $this->createPosition('Head of finance', $finance);
    $clerk = $this->createPosition('Clerk', $payroll, $head);
    $lawyer = $this->createPosition('Lawyer', $legal);
    $anna = $this->createUser([], 'anna');
    $ben = $this->createUser([], 'ben');
    $carla = $this->createUser([], 'carla');
    $gone = $this->createUser([], 'dora');
    $gone->block()->save();
    $this->assign($anna, $head);
    $this->assign($ben, $clerk);
    $this->assign($carla, $lawyer);
    $this->assign($gone, $clerk);
    $former = $this->createUser([], 'erik');
    $this->assign($former, $clerk, ['start_date' => '2000-01-01', 'end_date' => '2001-01-01']);

    $viewer = $this->createUser(['access user profiles', 'view intranet organization'], 'viewer');
    $this->setCurrentUser($viewer);

    // Everyone who is active, with what they do today.
    $page = $this->page();
    self::assertSame(['anna', 'ben', 'carla', 'erik', 'viewer'], $this->names($page));
    self::assertStringContainsString('Clerk, Payroll', $page);
    self::assertStringNotContainsString('dora', $page);

    // By unit, with the units below it. Somebody whose assignment has ended
    // is no longer part of the unit.
    self::assertSame(['anna', 'ben'], $this->names($this->page(['unit' => $finance->id()])));
    self::assertSame(['ben'], $this->names($this->page(['unit' => $payroll->id()])));
    self::assertSame(['carla'], $this->names($this->page(['unit' => $legal->id(), 'name' => 'arl'])));
    self::assertStringContainsString('Nobody matches the search.', $this->page(['name' => '%']));
    // A unit that does not exist is no filter.
    self::assertCount(5, $this->names($this->page(['unit' => 999])));

    // The page needs both permissions.
    $url = Url::fromRoute('intranet_directory.people');
    self::assertTrue($url->access($viewer));
    self::assertFalse($url->access($this->createUser(['access user profiles'])));
    self::assertFalse($url->access($this->createUser(['view intranet organization'])));

    // Reporting lines follow the positions.
    $lines = $this->container->get(ReportingLines::class);
    self::assertSame([(int) $anna->id()], $lines->managers((int) $ben->id()));
    self::assertSame([(int) $ben->id()], $lines->directReports((int) $anna->id()));
    self::assertSame([], $lines->directReports((int) $ben->id()));
    self::assertSame([], $lines->managers((int) $carla->id()));

    // They show on the profile once the display has them.
    $this->container->get('entity_display.repository')
      ->getViewDisplay('user', 'user')
      ->setComponent('intranet_reporting')
      ->save();
    $builder = $this->container->get('entity_type.manager')->getViewBuilder('user');
    $build = $builder->view($ben);
    $profile = (string) $this->container->get('renderer')->renderRoot($build);
    self::assertStringContainsString('Reports to', $profile);
    self::assertStringContainsString('anna', $profile);
    self::assertStringNotContainsString('Direct reports', $profile);
    $build = $builder->view($anna);
    $profile = (string) $this->container->get('renderer')->renderRoot($build);
    self::assertStringContainsString('Direct reports', $profile);
    self::assertStringNotContainsString('Reports to', $profile);
  }

  /**
   * Renders the directory.
   *
   * @param array<string, mixed> $query
   *   The query string.
   */
  protected function page(array $query = []): string {
    $request = Request::create('/people', 'GET', $query);
    $request->setSession($this->container->get('request_stack')->getCurrentRequest()->getSession());
    $this->container->get('request_stack')->push($request);
    $build = $this->container->get('class_resolver')
      ->getInstanceFromDefinition('\Drupal\intranet_directory\Controller\PeopleDirectoryController')
      ->page($request);
    $html = (string) $this->container->get('renderer')->renderRoot($build);
    $this->container->get('request_stack')->pop();
    return $html;
  }

  /**
   * Gets the names of the people listed on a page.
   *
   * @return string[]
   *   The names in the order of the page.
   */
  protected function names(string $html): array {
    preg_match_all('#<li class="intranet-people__person">\s*<a href="[^"]*">([^<]+)</a>#', $html, $matches);
    // The first account of the site has a random name: leave it out.
    return array_values(array_intersect($matches[1], ['anna', 'ben', 'carla', 'dora', 'erik', 'viewer']));
  }

}
