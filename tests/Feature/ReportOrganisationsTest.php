<?php

namespace Iquesters\Organisation\Tests\Feature;

use Iquesters\Foundation\Reporting\ReportScope;
use Iquesters\Foundation\Security\HostAccess;
use Iquesters\Organisation\Support\OrganisationContext;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Organisation\Tests\TestCase;

class ReportOrganisationsTest extends TestCase
{
    public function test_reports_cover_only_what_the_person_administers(): void
    {
        $a = $this->makeOrganisation('A');
        $b = $this->makeOrganisation('B');
        $c = $this->makeOrganisation('C');
        $user = $this->makeUser('admin');
        $ids = function () use ($user) {
            $ids = ReportScope::for($user)->organisationIds;
            sort($ids);

            return $ids;
        };

        $this->assertSame([], $ids());
        $this->assertTrue(ReportScope::for(null)->isEmpty());
        OrganisationRoles::join($user, $a, 'org-admin');
        OrganisationRoles::join($user, $b, 'org-admin');
        OrganisationRoles::join($user, $c, 'member');

        $this->actingAs($user);
        $this->assertSame([$a->id, $b->id], $ids(), 'none chosen: every one they administer');
        session([OrganisationContext::SESSION_KEY => $b->uid]);
        $this->assertSame([$b->id], $ids());
        session([OrganisationContext::SESSION_KEY => $c->uid]);
        $this->assertSame([], $ids(), 'a member only: none of it');
    }

    public function test_the_activity_log_knows_an_organiser_from_a_member(): void
    {
        $a = $this->makeOrganisation('A');
        $b = $this->makeOrganisation('B');
        $user = $this->makeUser('admin');
        OrganisationRoles::join($user, $a, 'org-admin');
        OrganisationRoles::join($user, $b, 'member');

        $this->assertSame('org-admin', HostAccess::roleIn($user, $a->id));
        $this->assertSame('user', HostAccess::roleIn($user, $b->id));
        $this->assertSame('user', HostAccess::roleIn($user, null));
    }

    public function test_a_super_admin_chooses_one_first(): void
    {
        $a = $this->makeOrganisation('A');
        $admin = $this->makeUser('super-admin');
        $this->actingAs($admin);
        $this->assertSame([], ReportScope::for($admin)->organisationIds);
        session([OrganisationContext::SESSION_KEY => $a->uid]);
        $this->assertSame([$a->id], ReportScope::for($admin)->organisationIds);
    }
}
