# Intranet Access

Limits content to the audience set on it. Without this module the Audience
field of Intranet Core only records who something is for.

## Requirements

- Intranet Core
- Node (Drupal core)

## Installation

Enable the module, then rebuild content permissions when Drupal asks for it
(Administration > Reports > Status report).

## Configuration

1. Add a field of the type Audience to a content type. A content type can
   have more than one; their rules are added together.
2. Give the permission "View content whatever its audience" to the people
   who have to see everything, such as auditors. Site administrators with
   "Bypass content access control" already do.

## How it works

- Content with no audience is not affected.
- Content with an audience can be opened by the people in that audience, by
  its author and by people with the permission above. Nobody else can view,
  edit or delete it, whatever their other permissions.
- Lists follow: Views, search results, feeds, JSON:API collections and
  anything else that uses access-checked queries.
- When someone joins or leaves a unit, or an assignment starts or ends,
  access follows without the content being saved again.
- A rule of a kind that is no longer installed matches nobody.
- Unpublished content keeps the rules of Drupal core, and the audience
  applies on top.

## Files

A file attached to restricted content is only protected when it is stored in
the private file system. Files in the public file system can be downloaded
by anyone who has the address.

## What this module does not do

- It covers content (nodes) only. Media, comments and other entity types are
  not restricted.
- It does not add data classification labels.

## Maintainers

- Eleo Basili ([eleonel](https://www.drupal.org/u/eleonel))
