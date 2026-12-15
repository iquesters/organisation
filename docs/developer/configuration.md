# Configuration (Developer)

Runtime settings come from the database, read through `ConfProvider::from(Module::ORGANISATION)`.
Defaults are in `src/Config/OrganisationConf.php` and seeded by `php artisan organisation:seed`.
There is no `config/organisation.php` and no `.env` keys.

| Key | Default | Purpose |
|---|---|---|
| `organisation_layout` | `organisation::layouts.package` | Layout the package views extend when user-interface is not installed (set e.g. `layouts.app`) |
| `public_pages` | `true` | The attendee pages served here (`/o/{uid}`, `/explore/communities`). Off: they go to the public site (foundation `public_site_url`) |
| `self_start` | `false` | Anyone signed in may **Start hosting** (`/start`): it makes their page and them its admin. Off: only super-admins create organisations |
| `personal_hosting` | `true` | Start hosting offers **Just me** (one person hosting under their own name). Off: it makes an organisation only, asking its name and what other modules ask (e.g. the kind of community); pages made before stay. The form follows the setting the next time `/start` opens (`OrganisationForms::syncStart()`), no seed needed |

Settings are changed by super-admins only (Settings → the module; foundation's `ensure.admin`).

When iquesters/user-interface is installed, views use its `userinterface::layouts.app` instead.
