<?php

namespace Iquesters\Organisation\Support;

use Iquesters\Foundation\Support\Author;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Iquesters\Foundation\Models\Module;
use Iquesters\Foundation\Services\Navigation\NavigationSync;
use Iquesters\Organisation\Database\Seeders\OrganisationSeeder;

/**
 * Items other modules add to the Organisation menu (its sidebar), after its own,
 * so organisers find what concerns their organisation in one place: e.g. the
 * community module's Members, Applications and Membership form, when that
 * module's setting says so. The organisation module knows nothing about them.
 *
 *     app(OrganisationMenu::class)->add('community', fn () => $on ? [
 *         ['key' => 'members', 'icon' => 'fas fa-address-book', 'label' => 'Members',
 *          'table' => 'community-member-table', 'permission' => 'manage-community'],
 *     ] : [], 20);
 *
 * An entry is a sidebar entry as a module declares it (key, icon, label, route or
 * "table": a table schema's slug, permission, params, children). A callable is
 * read when the menu is written (organisation:seed, or sync()), so it can follow
 * a setting; after that setting changes, the module calls sync().
 */
final class OrganisationMenu
{
    /** @var array<string, array{entries: array|Closure, order: int}> */
    private array $added = [];

    public function add(string $id, array|Closure $entries, int $order = 100): void
    {
        $this->added[$id] = ['entries' => $entries, 'order' => $order];
    }

    /** The entries added, in order (each module's own keys kept). */
    public function entries(): array
    {
        $added = $this->added;
        uasort($added, fn (array $a, array $b) => $a['order'] <=> $b['order']);

        $out = [];
        foreach ($added as $item) {
            $entries = $item['entries'] instanceof Closure ? ($item['entries'])() : $item['entries'];
            foreach ((array) $entries as $entry) {
                if (is_array($entry) && ! empty($entry['label'])) {
                    $out[] = $entry;
                }
            }
        }

        return $out;
    }

    /** "table" (a table schema's slug) → its "default-table-schema-uid", tabs too; one not there yet is left out of the link. */
    public static function resolveTables(array $menu): array
    {
        return array_values(array_map(function (array $item) {
            if (array_key_exists('table', $item)) {
                $uid = Schema::hasTable('table_schemas')
                    ? DB::table('table_schemas')->where('slug', $item['table'])->value('uid')
                    : null;
                unset($item['table']);
                if ($uid) {
                    $item['default-table-schema-uid'] = $uid;
                }
            }
            if (isset($item['children']) && is_array($item['children'])) {
                $item['children'] = self::resolveTables($item['children']);
            }

            return $item;
        }, $menu));
    }

    /**
     * Write the Organisation menu again (its own items, then the ones added) and
     * its sidebar items from it. For a module whose setting decides its items.
     */
    public static function sync(): void
    {
        if (! Schema::hasTable('modules') || ! Schema::hasTable('module_metas')) {
            return;
        }
        $module = Module::query()->where('name', OrganisationSeeder::MODULE_NAME)->first();
        if (! $module) {
            return;
        }

        DB::table('module_metas')->updateOrInsert(
            ['ref_parent' => $module->id, 'meta_key' => 'module_sidebar_menu'],
            [
                ...Author::system(),
                'meta_value' => json_encode(OrganisationSeeder::sidebar(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'status' => 'active',
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
        app(NavigationSync::class)->syncModule($module);
    }
}
