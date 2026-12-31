<?php

namespace Iquesters\Organisation\Support;

use Iquesters\Foundation\Support\Author;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Iquesters\Foundation\Support\Uid;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\UserInterface\Support\FixedPicture;

/**
 * An organisation's profile: details kept in organisation_metas, a logo on the
 * private disk, and a public page (/o/{uid}) the admins can switch on.
 */
class OrganisationProfile
{
    /** Private disk folder for logos (served through a route, no storage:link). */
    public const LOGO_DIRECTORY = 'organisation/logos';

    public const LOGO_DISK = 'local';

    /** The shapes they are kept in (FixedPicture): the ratio, and the most pixels wide. */
    public const LOGO_SHAPE = [1.0, 800];

    public const COVER_SHAPE = [3.0, 1800];

    /** meta_key: whether the public page is on ("1"). */
    public const PUBLIC_PAGE = 'public_page';

    /**
     * meta_key: whether the organisation is in the public list of communities ("1"), on
     * /explore/communities and in the apps. Off unless an admin turns it on (an update must
     * never put an organisation in a public directory by itself), and only with the public page on.
     */
    public const LISTED = 'listed_publicly';

    /** Meta key: '1' marks a test organisation; it and its events come last in the public lists. */
    public const TEST = 'is_test';

    /** meta_key: the logo's path on the private disk. */
    public const LOGO = 'logo_path';

    /** meta_key: the cover image's path (the wide picture at the top of the public page). */
    public const COVER = 'cover_path';

    public const COVER_DIRECTORY = 'organisation/covers';

    /**
     * The profile fields: id (meta_key), label, type, group, whether the public
     * page shows it, and validation rules.
     */
    public static function fields(): array
    {
        return [
            ['id' => 'tagline', 'label' => 'Tagline', 'type' => 'text', 'group' => 'about', 'public' => true, 'rules' => ['nullable', 'string', 'max:150']],
            ['id' => 'about', 'label' => 'About', 'type' => 'textarea', 'group' => 'about', 'public' => true, 'rules' => ['nullable', 'string', 'max:5000']],
            ['id' => 'founded_year', 'label' => 'Founded (year)', 'type' => 'number', 'group' => 'about', 'public' => true, 'rules' => ['nullable', 'integer', 'min:1800', 'max:'.date('Y')]],
            ['id' => 'affiliation', 'label' => 'Affiliation / board', 'type' => 'text', 'group' => 'about', 'public' => true, 'rules' => ['nullable', 'string', 'max:255']],
            ['id' => 'registration_number', 'label' => 'Registration number', 'type' => 'text', 'group' => 'about', 'public' => true, 'rules' => ['nullable', 'string', 'max:100']],
            ['id' => 'email', 'label' => 'Email', 'type' => 'email', 'group' => 'contact', 'public' => true, 'rules' => ['nullable', 'email', 'max:255']],
            ['id' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'group' => 'contact', 'public' => true, 'rules' => ['nullable', 'string', 'max:32']],
            ['id' => 'website', 'label' => 'Website', 'type' => 'url', 'group' => 'contact', 'public' => true, 'rules' => ['nullable', 'url:http,https', 'max:255']],
            ['id' => 'address', 'label' => 'Address', 'type' => 'textarea', 'group' => 'contact', 'public' => true, 'rules' => ['nullable', 'string', 'max:1000']],
            ['id' => 'facebook', 'label' => 'Facebook', 'type' => 'url', 'group' => 'social', 'public' => true, 'rules' => ['nullable', 'url:https', 'max:255']],
            ['id' => 'instagram', 'label' => 'Instagram', 'type' => 'url', 'group' => 'social', 'public' => true, 'rules' => ['nullable', 'url:https', 'max:255']],
            ['id' => 'linkedin', 'label' => 'LinkedIn', 'type' => 'url', 'group' => 'social', 'public' => true, 'rules' => ['nullable', 'url:https', 'max:255']],
            ['id' => 'x', 'label' => 'X (Twitter)', 'type' => 'url', 'group' => 'social', 'public' => true, 'rules' => ['nullable', 'url:https', 'max:255']],
            ['id' => 'youtube', 'label' => 'YouTube', 'type' => 'url', 'group' => 'social', 'public' => true, 'rules' => ['nullable', 'url:https', 'max:255']],
            // The public page's colour (the cover band, buttons, links). Not shown as a detail.
            ['id' => 'theme_color', 'label' => 'Page colour', 'type' => 'color', 'group' => 'look', 'public' => false, 'page' => false, 'default' => '#4f46e5',
                'helperText' => 'Pick any colour: the cover band, buttons and links use it (the main colour of your logo works well).', 'rules' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/']],
            // The organisation's own Terms / Privacy policy (members agree to them when applying).
            // A link, or the text here; neither: the platform's pages. Shown on their own pages, not on the profile.
            ['id' => 'terms_url', 'label' => 'Terms and conditions: link', 'type' => 'url', 'group' => 'policies', 'public' => false, 'page' => false, 'rules' => ['nullable', 'url:http,https', 'max:2048']],
            ['id' => 'terms_text', 'label' => 'Terms and conditions: text', 'type' => 'textarea', 'group' => 'policies', 'public' => false, 'page' => false, 'rules' => ['nullable', 'string', 'max:50000']],
            ['id' => 'privacy_url', 'label' => 'Privacy policy: link', 'type' => 'url', 'group' => 'policies', 'public' => false, 'page' => false, 'rules' => ['nullable', 'url:http,https', 'max:2048']],
            ['id' => 'privacy_text', 'label' => 'Privacy policy: text', 'type' => 'textarea', 'group' => 'policies', 'public' => false, 'page' => false, 'rules' => ['nullable', 'string', 'max:50000']],
            ['id' => 'policies_version', 'label' => 'Version (e.g. the date they last changed)', 'type' => 'text', 'group' => 'policies', 'public' => false, 'page' => false, 'rules' => ['nullable', 'string', 'max:32']],
        ];
    }

    public static function groups(): array
    {
        return ['about' => 'About', 'contact' => 'Contact', 'social' => 'Social links', 'look' => 'Public page colour', 'policies' => 'Terms and privacy'];
    }

    /** What a link field shows before anything is typed (https:// may be left out). */
    private const LINK_PLACEHOLDERS = [
        'website' => 'yourclub.org', 'facebook' => 'facebook.com/yourpage', 'instagram' => 'instagram.com/yourpage',
        'linkedin' => 'linkedin.com/company/yourpage', 'x' => 'x.com/yourpage', 'youtube' => 'youtube.com/@yourchannel',
        'terms_url' => 'yourclub.org/terms', 'privacy_url' => 'yourclub.org/privacy',
    ];

    /**
     * A link as typed: "fb.com/page" or "www.x.com/page" gets https://; a social link's
     * http:// becomes https:// (they only take https). Blank stays blank.
     */
    public static function normaliseLink(string $id, mixed $value): mixed
    {
        if (! is_string($value) || ($value = trim($value)) === '') {
            return $value;
        }
        if (! preg_match('#^[a-z][a-z0-9+.-]*://#i', $value)) {
            $value = 'https://'.ltrim($value, '/');
        }
        $field = collect(self::fields())->firstWhere('id', $id);
        if (($field['group'] ?? null) === 'social') {
            $value = preg_replace('#^http://#i', 'https://', $value);
        }

        return $value;
    }

    /** Form schema slug of the profile's edit form. */
    public const FORM = 'organisation-profile';

    /**
     * The edit form (user-interface form engine), in steps down the left (each step opens
     * at once: the profile is only ever edited, and Save is on every step): About · Contact ·
     * Social links · Office bearers (a repeater) · Look and public page (logo, cover, colour,
     * the public page switch) · Terms and privacy. Posts JSON to PUT /organisations/{uid}/profile.
     * organisation:seed rebuilds it.
     */
    public static function formSchema(): array
    {
        $descriptions = [
            'about' => 'Who you are, in a few lines.',
            'contact' => 'How people reach you.',
            'social' => 'Full addresses, starting with https://.',
            'look' => 'The colour of the band and the buttons on the public page.',
            'policies' => 'What members agree to when they apply. Give a link or write the text; leave both empty to use the platform ones. Change the version when they change.',
        ];
        // Each group's section (its own step, unless given one) and fields.
        $group = function (string $group, array $section = []) use ($descriptions): array {
            $fields = [array_merge(['id' => 'section_'.$group, 'type' => 'section', 'label' => self::groups()[$group], 'description' => $descriptions[$group], 'step' => $group], $section)];
            if ($group === 'about') {
                // What other modules ask (e.g. the kind of community), for a community's page.
                array_push($fields, ...app(OrganisationQuestions::class)->fields(OrganisationQuestions::PROFILE));
            }
            foreach (self::fields() as $field) {
                if ($field['group'] !== $group) {
                    continue;
                }
                // A link is typed as text (the browser would refuse "fb.com/…"); saving adds https://.
                $url = $field['type'] === 'url';
                // Texts stop at their limit (the rule's max:N), the longer ones with a counter.
                $max = collect($field['rules'])->first(fn ($rule) => is_string($rule) && str_starts_with($rule, 'max:'));
                $max = $max && in_array($field['type'], ['text', 'textarea'], true) ? (int) substr($max, 4) : null;
                $fields[] = array_filter([
                    'id' => $field['id'],
                    'label' => $field['label'],
                    'type' => $url ? 'text' : $field['type'],
                    'inputmode' => $url ? 'url' : null,
                    'autocomplete' => $url ? 'url' : null,
                    'maxLength' => $url ? 2048 : $max,
                    'showCount' => $max && ($field['type'] === 'textarea' || $max <= 200) ? true : null,
                    'rows' => $field['type'] === 'textarea' ? (in_array($field['id'], ['about', 'terms_text', 'privacy_text'], true) ? 6 : 3) : null,
                    'placeholder' => $field['placeholder'] ?? ($url ? self::LINK_PLACEHOLDERS[$field['id']] ?? 'example.com' : null),
                    'helperText' => $field['helperText'] ?? null,
                ], fn ($v) => $v !== null);
            }

            return $fields;
        };

        return [
            'defaultFieldSize' => 'auto',
            'submitButtonLabel' => 'Save profile',
            'layout' => 'steps',
            'stepsNav' => 'side',
            'modes' => [
                'edit' => ['endpoint' => '/organisations/{uid}/profile', 'method' => 'PUT', 'allowDelete' => false],
            ],
            'fields' => [
                ...$group('about'),
                ...$group('contact'),
                ...$group('social', ['optional' => true]),
                ['id' => 'section_bearers', 'type' => 'section', 'label' => 'Office bearers', 'description' => 'In the order they should appear. Email and phone are shown to members only.', 'step' => 'bearers', 'optional' => true],
                [
                    'id' => 'office_bearers',
                    'label' => 'Office bearers',
                    'type' => 'repeater',
                    'addLabel' => 'Add office bearer',
                    'fields' => [
                        ['id' => 'title', 'label' => 'Title', 'type' => 'text', 'required' => true, 'maxLength' => 100, 'placeholder' => 'e.g. President'],
                        ['id' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'maxLength' => 255],
                        ['id' => 'email', 'label' => 'Email', 'type' => 'email', 'maxLength' => 255],
                        ['id' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'maxLength' => 32],
                        ['id' => 'is_public', 'label' => 'On the public page', 'type' => 'checkbox'],
                    ],
                ],
                // One step: the logo and cover, the page's colour, then whether the page is public.
                ['id' => 'section_page', 'type' => 'section', 'label' => 'Logo and cover', 'description' => 'How your organisation looks on its pages and events.', 'step' => 'page', 'stepLabel' => 'Look and public page'],
                ['id' => 'logo', 'label' => 'Logo', 'type' => 'file', 'accept' => '.jpg,.jpeg,.png,.webp', 'currentImage' => 'logo_url', 'helperText' => 'Best: 800 × 800. JPG, PNG or WEBP, up to 2 MB.',
                    'crop' => ['frame' => true, 'aspectRatio' => self::LOGO_SHAPE[0], 'maxSize' => self::LOGO_SHAPE[1], 'round' => true, 'fill' => 'none', 'previews' => [
                        ['label' => 'Your page', 'ratio' => 1, 'width' => 96],
                        ['label' => 'Website and app', 'ratio' => 1, 'width' => 64, 'round' => true],
                        ['label' => 'On events', 'ratio' => 1, 'width' => 32, 'round' => true],
                    ]]],
                ['id' => 'remove_logo', 'label' => 'Remove the current logo', 'type' => 'checkbox'],
                ['id' => 'cover', 'label' => 'Cover image', 'type' => 'file', 'accept' => '.jpg,.jpeg,.png,.webp', 'currentImage' => 'cover_url', 'helperText' => 'The wide picture at the top of the public page (e.g. the school building). Best: 1800 × 600; JPG, PNG or WEBP, up to 4 MB. None: a colour band.',
                    'crop' => ['frame' => true, 'aspectRatio' => self::COVER_SHAPE[0], 'maxSize' => self::COVER_SHAPE[1], 'previews' => [
                        ['label' => 'Your page', 'ratio' => 3, 'width' => 300],
                        ['label' => 'Cards', 'ratio' => 3, 'width' => 180],
                    ]]],
                ['id' => 'remove_cover', 'label' => 'Remove the current cover image', 'type' => 'checkbox'],
                ...$group('look', ['step' => 'page']),
                ['id' => 'section_public', 'type' => 'section', 'label' => 'Public page', 'description' => 'The public page shows the details and the office bearers ticked as public, never their contact details.', 'step' => 'page'],
                ['id' => 'public_page', 'label' => 'Public page (anyone can see the profile)', 'type' => 'checkbox', 'helperText' => 'Its link is on the profile page, with Copy link.'],
                ['id' => 'listed', 'label' => 'Show in the public list of communities', 'type' => 'checkbox',
                    'helperText' => 'People browsing the website or the app find you there. Off: only people with the link find your page.',
                    'showWhen' => ['field' => 'public_page', 'equals' => true]],
                ...$group('policies', ['optional' => true]),
            ],
        ];
    }

    /**
     * The logo's address, or null. It ends in ?v= and a short tag of the stored file's
     * name (a new upload gets a new name), so a changed logo shows at once although
     * the picture is kept in browsers for an hour. $path: the stored path when known.
     */
    public static function logoUrl(Organisation $organisation, ?string $path = null): ?string
    {
        return self::imageUrl($organisation, 'organisations.logo', $path ?? $organisation->getMetaValue(self::LOGO));
    }

    /** The cover's address, or null; versioned as logoUrl(). */
    public static function coverUrl(Organisation $organisation, ?string $path = null): ?string
    {
        return self::imageUrl($organisation, 'organisations.cover', $path ?? $organisation->getMetaValue(self::COVER));
    }

    private static function imageUrl(Organisation $organisation, string $route, mixed $path): ?string
    {
        return is_string($path) && $path !== ''
            ? route($route, ['organisationUid' => $organisation->uid, 'v' => substr(md5($path), 0, 8)])
            : null;
    }

    public static function syncForm(): void
    {
        if (! Schema::hasTable('form_schemas')) {
            return;
        }

        $db = DB::table('form_schemas');
        $existing = (clone $db)->where('slug', self::FORM)->first(['uid', 'created_at']);
        DB::table('form_schemas')->updateOrInsert(['slug' => self::FORM], [
            ...Author::system(),
            'uid' => $existing->uid ?? Uid::makeFor('form_schemas'),
            'name' => 'Organisation profile',
            'description' => 'Organisation profile edit form (organisation:seed rebuilds it)',
            'schema' => json_encode(self::formSchema(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status' => 'active',
            'created_at' => $existing->created_at ?? now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * The public page's two colours: the organisation's page colour and a lighter,
     * hue-shifted partner for gradients (default indigo → purple).
     *
     * @return array{0: string, 1: string}
     */
    public static function themeColors(?string $color): array
    {
        if (! $color || ! preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            return ['#4f46e5', '#9333ea'];
        }
        [$r, $g, $b] = array_map(fn ($i) => hexdec(substr($color, $i, 2)), [1, 3, 5]);
        // The partner: rotate the channels a little towards purple/pink and lighten.
        $mix = fn ($c, $to, $t) => (int) round($c + ($to - $c) * $t);
        $to = sprintf('#%02x%02x%02x', $mix($r, 236, .35), $mix($g, 72, .35), $mix($b, 153, .35));

        return [strtolower($color), $to];
    }

    public static function isPublic(Organisation $organisation): bool
    {
        return $organisation->status === 'active'
            && $organisation->getMetaValue(self::PUBLIC_PAGE) === '1';
    }

    /** In the public list of communities: the public page on, and the admins chose to be listed. */
    public static function isListed(Organisation $organisation): bool
    {
        return self::isPublic($organisation)
            && $organisation->getMetaValue(self::LISTED) === '1';
    }

    /** The "show in the public list" switch (see LISTED). */
    public static function setListed(Organisation $organisation, bool $listed, int $userId): void
    {
        self::put($organisation, self::LISTED, $listed ? '1' : '0', $userId);
    }

    /** Save the details (blank removes a value), the logo and the public page switch. */
    public static function save(Organisation $organisation, array $values, ?UploadedFile $logo, bool $removeLogo, bool $publicPage, int $userId, ?UploadedFile $cover = null, bool $removeCover = false): void
    {
        foreach (self::fields() as $field) {
            $value = trim((string) ($values[$field['id']] ?? ''));
            if ($value === '') {
                $organisation->metas()->where('meta_key', $field['id'])->delete();

                continue;
            }
            self::put($organisation, $field['id'], $value, $userId);
        }

        self::saveImage($organisation, self::LOGO, self::LOGO_DIRECTORY, $logo, $removeLogo, $userId);
        self::saveImage($organisation, self::COVER, self::COVER_DIRECTORY, $cover, $removeCover, $userId);

        self::put($organisation, self::PUBLIC_PAGE, $publicPage ? '1' : '0', $userId);

        if (! $organisation->slug) {
            $organisation->forceFill(['slug' => self::uniqueSlug($organisation)])->save();
        }
    }

    /** Replace or remove an image (the logo, the cover) kept on the private disk. */
    /** Save one value, with who made it and who last changed it. */
    private static function put(Organisation $organisation, string $key, string $value, int $userId): void
    {
        $meta = $organisation->metas()->firstOrNew(['meta_key' => $key]);
        $meta->fill(['meta_value' => $value, 'status' => 'active', 'updated_by' => $userId] + ($meta->exists ? [] : ['created_by' => $userId]))->save();
    }

    private static function saveImage(Organisation $organisation, string $key, string $directory, ?UploadedFile $file, bool $remove, int $userId): void
    {
        $old = $organisation->getMetaValue($key);
        if ($file || $remove) {
            FixedPicture::delete($old, self::LOGO_DISK);
            $organisation->metas()->where('meta_key', $key)->delete();
        }
        if ($file) {
            $path = FixedPicture::store($file, $directory.'/'.$organisation->uid, self::LOGO_DISK, ...($key === self::LOGO ? [...self::LOGO_SHAPE, false] : self::COVER_SHAPE));
            $organisation->metas()->create(['meta_key' => $key, 'meta_value' => $path, 'status' => 'active', 'created_by' => $userId, 'updated_by' => $userId]);
        }
    }

    /** "TTVians Alumni" → "ttvians-alumni", or "ttvians-alumni-2" when taken. */
    public static function uniqueSlug(Organisation $organisation): string
    {
        $base = Str::limit(Str::slug($organisation->name) ?: 'organisation', 90, '');
        $slug = $base;
        for ($i = 2; Organisation::query()->where('slug', $slug)->whereKeyNot($organisation->id)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /**
     * Replace the office bearers with the given rows (blank rows are skipped).
     *
     * @param  array<int, array{title?: string, name?: string, email?: string, phone?: string, is_public?: mixed}>  $rows
     */
    public static function saveOfficeBearers(Organisation $organisation, array $rows): void
    {
        $organisation->officeBearers()->delete();

        $sort = 0;
        foreach ($rows as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            if ($title === '' || $name === '') {
                continue;
            }
            $organisation->officeBearers()->create([
                'title' => Str::limit($title, 100, ''),
                'name' => Str::limit($name, 255, ''),
                'email' => trim((string) ($row['email'] ?? '')) ?: null,
                'phone' => trim((string) ($row['phone'] ?? '')) ?: null,
                'is_public' => ! empty($row['is_public']),
                'sort' => $sort += 10,
            ]);
        }
    }
}
