# Organisation Module (Developer Documentation)

## Overview

The Organisation module provides APIs and data structures for managing organisations and teams in a multi-level hierarchy within a Laravel application.

---

## Folder Structure

```
docs/
├── user/
│   └── organisation.md
├── developer/
│   └── organisation.md
```

---

## API Endpoints

The module has no JSON API yet: organisations, teams and members are managed through its web
pages (`routes/web.php`).

To add one, follow the platform convention (foundation `docs/developer/api.md`): declare it in
`composer.json` under `extra.platform.api` with prefix `organisation`, put the routes in
`routes/api.v1.php`, and they are served at `/api/organisation/v1/...`.

---

## Data Structure

### Organisation Schema

| Field         | Type      | Description              |
| ------------- | --------- | ------------------------ |
| `uid`         | string    | Unique identifier        |
| `name`        | string    | Organisation name        |
| `description` | string    | Organisation description |
| `status`      | string    | active / inactive        |
| `created_at`  | timestamp | Creation timestamp       |
| `updated_at`  | timestamp | Last updated timestamp   |

---

## Request Examples

### Create Organisation

```json
{
    "name": "Example Organisation",
    "description": "This is an example organisation",
    "status": "active"
}
```

---

### Create Team

```json
{
    "name": "Engineering Team",
    "organisation_uid": "01KEH18TZWDA2FFPRXA3F60951",
    "status": "active"
}
```

---

## Response Format

All API responses follow this structure:

```json
{
    "status": 200,
    "message": "Request successful",
    "response_schema": {
        "data": []
    }
}
```

---

## Error Handling

| Code  | Meaning          |
| ----- | ---------------- |
| `400` | Bad Request      |
| `404` | Not Found        |
| `409` | Conflict         |
| `422` | Validation Error |

---

## Notes

* All endpoints follow REST conventions
* UID is required for update/delete operations
* Ensure validation before API calls
* Designed for scalability with multiple organisations

---

## Roles per organisation

A user's place in an organisation is two rows:

- `model_has_organisations`: the membership (shared with other models such as integrations);
- `organisation_user_roles`: what depends on it: `role` (`member` | `org-admin`), `status`, audit. Its `(organisation_id, user_id, user_type)` is a foreign key to the membership's primary key, cascading on delete, so the membership is stored once and the role goes with it.

Rules (`OrganisationAccess`, used by community, event and commerce):

- **super-admin**: every organisation, inactive ones too (nobody else can open those, and only a super-admin makes one active again);
- **org-admin**: only the organisations where their role is `org-admin`. Being org-admin of one gives nothing in another: there the person is what their role there says (usually `member`);
- **member**: can view the organisation.

The global `admin` role grants no organisation. It only opens the admin menus and permissions, and `OrganisationRoles` keeps it in step: a user holds it while they are org-admin somewhere.

### Making an organisation inactive

Super-admins only, and not while another module has a reason against it. A module says so in its service provider; the message shows at *Status* (422):

```php
// organisation 2.10 and later
if (class_exists(OrganisationClosing::class)) {
    OrganisationClosing::blocker('event', fn (Organisation $o): array => ['It has an event that is not over yet: Annual Meet.']);
}
```

Write through `OrganisationRoles::join()`, `setRole()`, `leave()` (or the user's `assignOrganisation()` / `removeOrganisation()`, which call them). A membership made by other code gets a `member` row from `OrganisationRoles::heal()`.

Screens: **People and roles** (`organisation-people-table`) and **Teams** (`organisation-team-table`), for super-admins and the organisation's org-admins.

## Questions other modules ask on the organisation's forms

`Support\OrganisationQuestions` (a singleton) lets a module ask something about an organisation on the organisation's own forms, without this module knowing it. The community module asks *What kind of community is it?* this way.

```php
app(OrganisationQuestions::class)->add('community_category', [
    'field' => fn () => ['label' => 'What kind of community is it?', 'type' => 'select', 'options' => [...]],
    'rules' => fn () => ['string', Rule::in([...])],   // "required" or "nullable" is added
    'value' => fn (Organisation $o) => ...,            // the answer now, or null
    'save' => fn (Organisation $o, $value, ?int $by) => ..., // only called with an answer
    'required_on_start' => true,
], 10);
```

| Form | Shown | Required |
|---|---|---|
| Start hosting (`organisation-start-hosting`) | when *A community* is chosen (`showWhen host_type = community`) | when `required_on_start` |
| Profile (`organisation-profile`), under About | for a community's page: `showWhen is_community` (the record's `is_community`, false only for `host_type` personal) | no |
| Organisation (`organisation-details`, super-admins) | always | no |

An empty answer keeps the one there is. Start hosting saves the answers inside the transaction that creates the organisation. `values($organisation)` gives the answers and `is_community` (the profile form's data and the organisation record carry them). The form schemas are in the database: `organisation:seed` rebuilds them, and a module that adds a question calls `OrganisationQuestions::syncForms()` in its own seed.

## Items other modules add to the Organisation menu

`Support\OrganisationMenu` (a singleton) lets a module put its pages in the Organisation menu, after the module's own items, so organisers find what concerns their organisation in one place. The community module adds Members, Applications and Membership form this way when its setting `organisation_menu` is on.

```php
app(OrganisationMenu::class)->add('community', fn () => $on ? [
    ['key' => 'community-members', 'icon' => 'fas fa-address-book', 'label' => 'Members',
     'table' => 'community-member-table', 'permission' => 'manage-community'],
] : [], 20);   // order among the modules that add items
```

An entry is a sidebar entry as a module declares it (`key`, `icon`, `label`, `route` and `params`, `permission`, `children`), plus `table`: a table schema's slug, linked by its uid when the menu is written (a table not made yet: the item is written without a link). A callable is read when the menu is written, so it can follow a setting. `organisation:seed` writes the menu (`OrganisationSeeder::sidebar()`: own items, then the added ones); after a setting changes, the module calls `OrganisationMenu::sync()`, which writes it again and its sidebar items. Items no longer added are hidden (inactive), not deleted.

## The public page's buttons in the API

The public list goes by name, test organisations last: `is_test` = `1` in `organisation_metas` (`OrganisationProfile::TEST`; there is no screen for it). Other modules' lists do the same with `PublicOrganisations::testLast($query, $organisationIdColumn)`.

`GET /api/organisation/v1/public/organisations/{uid}` gives `actions`: the buttons `Support\PublicPage` collects for this viewer (signed in by session or Bearer token), in order: `{key, label, url, variant: primary|outline|success|muted, note}`. Keys today: `membership` (community module: Join as member, or where their membership stands) and `donate` (payment module). An app may draw its own screen for a key it knows; for any other it opens `url`.
