<?php

namespace Iquesters\Organisation\Support;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The organisations a person's reports and dashboard numbers cover: the one chosen in the
 * header when they administer it; a member only (not its admin) gets none of it. With none
 * chosen: every organisation they administer. A super-admin chooses one first (reports over
 * all organisations are a later step).
 */
class ReportOrganisations
{
    /** @return array<int, int> */
    public static function ids(Authenticatable $user): array
    {
        $chosen = app(OrganisationContext::class)->id($user);
        if (OrganisationAccess::isPlatformAdmin($user)) {
            return $chosen ? [$chosen] : [];
        }
        $mine = array_map('intval', OrganisationAccess::adminOrganisationIds($user));

        return $chosen ? array_values(array_intersect($mine, [$chosen])) : $mine;
    }
}
