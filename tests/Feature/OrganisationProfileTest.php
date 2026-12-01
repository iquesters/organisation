<?php

namespace Iquesters\Organisation\Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Support\OrganisationAccess;
use Iquesters\Organisation\Support\OrganisationProfile;
use Iquesters\Organisation\Tests\TestCase;

class OrganisationProfileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(OrganisationProfile::LOGO_DISK);
    }

    private function member(Organisation $organisation, string $role = 'user')
    {
        $user = $this->makeUser($role);
        // An "admin" member is org-admin there (per-organisation role); anyone else a member.
        \Iquesters\Organisation\Support\OrganisationRoles::join($user, $organisation, $role === 'admin' ? 'org-admin' : 'member');

        return $user;
    }

    private function profile(array $profile = [], array $extra = []): array
    {
        // As the profile form (form schema) sends it: the details as top-level fields.
        return array_merge($profile + [
            'tagline' => 'Old students of TTV',
            'about' => 'Founded by the class of 1950.',
            'email' => 'office@ttvians.test',
            'website' => 'https://ttvians.test',
            'affiliation' => 'WBBSE',
        ], [
            'public_page' => '1',
            'office_bearers' => [
                ['title' => 'President', 'name' => 'Ann Roy', 'email' => 'ann@ttvians.test', 'is_public' => '1'],
                ['title' => 'Treasurer', 'name' => 'Bob Sen', 'email' => 'bob@ttvians.test'],
                ['title' => '', 'name' => ''],
            ],
        ], $extra);
    }

    public function test_members_see_the_profile_and_others_do_not(): void
    {
        $organisation = $this->makeOrganisation('TTVians');

        $this->actingAs($this->member($organisation))->get("/organisations/{$organisation->uid}/profile")
            ->assertOk()->assertSee('TTVians')->assertDontSee('Edit profile');
        $this->actingAs($this->makeUser('user'))->get("/organisations/{$organisation->uid}/profile")->assertNotFound();
        $this->actingAs($this->makeUser('super-admin'))->get("/organisations/{$organisation->uid}/profile")
            ->assertOk()->assertSee('Edit profile');
    }

    public function test_an_organisation_admin_edits_their_profile(): void
    {
        $organisation = $this->makeOrganisation('TTVians Alumni');
        $admin = $this->member($organisation, 'admin');
        $this->assertTrue(OrganisationAccess::canAdminister($admin, $organisation));

        $this->actingAs($admin)->get("/organisations/{$organisation->uid}/profile/edit")->assertOk();
        $this->put("/organisations/{$organisation->uid}/profile", $this->profile())
            ->assertRedirect("/organisations/{$organisation->uid}/profile");

        $organisation->refresh();
        $this->assertSame('ttvians-alumni', $organisation->slug);
        $this->assertSame('WBBSE', $organisation->getMetaValue('affiliation'));
        $this->assertSame('1', $organisation->getMetaValue(OrganisationProfile::PUBLIC_PAGE));
        $this->assertSame(['President', 'Treasurer'], $organisation->officeBearers->pluck('title')->all());
        $this->assertSame([true, false], $organisation->officeBearers->pluck('is_public')->all());

        // A blank field removes the value.
        $this->put("/organisations/{$organisation->uid}/profile", $this->profile(['affiliation' => '']));
        $this->assertNull($organisation->getMetaValue('affiliation'));
    }

    public function test_only_its_admins_edit_a_profile(): void
    {
        $mine = $this->makeOrganisation('Alpha');
        $other = $this->makeOrganisation('Beta');
        $admin = $this->member($mine, 'admin');

        $this->actingAs($admin)->put("/organisations/{$other->uid}/profile", $this->profile())->assertForbidden();
        $this->actingAs($this->member($mine))->get("/organisations/{$mine->uid}/profile/edit")->assertForbidden();
        $this->assertNull($other->fresh()->slug);
    }

    public function test_the_profile_is_checked(): void
    {
        $organisation = $this->makeOrganisation();
        $this->actingAs($this->makeUser('super-admin'))
            ->put("/organisations/{$organisation->uid}/profile", $this->profile(['website' => 'not a url', 'founded_year' => '1500']))
            ->assertSessionHasErrors(['website', 'founded_year']);
    }

    public function test_the_public_page_shows_only_public_details(): void
    {
        $organisation = $this->makeOrganisation('TTVians');
        $this->actingAs($this->makeUser('super-admin'))->put("/organisations/{$organisation->uid}/profile", $this->profile());
        auth()->logout();

        $this->get("/o/{$organisation->uid}")->assertOk()
            ->assertSee('Old students of TTV')
            ->assertSee('Ann Roy')
            ->assertDontSee('Bob Sen')            // not on the public page
            ->assertDontSee('ann@ttvians.test');  // office bearers' contact details stay private

        // An old address by name redirects to the lasting one (the uid).
        $this->get('/o/ttvians')->assertRedirect("/o/{$organisation->uid}")->assertStatus(301);

        $organisation->setMetaValue(OrganisationProfile::PUBLIC_PAGE, '0');
        $this->get("/o/{$organisation->uid}")->assertNotFound();
        $this->get('/o/ttvians')->assertNotFound();
    }

    public function test_other_modules_add_buttons_and_sections_to_the_public_page(): void
    {
        $organisation = $this->makeOrganisation('TTVians');
        $this->actingAs($this->makeUser('super-admin'))->put("/organisations/{$organisation->uid}/profile", $this->profile());
        auth()->logout();
        $page = app(\Iquesters\Organisation\Support\PublicPage::class);

        // A button (shown to this viewer), one returning null (left out), one that fails (left out, the page still works).
        $page->action('join', fn ($o, $user) => ['label' => $user ? 'You are in' : 'Join us', 'url' => '/join/'.$o->uid, 'icon' => 'fa-user-plus', 'variant' => 'primary', 'note' => 'Sign in to apply.'], 10);
        $page->action('hidden', fn () => null, 20);
        $page->action('broken', fn () => throw new \RuntimeException('down'), 30);
        $page->section('news', fn ($o) => '<section class="op-card">News of '.e($o->name).'</section>', 10);
        $page->section('broken', fn () => throw new \RuntimeException('down'), 20);

        $this->get("/o/{$organisation->uid}")->assertOk()
            ->assertSee('Join us')->assertSee('/join/'.$organisation->uid, false)->assertSee('Sign in to apply.')
            ->assertSee('News of TTVians')
            ->assertSee('id="share-organisation"', false)
            ->assertSee('property="og:title"', false);
        $this->assertCount(1, $page->actionsFor($organisation, null));

        // Signed in: the button follows the viewer.
        $this->actingAs($this->makeUser())->get("/o/{$organisation->uid}")->assertOk()->assertSee('You are in');
    }

    public function test_the_logo_is_stored_privately_and_served(): void
    {
        $organisation = $this->makeOrganisation('TTVians');
        $admin = $this->makeUser('super-admin');

        $this->actingAs($admin)->put("/organisations/{$organisation->uid}/profile", $this->profile([], [
            'public_page' => '0',
            'logo' => UploadedFile::fake()->image('logo.png', 120, 120),
        ]));
        $path = $organisation->getMetaValue(OrganisationProfile::LOGO);
        Storage::disk(OrganisationProfile::LOGO_DISK)->assertExists($path);
        $this->get("/organisations/{$organisation->uid}/logo")->assertOk();

        // Not public: strangers don't get it.
        auth()->logout();
        $this->get("/organisations/{$organisation->uid}/logo")->assertNotFound();

        $this->actingAs($admin)->put("/organisations/{$organisation->uid}/profile", $this->profile([], ['remove_logo' => '1']));
        Storage::disk(OrganisationProfile::LOGO_DISK)->assertMissing($path);
        $this->assertNull($organisation->getMetaValue(OrganisationProfile::LOGO));
    }

    public function test_the_cover_image_and_page_colour_dress_the_public_page(): void
    {
        $organisation = $this->makeOrganisation('TTVians');
        $admin = $this->makeUser('super-admin');

        // The page colour is a colour picker, showing the default (indigo) until one is chosen.
        $this->assertSame('color', collect(OrganisationProfile::formSchema()['fields'])->firstWhere('id', 'theme_color')['type']);
        $this->actingAs($admin)->get("/organisations/{$organisation->uid}/profile/edit")->assertOk()
            ->assertViewHas('formData', fn ($d) => $d['theme_color'] === '#4f46e5');

        // No cover: a colour band in the default colours.
        $this->actingAs($admin)->put("/organisations/{$organisation->uid}/profile", $this->profile());
        auth()->logout();
        $this->get("/o/{$organisation->uid}")->assertOk()->assertSee('--op-from: #4f46e5', false)->assertDontSee('/cover"', false);

        // A cover and the page colour: on the page, the cover served to anyone (the page is public).
        $this->actingAs($admin)->put("/organisations/{$organisation->uid}/profile", $this->profile(['theme_color' => '#1D4ED8'], [
            'cover' => UploadedFile::fake()->image('cover.jpg', 1600, 500),
        ]))->assertSessionHasNoErrors();
        $path = $organisation->getMetaValue(OrganisationProfile::COVER);
        Storage::disk(OrganisationProfile::LOGO_DISK)->assertExists($path);
        auth()->logout();
        $this->get("/o/{$organisation->uid}")->assertOk()
            ->assertSee(route('organisations.cover', $organisation->uid), false)
            ->assertSee('--op-from: #1d4ed8', false)
            ->assertDontSee('Page colour'); // a setting, not a detail on the page
        $this->get("/organisations/{$organisation->uid}/cover")->assertOk();

        // A wrong colour is refused; removing the cover deletes the file.
        $this->actingAs($admin)->put("/organisations/{$organisation->uid}/profile", $this->profile(['theme_color' => 'blue']))->assertSessionHasErrors('theme_color');
        $this->actingAs($admin)->put("/organisations/{$organisation->uid}/profile", $this->profile([], ['remove_cover' => '1']));
        Storage::disk(OrganisationProfile::LOGO_DISK)->assertMissing($path);
        $this->assertNull($organisation->getMetaValue(OrganisationProfile::COVER));
    }

    public function test_slugs_stay_unique(): void
    {
        $a = $this->makeOrganisation('TTVians');
        $b = $this->makeOrganisation('TTVians');
        $admin = $this->makeUser('super-admin');

        $this->actingAs($admin)->put("/organisations/{$a->uid}/profile", $this->profile());
        $this->put("/organisations/{$b->uid}/profile", $this->profile());

        $this->assertSame(['ttvians', 'ttvians-2'], [$a->fresh()->slug, $b->fresh()->slug]);
    }
}
