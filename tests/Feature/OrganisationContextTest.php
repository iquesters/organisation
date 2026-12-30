<?php

namespace Iquesters\Organisation\Tests\Feature;

use Iquesters\Organisation\Support\OrganisationContext;
use Iquesters\Organisation\Support\OrganisationSwitcher;
use Iquesters\Organisation\Tests\TestCase;

class OrganisationContextTest extends TestCase
{
    private function context(): OrganisationContext
    {
        return app(OrganisationContext::class);
    }

    public function test_someone_in_one_organisation_is_always_in_it(): void
    {
        $organisation = $this->makeOrganisation('TTVians');
        $user = $this->makeUser('user');
        $user->organisations()->attach($organisation->id);

        $this->assertSame($organisation->id, $this->context()->id($user));
        $this->assertNull($this->context()->id($this->makeUser('user')));
    }

    public function test_switching_only_to_organisations_the_user_may_see(): void
    {
        $a = $this->makeOrganisation('Alpha');
        $b = $this->makeOrganisation('Beta');
        $c = $this->makeOrganisation('Gamma');
        $user = $this->makeUser('user');
        $user->organisations()->attach([$a->id, $b->id]);
        $this->actingAs($user);

        // Two organisations: none until they choose.
        $this->assertNull($this->context()->current());

        $this->from('/dashboard')->post('/organisations/context', ['organisation_uid' => $b->uid])
            ->assertRedirect('/dashboard')->assertSessionHas('success', 'Now working in Beta.');
        $this->assertSame($b->id, app(OrganisationContext::class)->id());

        $this->post('/organisations/context', ['organisation_uid' => $c->uid])->assertSessionHas('error');
        $this->assertSame($b->uid, session(OrganisationContext::SESSION_KEY));

        // Removed from Beta: the stale choice is ignored, and with Alpha their only
        // organisation they are in it.
        $user->organisations()->detach($b->id);
        $this->app->forgetScopedInstances();
        $this->assertSame($a->id, app(OrganisationContext::class)->id());
    }

    public function test_super_admins_may_work_in_all_organisations(): void
    {
        $a = $this->makeOrganisation('Alpha');
        $this->actingAs($this->makeUser('super-admin'));

        $this->post('/organisations/context', ['organisation_uid' => $a->uid]);
        $this->assertSame($a->id, app(OrganisationContext::class)->id());

        $this->delete('/organisations/context');
        $this->app->forgetScopedInstances();
        $this->assertNull(app(OrganisationContext::class)->current());
    }

    public function test_my_organisation_opens_the_current_profile(): void
    {
        $organisation = $this->makeOrganisation('TTVians');
        $user = $this->makeUser('user');
        $user->organisations()->attach($organisation->id);

        $this->actingAs($user)->get('/organisations/mine')->assertRedirect("/organisations/{$organisation->uid}/profile");
        // No organisation: the dashboard (here '/', user-management isn't installed), not the super-admins' list.
        $this->actingAs($this->makeUser('user'))->get('/organisations/mine')->assertRedirect('/')->assertSessionHas('error');
        $this->actingAs($this->makeUser('super-admin'))->get('/organisations/mine')->assertRedirect('/organisations');
    }

    public function test_the_header_switcher(): void
    {
        $a = $this->makeOrganisation('Alpha');
        $b = $this->makeOrganisation('Beta');
        $user = $this->makeUser('user');
        $switcher = app(OrganisationSwitcher::class);

        $this->assertNull($switcher->render($user));  // in no organisation

        $user->organisations()->attach($a->id);
        $this->assertStringContainsString('Alpha', (string) $switcher->render($user));

        $user->organisations()->attach($b->id);
        $html = (string) $switcher->render($user);
        $this->assertStringContainsString('All organisations', $html); // nothing chosen yet
        $this->assertStringContainsString('Beta', $html);

        $this->assertContains(OrganisationSwitcher::class, array_map('get_class', iterator_to_array(app()->tagged('header-widgets'))));
    }

    public function test_anyone_with_more_than_one_organisation_goes_back_to_all_of_theirs(): void
    {
        [$a, $b] = [$this->makeOrganisation('Alpha'), $this->makeOrganisation('Beta')];
        $this->makeOrganisation('Gamma'); // not theirs
        $user = $this->makeUser('user');
        $user->organisations()->attach([$a->id, $b->id]);
        $this->actingAs($user)->post('/organisations/context', ['organisation_uid' => $a->uid]);

        // First in the list, above the organisations; never another's.
        $html = (string) app(OrganisationSwitcher::class)->render($user);
        $this->assertLessThan(strpos($html, 'value="'.$a->uid.'"'), strpos($html, '<span>All organisations</span>'));
        $this->assertStringNotContainsString('Gamma', $html);

        $this->from('/dashboard')->delete('/organisations/context')->assertRedirect('/dashboard')->assertSessionHas('success', 'Now working in all organisations.');
        $this->app->forgetScopedInstances();
        $this->assertNull(app(OrganisationContext::class)->id());
        $this->get('/organisations/mine')->assertRedirect('/')->assertSessionMissing('error');

        // With one organisation there is nothing to go back to.
        $one = $this->makeUser('user');
        $one->organisations()->attach($a->id);
        $this->assertStringNotContainsString('All organisations', (string) app(OrganisationSwitcher::class)->render($one));
    }

    public function test_the_page_behind_does_not_keep_the_old_organisation_in_its_address(): void
    {
        [$a, $b] = [$this->makeOrganisation('Alpha'), $this->makeOrganisation('Beta')];
        $this->actingAs($this->makeUser('super-admin'));
        $list = url('/ui/list/organisation-people-table');

        $this->from($list.'?organisation='.$a->uid.'&page=3&sort=name')->post('/organisations/context', ['organisation_uid' => $b->uid])
            ->assertRedirect($list.'?sort=name&organisation='.$b->uid);
        $this->from($list.'?organisation='.$b->uid)->delete('/organisations/context')->assertRedirect($list);
        $this->from(url("/organisations/{$a->uid}/profile"))->delete('/organisations/context')->assertRedirect(route('organisations.mine'));
        $this->from(url('/events/manage?status=draft'))->delete('/organisations/context')->assertRedirect(url('/events/manage?status=draft'));
    }

    public function test_the_organisation_a_settings_page_is_for(): void
    {
        [$a, $b] = [$this->makeOrganisation('Alpha'), $this->makeOrganisation('Beta')];
        $user = $this->makeUser('user');
        $user->organisations()->attach([$a->id, $b->id]);
        $this->actingAs($user);

        $this->assertNull($this->context()->working($user, [$a->id, $b->id])); // none chosen: not simply the first
        $this->assertSame($a->id, $this->context()->working($user, [$a->id])?->id); // the only one allowed
        $this->context()->set($user, $b->uid);
        $this->assertSame($b->id, $this->context()->working($user, [$a->id, $b->id])?->id);
        $this->assertNull($this->context()->working($user, [$a->id])); // chosen, but not allowed there
    }

    public function test_people_and_roles_follow_the_header(): void
    {
        [$a, $b] = [$this->makeOrganisation('Alpha'), $this->makeOrganisation('Beta')];
        $admin = $this->makeUser('user');
        foreach ([$a, $b] as $organisation) {
            \Iquesters\Organisation\Support\OrganisationRoles::join($admin, $organisation, 'org-admin');
        }
        $this->actingAs($admin);
        $listed = fn (string $query = '') => array_values(array_unique(array_column($this->getJson('/organisation-people/data'.$query)->assertOk()->json('response_schema.data'), 'organisation')));

        // A row names the organisation only in a list of several.
        $named = fn (string $query = '') => array_values(array_unique(array_column($this->getJson('/organisation-people/data'.$query)->assertOk()->json('response_schema.data'), 'organisation_label')));

        $this->assertEqualsCanonicalizing(['Alpha', 'Beta'], $listed()); // all organisations
        $this->assertEqualsCanonicalizing(['Alpha', 'Beta'], $named());
        $this->withSession([OrganisationContext::SESSION_KEY => $b->uid]);
        $this->assertSame(['Beta'], $listed());
        $this->assertSame([null], $named());
        $this->assertSame(['Alpha'], $listed('?organisation='.$a->uid)); // a link to one organisation's people
    }
}
