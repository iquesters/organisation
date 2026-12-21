<?php

namespace Iquesters\Organisation\Tests\Feature;

use Illuminate\Validation\Rule;
use Iquesters\Foundation\Enums\Module;
use Iquesters\Foundation\Support\ConfProvider;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Models\OrganisationUserRole;
use Iquesters\Organisation\Support\OrganisationForms;
use Iquesters\Organisation\Support\OrganisationProfile;
use Iquesters\Organisation\Support\OrganisationQuestions;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Organisation\Tests\TestCase;

/**
 * What other modules ask about an organisation (OrganisationQuestions): on Start
 * hosting for a community, on the profile, and on the super-admins' form.
 */
class OrganisationQuestionsTest extends TestCase
{
    /** @var array<int, array{0: string, 1: string}> what the question's save was given */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        // A module's question (as community's kind of community), kept in a meta here.
        app(OrganisationQuestions::class)->add('club_size', [
            'field' => fn () => ['label' => 'How big is it?', 'type' => 'select', 'options' => [
                ['value' => 'small', 'label' => 'Small'], ['value' => 'large', 'label' => 'Large'],
            ]],
            'rules' => fn () => ['string', Rule::in(['small', 'large'])],
            'value' => fn (Organisation $o) => $o->getMetaValue('club_size') ?: null,
            'save' => function (Organisation $o, $value) {
                $this->saved[] = [$o->uid, $value];
                $o->setMetaValue('club_size', $value);
            },
            'required_on_start' => true,
        ]);
    }

    public function test_the_forms_carry_the_question(): void
    {
        $start = collect(OrganisationForms::start()['fields'])->keyBy('id');
        $this->assertSame(['field' => 'host_type', 'equals' => 'community'], $start['club_size']['showWhen']);
        $this->assertTrue($start['club_size']['required']);

        $profile = collect(OrganisationProfile::formSchema()['fields'])->keyBy('id');
        $this->assertSame(['field' => 'is_community', 'equals' => true], $profile['club_size']['showWhen']);
        $this->assertArrayNotHasKey('required', $profile['club_size']);

        $details = collect(OrganisationForms::details()['fields'])->keyBy('id');
        $this->assertSame('How big is it?', $details['club_size']['label']);
        $this->assertArrayNotHasKey('showWhen', $details['club_size']);
    }

    public function test_without_just_me_the_question_is_always_asked_when_starting(): void
    {
        ConfProvider::from(Module::ORGANISATION)->self_start = true;
        ConfProvider::from(Module::ORGANISATION)->personal_hosting = false;

        $start = collect(OrganisationForms::start()['fields'])->keyBy('id');
        $this->assertSame(['name', 'club_size'], $start->keys()->all());
        $this->assertArrayNotHasKey('showWhen', $start['club_size']);
        $this->assertTrue($start['club_size']['required']);

        $person = $this->makeUser('user');
        $this->actingAs($person)->postJson('/start', ['name' => 'Riverside Runners'])
            ->assertUnprocessable()->assertJsonValidationErrors(['club_size']);
        $this->actingAs($person)->postJson('/start', ['name' => 'Riverside Runners', 'club_size' => 'small'])->assertOk();
        $this->assertSame('small', Organisation::query()->where('name', 'Riverside Runners')->sole()->getMetaValue('club_size'));
    }

    public function test_a_community_answers_it_when_starting_and_just_me_is_not_asked(): void
    {
        ConfProvider::from(Module::ORGANISATION)->self_start = true;
        $person = $this->makeUser('user');

        $this->actingAs($person)->postJson('/start', ['host_type' => 'community', 'name' => 'Riverside Runners'])
            ->assertUnprocessable()->assertJsonValidationErrors(['club_size']);
        $this->actingAs($person)->postJson('/start', ['host_type' => 'community', 'name' => 'Riverside Runners', 'club_size' => 'huge'])
            ->assertUnprocessable()->assertJsonValidationErrors(['club_size']);
        $this->assertSame(0, Organisation::query()->count());

        $this->actingAs($person)->postJson('/start', ['host_type' => 'community', 'name' => 'Riverside Runners', 'club_size' => 'large'])->assertOk();
        $club = Organisation::query()->where('name', 'Riverside Runners')->sole();
        $this->assertSame('large', $club->getMetaValue('club_size'));

        // Just me: not asked, and an answer sent anyway is not kept.
        $this->actingAs($person)->postJson('/start?another=1', ['host_type' => 'personal', 'name' => 'Asha Sen', 'club_size' => 'small'])->assertOk();
        $mine = Organisation::query()->where('name', 'Asha Sen')->sole();
        $this->assertSame('', (string) $mine->getMetaValue('club_size'));
        $this->assertSame([[$club->uid, 'large']], $this->saved);
    }

    public function test_its_admins_change_it_on_the_profile(): void
    {
        $organisation = $this->makeOrganisation('Riverside');
        $admin = $this->makeUser('user');
        OrganisationRoles::join($admin, $organisation, OrganisationUserRole::ROLE_ORG_ADMIN);
        $organisation->setMetaValue('club_size', 'small');

        $form = $this->actingAs($admin)->get("/organisations/{$organisation->uid}/profile/edit")->assertOk()->viewData('formData');
        $this->assertSame('small', $form['club_size']);
        $this->assertTrue($form['is_community']);

        $this->put("/organisations/{$organisation->uid}/profile", ['club_size' => 'huge'])->assertSessionHasErrors('club_size');
        $this->put("/organisations/{$organisation->uid}/profile", ['club_size' => 'large'])->assertRedirect();
        $this->assertSame('large', Organisation::find($organisation->id)->getMetaValue('club_size'));

        // Left empty: the answer stays.
        $this->put("/organisations/{$organisation->uid}/profile", ['club_size' => ''])->assertRedirect();
        $this->assertSame('large', Organisation::find($organisation->id)->getMetaValue('club_size'));
    }

    public function test_one_persons_page_is_not_asked_on_the_profile(): void
    {
        $organisation = $this->makeOrganisation('Asha Sen');
        $organisation->setMetaValue('host_type', 'personal');
        $admin = $this->makeUser('user');
        OrganisationRoles::join($admin, $organisation, OrganisationUserRole::ROLE_ORG_ADMIN);

        $form = $this->actingAs($admin)->get("/organisations/{$organisation->uid}/profile/edit")->assertOk()->viewData('formData');
        $this->assertFalse($form['is_community']);
        $this->put("/organisations/{$organisation->uid}/profile", ['club_size' => 'large'])->assertRedirect();
        $this->assertSame([], $this->saved);
    }

    public function test_super_admins_see_and_set_it_on_the_organisation_form(): void
    {
        $admin = $this->makeUser('super-admin');

        $this->actingAs($admin)->postJson('/organisations', ['name' => 'Hill Club', 'status' => 'active', 'club_size' => 'small'])->assertCreated();
        $club = Organisation::query()->where('name', 'Hill Club')->sole();
        $this->assertSame('small', $club->getMetaValue('club_size'));

        $this->getJson("/organisations/data/{$club->uid}")->assertOk()->assertJsonPath('response_schema.data.club_size', 'small');

        $this->putJson("/organisations/{$club->uid}", ['name' => 'Hill Club', 'status' => 'active', 'club_size' => 'large'])->assertOk();
        $this->assertSame('large', Organisation::find($club->id)->getMetaValue('club_size'));
    }
}
