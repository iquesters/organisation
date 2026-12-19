<?php

namespace Iquesters\Organisation\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Support\AccountLifecycle;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Models\OrganisationUserRole;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Organisation\Tests\TestCase;

/** Organisations' part in deleting an account and merging two (foundation AccountLifecycle). */
class AccountDataTest extends TestCase
{
    public function test_the_only_admin_holds_the_deletion_up(): void
    {
        $club = $this->makeOrganisation('Club');
        $asha = $this->makeUser();
        OrganisationRoles::join($asha, $club, OrganisationUserRole::ROLE_ORG_ADMIN);

        $this->assertSame(['You are the only admin of Club. Make someone else an admin first.'], AccountLifecycle::blockersFor($asha->id));

        $ravi = $this->makeUser();
        OrganisationRoles::join($ravi, $club, OrganisationUserRole::ROLE_ORG_ADMIN);
        $this->assertSame([], AccountLifecycle::blockersFor($asha->id));
    }

    public function test_merging_keeps_the_stronger_role_and_deleting_ends_the_roles(): void
    {
        $club = $this->makeOrganisation('Club');
        $other = $this->makeOrganisation('Other');
        $old = $this->makeUser();
        OrganisationRoles::join($old, $club, OrganisationUserRole::ROLE_ORG_ADMIN);
        OrganisationRoles::join($old, $other, OrganisationUserRole::ROLE_MEMBER);
        $keep = $this->makeUser();
        OrganisationRoles::join($keep, $club, OrganisationUserRole::ROLE_MEMBER);

        $this->assertSame([], AccountLifecycle::move($old->id, $keep->id));

        $this->assertSame(OrganisationUserRole::ROLE_ORG_ADMIN, OrganisationRoles::roleIn($keep, $club));
        $this->assertSame(OrganisationUserRole::ROLE_MEMBER, OrganisationRoles::roleIn($keep, $other));
        $this->assertSame(0, OrganisationUserRole::query()->where('user_id', $old->id)->count());
        $this->assertSame(1, OrganisationUserRole::query()->where('user_id', $keep->id)->where('organisation_id', $club->id)->count());
        $this->assertSame(0, DB::table('model_has_organisations')->where('model_id', $old->id)->count());
        $this->assertSame(2, DB::table('model_has_organisations')->where('model_id', $keep->id)->count());

        // Deleting: the memberships and roles end, the organisations stay.
        $ravi = $this->makeUser();
        OrganisationRoles::join($ravi, $club, OrganisationUserRole::ROLE_ORG_ADMIN);
        AccountLifecycle::erase($keep->id);
        $this->assertSame(0, OrganisationUserRole::query()->where('user_id', $keep->id)->count());
        $this->assertSame(0, DB::table('model_has_organisations')->where('model_id', $keep->id)->count());
        $this->assertNotNull(Organisation::query()->find($club->id));
    }
}
