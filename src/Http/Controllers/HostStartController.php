<?php

namespace Iquesters\Organisation\Http\Controllers;

use Iquesters\Foundation\Activity\ActivityLog;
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
 * With personal_hosting off there is no "just me": an organisation only.
 */
class HostStartController extends Controller
{
    use Loggable;

    /** How a page is hosted (organisation meta "host_type"). */
    public const TYPES = ['personal', 'community'];

    /** Pages one person may start themselves (more: ask the platform). */
    public const MAX_STARTED = 10;

    /** @throws ValidationException when they started MAX_STARTED pages already */
    private function refuseOverLimit($user): void
    {
        if (Organisation::query()->where('created_by', $user->getAuthIdentifier())->count() >= self::MAX_STARTED) {
            throw ValidationException::withMessages(['name' => 'You have started '.self::MAX_STARTED.' pages already. Please contact us for more.']);
        }
    }

    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (HostAccess::isHost($user) && ! $request->boolean('another')) {
            return redirect()->to($this->next());
        }
        if (! self::open()) {
            return $this->closed();
        }
        // The form follows the setting as it is now (a super-admin may have changed it).
        OrganisationForms::syncStart();
        $personal = self::personalHosting();

        return view('organisation::start.show', [
            'personal' => $personal,
            'formData' => json_encode($personal
                ? ['host_type' => 'personal', 'name' => PersonName::real($user) ?? '']
                : ['host_type' => 'community', 'name' => ''], JSON_UNESCAPED_UNICODE),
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
        // Without just me (personal_hosting off) every page started is a community's.
        $types = self::personalHosting() ? self::TYPES : ['community'];
        if (! self::personalHosting() && ! $request->filled('host_type')) {
            $request->merge(['host_type' => 'community']);
        }
        $questions = app(OrganisationQuestions::class);
        $community = $request->input('host_type') === 'community';
        $data = $request->validate([
            'host_type' => ['required', Rule::in($types)],
            'name' => ['required', 'string', 'min:2', 'max:120'],
        ] + ($community ? $questions->rules(true) : []), [], ['host_type' => 'Who is hosting', 'name' => 'Name'] + $questions->attributes());

        $this->refuseOverLimit($user);

        $organisation = DB::transaction(function () use ($data, $user, $questions, $community) {
            // One at a time per person, counted again under the lock: several requests sent
            // together can't each see room for one more.
            DB::table($user->getTable())->where($user->getKeyName(), $user->getAuthIdentifier())->lockForUpdate()->first();
            $this->refuseOverLimit($user);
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
        ActivityLog::record('organisation.organisation_created', $organisation, ['host_type' => $data['host_type'], 'status' => $organisation->status], (int) $organisation->id);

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

    /** Start hosting offers "Just me" (setting personal_hosting). */
    public static function personalHosting(): bool
    {
        return (bool) (ConfProvider::from(Module::ORGANISATION)->personal_hosting ?? true);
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
