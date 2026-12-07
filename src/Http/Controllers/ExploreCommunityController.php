<?php

namespace Iquesters\Organisation\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Iquesters\Organisation\Support\PublicOrganisations;

/**
 * /explore/communities: the organisations anyone may find, without signing in (only those
 * whose admins chose to be listed: Support\PublicOrganisations). The first page of cards
 * comes in the HTML, for search engines and shared links; searching and "Load more" then
 * use the same API as the apps (/api/organisation/v1/public/organisations).
 */
class ExploreCommunityController extends Controller
{
    public function index(Request $request): View
    {
        $filters = array_filter(['q' => mb_substr(trim((string) $request->query('q', '')), 0, 100) ?: null]);
        $page = PublicOrganisations::page($request->user(), $filters);

        return view('organisation::public.explore', [
            'cards' => $page->items(),
            'total' => $page->total(),
            'hasMore' => $page->hasMorePages(),
            'filters' => $filters,
            'apiUrl' => route('api.organisation.v1.public.organisations.index'),
        ]);
    }
}
