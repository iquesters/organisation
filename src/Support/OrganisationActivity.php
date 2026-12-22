<?php

namespace Iquesters\Organisation\Support;

use Iquesters\Foundation\Activity\ActivityLog;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Models\OrganisationOfficeBearer;
use Iquesters\Organisation\Models\OrganisationUserRole;

/**
 * What this module writes in the activity log (foundation ActivityLog): who made or changed an
 * organisation, and who added, removed or gave a role to whom. A person is their uid only.
 */
final class OrganisationActivity
{
    public const ACTIONS = [
        'organisation_created' => 'Created an organisation',
        'organisation_changed' => 'Changed an organisation',
        'organisation_closed' => 'Made an organisation inactive',
        'profile_changed' => 'Changed an organisation\'s profile',
        'person_added' => 'Added a person to an organisation',
        'role_changed' => 'Changed a person\'s role in an organisation',
        'person_removed' => 'Removed a person from an organisation',
        'team_created' => 'Created a team',
        'team_changed' => 'Changed a team',
        'team_deleted' => 'Deleted a team',
    ];

    /** Shown with their old and new value; anything else by its name. */
    private const SHOWN = ['name', 'status'];

    /** @return array<string, mixed> an organisation with its added fields and office bearers; take it before a save */
    public static function of(Organisation $organisation): array
    {
        $organisation = $organisation->fresh();
        $bearers = OrganisationOfficeBearer::query()->where('organisation_id', $organisation->id)->orderBy('id')->get()
            ->map(fn ($bearer) => array_diff_key($bearer->getAttributes(), array_flip(['id', 'uid', 'created_at', 'updated_at'])))->all();

        return ['name' => $organisation->name, 'description' => $organisation->description, 'status' => $organisation->status]
            + $organisation->metaValues() + ['office_bearers' => json_encode($bearers)];
    }

    /** One entry with what changed, or none when nothing did. @param array<string, mixed> $before of() before the save */
    public static function changed(string $action, Organisation $organisation, array $before): void
    {
        $after = self::of($organisation);
        $changes = [];
        foreach ($after + $before as $field => $value) {
            if (($before[$field] ?? null) != ($after[$field] ?? null)) {
                $changes[$field] = [$before[$field] ?? null, $after[$field] ?? null];
            }
        }
        $shown = array_intersect_key($changes, array_flip(self::SHOWN));
        $also = array_keys(array_diff_key($changes, $shown));
        $details = $also ? ['also_changed' => $also] : [];
        if ($shown) {
            ActivityLog::recordChange("organisation.{$action}", $organisation, $shown, $details, (int) $organisation->id);
        } elseif ($also) {
            ActivityLog::record("organisation.{$action}", $organisation, $details, (int) $organisation->id);
        }
    }

    public static function person(string $action, OrganisationUserRole $row, array $details = []): void
    {
        ActivityLog::record("organisation.{$action}", $row, ['person' => $row->user?->uid] + $details, (int) $row->organisation_id);
    }
}
