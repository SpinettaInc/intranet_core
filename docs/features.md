# Features and module map

This is the plan for the whole set of Intranet modules. "Built" means the
code is in this repository and tested. Everything else is planned.

The split follows three rules:

- Core holds only what every other module needs.
- A feature gets its own project when a site could sensibly run without it.
- Anything that is only configuration (a content type, a view, a role) ships
  as a recipe, so the site owns it after it is applied.

Existing Drupal modules are used wherever they already do the job.

## Core project

### intranet_core (built)

- Organizational units with types, nesting, weight and an external ID
- Positions with a unit, a reporting line and an external ID
- Assignments with start and end dates, main position and acting flags
- Revisions on units and positions, with a Revisions tab to restore one
- Protection against loops in the unit tree and in reporting lines, for
  forms and for code, and safe when two people move units at once
- Units that still contain units or positions cannot be deleted
- Indexed lookup of "a unit and everything below it"
- One definition of what is in force, used by entity access, access checked
  queries (lists, autocomplete, Views, JSON:API) and audiences alike:
  - an inactive unit takes everything below it out of use
  - a position needs an active unit
  - an assignment needs today inside its period, an active position and an
    account that is not blocked
- The external ID is visible to administrators only
- Audience plugin type with four plugins: everyone, unit, role, person
- Audience field type, widget and formatter
- Audience rules are validated wherever Drupal validates an entity: forms,
  JSON:API and REST. Code that saves without validating is trusted, as with
  any Drupal field
- A rule an editor may not see is shown without its target, and cannot be
  changed or removed by that editor
- Audience resolver: match one account, or list recipients in pages. Empty
  lists, missing plugins, anonymous visitors and blocked accounts never match
- Whatever is rendered from assignments varies by the date in the site
  timezone, so it is built again on a new day. Views with tag based
  caching and the page cache for anonymous visitors follow at the next
  cron run
- Storage refuses loops, and units or positions that point at something
  deleted, also for code and for revision reverts
- Admin screens under Administration > Intranet
- Fields can be added to units (per type), positions and assignments
  through the Field UI
- A Twig template per entity type with suggestions by view mode, type and
  ID, a Teaser view mode for units and positions, and no styling imposed
- Views data for all three entities
- Drush command to rebuild the unit tree table
- Interfaces for the services other modules call
- Selection handlers for entity reference fields that point at units,
  positions or assignments; an assignment is found by person or position
- The organization is always live: units and positions are not staged in
  workspaces

### intranet_directory, submodule (partly built)

- Organization chart as nested, labelled lists, usable with a keyboard and
  a screen reader (built)
- The positions of a unit and who holds them, on the unit's page (built)
- A person's positions on their profile (built)
- Twig templates for all three, with no styling imposed (built)
- Searchable people directory with filters by unit and location
- Profile fields: photo, phone, pronouns, about, skills, working hours
- "Reports to" and "direct reports" on the profile
- Locations (offices and sites), separate from the reporting structure

### intranet_access, submodule

- Restrict content to an audience, starting with nodes
- Enforcement in listings, search results, files, feeds and JSON:API
- Data classification labels that are enforced, not just shown

### intranet_import, submodule

- Import units, positions and assignments from CSV
- Repeatable imports matched on the external ID

## Separate projects

### People and identity

**intranet_identity** (the SSO and sync module)
- Sign in with OpenID Connect or SAML, using the existing contrib modules
- Map claims and groups to roles, units and positions
- Create accounts on first sign in
- Scheduled sync from Entra ID, Google Workspace, LDAP or SCIM
- Block accounts and end assignments when someone leaves
- Option to allow sign in through SSO only

**intranet_security**
- Require sign in for the whole site, with exceptions for SSO and webhooks
- Private files only
- Glue and sensible defaults for TFA, password policy and automatic logout
- Session limits
- A security checklist on the status report

**intranet_audit**
- Record sign ins, role and permission changes, exports and views of
  restricted content
- Send the log to an external system so site admins cannot edit it
- Retention period

### Communication

**intranet_news**
- News with audience targeting
- Pinned and featured items, scheduled publishing, expiry
- Emergency alerts: a site wide banner for a unit, a location or everyone

**intranet_acknowledgements** (must read)
- Ask an audience to confirm they have read something
- Works on any entity type
- The list of people is fixed per revision, so the record stays true
- Ask again when the content changes
- Due dates, reminders, a report per unit, export

**intranet_notifications**
- Notifications in the site, by email, or as a daily or weekly digest
- Each person chooses what they receive, with categories they cannot turn off
- Channel plugins; Teams and Slack as a submodule
- Sent in batches so a message to everyone does not time out

**intranet_social**
- Reactions, comments, bookmarks and mentions
- Recognition (kudos)

### Content

**intranet_knowledge**
- Knowledge base with an owner and a review date on every page
- "Needs review" list and reminders to owners
- Handover of pages when an owner leaves

**intranet_documents**
- Folders and documents built on core Media
- Versions, and search inside files
- Links to files held in SharePoint, OneDrive, Google Drive, Dropbox or Box

**intranet_events**
- Events with registration, capacity and a waiting list
- Calendar view and calendar file export

**intranet_search**
- One search across content, people and documents
- Results respect access
- Promoted results and an acronym glossary

### Workspaces

**intranet_spaces**
- Team, project and community spaces built on the Group module
- Membership, roles per space, open or members only
- Space membership as an audience

### Later

- intranet_home: personal start page with quick links and widgets
- intranet_booking: rooms and equipment with conflict checks
- intranet_onboarding: checklists by position or unit
- intranet_lms: assign Drupal LMS courses by audience, progress on the profile
- intranet_m365 and intranet_google: calendars, files and profile photos
- intranet_analytics: reach of news, must read completion, search terms
- intranet_ai: summaries and answers that respect access
- intranet_migrate: from Open Intranet, Open Social and SharePoint lists

### Recipes, not modules

- Starter: news, knowledge base, events and directory for a small organization
- Government: the starter plus the security, audit and classification defaults
- Demo content
- Forms (help requests, surveys), FAQ, polls and ideas, built on Webform
  and core

## First release

In order: core, directory, CSV import, node access, identity, news,
acknowledgements, notifications, search, then the starter recipe and demo
content.

## Known gaps in what is built

- The audience widget is tested without JavaScript only. Showing and hiding
  the target by audience type has no automated test.
- Tests run on SQLite. MySQL and PostgreSQL are covered by drupal.org CI
  once the project is there.
- Drupal 12 is not declared or tested yet.
- The chart puts every unit on one page. Positions are left out above 300
  and shown on each unit's page, which lists all positions of that unit.
- Units, positions and assignments have no bulk delete.
- A rule whose audience type is no longer installed can be removed by an
  administrator but not replaced in the same step, so on a required field
  with one value it has to be replaced through code or the API.
- Publishing per translation, which Content Translation adds, is honoured
  on pages, in the chart, the lists of positions, audience summaries and
  autocomplete. A View that lists translations can still show the name of
  one that is unpublished on its own. "Active" is the switch this module
  works with.

## Open decisions

- **Name.** "intranet" on drupal.org belongs to a module from 2009 with no
  releases. Either ask to take over that name or keep `intranet_core` as the
  root project.
- **Person data.** Fields on the user account, or the Profile module.
