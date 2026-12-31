# Changelog

All notable changes to this package are documented here.
Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow [SemVer](https://semver.org/).

## [Unreleased]

### Changed (31 Dec): the logo and the cover are no longer cut
- **A cover is kept 3:1 (1800 × 600) and a logo 1:1 (800 × 800), and every page shows them so.** Choosing one opens a box of that shape: move and zoom the picture, with small pictures of how it will look; for a logo the circle is marked. A cover of another shape is whole, its sides filled with a blurred copy.
- Pictures uploaded before are put in the shape by a migration, whole; the old file stays, so it can be undone.
- The public page shows its cover 3:1 at any width, the public list of communities too.
- Needs user-interface 2.17.

### Fixed (30 Dec): after the review
- **`PUT /organisations/{uid}` without a `status` keeps the one it has.** For a super-admin it became active.

### Fixed (30 Dec): a super-admin can open and edit an inactive organisation
- **An inactive organisation was locked for super-admins too**: not in the switcher at the top, no *Edit*, and none of its events, members, orders or payments. So nobody could make it active again. Now a super-admin works in it as in any other; the switcher marks it *Inactive*. Its own admins, crew and members stay out until it is active, as before.
- `OrganisationAccess::adminOrganisationIds()` and `OrganisationContext::available()` give a super-admin every organisation but deleted ones.

### Added (30 Dec): an organisation in use can't be made inactive
- **Other modules say why an organisation must stay active** (`Support\OrganisationClosing::blocker()`): the event module does while it has events that are not over yet. The form shows the reason at *Status*; `DELETE /organisations/{uid}` answers 422 with it.

### Changed (30 Dec): People and roles is easier to read
- **The list** shows each person with their picture or initials, the role as a badge and the email (record component `person.summary`). The organisation shows only in a list of several, not when one is chosen at the top.
- **An opened person** is the record component `person.details`; *Role* and *Remove from the organisation* stay below it.
- `/organisation-people/data` has `picture`, `role_tone`, `organisation_label` and `self_note`. `/organisation-people/{uid}/summary` stays for a list that names it.
- Needs user-interface 2.16. Run the module's seeder: it gives the list its components; a row component an admin set stays.

### Added (24 Dec): test organisations come last
- **An organisation marked as a test (`is_test` = `1` in `organisation_metas`) comes after the others** in the public list of communities. `PublicOrganisations::testLast()` gives other modules the same order. Nothing else changes for it; there is no screen for the mark.

### Added (23 Dec): pages of one organisation follow the header
- **`Http\Controllers\Concerns\FollowsHeaderOrganisation`** for a page about one organisation (its settings, its money): it shows the one chosen in the header, or *Choose an organisation first* (`organisation::context.choose`). `OrganisationContext::working()` gives that organisation.

### Changed (23 Dec): All organisations
- ***All organisations* is first in the header's list**, and everyone with more than one organisation has it, not only super-admins. For them it means all of their own.

### Fixed (23 Dec)
- **Choosing *All organisations*, or another one, left the old one on the page** when its address had the organisation in it (people and roles, teams, an organisation's own pages).
- **People and roles, and Teams, follow the organisation chosen in the header**; before, only one in the address.

### Fixed (22 Dec): what a person downloads about themselves
- **Their role in each organisation is in it.** Run the module's seeder after the update.

### Added (22 Dec): History tab
- **Records open with a History tab** for super-admins and the organisation's admins. After the update, run the module's seeder once: it adds the tab to the tables.

### Added (22 Dec)
- **Organisations, people, roles and teams are in the activity log** (`Support\OrganisationActivity`): who made or changed one, and who added, removed or gave a role to whom (a person is their uid only).

### Changed (22 Dec): 0 = the system (team rule)
- **`created_by` / `updated_by` are a user's id, `0` for the system (a seeder, a job, a visitor not signed in), and empty only when our code forgot to say who**, so a mistake can be found (foundation `Support\Author`). Migration `2026_12_22_000009_organisation_authors_zero_is_system`: the columns are nullable with no default and no foreign key to users, and the rows that were empty, which meant the system, become 0.

### Fixed (22 Dec)
- **An organiser is shown as *Organiser* in the activity log**, before as *Person*: foundation is now told which organisations a person administers (`HostAccess::resolveOrganisationsUsing()`).

### Fixed (review, 21 Dec)
- **Needs user-interface 2.11** (`composer.json`): the release whose form and table schemas hold UUIDs, and the profile form's `currentImage`. Seeding before its migration has run works too: a form or table schema's uid fits its column (`Uid::makeFor()`).
- **Teams follow an account** (`Support\AccountData`): merging two accounts moves the old one's teams to the account kept (each once), and deleting an account takes it out of its teams. Before, the old account stayed listed and the kept one was missing.

### Fixed (19 Dec)
- **Old links (ULIDs) are converted only while this module's uid migration has run**: not before `migrate`, and not after a rollback, when a redirect to the new uid found nothing (foundation `Uid::acceptLegacyFor()` with the migration's name).

### Added (19 Dec)
- **Whose data reports and dashboard numbers read** (`Support\ReportOrganisations`, given to foundation's `ReportScope`): the organisation chosen in the header when the person administers it, else every one they administer; one they only belong to: none of it. A super-admin chooses an organisation first (reports over all organisations come later).

### Changed (17 Dec)
- **The profile form is in steps down the left** (form schema `organisation-profile`, `layout: steps` + `stepsNav: side`, like the event form): About · Contact · Social links · Office bearers · Look and public page (logo, cover, page colour, the public page switch) · Terms and privacy; the optional ones say so. Editing, any step opens at once and Save is on each. Run `php artisan organisation:seed` to rebuild the form.
- **The current logo and cover show in Edit profile**, under their upload boxes; a newly chosen picture shows instead until saved (QA-040; needs user-interface's `currentImage`). On shoz.in a community with no logo uploaded shows its first letter, as before.

### Fixed (18 Dec, QA)
- **A changed logo or cover shows at once.** Their addresses were the same before and after a change while browsers keep the picture for an hour, so the old one stayed (found in the host UI test). They now end in `?v=` and a tag of the stored file's name: `OrganisationProfile::logoUrl()` / `coverUrl()`, used by Edit profile, the profile pages, the public page and the public API (`logo_url`, `cover_url`).
- **Texts stop at their limit with a counter** (QA-036): About (5000), the tagline and the other texts of the profile form can't be typed past their limit, with *120 / 5000* under them (form key `showCount`, user-interface). Rich text for About: later.

### Fixed (17 Dec, QA)
- **Links without https://** (QA-035): website, social and policy links typed as `fb.com/ourclub` or `www.club.org` are saved with `https://`; a social link's `http://` becomes `https://`. They are text boxes now (the browser refused them as web addresses), with the web-address keyboard on phones.

### Fixed (16-17 Dec, QA)
- **A new team saves with nobody ticked** (was *The user uids field must be an array.*): an empty or false "Members of the team" is no members.
- **Add person, saved empty:** *Choose the organisation.* and *Choose their role.* instead of raw messages; its help says new accounts sign in with a code sent to their email, or with Google (not "Forgot password").


### Fixed (review of #17, issue #19)
- **The limit of 10 started organisations per person holds** when several Start hosting requests arrive together: counted again inside the transaction, with the person's row locked.
- **Start hosting's form is written only when it changed** (review of #18): `syncStart()` compares the stored schema as data, not as a string (MySQL keeps a JSON column in its own spacing and key order), so a GET of `/start` no longer rewrites it every time.

### Added
- **Setting `personal_hosting`** (on by default): off, **Start hosting** has no *Just me*: it asks the organisation's name (*Name of your organisation*) and what other modules ask (e.g. the kind of community, then always shown and required where the module says so), and refuses `host_type` personal. Pages made before stay as they are. The form follows the setting the next time `/start` opens (`OrganisationForms::syncStart()`); only super-admins change settings.
- **Other modules add items to the Organisation menu** (`Support\OrganisationMenu`, a singleton): a module adds sidebar entries (`add($id, $entries or a callable, $order)`, an entry's `table` is a table schema's slug), written after the module's own items on `organisation:seed` (`OrganisationSeeder::sidebar()`) and again by `OrganisationMenu::sync()` when the module's setting changes; items no longer added are hidden. The community module puts Members, Applications and Membership form there when its setting `organisation_menu` is on. `OrganisationSeeder::MODULE_NAME` and `SIDEBAR` are public.

### Changed
- **Organisation, team and role uids are UUIDv7.** New rows get a UUIDv7 (`Uid::make()`, needs foundation with `Support\Uid`). The migration `2026_12_09_000002_…_uids_to_uuid7` converts the rows there are: each old ULID becomes its UUIDv7 by a fixed rule (the same 128 bits with the version and variant set, so the time order is kept) and is kept in a new `legacy_uid` column; `uid` becomes 36 characters wide. Nothing is deleted and it can run again. Old links and API calls with ULIDs keep working: the routes take both (`Uid::PATTERN`) and foundation's `ConvertLegacyUids` sends a page to its new address (301) or converts the call in place.

### Added
- **Other modules ask their questions on the organisation's forms** (`Support\OrganisationQuestions`, a singleton like `PublicPage`): a module adds a question (`add($id, ['field', 'rules', 'value', 'save', 'required_on_start'])`) and it shows on **Start hosting** when *A community* is chosen (required there when the module says so), on the **profile** form unless the page is one person's (`host_type` personal), and on the super-admins' **organisation** form. The answers are saved by the module's own callback; an empty answer keeps the one there is. The community module asks *What kind of community is it?* this way. A module that adds one rebuilds the forms in its seed (`OrganisationQuestions::syncForms()`).
- Deleting or merging accounts (foundation `AccountLifecycle`, `Support\AccountData`): the only admin of an active organisation can't delete their account until someone else is admin; a deleted account's roles end; merging moves roles, the stronger kept where both accounts were in one organisation.
- **Start hosting** (`/start`, route `host.start`, form schema `organisation-start-hosting`; setting `self_start`, off by default): a signed-in person chooses *Just me* or *A community*, names the page, and becomes its admin (organisation meta `host_type`: personal | community), then goes on to Manage events. Up to 10 pages per person; not public until its admin turns the page on.
- **Setting `public_pages`** (on by default): off, `/o/{uid}` and `/explore/communities` go to the public site (foundation `public_site_url`) at the same path. Pictures, Terms / Privacy and the API stay on. Links to the public page (admin pages, API) point to the public site.
- Tells foundation who is a host (an org-admin of an active organisation). Needs foundation 2.6.
- **One organisation in the API gives its public page's buttons**: `GET /api/organisation/v1/public/organisations/{uid}` has `actions` (what other modules add to `/o/{uid}` for this viewer: Join as member or where their membership stands, Donate…), each `key`, `label`, `url`, `variant`, `note`. An app draws its own screen for a key it knows (`membership`, `donate`) and opens the url for the rest.
- **A public list of communities**: `/explore/communities` (no sign-in) and `GET /api/organisation/v1/public/organisations` (`?q=`, `page`, `per_page`) plus `.../organisations/{uid}`, for the website and the apps. A custom page, not the generic table: cards with the colour band or cover, the logo, the tagline, place and founding year; search, "Load more", the first page in the HTML for search engines and shared links. Signed in (session or an app's Bearer token), cards say "You're a member". Who is in it: `Support\PublicOrganisations`. The module now declares its API in composer.json (`extra.platform.api`, prefix `organisation`).
- **"Show in the public list of communities"** on the organisation profile (shown when the public page is on). **Off by default**: no organisation appears in the list after updating until its admins turn it on; turning the public page off takes it out of the list too. Stored as the `listed_publicly` profile meta; `OrganisationProfile::isListed()` / `setListed()`.
- When the event module's `/explore/events` is installed, the two lists link to each other (Events | Communities).

### Fixed
- **Every column header sorts**, by what the column shows (a status by its status, an amount by the amount, a date by the date), not only a few; **Shift-click sorts by several columns** (`?sort=status_label,-created_at`). Columns worked out per row (Your role; a team's Organisation) no longer show a sort arrow that did nothing. People and Teams ignored the header click before.

## [2.5.0] – 2026-12-01

### Changed
- **Dates and times shown the way each viewer wants** (their time zone, date format and clock; foundation `LocalTime`): When people joined, on the People list. Needs foundation 2.3. Stored times stay UTC; dates on their own (no time of day) are shown in the person's date format.

## [2.4.0] – 2026-12-01

### Changed
- **Public page: Terms and Privacy at the end of the page** on every screen size (a footer under everything), no longer in the *Get in touch* card.
- **Profile: *Page colour* is a colour picker** (like the event form), showing indigo until a colour is chosen. Run `php artisan organisation:seed` to rebuild the profile form.
- **Public page on phones: a button's note on one line** (e.g. *Sign in or sign up, then fill in the form.*), the full width under the button.

## [2.3.0] – 2026-11-30

### Changed (the public page)
- **A modern public page** (`/o/{uid}`): a hero with the logo, name and tagline and the buttons other modules add; *About*; the sections other modules add (events, the donation); *At a glance* (founded, affiliation, registration number), office bearers, *Get in touch* with icons and social buttons; the policies in the footer. Works on phones without sideways scrolling.
- **Cover image and page colour** (Profile → *Logo, cover and public page*; *Public page colour*): a wide cover at the top (else a band in the page colour), the logo over it, the name and tagline below; the page colour (e.g. `#1d4ed8`) colours the band, buttons and links. Share sits with the buttons (Join, Donate); Terms and Privacy in the Get in touch card. No separate top bar or footer. Facts (Est. 1950, affiliation, registration number) as chips under the name. New route `organisations.cover` (served like the logo).
- **Share**: the phone's share sheet (WhatsApp…), else *Copy link*; shared links show the name, tagline and logo (Open Graph).

### Added
- **`PublicPage`** (singleton): other modules add buttons (`action()`, e.g. *Join as member*, *Donate*) and sections (`section()`, e.g. *Events*) to the public page, per viewer; a part that fails is left out (logged), the page still shows. Sections use the page's styles (`.op-card`, `.op-label`, `.op-btn`).

### Changed
- **Founded (year)** can't be in the future.

### Fixed
- **The app's tab icon** on the organisation's public page and its Terms / Privacy pages (they had none).

## [2.2.0] – 2026-11-27

_Everything up to 2.2.0: the earlier releases (1.x to 2.1.1) were tagged without their own heading._

### Fixed
- **`OrganisationPolicies::url()`** reads the organisation's uid when it was loaded without it, instead of failing to build the link.
 – 2.0.0

### Added (where a visitor came from)
- **`OrganisationContext::rememberVisit()` / `cameFrom()`**: the organisation whose public page (or public event) a visitor came through, kept in the session before they sign in. Other modules preselect it (community's membership page). The organisation's public page remembers it.

### Changed (public page address)
- **The public page is at `/o/{uid}`**, which never changes (a rename doesn't break shared links); an old address by name (`/o/{slug}`) redirects there (301). The *Public address* field left the profile form; the page needs only *Public page* switched on.

### Changed (test round 3)
- **All Organisations is super-admin only** (menu item, list and its data). Org-admins and members open their own organisation with **My organisation**; an old link to an organisation shows its profile. The list's record shows only the details (no Profile / Public page links). Without an organisation, My organisation goes to the dashboard. Existing installs: `organisation:seed` takes `view-organisations` from the `admin` role.
- **No organisation tabs:** the sidebar is the menu and the header's organisation switcher picks the organisation. The tab bar is gone from the profile page, and the Organisations record shows the details, then plain **Profile** and **Public page** links. The old tab addresses still redirect to the filtered tables.

### Changed (test round 3)
- **All Organisations is super-admin only** (menu item, list and its data). Org-admins and members open their own organisation with **My organisation**; an old link to an organisation shows its profile. The list's record shows only the details (no Profile / Public page links). Without an organisation, My organisation goes to the dashboard. Existing installs: `organisation:seed` takes `view-organisations` from the `admin` role.
- **No organisation tabs:** the sidebar is the menu and the header's organisation switcher picks the organisation. The tab bar is gone from the profile page, and the Organisations record shows the details, then plain **Profile** and **Public page** links. The old tab addresses still redirect to the filtered tables.

### Fixed (test round 2)
- **The organisation record has its tabs again:** Overview, People and roles, Teams, Profile (and Public page), above its details.
- **Edit an organisation:** super-admins, and now its org-admins (name and description; the status stays super-admin only). The record says who may edit (`_can`).
- **People and roles:** a person's record shows who they are, then **Role** and **Remove** (with a confirmation box) for whoever may change them; your own row says why you can't. **Add person** can pick an **existing account** (super-admins; org-admins type the email).
- **Profile:** a **Links** box with the public page's address (**Open**, **Copy link**) or "the public page is off", and the **Terms and Privacy** links (the organisation's own, or the platform's) with Copy link. New field **Public address** (`/o/{address}`, unique), so a renamed organisation can change it. The public page's footer links the Terms and Privacy.
- **The module for everyone in an organisation:** `admin` (org-admins), `member` and `user` get the Organisation module; members see My organisation, org-admins also All Organisations (theirs), People and roles, Teams.
- **Sidebar:** All Organisations, People and roles and Teams open their tables directly, so the item is highlighted on the list page (the old addresses redirect).

### Changed (organisation admins per organisation)
- **Org-admin is a role per organisation** (new table `organisation_user_roles`: organisation, user, role `member` | `org-admin`, status, audit). Someone administers only the organisations where their role is org-admin; an org-admin of one school who joins another as a member is **only a member** there until their role there is changed. The global `admin` role no longer grants any organisation: it only opens the admin menus, and follows the per-organisation roles automatically (`OrganisationRoles::syncMenuRole`).
- The table extends the membership row: a composite foreign key to `model_has_organisations` (organisation, user, user type) cascading on delete, so the membership is stored once and a role can't outlive it. Memberships made without a role get one as member (`OrganisationRoles::heal`).
- **Existing installs keep their behaviour:** the migration gives every user already in an organisation a row: org-admin when they had the global `admin` role (the old rule), else member.
- `OrganisationAccess` reads only this table (Track B's `organisation_role_assignments` and the global-admin fallback are no longer used); community, event and commerce follow.

### Changed (every list is the generic table, every form a form schema)
- **Organisations** (`organisation-table`, rows from `/organisations/data`): everyone sees theirs with their role; super-admins see all and create them (`organisation-details`). The record shows the details and links to Profile, People and roles, Teams and the public page. Organisations are made inactive, not deleted.
- **People and roles** (`organisation-people-table`, `/organisation-people/data`, `?organisation={uid}`; new sidebar item, permission `manage-organisation-people`): super-admins and the organisation's org-admins **add people** (an existing account by email, or a new account with a name: they sign in with Google or "Forgot password"), **change their role**, and **remove them** from the organisation. Deleting an account stays with user management. Nobody can change or remove themselves (no lock-out).
- **Teams** (`organisation-team-table`, `/organisation-teams/data`; form `organisation-team-details` with the team's people as checkboxes, people of the organisation only).
- The old pages (`/organisations/{uid}/show`, `/users`, `/teams`, `/create`, `/edit`) redirect to the tables. The hand-written views and `OrganisationUserController` are gone.

### Added (terms and privacy per organisation)
- Profile section **Terms and privacy:** a link or the text for each, and a version. The text has its own public page (`/organisations/{uid}/terms`, `/organisations/{uid}/privacy`); without either, the platform's pages apply (`OrganisationPolicies`).

### Fixed
- **The profile edit page uses the full content width** like every other page.

### Changed
- **The profile edit page is a form schema** (`organisation-profile`, rebuilt by `organisation:seed`): sections About / Contact / Social links / Office bearers (a repeater; rows keep their id) / Logo and public page, with the logo upload. It posts JSON to `PUT /organisations/{uid}/profile` (a plain form post still redirects).

### Fixed
- **Users and Teams were hard to reach:** the Organisations list linked the name to the new profile instead of the organisation page (Overview / Users / Teams). The name opens the organisation again, and **Profile** is a fourth tab on its pages.

### Added
- **Organisation context:** the organisation the user works in, kept in the session (`Support\OrganisationContext`).
  - **Header switcher** (registered as a `header-widgets` service): the current organisation; a menu to switch when there is more than one; super-admins can also choose "All organisations".
  - Only organisations the user belongs to or administers (all, for super-admin); a stale choice is ignored. Someone in exactly one organisation is always in it.
  - Routes: `POST /organisations/context` (switch), `DELETE /organisations/context` (all organisations), `GET /organisations/mine` (the current organisation's profile, else the list).
  - Sidebar: **My organisation**.
  - Other modules default to it: `app(OrganisationContext::class)->current()`.
- **Organisation profile** (`/organisations/{uid}/profile`):
  - details: logo, tagline, about, founded year, affiliation / board, registration number, email, phone, website, address, and Facebook / Instagram / LinkedIn / X / YouTube links;
  - **office bearers** (title, name, email, phone; each one shown on the public page or not);
  - members see it; **organisation admins edit their own profile**; super-admin edits all. Creating and deleting organisations stay super-admin only.
- **Public page** (`/o/{slug}`), switched on per organisation in the profile: the details and the public office bearers, never their contact details. The slug comes from the name (`ttvians-alumni`, then `-2` if taken).
- **Logo** stored privately (`local` disk, `organisation/logos/{uid}`) and served by `/organisations/{uid}/logo`: to those who may see the profile, or to anyone while the public page is on. No `storage:link` needed.
- **`OrganisationAccess`**: who administers which organisation. Super-admin: all. Otherwise Track B's `TenantAuthorization` (explicit `organisation_role_assignments`) when that table exists; until then, a user with the `admin` role administers the organisations they belong to (logged once as a warning). Members (`model_has_organisations`) may view.
- Migration `2026_11_25_000001_add_organisation_profiles`: `organisations.slug` (unique, nullable), `organisation_metas.meta_value` widened to text, table `organisation_office_bearers`.
- The organisations list links to the profile; the Show page has a Profile button.
- **Organisation access scope for the entity API** (`Support\OrganisationScopeResolver`, tagged `entity-scope-resolvers`). Foundation's entity API refuses any table with an `organisation_id` column until a resolver says which organisations the user may use ("No access-scope resolver is registered for the 'organisation_id' column"). Now: super-admin gets every organisation; others get the organisations they belong to; guests none.

### Housekeeping
- Added Pint/Larastan, test CI, `.gitattributes`, `SECURITY.md`, `CONTRIBUTING.md`, `UPGRADE.md` and composer metadata.

### Breaking
- Requires PHP 8.3, Laravel 12/13 and spatie/laravel-permission 8.
- `config/organisation.php` and `ORGANISATION_LAYOUT` removed; views use the DB setting `organisation_layout`.
  See [docs/developer/configuration.md](docs/developer/configuration.md).
- No longer hard-codes `App\Models\User`.

### Added
- Testbench test suite.
- On `composer install/update` the app's `User` model gets the `HasOrganisations` trait automatically.

### Changed
- Admin check uses foundation's `EnsureAdmin::roles()` (DB setting) instead of a config lookup.
- Removed the unused `api_conf` setting (module APIs are declared in composer.json now).
- Docs no longer list organisation/team API endpoints that never existed.
- Logging uses foundation's `Loggable`.
- Real dependencies declared; Laravel 13 allowed.

### Fixed
- Database: `organisation_metas` LONGTEXT and unique keys, audit FKs.

### Security
- Organisation management restricted to admins; membership checked.
