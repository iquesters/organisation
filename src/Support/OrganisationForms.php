<?php

namespace Iquesters\Organisation\Support;

use Iquesters\Foundation\Support\Author;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Iquesters\Organisation\Http\Controllers\HostStartController;
use Iquesters\Organisation\Models\OrganisationUserRole;
use Iquesters\Foundation\Support\Uid;

/**
 * The organisation module's form schemas (user-interface form engine). The
 * module owns them: organisation:seed rebuilds them.
 */
class OrganisationForms
{
    public const DETAILS = 'organisation-details';

    public const PERSON_ADD = 'organisation-person-add';

    public const PERSON_ROLE = 'organisation-person-role';

    public const PERSON_REMOVE = 'organisation-person-remove';

    public const TEAM = 'organisation-team-details';

    public const START = 'organisation-start-hosting';

    public static function syncAll(): void
    {
        self::upsert(self::DETAILS, 'Organisation', self::details());
        self::upsert(self::PERSON_ADD, 'Add a person to an organisation', self::personAdd());
        self::upsert(self::PERSON_ROLE, 'Role in the organisation', self::personRole());
        self::upsert(self::PERSON_REMOVE, 'Remove from the organisation', self::personRemove());
        self::upsert(self::TEAM, 'Team', self::team());
        self::upsert(self::START, 'Start hosting', self::start());
    }

    public static function roleOptions(): array
    {
        return array_map(fn ($role) => ['value' => $role, 'label' => OrganisationUserRole::label($role)], OrganisationUserRole::ROLES);
    }

    /** Name, description, status. Super-admins create and edit; everyone else sees it. */
    public static function details(): array
    {
        return [
            'defaultFieldSize' => 'auto',
            'submitButtonLabel' => 'Save',
            'modes' => [
                'create' => ['endpoint' => '/organisations', 'method' => 'POST'],
                'edit' => ['endpoint' => '/organisations/{uid}', 'method' => 'PUT', 'allowDelete' => false],
                'view' => ['allowDelete' => false],
            ],
            'fields' => [
                ['id' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'maxLength' => 255],
                ['id' => 'status', 'label' => 'Status', 'type' => 'select', 'required' => true, 'options' => [
                    ['value' => 'active', 'label' => 'Active'],
                    ['value' => 'inactive', 'label' => 'Inactive (hidden from members)'],
                ]],
                ['id' => 'description', 'label' => 'Description', 'type' => 'textarea', 'rows' => 3, 'maxLength' => 2000],
                // What other modules ask (e.g. the kind of community).
                ...app(OrganisationQuestions::class)->fields(OrganisationQuestions::DETAILS),
            ],
        ];
    }

    /**
     * Start hosting (/start): just me or a community, and the page's name. With
     * personal_hosting off: an organisation only (no choice), its questions always asked.
     */
    public static function start(): array
    {
        $personal = HostStartController::personalHosting();
        $questions = app(OrganisationQuestions::class)->fields(OrganisationQuestions::START);
        if (! $personal) {
            $questions = array_map(function (array $field) {
                unset($field['showWhen']);

                return $field;
            }, $questions);
        }

        return [
            'defaultFieldSize' => 12,
            'submitButtonLabel' => 'Start hosting',
            'modes' => ['create' => ['endpoint' => '/start', 'method' => 'POST']],
            'fields' => [
                ...($personal ? [
                    ['id' => 'host_type', 'label' => "Who's hosting?", 'type' => 'radio', 'display' => 'buttons', 'required' => true, 'options' => [
                        ['value' => 'personal', 'label' => 'Just me'],
                        ['value' => 'community', 'label' => 'A community'],
                    ]],
                    ['id' => 'name', 'label' => 'Name of your page', 'type' => 'text', 'required' => true, 'maxLength' => 120,
                        'placeholder' => 'e.g. Riverside Alumni Club',
                        'helperText' => 'Shown on your page and your events. Just you: your own name is fine. You can change it later.'],
                ] : [
                    ['id' => 'name', 'label' => 'Name of your organisation', 'type' => 'text', 'required' => true, 'maxLength' => 120,
                        'placeholder' => 'e.g. Riverside Alumni Club',
                        'helperText' => 'Shown on its page and its events. You can change it later.'],
                ]),
                // What other modules ask a community (e.g. its kind): shown when "A community" is chosen.
                ...$questions,
            ],
        ];
    }

    /** Start hosting's form again, when the setting changed it (Start hosting calls this). */
    public static function syncStart(): void
    {
        if (! Schema::hasTable('form_schemas')) {
            return;
        }
        $start = self::start();
        // Compared as data: MySQL keeps a JSON column in its own spacing and key order, never the same string.
        $stored = json_decode((string) DB::table('form_schemas')->where('slug', self::START)->value('schema'), true);
        if (self::sorted($stored) !== self::sorted(json_decode(json_encode($start, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), true))) {
            self::upsert(self::START, 'Start hosting', $start);
        }
    }

    /** The same data with every object's keys in order, to compare JSON whatever its key order. */
    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sorted(...), $value);
    }

    /** Add someone by email: their account, or a new one when the email isn't registered. */
    public static function personAdd(): array
    {
        return [
            'defaultFieldSize' => 'auto',
            'submitButtonLabel' => 'Add',
            'modes' => [
                'create' => ['endpoint' => '/organisation-people', 'method' => 'POST'],
            ],
            'fields' => [
                ['id' => 'organisation_id', 'label' => 'Organisation', 'type' => 'select', 'required' => true, 'optionsFrom' => ['url' => '/organisation-people/options/organisations']],
                ['id' => 'role', 'label' => 'Role', 'type' => 'select', 'required' => true, 'options' => self::roleOptions()],
                ['id' => 'user_uid', 'label' => 'Existing account', 'type' => 'select', 'optionsFrom' => ['url' => '/organisation-people/options/users'],
                    'helperText' => 'Pick someone who has signed up, or leave it and type their email below.'],
                ['id' => 'email', 'label' => 'Or their email', 'type' => 'email', 'maxLength' => 255,
                    'helperText' => 'If nobody has signed up with this email, a new account is made (give the name): they sign in with a code sent to this email, or with Google.'],
                ['id' => 'name', 'label' => 'Name (for a new account)', 'type' => 'text', 'maxLength' => 255],
            ],
        ];
    }

    public static function personRole(): array
    {
        return [
            'endpoint' => '/organisation-people/{uid}',
            'method' => 'PUT',
            'submitButtonLabel' => 'Save role',
            'allowCancel' => false,
            'defaultFieldSize' => 12,
            'modes' => ['edit' => ['allowCancel' => false, 'allowDelete' => false], 'view' => ['allowDelete' => false]],
            'fields' => [
                ['id' => 'role', 'label' => 'Role in this organisation', 'type' => 'select', 'required' => true, 'options' => self::roleOptions(),
                    'helperText' => 'Organisation admins manage this organisation only (members, applications, events). Elsewhere they are what their role there says.'],
            ],
        ];
    }

    public static function personRemove(): array
    {
        return [
            'endpoint' => '/organisation-people/{uid}',
            'method' => 'DELETE',
            'submitButtonLabel' => 'Remove from this organisation',
            'allowCancel' => false,
            'modes' => ['edit' => ['allowCancel' => false, 'allowDelete' => false]],
            // A confirmation, so the form isn't empty and nobody is removed by one click.
            'fields' => [
                ['id' => 'confirm', 'label' => 'Yes, take this person out of the organisation (their account stays)', 'type' => 'checkbox', 'required' => true],
            ],
        ];
    }

    public static function team(): array
    {
        return [
            'defaultFieldSize' => 'auto',
            'submitButtonLabel' => 'Save',
            'modes' => [
                'create' => ['endpoint' => '/organisation-teams', 'method' => 'POST'],
                'edit' => ['endpoint' => '/organisation-teams/{uid}', 'method' => 'PUT', 'allowDelete' => false],
                'view' => ['allowDelete' => false],
            ],
            'fields' => [
                ['id' => 'organisation_id', 'label' => 'Organisation', 'type' => 'select', 'required' => true, 'optionsFrom' => ['url' => '/organisation-people/options/organisations']],
                ['id' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'maxLength' => 255],
                ['id' => 'status', 'label' => 'Status', 'type' => 'select', 'required' => true, 'options' => [
                    ['value' => 'active', 'label' => 'Active'],
                    ['value' => 'inactive', 'label' => 'Inactive'],
                ]],
                ['id' => 'description', 'label' => 'Description', 'type' => 'textarea', 'rows' => 2, 'maxLength' => 2000],
                ['id' => 'user_uids', 'label' => 'Members of the team', 'type' => 'checkbox', 'optionsFrom' => ['url' => '/organisation-teams/options/people?team={uid}'],
                    'helperText' => 'People of the organisation. Save the team first to choose them.'],
            ],
        ];
    }

    private static function upsert(string $slug, string $name, array $schema): void
    {
        if (! Schema::hasTable('form_schemas')) {
            return;
        }

        $existing = DB::table('form_schemas')->where('slug', $slug)->first(['uid', 'created_at']);
        DB::table('form_schemas')->updateOrInsert(['slug' => $slug], [
            ...Author::system(),
            'uid' => $existing->uid ?? Uid::makeFor('form_schemas'),
            'name' => $name,
            'description' => $name.' (organisation:seed rebuilds it)',
            'schema' => json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status' => 'active',
            'created_at' => $existing->created_at ?? now(),
            'updated_at' => now(),
        ]);
    }
}
