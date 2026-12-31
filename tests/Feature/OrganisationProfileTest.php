<?php

namespace Iquesters\Organisation\Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Support\OrganisationAccess;
use Iquesters\Organisation\Support\OrganisationProfile;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Organisation\Support\PublicPage;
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
        OrganisationRoles::join($user, $organisation, $role === 'admin' ? 'org-admin' : 'member');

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

    public function test_the_profile_form_is_in_steps_down_the_left(): void
    {
        $schema = OrganisationProfile::formSchema();
        $this->assertSame(['steps', 'side'], [$schema['layout'], $schema['stepsNav']]);

        // Every field sits in a section, and each section names its step, in this order.
        $sections = array_values(array_filter($schema['fields'], fn ($f) => $f['type'] === 'section'));
        $this->assertSame('section', $schema['fields'][0]['type']);
        $steps = array_values(array_unique(array_column($sections, 'step')));
        $this->assertSame(['about', 'contact', 'social', 'bearers', 'page', 'policies'], $steps);
        $this->assertCount(count($sections), array_column($sections, 'step'));

        // Look and public page: the logo and cover, the colour and the public page switch together.
        $page = array_column(array_filter($sections, fn ($s) => $s['step'] === 'page'), 'id');
        $this->assertSame(['section_page', 'section_look', 'section_public'], array_values($page));
        $ids = array_column($schema['fields'], 'id');
        $this->assertTrue(array_search('theme_color', $ids) > array_search('section_look', $ids) && array_search('public_page', $ids) > array_search('section_public', $ids));

        // The logo and cover saved now show under their upload boxes.
        $logo = collect($schema['fields'])->firstWhere('id', 'logo');
        $cover = collect($schema['fields'])->firstWhere('id', 'cover');
        $this->assertSame(['logo_url', 'cover_url'], [$logo['currentImage'], $cover['currentImage']]);
        // Chosen in a box of the shape every page shows: 1:1 and 3:1.
        $this->assertSame([[true, 1.0], [true, 3.0]], [[$logo['crop']['frame'], $logo['crop']['aspectRatio']], [$cover['crop']['frame'], $cover['crop']['aspectRatio']]]);

        // About stops at 5000 characters with a counter; the tagline at 150.
        $about = collect($schema['fields'])->firstWhere('id', 'about');
        $tagline = collect($schema['fields'])->firstWhere('id', 'tagline');
        $this->assertSame([5000, true, 150, true], [$about['maxLength'], $about['showCount'], $tagline['maxLength'], $tagline['showCount']]);

        // What people can skip says so.
        $optional = array_column(array_filter($sections, fn ($s) => ! empty($s['optional'])), 'step');
        $this->assertSame(['social', 'bearers', 'policies'], array_values($optional));
    }

    public function test_links_typed_without_https_are_saved_with_it(): void
    {
        $organisation = $this->makeOrganisation('TTVians');
        $admin = $this->member($organisation, 'admin');

        // The form types them as text (the browser would refuse "fb.com/…").
        $facebook = collect(OrganisationProfile::formSchema()['fields'])->firstWhere('id', 'facebook');
        $this->assertSame(['text', 'url'], [$facebook['type'], $facebook['inputmode']]);

        $this->actingAs($admin)->putJson("/organisations/{$organisation->uid}/profile", $this->profile([
            'website' => 'www.ttvians.test',
            'facebook' => 'fb.com/ttvians',
            'instagram' => 'http://instagram.com/ttvians',
            'youtube' => '',
        ]))->assertOk();

        $organisation->refresh();
        $this->assertSame('https://www.ttvians.test', $organisation->getMetaValue('website'));
        $this->assertSame('https://fb.com/ttvians', $organisation->getMetaValue('facebook'));
        // Social links take https only: http:// becomes https://.
        $this->assertSame('https://instagram.com/ttvians', $organisation->getMetaValue('instagram'));
        $this->assertNull($organisation->getMetaValue('youtube'));

        // Still checked: not a link at all is refused.
        $this->putJson("/organisations/{$organisation->uid}/profile", $this->profile(['facebook' => 'not a link']))
            ->assertStatus(422)->assertJsonValidationErrors('facebook');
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
        $page = app(PublicPage::class);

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

    public function test_pictures_uploaded_before_are_put_in_their_shape_and_can_be_put_back(): void
    {
        $organisation = $this->makeOrganisation('TTVians');
        $disk = Storage::disk(OrganisationProfile::LOGO_DISK);
        $logo = UploadedFile::fake()->image('logo.png', 300, 100)->store('one', OrganisationProfile::LOGO_DISK);
        $cover = UploadedFile::fake()->image('cover.jpg', 900, 600)->store('one', OrganisationProfile::LOGO_DISK);
        $organisation->metas()->create(['meta_key' => OrganisationProfile::LOGO, 'meta_value' => $logo, 'status' => 'active']);
        $organisation->metas()->create(['meta_key' => OrganisationProfile::COVER, 'meta_value' => $cover, 'status' => 'active']);
        $migration = require __DIR__.'/../../database/migrations/2026_12_31_000001_fit_organisation_pictures.php';

        $migration->up();
        $size = fn (string $key) => array_slice(getimagesizefromstring($disk->get($organisation->fresh()->getMetaValue($key))), 0, 2);
        $this->assertSame([300, 300], $size(OrganisationProfile::LOGO));
        $this->assertSame([1800, 600], $size(OrganisationProfile::COVER));
        $disk->assertExists([$logo, $cover]);

        $migration->down();
        $this->assertSame([$logo, $cover], [$organisation->fresh()->getMetaValue(OrganisationProfile::LOGO), $organisation->fresh()->getMetaValue(OrganisationProfile::COVER)]);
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
        // Edit profile shows it under the upload box (the form's logo_url).
        $this->get("/organisations/{$organisation->uid}/profile/edit")->assertOk()
            ->assertSee(str_replace('/', '\\/', route('organisations.logo', $organisation->uid)), false);

        // Its address carries a version: a new logo gets a new one, so browsers don't show the old one (kept an hour).
        $first = OrganisationProfile::logoUrl($organisation->fresh());
        $this->assertStringContainsString('/logo?v=', $first);
        $this->put("/organisations/{$organisation->uid}/profile", $this->profile([], [
            'public_page' => '0',
            'logo' => UploadedFile::fake()->image('new-logo.png', 120, 120),
        ]))->assertSessionHasNoErrors();
        $this->assertNotSame($first, OrganisationProfile::logoUrl($organisation->fresh()));
        $path = $organisation->fresh()->getMetaValue(OrganisationProfile::LOGO);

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
        // Kept in the shape every page shows, whole: 3:1.
        $this->assertSame([1600, 533], array_slice(getimagesizefromstring(Storage::disk(OrganisationProfile::LOGO_DISK)->get($path)), 0, 2));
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
