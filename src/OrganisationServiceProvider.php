<?php

namespace Iquesters\Organisation;

use Iquesters\Foundation\Activity\ActivityLog;
use Iquesters\Foundation\Reporting\ReportScope;
use Iquesters\Foundation\Security\HostAccess;
use Iquesters\Foundation\Support\UserModelPatcher;
use Iquesters\Foundation\System\Providers\BaseServiceProvider;
use Iquesters\Organisation\Support\OrganisationContext;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Organisation\Support\OrganisationScopeResolver;
use Iquesters\Organisation\Support\OrganisationSwitcher;
use Iquesters\Organisation\Support\ReportOrganisations;
use Iquesters\Organisation\Traits\HasOrganisations;

class OrganisationServiceProvider extends BaseServiceProvider
{
    // Routes, views, migrations, seeder command and conf are auto-detected by BaseServiceProvider.

    public function register(): void
    {
        parent::register();

        // Foundation's entity API scopes organisation_id columns through tagged resolvers.
        $this->app->singleton(OrganisationScopeResolver::class);
        $this->app->tag([OrganisationScopeResolver::class], 'entity-scope-resolvers');

        // The organisation the user works in, and its switcher in the header
        // (user-interface shows the services tagged "header-widgets").
        // What other modules add to the public page (/o/{uid}): buttons and sections.
        $this->app->singleton(\Iquesters\Organisation\Support\PublicPage::class);
        // What other modules ask about an organisation on its forms (e.g. community's kind of community).
        $this->app->singleton(\Iquesters\Organisation\Support\OrganisationQuestions::class);
        // Items other modules add to the Organisation menu (e.g. community's Members).
        $this->app->singleton(\Iquesters\Organisation\Support\OrganisationMenu::class);
        $this->app->scoped(OrganisationContext::class);
        $this->app->scoped(OrganisationSwitcher::class);
        $this->app->tag([OrganisationSwitcher::class], 'header-widgets');
    }

    public function boot(): void
    {
        parent::boot();

        // Uids are UUIDv7 now (foundation Support\Uid): old links with their ULIDs still work.
        \Iquesters\Foundation\Support\Uid::acceptLegacyFor('Iquesters\\Organisation\\Http\\Controllers', '2026_12_09_000002_organisation_uids_to_uuid7');

        // Deleting or merging accounts (foundation AccountLifecycle): the only admin waits, roles end or move.
        \Iquesters\Organisation\Support\AccountData::register();

        // Record components its lists name (user-interface).
        $registry = 'Iquesters\UserInterface\Support\RecordComponents';
        if (class_exists($registry)) {
            $components = $this->app->make($registry);
            $components->register('person.summary', 'organisation::records.person.summary', 'summary', 'Person (picture, role badge, email, organisation)');
            $components->register('person.details', 'organisation::records.person.details', 'details', 'Person with their role in the organisation');
        }

        // Its actions in the activity log, in words.
        ActivityLog::actions('organisation', \Iquesters\Organisation\Support\OrganisationActivity::ACTIONS);

        // Who is a host (foundation's hosts-only site): an org-admin of an active organisation.
        if (class_exists(HostAccess::class)) {
            HostAccess::resolveUsing(fn ($user) => OrganisationRoles::adminOrganisationIds($user) !== []);
            // In the activity log: an organisation's admin is shown as its organiser.
            HostAccess::resolveOrganisationsUsing(fn ($user) => OrganisationRoles::adminOrganisationIds($user));
        }

        // Whose data reports and dashboard numbers read (foundation Reporting).
        if (class_exists(ReportScope::class)) {
            ReportScope::resolveUsing(fn ($user) => ReportOrganisations::ids($user));
        }

        // composer install/update: add HasOrganisations to the app's user model (idempotent).
        $this->onPackageDiscover(function () {
            foreach (UserModelPatcher::ensure([HasOrganisations::class]) as $change) {
                echo "👤 User model (organisation): {$change}".PHP_EOL;
            }
        });
    }
}
