# Intranet Directory

Shows the organization that Intranet Core models.

- An organization chart at `/organization`: every active unit as a nested
  list, with its positions and who holds them. When the organization has more
  than 300 positions the chart lists units only, and each unit's page lists
  its own positions.
- The positions in a unit, on the unit's page.
- The positions a person holds, on their profile.
- Who a person reports to and who reports to them, on their profile.
- A people directory at `/people`, with a search by name and a filter by
  unit that includes the units below it. It lists active accounts and needs
  the permissions "View user information" and "View the organization".

## Requirements

Intranet Core.

## Configuration

1. Give the "View the organization" permission to the roles that may see it.
2. Add menu links to `/organization` and `/people` where your site needs
   them.
3. The lists on unit pages and profiles are extra fields. Show, hide or move
   them under "Manage display" of each unit type and of user accounts.

The lists are plain HTML lists with labels for screen readers and no styling
of their own. Override the templates in `templates/` from your theme to
change the markup.
