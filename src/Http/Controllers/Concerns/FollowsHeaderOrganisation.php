<?php

namespace Iquesters\Organisation\Http\Controllers\Concerns;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Support\OrganisationContext;

/**
 * For a page about ONE organisation (its settings, its money): the organisation is the one
 * chosen in the header, so the page has no list of its own and no organisation in its address.
 */
trait FollowsHeaderOrganisation
{
    /**
     * The page for the header's organisation, or "Choose an organisation first".
     *
     * @param  array<int, int>  $allowedIds  the organisations the user may open the page for
     * @param  Closure(Organisation): View  $page
     */
    protected function forHeaderOrganisation(Request $request, array $allowedIds, string $title, Closure $page): View
    {
        abort_if($allowedIds === [], 404, 'Create an organisation first.');
        $organisation = app(OrganisationContext::class)->working($request->user(), $allowedIds);

        return $organisation ? $page($organisation) : view('organisation::context.choose', ['title' => $title]);
    }

    /**
     * The older address with the organisation in it (links in emails, bookmarks): choose that
     * organisation in the header and go to the page. Call it after checking the user's rights.
     *
     * @param  Closure(Organisation): View  $page
     */
    protected function openInHeader(Request $request, Organisation $organisation, string $route, Closure $page): View|RedirectResponse
    {
        // One that can't be chosen there (e.g. not active): the page itself.
        if (! app(OrganisationContext::class)->set($request->user(), (string) $organisation->uid)) {
            return $page($organisation);
        }
        $request->session()->reflash(); // a "Saved" message goes along

        return redirect()->route($route);
    }
}
