<?php

namespace Iquesters\Organisation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Iquesters\Foundation\Enums\Module;
use Iquesters\Foundation\Security\HostAccess;
use Iquesters\Foundation\Support\ConfProvider;
use Iquesters\Foundation\Support\PersonName;
use Iquesters\Foundation\Support\PublicSite;
use Iquesters\Foundation\System\Traits\Loggable;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Models\OrganisationUserRole;
use Iquesters\Organisation\Support\OrganisationForms;
use Iquesters\Organisation\Support\OrganisationQuestions;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Foundation\Support\Uid;

/**
 * Start hosting (/start, OrganisationConf self_start): a signed-in person
 * creates their page — just them, or a community — and becomes its admin,
 * then goes on to create an event. Every host works through an organisation.
 */
class HostStartController extends Controller
{
    use Loggable;

    /** How a page is hosted (organisation meta "host_type"). */
    public const TYPES = ['personal', 'community'];

    /** Pages one person may start themselves (more: ask the platform). */
    public const MAX_STARTED = 10;

    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (HostAccess::isHost($user) && ! $request->boolean('another')) {
            return redirect()->to($this->next());
        }
        if (! self::open()) {
            return $this->closed();
        }

        return view('organisation::start.show', [
            'formData' => json_encode([
                'host_type' => 'personal',
                'name' => PersonName::real($user) ?? '',
            ], JSON_UNESCAPED_UNICODE),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        if (! self::open()) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => self::CLOSED], 403)
                : $this->closed();
        }

        // A community also answers what other modules ask (e.g. its kind); just me doesn't.
        $questions = app(OrganisationQuestions::class);
        $community = $request->input('host_type') === 'community';
        $data = $request->validate([
            'host_type' => ['required', Rule::in(self::TYPES)],
            'name' => ['required', 'string', 'min:2', 'max:120'],
        ] + ($community ? $questions->rules(true) : []), [], ['host_type' => 'Who is hosting', 'name' => 'Name'] + $questions->attributes());

        $started = Organisation::query()->where('created_by', $user->getAuthIdentifier())->count();
        if ($started >= self::MAX_STARTED) {
            throw ValidationException::withMessages(['name' => 'You have started '.self::MAX_STARTED.' pages already. Please contact us for more.']);
        }

        $organisation = DB::transaction(function () use ($data, $user, $questions, $community) {
            $organisation = Organisation::create([
                'uid' => Uid::make(),
                'name' => trim($data['name']),
                'description' => '',
                'status' => 'active',
                'created_by' => $user->getAuthIdentifier(),
                'updated_by' => $user->getAuthIdentifier(),
            ]);
            $organisation->setMetaValue('host_type', $data['host_type']);
            OrganisationRoles::join($user, $organisation, OrganisationUserRole::ROLE_ORG_ADMIN, (int) $user->getAuthIdentifier());
            if ($community) {
                $questions->save($organisation, $data, (int) $user->getAuthIdentifier());
            }

            return $organisation;
        });

        static::logInfo('Hosting started', ['organisation' => $organisation->uid, 'host_type' => $data['host_type'], 'user_id' => $user->getAuthIdentifier()]);

        $message = $data['host_type'] === 'personal'
            ? 'Your page is ready. Create your first event.'
            : "{$organisation->name} is ready. Create its first event.";
        $url = $this->next();
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message, 'redirect_url' => $url, 'organisation_uid' => $organisation->uid]);
        }

        return redirect()->to($url)->with('success', $message);
    }

    private const CLOSED = 'Hosting is by invitation here: please contact us.';

    /** Starting is switched on for everyone signed in. */
    public static function open(): bool
    {
        return (bool) ConfProvider::from(Module::ORGANISATION)->self_start;
    }

    /** After starting: creating an event, else the dashboard. */
    private function next(): string
    {
        foreach (['events.manage.index', 'dashboard'] as $name) {
            if (Route::has($name)) {
                return route($name);
            }
        }

        return url('/');
    }

    private function closed(): RedirectResponse
    {
        if (PublicSite::isElsewhere()) {
            return redirect()->away(PublicSite::url('/'));
        }
        abort(403, self::CLOSED);
    }

    /** The form (form schema organisation-start-hosting). */
    public static function formSlug(): string
    {
        return OrganisationForms::START;
    }
}
