<?php

namespace Iquesters\Organisation\Tests\Feature;

use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Models\OrganisationUserRole;
use Iquesters\Organisation\Support\OrganisationAccess;
use Iquesters\Organisation\Support\OrganisationClosing;
use Iquesters\Organisation\Support\OrganisationContext;
use Iquesters\Organisation\Support\OrganisationForms;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Organisation\Support\OrganisationSwitcher;
use Iquesters\Organisation\Support\OrganisationTables;
use Iquesters\Organisation\Tests\TestCase;

/** An inactive organisation: closed for everyone but super-admins, who can make it active again. */
class InactiveOrganisationTest extends TestCase
{
    private Organisation $open;

    private Organisation $closed;

    protected function setUp(): void
    {
        parent::setUp();
        OrganisationForms::syncAll();
        OrganisationTables::syncAll();
        $this->open = $this->makeOrganisation('Alpha');
        $this->closed = $this->makeOrganisation('Beta');
        $this->closed->update(['status' => 'inactive']);
    }

    protected function tearDown(): void
    {
        OrganisationClosing::blocker('test', fn () => []);
        parent::tearDown();
    }

    public function test_a_super_admin_works_in_it_as_in_any_other(): void
    {
        $super = $this->makeUser('super-admin');
        $this->actingAs($super);

        $this->assertEqualsCanonicalizing([$this->open->id, $this->closed->id], OrganisationAccess::adminOrganisationIds($super));
        $this->assertTrue(OrganisationAccess::canAdminister($super, $this->closed));

        $this->post('/organisations/context', ['organisation_uid' => $this->closed->uid])->assertSessionHas('success', 'Now working in Beta.');
        $this->assertSame($this->closed->id, app(OrganisationContext::class)->id());

        // Marked, in the button and in the menu; the active one is not.
        $html = (string) app(OrganisationSwitcher::class)->render($super);
        $this->assertSame(2, substr_count($html, 'text-bg-inactive'));
    }

    public function test_a_super_admin_makes_it_active_again(): void
    {
        $this->actingAs($this->makeUser('super-admin'));

        $this->getJson("/organisations/data/{$this->closed->uid}")->assertOk()->assertJsonPath('response_schema.data._can.edit', true);
        // Still inactive, something else changed.
        $this->putJson("/organisations/{$this->closed->uid}", ['name' => 'Beta Club', 'status' => 'inactive'])->assertOk();
        $this->putJson("/organisations/{$this->closed->uid}", ['name' => 'Beta Society'])->assertOk();
        $this->assertSame(['Beta Society', 'inactive'], [$this->closed->fresh()->name, $this->closed->fresh()->status]);
        $this->putJson("/organisations/{$this->closed->uid}", ['name' => 'Beta Club', 'status' => 'active'])->assertOk();
        $this->assertSame(['Beta Club', 'active'], [$this->closed->fresh()->name, $this->closed->fresh()->status]);
    }

    public function test_its_own_admins_and_members_stay_out(): void
    {
        $admin = $this->makeUser();
        OrganisationRoles::join($admin, $this->closed, OrganisationUserRole::ROLE_ORG_ADMIN);
        $this->actingAs($admin);

        $this->assertSame([], OrganisationAccess::adminOrganisationIds($admin));
        $this->assertSame([], OrganisationAccess::memberOrganisationIds($admin));
        $this->assertNull(app(OrganisationSwitcher::class)->render($admin));
        $this->post('/organisations/context', ['organisation_uid' => $this->closed->uid])->assertSessionHas('error');
        $this->putJson("/organisations/{$this->closed->uid}", ['name' => 'Mine', 'status' => 'active'])->assertForbidden();
        $this->assertSame('inactive', $this->closed->fresh()->status);
    }

    public function test_a_deleted_one_is_nobodys(): void
    {
        $this->closed->update(['status' => 'deleted']);
        $super = $this->makeUser('super-admin');

        $this->assertSame([$this->open->id], OrganisationAccess::adminOrganisationIds($super));
        $this->assertSame(['Alpha'], app(OrganisationContext::class)->available($super)->pluck('name')->all());
    }

    public function test_it_stays_active_while_another_module_has_a_reason(): void
    {
        OrganisationClosing::blocker('test', fn (Organisation $o) => $o->is($this->open) ? ['It still has chairs to return.'] : []);
        $this->actingAs($this->makeUser('super-admin'));
        $why = "Alpha can't be made inactive. It still has chairs to return.";

        $this->putJson("/organisations/{$this->open->uid}", ['name' => 'Renamed', 'status' => 'inactive'])->assertStatus(422)->assertJsonPath('errors.status.0', $why);
        $this->deleteJson("/organisations/{$this->open->uid}")->assertStatus(422)->assertJsonPath('errors.status.0', $why);
        $this->assertSame(['Alpha', 'active'], [$this->open->fresh()->name, $this->open->fresh()->status]);

        // Without the status changed it saves; and without a reason it closes.
        $this->putJson("/organisations/{$this->open->uid}", ['name' => 'Renamed', 'status' => 'active'])->assertOk();
        OrganisationClosing::blocker('test', fn () => []);
        $this->putJson("/organisations/{$this->open->uid}", ['name' => 'Renamed', 'status' => 'inactive'])->assertOk();
        $this->assertSame('inactive', $this->open->fresh()->status);
    }
}
