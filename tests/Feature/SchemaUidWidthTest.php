<?php

namespace Iquesters\Organisation\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Iquesters\Foundation\Support\Uid;
use Iquesters\Organisation\Support\OrganisationForms;
use Iquesters\Organisation\Support\OrganisationProfile;
use Iquesters\Organisation\Support\OrganisationTables;
use Iquesters\Organisation\Tests\TestCase;

/** The module's forms and tables are saved while user-interface's uid columns are still 26 wide. */
class SchemaUidWidthTest extends TestCase
{
    protected function tearDown(): void
    {
        // Columns changed here (that commits): a fresh database for the next test.
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_forms_and_tables_are_saved_before_user_interfaces_uid_migration_ran(): void
    {
        foreach (['form_schemas', 'table_schemas'] as $table) {
            DB::table($table)->delete();
            Schema::table($table, fn (Blueprint $t) => $t->string('uid', 26)->change());
        }
        // What this process knew about the columns goes too.
        (new \ReflectionProperty(Uid::class, 'wide'))->setValue(null, []);

        OrganisationForms::syncAll();
        OrganisationProfile::syncForm();
        OrganisationTables::syncAll();

        foreach (['form_schemas', 'table_schemas'] as $table) {
            $uids = DB::table($table)->pluck('uid');
            $this->assertNotEmpty($uids);
            foreach ($uids as $uid) {
                $this->assertTrue(Uid::isLegacy($uid), $uid);
            }
        }
    }
}
