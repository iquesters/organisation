<?php

namespace Iquesters\Organisation\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Enums\Module;
use Iquesters\Foundation\Security\HostAccess;
use Iquesters\Foundation\Support\ConfProvider;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Models\OrganisationUserRole;
use Iquesters\Organisation\Support\OrganisationForms;
use Iquesters\Organisation\Support\OrganisationProfile;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Organisation\Tests\TestCase;
use Iquesters\Foundation\Support\Uid;

/**
 * Start hosting (/start, setting self_start), who counts as a host, and the
 * attendee pages switched off (setting public_pages).
 */
class HostStartTest extends TestCase
{
    private function conf()
    {
        return ConfProvider::from(Module::ORGANISATION);
    }

    public function test_starting_is_off_by_default(): void
    {
        $person = $this->makeUser('user');

        $this->actingAs($person)->get('/start')->assertForbidden();
        $this->actingAs($person)->postJson('/start', ['host_type' => 'personal', 'name' => 'Asha'])->assertForbidden();
        $this->assertSame(0, Organisation::query()->count());
    }

    public function test_anyone_signed_in_can_start_hosting_and_becomes_its_admin(): void
    {
        $this->conf()->self_start = true;
        $person = $this->makeUser('user');
        $this->assertFalse(HostAccess::isHost($person));

        $this->actingAs($person)->get('/start')->assertOk()->assertSee('Start hosting');

        $this->actingAs($person)->postJson('/start', ['host_type' => 'community', 'name' => '  Riverside Runners '])
            ->assertOk()->assertJsonPath('success', true)->assertJsonStructure(['redirect_url', 'organisation_uid']);

        $organisation = Organisation::query()->sole();
        $this->assertSame('Riverside Runners', $organisation->name);
        $this->assertSame('community', $organisation->getMetaValue('host_type'));
        $this->assertSame(OrganisationUserRole::ROLE_ORG_ADMIN, OrganisationRoles::roleIn($person, $organisation));
        $this->assertTrue(HostAccess::isHost($person->fresh()));
        // Not public until its admin says so.
        $this->assertFalse(OrganisationProfile::isPublic($organisation));

        // A host opening /start goes on to their work; ?another starts one more.
        $this->actingAs($person)->get('/start')->assertRedirect();
        $this->actingAs($person)->get('/start?another=1')->assertOk();
    }

    public function test_the_form_is_checked_and_starting_is_limited(): void
    {
        $this->conf()->self_start = true;
        $person = $this->makeUser('user');

        $this->actingAs($person)->postJson('/start', ['host_type' => 'company', 'name' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors(['host_type', 'name']);

        for ($i = 0; $i < 10; $i++) {
            Organisation::create(['uid' => Uid::make(), 'name' => "Page {$i}", 'description' => '', 'status' => 'active', 'created_by' => $person->id]);
        }
        $this->actingAs($person)->postJson('/start', ['host_type' => 'personal', 'name' => 'One more'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
    }

    public function test_without_just_me_starting_makes_an_organisation(): void
    {
        $this->conf()->self_start = true;
        $this->conf()->personal_hosting = false;
        $person = $this->makeUser('user');
        $fields = fn () => array_column(json_decode(DB::table('form_schemas')->where('slug', OrganisationForms::START)->value('schema'), true)['fields'], 'label', 'id');

        // The page writes its form as the setting is now: the organisation's name, no choice.
        $this->actingAs($person)->get('/start')->assertOk()->assertSee("Create your organisation's page");
        $this->assertSame(['name' => 'Name of your organisation'], $fields());

        $this->actingAs($person)->postJson('/start', ['name' => 'Riverside Runners'])->assertOk();
        $this->assertSame('community', Organisation::query()->where('name', 'Riverside Runners')->sole()->getMetaValue('host_type'));

        $this->actingAs($person)->postJson('/start', ['host_type' => 'personal', 'name' => 'Asha Sen'])
            ->assertUnprocessable()->assertJsonValidationErrors(['host_type']);
        $this->assertSame(1, Organisation::query()->count());

        // On again (the default): Just me is offered again.
        $this->conf()->personal_hosting = true;
        $this->actingAs($person)->get('/start?another=1')->assertOk();
        $this->assertSame(['host_type' => "Who's hosting?", 'name' => 'Name of your page'], $fields());
    }

    public function test_a_member_is_not_a_host_and_an_inactive_organisation_does_not_count(): void
    {
        $member = $this->makeUser('user');
        $admin = $this->makeUser('user');
        $organisation = $this->makeOrganisation('Riverside');
        OrganisationRoles::join($member, $organisation);
        OrganisationRoles::join($admin, $organisation, OrganisationUserRole::ROLE_ORG_ADMIN);

        $this->assertFalse(HostAccess::isHost($member));
        $this->assertTrue(HostAccess::isHost($admin));

        $organisation->forceFill(['status' => 'inactive'])->save();
        $this->assertFalse(HostAccess::isHost($admin));
    }

    public function test_public_pages_off_send_people_to_the_public_site(): void
    {
        $organisation = $this->makeOrganisation('Riverside');
        OrganisationProfile::save($organisation, [], null, false, true, (int) $this->makeUser('user')->id);
        $this->get('/o/'.$organisation->uid)->assertOk();

        $this->conf()->public_pages = false;
        $this->get('/o/'.$organisation->uid)->assertNotFound(); // no public site set

        ConfProvider::from(Module::FOUNDATION)->public_site_url = 'https://public.example.test';
        $this->get('/o/'.$organisation->uid)->assertRedirect('https://public.example.test/o/'.$organisation->uid);
        $this->get('/explore/communities?q=run')->assertRedirect('https://public.example.test/explore/communities?q=run');
        // The public site still needs the pictures and the API.
        $this->getJson('/api/organisation/v1/public/organisations')->assertOk();
    }
}
