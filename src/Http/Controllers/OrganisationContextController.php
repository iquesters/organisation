<?php

namespace Iquesters\Organisation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Iquesters\Organisation\Support\OrganisationAccess;
use Iquesters\Organisation\Support\OrganisationContext;

/** Switch the organisation the user is working in (the header's switcher). */
class OrganisationContextController extends Controller
{
    public function __construct(private OrganisationContext $context) {}

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate(['organisation_uid' => ['required', 'string', 'max:36']]);

        if (! $this->context->set($request->user(), $validated['organisation_uid'])) {
            return back()->with('error', "You can't work in that organisation.");
        }

        return redirect()->to($this->samePageFor($validated['organisation_uid']))
            ->with('success', 'Now working in '.$this->context->current($request->user())?->name.'.');
    }

    /** "All organisations": no single one is chosen (a super-admin sees every one, others all of theirs). */
    public function destroy(): RedirectResponse
    {
        $this->context->clear();

        return redirect()->to($this->samePageFor(null))->with('success', 'Now working in all organisations.');
    }

    /**
     * The page they were on, without the organisation that was in its address: it would go on
     * showing the old one. "?organisation=" becomes the new one (or goes); a page of one
     * organisation (/organisations/{uid}/...) becomes "My organisation".
     */
    private function samePageFor(?string $uid): string
    {
        $url = url()->previous();
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        if (preg_match('#(^|/)organisations/([0-9a-f]{8}-[0-9a-f-]{27}|[0-9A-Za-z]{26})(/|$)#', $path)) {
            return route('organisations.mine');
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        if (! isset($query['organisation'])) {
            return $url;
        }
        unset($query['organisation'], $query['page']);
        if ($uid !== null) {
            $query['organisation'] = $uid;
        }

        return strtok($url, '?').($query ? '?'.http_build_query($query) : '');
    }

    /** "My organisation": the current organisation's profile, else the list to pick one. */
    public function mine(Request $request): RedirectResponse
    {
        $current = $this->context->current($request->user());

        if ($current) {
            return redirect()->route('organisations.profile.show', $current->uid);
        }

        // None chosen: super-admins get the list; others the dashboard, saying why.
        if (OrganisationAccess::isPlatformAdmin($request->user())) {
            return redirect()->route('organisations.index');
        }
        $home = redirect()->to(\Illuminate\Support\Facades\Route::has('dashboard') ? route('dashboard') : '/');

        return $this->context->available($request->user())->isEmpty()
            ? $home->with('error', "You don't belong to an organisation yet.")
            : $home->with('success', 'You are working in all your organisations. Choose one at the top of the page to open its profile.');
    }
}
