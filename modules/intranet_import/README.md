# Intranet Import

Imports organizational units, positions and assignments from CSV files.
Importing a file again updates what was imported before, so a nightly export
from an HR system can be loaded as it is.

## Requirements

- Intranet Core

## Installation

Enable the module and give the permission "Import the organization from CSV
files" to the people who run imports.

## Using it

In the browser: Administration > Intranet > Import. Tick "Only check the
file" to see what would happen without saving anything.

From the command line, which has no time limit:

```
drush intranet:import units units.csv
drush intranet:import positions positions.csv
drush intranet:import assignments assignments.csv --dry-run
```

Import units first, then positions, then assignments.

## The files

Comma separated, with the names of the columns on the first line. The order
of the columns and of the lines does not matter.

| File | Required columns | Optional columns |
| --- | --- | --- |
| Units | external_id, name | type, parent, weight, status |
| Positions | external_id, title, unit | reports_to, status |
| Assignments | user, position, start_date | end_date, is_primary, is_acting |

- `parent`, `unit`, `reports_to` and `position` hold external IDs.
- `user` is a user name or an email address. Accounts are not created.
- Dates are written as 2026-01-31. Yes and no columns take yes, no, 1 or 0.
- `type` is the machine name of a unit type. Without it a new unit gets the
  first unit type of the site. The type of an existing unit is not changed.
- A column that is left out is not touched. A column that is present and
  empty clears the value: an empty `parent` moves the unit to the top.

## How rows are matched

- Units and positions: on the external ID.
- Assignments: on the person, the position and the start date. To end an
  assignment, import the same line with an end date.

## Problems in a file

Every row is checked the way the forms check it. A row with a problem is
reported with its line number and left out, and the other rows are imported.
Nothing is deleted by an import.

## Maintainers

- Eleo Basili ([eleonel](https://www.drupal.org/u/eleonel))
