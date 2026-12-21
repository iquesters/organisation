<?php

namespace Iquesters\Organisation\Support;

use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Support\AccountLifecycle;
use Iquesters\Foundation\Support\UserModel;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Models\OrganisationUserRole;

/**
 * This module's part when someone deletes their account or merges two (foundation
 * AccountLifecycle, run by user-management):
 *   - blocker: the only admin of an active organisation (someone else must be made admin);
 *   - eraser:  their memberships, roles and teams end (the organisations stay);
 *   - mover:   memberships, roles and teams move to the kept account; in an organisation where
 *              both have one, the stronger role stays (organisation admin over member).
 */
final class AccountData
{
    /** Who belongs to which organisation (one row each); roles are kept per membership. */
    private const MEMBERSHIPS = 'model_has_organisations';

    /** Who is in which team. */
    private const TEAMS = 'model_has_teams';

    public static function register(): void
    {
        if (! class_exists(AccountLifecycle::class)) {
            return;
        }
        AccountLifecycle::blocker('organisation', fn (int $userId) => self::blockers($userId));
        AccountLifecycle::eraser('organisation', fn (int $userId) => self::erase($userId));
        AccountLifecycle::mover('organisation', fn (int $from, int $to) => self::move($from, $to));
    }

    /** @return array<int, string> */
    public static function blockers(int $userId): array
    {
        $type = self::type();
        $adminOf = OrganisationUserRole::query()
            ->where('user_id', $userId)->where('user_type', $type)
            ->where('role', OrganisationUserRole::ROLE_ORG_ADMIN)->where('status', 'active')
            ->pluck('organisation_id');

        $messages = [];
        foreach (Organisation::query()->whereIn('id', $adminOf)->where('status', 'active')->get() as $organisation) {
            $otherAdmins = OrganisationUserRole::query()
                ->where('organisation_id', $organisation->id)
                ->where('role', OrganisationUserRole::ROLE_ORG_ADMIN)->where('status', 'active')
                ->where(fn ($q) => $q->where('user_id', '!=', $userId)->orWhere('user_type', '!=', $type))
                ->exists();
            if (! $otherAdmins) {
                $messages[] = "You are the only admin of {$organisation->name}. Make someone else an admin first.";
            }
        }

        return $messages;
    }

    public static function erase(int $userId): void
    {
        $type = self::type();
        OrganisationUserRole::query()->where('user_id', $userId)->where('user_type', $type)->delete();
        DB::table(self::TEAMS)->where('model_id', $userId)->where('model_type', $type)->delete();
        DB::table(self::MEMBERSHIPS)->where('model_id', $userId)->where('model_type', $type)->delete();
    }

    /** @return array<int, string> */
    public static function move(int $from, int $to): array
    {
        $type = self::type();
        // Memberships first: each role row points to one (organisation_user_roles_membership_fk).
        $organisationIds = DB::table(self::MEMBERSHIPS)->where('model_id', $from)->where('model_type', $type)->pluck('organisation_id');
        foreach ($organisationIds as $organisationId) {
            DB::table(self::MEMBERSHIPS)->insertOrIgnore(['organisation_id' => $organisationId, 'model_id' => $to, 'model_type' => $type]);
        }

        foreach (OrganisationUserRole::query()->where('user_id', $from)->where('user_type', $type)->get() as $role) {
            $kept = OrganisationUserRole::query()
                ->where('organisation_id', $role->organisation_id)->where('user_id', $to)->where('user_type', $type)
                ->first();
            if (! $kept) {
                $role->update(['user_id' => $to]);

                continue;
            }
            if (self::rank($role) > self::rank($kept)) {
                $kept->update(['role' => $role->role, 'status' => $role->status]);
            }
            $role->delete();
        }
        foreach (DB::table(self::TEAMS)->where('model_id', $from)->where('model_type', $type)->pluck('team_id') as $teamId) {
            DB::table(self::TEAMS)->insertOrIgnore(['team_id' => $teamId, 'model_id' => $to, 'model_type' => $type]);
        }
        DB::table(self::TEAMS)->where('model_id', $from)->where('model_type', $type)->delete();
        // Its roles are moved or folded in: the old account's memberships go.
        DB::table(self::MEMBERSHIPS)->where('model_id', $from)->where('model_type', $type)->delete();

        // The admin menu follows the roles now held.
        if ($user = UserModel::query()->find($to)) {
            OrganisationRoles::syncMenuRole($user);
        }

        return [];
    }

    /** Organisation admin over member; active over anything else. */
    private static function rank(OrganisationUserRole $role): int
    {
        return ($role->status === 'active' ? 10 : 0) + ($role->role === OrganisationUserRole::ROLE_ORG_ADMIN ? 1 : 0);
    }

    /** How user rows are named in user_type (the app's user model). */
    private static function type(): string
    {
        $class = UserModel::name();

        return (new $class)->getMorphClass();
    }
}
