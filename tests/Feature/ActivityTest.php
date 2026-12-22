<?php

namespace Iquesters\Organisation\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Activity\ActivityLog;
use Iquesters\Foundation\Models\Activity;
use Iquesters\Organisation\Models\OrganisationUserRole;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Organisation\Tests\TestCase;

/** Who changed an organisation, its people and teams (foundation's activity log). */
class ActivityTest extends TestCase
{
    /** @return array<int, array{0: string, 1: array<string, string>}> action, details (without the device) */
    private function entries(): array
    {
        return Activity::query()->orderBy('id')->get()
            ->map(fn (Activity $a) => [$a->action, array_diff_key($a->metaValues(), array_flip(ActivityLog::DEVICE_KEYS))])->all();
    }

    private function assertNowhere(string ...$words): void
    {
        $rows = json_encode([DB::table('activities')->get(), DB::table('activity_metas')->whereNotIn('meta_key', ActivityLog::DEVICE_KEYS)->get()]);
        foreach ($words as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $rows);
        }
    }

    public function test_people_and_their_roles(): void
    {
        $organisation = $this->makeOrganisation();
        $admin = $this->makeUser('admin');
        OrganisationRoles::join($admin, $organisation, 'org-admin');
        $person = $this->makeUser();
        $this->actingAs($admin);
        Activity::query()->delete();

        $this->postJson('/organisation-people', ['organisation_id' => $organisation->id, 'role' => 'member', 'email' => $person->email])->assertCreated();
        $row = OrganisationUserRole::query()->where('user_id', $person->id)->sole();
        $this->putJson("/organisation-people/{$row->uid}", ['role' => 'org-admin'])->assertOk();
        $this->putJson("/organisation-people/{$row->uid}", ['role' => 'org-admin'])->assertOk(); // the same role
        $this->deleteJson("/organisation-people/{$row->uid}")->assertOk();

        $this->assertEquals([
            ['organisation.person_added', ['person' => $person->uid, 'role' => 'member', 'new_account' => 'No']],
            ['organisation.role_changed', ['person' => $person->uid, 'old.role' => 'member', 'new.role' => 'org-admin']],
            ['organisation.person_removed', ['person' => $person->uid, 'role' => 'org-admin']],
        ], $this->entries());
        $this->assertSame([[$organisation->id, $admin->id, 'org-admin']], Activity::query()->get()->map(fn ($a) => [(int) $a->organisation_id, (int) $a->user_id, $a->role])->unique()->values()->all());
        $this->assertNowhere($person->email, $person->name);
    }

    public function test_an_organisation_and_its_teams(): void
    {
        $organisation = $this->makeOrganisation();
        $this->actingAs($this->makeUser('super-admin'));
        Activity::query()->delete();
        $values = ['name' => 'Acme', 'description' => 'New words', 'status' => 'active'];
        $this->putJson("/organisations/{$organisation->uid}", $values)->assertOk();
        $this->putJson("/organisations/{$organisation->uid}", $values)->assertOk(); // nothing changed
        $this->putJson("/organisations/{$organisation->uid}", ['name' => 'Acme Club'] + $values)->assertOk();
        $this->assertEquals([
            ['organisation.organisation_changed', ['also_changed' => 'description']],
            ['organisation.organisation_changed', ['old.name' => 'Acme', 'new.name' => 'Acme Club']],
        ], $this->entries());

        Activity::query()->delete();
        $uid = $this->postJson('/organisation-teams', ['organisation_id' => $organisation->id, 'name' => 'Gate'])->assertCreated()->json('data.uid');
        $this->putJson("/organisation-teams/{$uid}", ['organisation_id' => $organisation->id, 'name' => 'Door'])->assertOk();
        $this->deleteJson("/organisation-teams/{$uid}")->assertOk();
        $this->assertEquals([
            ['organisation.team_created', ['name' => 'Gate']],
            ['organisation.team_changed', ['old.name' => 'Gate', 'new.name' => 'Door']],
            ['organisation.team_deleted', ['name' => 'Door']],
        ], $this->entries());
        $this->assertSame([$organisation->id], Activity::query()->pluck('organisation_id')->map('intval')->unique()->all());
    }
}
