# Intranet Core

The base module for building an intranet out of ordinary Drupal modules. There
is no install profile and no distribution: add it to a site you already have.

Intranet Core does two things that every other intranet feature needs.

**It models the organization.**

- Units: departments, teams or any other type you define. Units nest.
- Positions: posts such as "Head of Finance". A position belongs to a unit
  and reports to another position. It exists whether or not someone holds it.
- Assignments: who holds which position, from when to when. A person can
  hold several positions, and one can be marked as acting.

**It answers "who is this for?"**

An audience is a list of rules: a unit (with or without the units below it),
a role, a named person, or everyone. The Audience field type stores those
rules on any entity. A service checks one account against them, or lists the
matching people page by page. Other modules add their own kinds of audience
as plugins.

The Intranet Directory submodule adds an organization chart at
`/organization`, lists the positions of a unit on its page and shows a
person's positions on their profile.

## Requirements

Drupal 11.3 or later. No contributed modules.

## Installation

Install as you would any contributed module, for example with
`composer require drupal/intranet_core`, then enable Intranet Core. Enable
Intranet Directory as well if you want the chart.

## Configuration

1. Go to Administration > Intranet and add units, then positions, then
   assignments. Unit types and their fields are under Unit types.
2. Give the "View the organization" permission to the roles that may see
   who holds which position. "Administer the organization" lets a role
   change all of it, and with that decide who is in the audience of a unit.
3. To target content, add an Audience field to a content type.
4. With Intranet Directory, add a menu link to `/organization`, and choose
   under "Manage display" of unit types and of accounts whether the list of
   positions is shown.

## Adding fields

Units, positions and assignments all take fields. With the Field UI module:

- units: Administration > Intranet > Unit types, then "Manage fields" on a
  type, so each type can have its own fields;
- positions: Administration > Intranet > Position fields;
- assignments: Administration > Intranet > Assignment fields.

"Manage form display" and "Manage display" are on the same pages. Units and
positions come with a Teaser view mode for lists and cards, and you can add
more view modes under Structure > Display modes.

## Theming

The module prints no styling of its own, so it fits a theme or a design
system without undoing anything.

Each entity is rendered through a template: `intranet-unit.html.twig`,
`intranet-position.html.twig` and `intranet-assignment.html.twig`. Copy one
into your theme to change the markup, or use a more specific name:

```
intranet-unit--teaser.html.twig
intranet-unit--department.html.twig
intranet-unit--department--teaser.html.twig
intranet-unit--12.html.twig
```

Positions and assignments have the same names without the type. In the
template, `content` holds the fields as set under "Manage display", and
`entity`, `label`, `url`, `view_mode`, `bundle` and `active` are there to
feed the components of your design system. Classes follow the pattern
`intranet-unit`, `intranet-unit--teaser`, `intranet-unit--inactive`.

Intranet Directory has templates for the chart and for the two lists of
positions, and they can be overridden in the same way.

## What counts as in force

People without the administer permission see, and audiences contain, only
what is in force:

- a unit is active when it and every unit above it are active, so making a
  department inactive takes everything below it out of use;
- a position is active when it is active and its unit is;
- an assignment is in force when it is active, today falls inside its period,
  its position is active and the person's account is not blocked.

"Today" is the date in the site's default timezone. Run cron at least daily,
soon after midnight if you can: Views with tag based caching and pages
cached for anonymous visitors follow assignments that start or end only
once cron has run.

Units and positions keep revisions. The forms create a new revision unless
the editor clears that checkbox, and an earlier revision can be restored
from the Revisions tab. A revision that points at a unit or position that
has since been deleted cannot be restored.

## For developers

```php
use Drupal\intranet_core\AudienceResolverInterface;

$resolver = \Drupal::service(AudienceResolverInterface::class);
$rules = $node->get('field_audience')->rules();

// Is this person in the audience?
$resolver->matches($account, $rules);

// Who is in the audience? 500 user IDs at a time.
$uids = $resolver->recipients($rules, 500, $last_uid);
```

Rules are alternatives: one match is enough. An empty list matches nobody,
and so does a rule whose plugin is missing. Anonymous visitors and blocked
accounts are never in an audience. Decide in your own module what "no
audience set" means.

To add a kind of audience, put a class in `src/Plugin/IntranetAudience` with
the `#[IntranetAudience]` attribute and extend `AudienceBase`. It must answer
both for one account (`matches()`) and as a query (`recipientQuery()`), and
the two must agree. `intranet_core.api.php` documents the alter hook.

`OrganizationManagerInterface` answers who holds a position, which units a
person is in and who they report to. `UnitHierarchyInterface` gives the units
above and below a unit.

The unit tree is mirrored in the `intranet_unit_hierarchy` table. After
writing units straight to the database, run `drush intranet:rebuild-hierarchy`.
Code that moves several units inside one database transaction should wrap it
in `UnitHierarchyInterface::locked()`.

## What this module does not do

It does not restrict access to content. The audience field records who
something is meant for; nothing is hidden from anyone until a module that
enforces it is installed. See `docs/features.md` for the planned modules.

## Maintainers

- Eleo Basili ([eleonel](https://www.drupal.org/u/eleonel))

## License

GPL-2.0-or-later, the same as Drupal. See `LICENSE.txt`.
