<?php

namespace Iquesters\Organisation\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Iquesters\Organisation\Models\Organisation;

/**
 * The organisation the user is working in ("context"), kept in the session.
 *
 * - Only an organisation the user may see can be the context (member, its
 *   admin, or super-admin); a stale one in the session is ignored.
 * - Someone who belongs to exactly one organisation is always in it.
 * - With more than one, no context means all of them (for a super-admin: every organisation).
 *
 * Other modules read it to default to that organisation (e.g. community's
 * apply page, approval queue and bulk upload).
 */
class OrganisationContext
{
    public const SESSION_KEY = 'organisation.context_uid';

    /** The organisation whose public page (or public event) a visitor came through, before signing in. */
    public const CAME_FROM_KEY = 'organisation.came_from_uid';

    /** Organisations the user may switch to: active ones they belong to or administer (for a super-admin all, inactive ones too). */
    public function available(?Authenticatable $user = null): Collection
    {
        $user ??= auth()->user();
        if (! $user) {
            return collect();
        }

        $ids = OrganisationAccess::isPlatformAdmin($user)
            ? null
            : array_unique([...OrganisationAccess::memberOrganisationIds($user), ...OrganisationAccess::adminOrganisationIds($user)]);

        return Organisation::query()
            ->when($ids !== null, fn ($q) => $q->where('status', 'active')->whereIn('id', $ids), fn ($q) => $q->where('status', '<>', 'deleted'))
            ->orderBy('name')
            ->get(['id', 'uid', 'name', 'slug', 'status']);
    }

    public function current(?Authenticatable $user = null): ?Organisation
    {
        $user ??= auth()->user();
        if (! $user) {
            return null;
        }

        $available = $this->available($user);
        $chosen = session(self::SESSION_KEY);
        $current = ($chosen ? $available->firstWhere('uid', $chosen) : null)
            ?? ($available->count() === 1 && ! OrganisationAccess::isPlatformAdmin($user) ? $available->first() : null);

        return $current;
    }

    public function id(?Authenticatable $user = null): ?int
    {
        $current = $this->current($user);

        return $current ? (int) $current->id : null;
    }

    /** May they choose "All organisations"? Super-admins, and anyone with more than one. */
    public function mayClear(?Authenticatable $user = null): bool
    {
        $user ??= auth()->user();

        return $user && (OrganisationAccess::isPlatformAdmin($user) || $this->available($user)->count() > 1);
    }

    /**
     * The organisation a page about ONE organisation (its settings, its money) is for: the one
     * chosen in the header, when it is among those the page allows. None chosen: the only one
     * allowed, if there is just one. Null: the page asks to choose one in the header
     * (view "organisation::context.choose").
     *
     * @param  array<int, int>  $allowedIds
     */
    public function working(?Authenticatable $user, array $allowedIds): ?Organisation
    {
        $allowedIds = array_values(array_unique(array_map('intval', $allowedIds)));
        $id = $this->id($user) ?? (count($allowedIds) === 1 ? $allowedIds[0] : null);

        return $id !== null && in_array($id, $allowedIds, true) ? Organisation::query()->find($id) : null;
    }

    /**
     * The organisations a list shows: only the one chosen in the header, when it is among those
     * the list allows; else all of them.
     *
     * @param  array<int, int>  $allowedIds
     * @return array<int, int>
     */
    public function listed(?Authenticatable $user, array $allowedIds): array
    {
        $id = $this->id($user);

        return $id !== null && in_array($id, array_map('intval', $allowedIds), true) ? [$id] : $allowedIds;
    }

    /** @return bool false when the user may not work in that organisation */
    public function set(Authenticatable $user, string $organisationUid): bool
    {
        if (! $this->available($user)->contains('uid', $organisationUid)) {
            return false;
        }

        session([self::SESSION_KEY => $organisationUid]);

        return true;
    }

    /** A visitor reached the organisation's public page or one of its public events: remember it (no sign-in needed). */
    public function rememberVisit(Organisation $organisation): void
    {
        session([self::CAME_FROM_KEY => $organisation->uid]);
    }

    /**
     * The organisation the person came through (see rememberVisit), if it's
     * active. Other modules use it to preselect it (e.g. community's
     * membership page after signing up from an event link).
     */
    public function cameFrom(): ?Organisation
    {
        $uid = session(self::CAME_FROM_KEY);

        return $uid ? Organisation::query()->where('uid', $uid)->where('status', 'active')->first() : null;
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }
}
