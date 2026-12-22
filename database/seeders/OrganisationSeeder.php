<?php

namespace Iquesters\Organisation\Database\Seeders;

use Iquesters\Foundation\Models\Module;
use Iquesters\Organisation\Http\Controllers\OrganisationController;
use Iquesters\Organisation\Http\Controllers\OrganisationPeopleController;
use Iquesters\Organisation\Http\Controllers\OrganisationTeamController;
use Iquesters\Foundation\Database\Seeders\BaseSeeder;
use Iquesters\Organisation\Support\OrganisationForms;
use Iquesters\Organisation\Support\OrganisationMenu;
use Iquesters\Organisation\Support\OrganisationProfile;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Organisation\Support\OrganisationTables;
use Spatie\Permission\Models\Role;

class OrganisationSeeder extends BaseSeeder
{
    /** People and roles, Teams: super-admins and org-admins (who hold the "admin" menu role). */
    public const MANAGE_PEOPLE_PERMISSION = 'manage-organisation-people';

    public const MODULE_NAME = 'organisation';

    protected string $moduleName = self::MODULE_NAME;

    protected string $description = 'organisation module';

    /**
     * The module's own sidebar. Other modules add theirs after it (OrganisationMenu);
     * "table" is a table schema's slug, linked by its uid when written (sidebar()).
     */
    public const SIDEBAR = [
        [
            'key' => 'mine',
            'icon' => 'fas fa-id-card',
            'label' => 'My organisation',
            // The profile of the organisation the user works in (header switcher).
            'route' => 'organisations.mine',
        ],
        // These three open their tables directly (run() adds the table uid), so the
        // sidebar marks them on the list page. The old routes redirect there too.
        [
            'icon' => 'fas fa-building-columns',
            'label' => 'All Organisations',
            'permission' => 'view-organisations',
            'table' => OrganisationController::TABLE,
        ],
        [
            'key' => 'people',
            'icon' => 'fas fa-users',
            'label' => 'People and roles',
            'permission' => self::MANAGE_PEOPLE_PERMISSION,
            'table' => OrganisationPeopleController::TABLE,
        ],
        [
            'key' => 'teams',
            'icon' => 'fas fa-users-cog',
            'label' => 'Teams',
            'permission' => self::MANAGE_PEOPLE_PERMISSION,
            'table' => OrganisationTeamController::TABLE,
        ],
    ];

    protected array $metas = [
        'module_icon' => 'fas fa-building',
        'module_sidebar_menu' => self::SIDEBAR,
    ];

    /**
     * Who sees the Organisation module: everyone in an organisation gets "My organisation";
     * org-admins (the "admin" menu role) also All Organisations (theirs), People and roles, Teams.
     */
    public const MODULE_ROLES = ['super-admin', 'admin', 'member', 'user'];

    /** The tables first: the sidebar items link to them by uid. */
    public function run(): void
    {
        OrganisationForms::syncAll();
        OrganisationTables::syncAll();

        $this->metas['module_sidebar_menu'] = self::sidebar();

        parent::run();
    }

    /**
     * The sidebar as written: the module's own items, then those other modules add
     * (OrganisationMenu, e.g. community's Members), tables linked by their uids.
     */
    public static function sidebar(): array
    {
        return OrganisationMenu::resolveTables([...self::SIDEBAR, ...app(OrganisationMenu::class)->entries()]);
    }

    protected array $permissions = [
        'view-organisations',
        'create-organisations',
        'edit-organisations',
        'delete-organisations',
        self::MANAGE_PEOPLE_PERMISSION,
    ];

    protected array $entities = [
        'organisations' => [
            'fields' => [],
            'meta_fields' => [],
            'metas' => [],
        ],
        'teams' => [
            'fields' => [],
            'meta_fields' => [],
            'metas' => [],
        ],
        'model_has_organisations' => [
            'fields' => [],
            'meta_fields' => [],
            'metas' => [],
        ],
        // A person's role in each organisation; it is in what they download about themselves.
        'organisation_user_roles' => ['table_name' => 'organisation_user_roles', 'fields' => [], 'person' => 'user_id', 'parent' => ['organisations', 'organisation_id'], 'api_writes' => false],
        'model_has_teams' => [
            'fields' => [],
            'meta_fields' => [],
            'metas' => [],
        ],
    ];

    /**
     * Implement abstract method from BaseSeeder
     */
    protected function seedCustom(): void
    {
        // The profile's edit form (form schema), rebuilt on every seed.
        OrganisationProfile::syncForm();
        // Organisations, people and roles, teams: form and table schemas (rebuilt on every seed).
        OrganisationForms::syncAll();
        OrganisationTables::syncAll();

        // Org-admins hold the global "admin" role (it only opens the menus; which
        // organisations they manage comes from organisation_user_roles).
        // Org-admins: People and roles, Teams. All Organisations (view-organisations) is super-admin only.
        $menuRole = Role::findOrCreate(OrganisationRoles::MENU_ROLE, 'web');
        $menuRole->givePermissionTo(self::MANAGE_PEOPLE_PERMISSION);
        if ($menuRole->hasPermissionTo('view-organisations')) {
            $menuRole->revokePermissionTo('view-organisations');
        }

        // The module for everyone in an organisation; the items above decide what each sees.
        $roles = collect(self::MODULE_ROLES)->map(fn (string $name) => Role::findOrCreate($name, 'web'));
        Module::where('name', $this->moduleName)->first()?->assignRoles($roles->pluck('id')->all());
    }
}
