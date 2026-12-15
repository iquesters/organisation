<?php

namespace Iquesters\Organisation\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Models\Module;
use Iquesters\Organisation\Database\Seeders\OrganisationSeeder;
use Iquesters\Organisation\Http\Controllers\OrganisationTeamController;
use Iquesters\Organisation\Support\OrganisationMenu;
use Iquesters\Organisation\Tests\TestCase;

/**
 * Items other modules add to the Organisation menu (OrganisationMenu): written
 * after its own on organisation:seed, and again when a module calls sync().
 */
class OrganisationMenuTest extends TestCase
{
    private function item(string $key): ?object
    {
        return DB::table('navigation_items')->where('key', 'organisation.'.$key)->first();
    }

    public function test_entries_come_in_order_and_a_callable_is_read_when_the_menu_is_written(): void
    {
        $on = false;
        $menu = app(OrganisationMenu::class);
        $menu->add('later', [['key' => 'b', 'label' => 'Second']], 30);
        // Read each time (a setting, in a module): $on by reference.
        $menu->add('first', function () use (&$on) {
            return $on ? [['key' => 'a', 'label' => 'First']] : [];
        }, 10);
        $menu->add('broken', [['key' => 'c'], 'not an entry'], 20);

        $this->assertSame(['b'], array_column($menu->entries(), 'key'));

        $on = true;
        $this->assertSame(['a', 'b'], array_column($menu->entries(), 'key'));
    }

    public function test_the_sidebar_has_the_modules_own_items_then_the_added_ones_tables_linked_by_uid(): void
    {
        $this->seed(OrganisationSeeder::class);
        app(OrganisationMenu::class)->add('club', [[
            'key' => 'club-teams', 'label' => 'Club teams', 'table' => OrganisationTeamController::TABLE,
            'children' => [['key' => 'missing', 'label' => 'Missing', 'table' => 'no-such-table']],
        ]]);

        $sidebar = OrganisationSeeder::sidebar();
        $this->assertSame(['My organisation', 'All Organisations', 'People and roles', 'Teams', 'Club teams'], array_column($sidebar, 'label'));

        $teams = DB::table('table_schemas')->where('slug', OrganisationTeamController::TABLE)->value('uid');
        $this->assertSame($teams, end($sidebar)['default-table-schema-uid']);
        $this->assertArrayNotHasKey('table', end($sidebar));
        // A table not made yet: the item stays, without a link to it.
        $this->assertArrayNotHasKey('default-table-schema-uid', end($sidebar)['children'][0]);
    }

    public function test_sync_writes_the_menu_again_and_takes_out_items_no_longer_added(): void
    {
        $this->seed(OrganisationSeeder::class);
        $this->assertNull($this->item('club-teams'));

        $on = true;
        app(OrganisationMenu::class)->add('club', function () use (&$on) {
            return $on ? [[
                'key' => 'club-teams', 'icon' => 'fas fa-flag', 'label' => 'Club teams',
                'table' => OrganisationTeamController::TABLE, 'permission' => 'manage-organisation-people',
            ]] : [];
        });

        OrganisationMenu::sync();
        $item = $this->item('club-teams');
        $this->assertSame('active', $item->status);
        $this->assertSame('Club teams', $item->label);
        $this->assertSame(DB::table('table_schemas')->where('slug', OrganisationTeamController::TABLE)->value('uid'), $item->table_schema_uid);
        $this->assertSame('active', $this->item('people')->status);

        $module = Module::query()->where('name', OrganisationSeeder::MODULE_NAME)->first();
        $this->assertSame(OrganisationSeeder::sidebar(), json_decode($module->getMeta('module_sidebar_menu'), true));

        $on = false;
        OrganisationMenu::sync();
        $this->assertSame('inactive', $this->item('club-teams')->status);
        $this->assertSame('active', $this->item('people')->status);
    }
}
