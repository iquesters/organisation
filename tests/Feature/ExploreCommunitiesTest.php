<?php

namespace Iquesters\Organisation\Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Support\OrganisationProfile;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Organisation\Tests\TestCase;

/**
 * The public list of communities: /explore/communities and
 * /api/organisation/v1/public/organisations. Only organisations whose admins chose to be
 * listed (and whose public page is on) are in it.
 */
class ExploreCommunitiesTest extends TestCase
{
    private const API = '/api/organisation/v1/public/organisations';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(OrganisationProfile::LOGO_DISK);
    }

    private function organisation(string $name, bool $publicPage, bool $listed, array $profile = []): Organisation
    {
        $organisation = $this->makeOrganisation($name);
        $by = (int) $this->makeUser('user')->id;
        OrganisationProfile::save($organisation, $profile, null, false, $publicPage, $by);
        OrganisationProfile::setListed($organisation, $listed, $by);

        return $organisation;
    }

    public function test_only_listed_organisations_with_a_public_page_are_in_the_list(): void
    {
        $this->organisation('Lakeside Runners', true, true, ['tagline' => 'Sunday runs', 'address' => "Kolkata\nLake Road", 'founded_year' => '2015']);
        $this->organisation('Quiet Club', true, false);           // public page, not listed (the default)
        $this->organisation('Hidden Club', false, true);          // listed, but no public page
        $inactive = $this->organisation('Closed Club', true, true);
        $inactive->forceFill(['status' => 'inactive'])->save();

        $response = $this->getJson(self::API)->assertOk();
        $this->assertSame(['Lakeside Runners'], array_column($response->json('response_schema.data'), 'name'));
        $response->assertJsonPath('response_schema.data.0.summary', 'Sunday runs')
            ->assertJsonPath('response_schema.data.0.place', 'Kolkata')
            ->assertJsonPath('response_schema.data.0.founded_year', 2015)
            ->assertJsonPath('response_schema.data.0.member', false)
            ->assertJsonPath('response_schema.meta.pagination.total', 1);

        // The page: the same organisations, first page in the HTML.
        $this->get('/explore/communities')->assertOk()
            ->assertSee('Lakeside Runners')->assertDontSee('Quiet Club')->assertDontSee('Hidden Club')->assertDontSee('Closed Club');
    }

    public function test_test_organisations_come_last(): void
    {
        $test = $this->organisation('Alpha Test', true, true);
        $test->metas()->create(['meta_key' => OrganisationProfile::TEST, 'meta_value' => '1', 'status' => 'active']);
        $this->organisation('Zebra Club', true, true);
        $this->organisation('Middle Club', true, true);
        $names = fn (string $query = '') => array_column($this->getJson(self::API.$query)->assertOk()->json('response_schema.data'), 'name');

        $this->assertSame(['Middle Club', 'Zebra Club', 'Alpha Test'], $names());
        $this->assertSame(['Alpha Test'], $names('?per_page=2&page=2'));

        $test->metas()->where('meta_key', OrganisationProfile::TEST)->update(['meta_value' => '0']);
        $this->assertSame('Alpha Test', $names()[0]);
    }

    public function test_search_finds_names_taglines_and_places(): void
    {
        $this->organisation('Lakeside Runners', true, true, ['tagline' => 'Sunday runs']);
        $this->organisation('Photo Walks', true, true, ['address' => 'Salt Lake']);

        $names = fn (string $q) => array_column($this->getJson(self::API.'?q='.urlencode($q))->assertOk()->json('response_schema.data'), 'name');
        $this->assertSame(['Lakeside Runners'], $names('sunday'));
        $this->assertSame(['Photo Walks'], $names('salt lake'));
        $this->assertSame(['Lakeside Runners', 'Photo Walks'], $names('lake'));
        $this->assertSame([], $names('100%'));
    }

    public function test_a_member_sees_which_ones_they_belong_to(): void
    {
        $runners = $this->organisation('Lakeside Runners', true, true);
        $this->organisation('Photo Walks', true, true);
        $user = $this->makeUser('user');
        OrganisationRoles::join($user, $runners, 'member');

        $cards = collect($this->actingAs($user)->getJson(self::API)->assertOk()->json('response_schema.data'))->keyBy('name');
        $this->assertTrue($cards['Lakeside Runners']['member']);
        $this->assertFalse($cards['Photo Walks']['member']);
    }

    public function test_one_organisation_and_not_one_outside_the_list(): void
    {
        $listed = $this->organisation('Lakeside Runners', true, true, ['about' => 'We run.', 'email' => 'hi@runners.test']);
        $quiet = $this->organisation('Quiet Club', true, false);

        $this->getJson(self::API.'/'.$listed->uid)->assertOk()
            ->assertJsonPath('response_schema.data.name', 'Lakeside Runners')
            ->assertJsonPath('response_schema.data.details.about', 'We run.')
            ->assertJsonPath('response_schema.data.details.email', 'hi@runners.test')
            ->assertJsonPath('response_schema.data.actions', []);
        $this->getJson(self::API.'/'.$quiet->uid)->assertNotFound();
    }

    public function test_one_organisation_gives_the_buttons_its_public_page_shows(): void
    {
        $listed = $this->organisation('Lakeside Runners', true, true);
        app(\Iquesters\Organisation\Support\PublicPage::class)->action('donate', fn ($o, $user) => [
            'label' => 'Donate', 'url' => 'https://example.test/donate/'.$o->uid, 'icon' => 'fa-heart', 'note' => $user ? null : 'Sign in to give.',
        ], 30);

        $this->getJson(self::API.'/'.$listed->uid)->assertOk()
            ->assertJsonPath('response_schema.data.actions.0.key', 'donate')
            ->assertJsonPath('response_schema.data.actions.0.variant', 'outline')
            ->assertJsonPath('response_schema.data.actions.0.note', 'Sign in to give.')
            ->assertJsonMissingPath('response_schema.data.actions.0.icon');
    }

    public function test_the_admins_choose_to_be_listed_and_only_with_the_public_page_on(): void
    {
        $organisation = $this->makeOrganisation('Lakeside Runners');
        $admin = $this->makeUser('user');
        OrganisationRoles::join($admin, $organisation, 'org-admin');
        $url = "/organisations/{$organisation->uid}/profile";

        // Off by default.
        $this->assertFalse(OrganisationProfile::isListed($organisation));

        $this->actingAs($admin)->putJson($url, ['public_page' => '1', 'listed' => '1'])->assertOk();
        $this->assertTrue(OrganisationProfile::isListed($organisation->fresh()));

        // The public page off: out of the list too (a list entry must open a page).
        $this->actingAs($admin)->putJson($url, ['public_page' => '0', 'listed' => '1'])->assertOk();
        $this->assertFalse(OrganisationProfile::isListed($organisation->fresh()));
        $this->assertSame('0', $organisation->fresh()->getMetaValue(OrganisationProfile::LISTED));
    }
}
