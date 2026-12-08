<?php

namespace Iquesters\Organisation\Http\Controllers\Api;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Iquesters\Foundation\System\Http\ApiResponse;
use Iquesters\Organisation\Support\OrganisationAccess;
use Iquesters\Organisation\Support\OrganisationPolicies;
use Iquesters\Organisation\Support\OrganisationProfile;
use Iquesters\Organisation\Support\PublicOrganisations;
use Iquesters\Organisation\Support\PublicPage;

/**
 * The public list of communities, for the website's list page and the apps:
 * /api/organisation/v1/public/organisations (list) and .../organisations/{uid} (one).
 *
 * No sign-in needed. Signed in (the website's session, or an app's Bearer token), the
 * cards say which organisations the person belongs to. Who is listed: Support\PublicOrganisations.
 */
class PublicOrganisationApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = PublicOrganisations::page($this->viewer($request), $filters, (int) ($filters['page'] ?? 1), (int) ($filters['per_page'] ?? PublicOrganisations::PER_PAGE));

        return ApiResponse::paginated($page->items(), $page->total(), $page->perPage(), $page->currentPage(), 'Organisations.');
    }

    public function show(Request $request, string $uid): JsonResponse
    {
        $organisation = PublicOrganisations::find($uid);
        if (! $organisation) {
            return ApiResponse::notFound('Organisation not found.');
        }
        $values = $organisation->metas->pluck('meta_value', 'meta_key')->all();
        $public = collect(OrganisationProfile::fields())->where('public', true)->where('group', '!=', 'look')->pluck('id');

        return ApiResponse::success(PublicOrganisations::card($organisation, OrganisationAccess::memberOrganisationIds($this->viewer($request))) + [
            // The details its public page shows (About, Contact, Social links); never office bearers' contacts.
            'details' => $public->mapWithKeys(fn ($id) => [$id => ($v = trim((string) ($values[$id] ?? ''))) !== '' ? $v : null])->filter()->all(),
            'office_bearers' => $organisation->officeBearers()->where('is_public', true)->get(['title', 'name'])->map->only(['title', 'name'])->values()->all(),
            'policies' => OrganisationPolicies::links($organisation),
            // The buttons its public page shows this viewer (other modules add them: Join as member,
            // Donate…): key, label, url, variant, note. An app may draw its own screen for a key it knows.
            'actions' => array_map(fn ($a) => array_diff_key($a, ['icon' => 1]), app(PublicPage::class)->actionsFor($organisation, $this->viewer($request))),
        ], 'Organisation.');
    }

    /** The website's session, else an app's Bearer token, else no one. */
    private function viewer(Request $request): ?Authenticatable
    {
        return $request->user() ?? (config('auth.guards.sanctum') ? $request->user('sanctum') : null);
    }
}
