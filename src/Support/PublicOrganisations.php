<?php

namespace Iquesters\Organisation\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Iquesters\Foundation\Support\PublicSite;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Models\OrganisationMeta;

/**
 * The public list of communities (/explore/communities and the apps, through
 * /api/organisation/v1/public/organisations): one place decides who is in it.
 *
 * In the list: active organisations with their public page on that chose to be listed
 * (OrganisationProfile::LISTED, off by default). Anyone may see it, signed in or not;
 * signed in, the cards say which ones the person already belongs to.
 */
class PublicOrganisations
{
    public const PER_PAGE = 12;

    /** @param  array{q?: ?string}  $filters */
    public static function query(array $filters = []): Builder
    {
        $query = Organisation::query()
            ->where('status', 'active')
            ->whereHas('metas', fn (Builder $m) => $m->where('meta_key', OrganisationProfile::PUBLIC_PAGE)->where('meta_value', '1'))
            ->whereHas('metas', fn (Builder $m) => $m->where('meta_key', OrganisationProfile::LISTED)->where('meta_value', '1'));

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%'.addcslashes($q, '\\%_').'%';
            $query->where(function (Builder $w) use ($like) {
                $w->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    // The tagline, the about text and the address are in the profile.
                    ->orWhereHas('metas', fn (Builder $m) => $m->whereIn('meta_key', ['tagline', 'about', 'address'])->where('meta_value', 'like', $like));
            });
        }

        return self::testLast($query, 'organisations.id')->orderBy('name')->orderBy('id');
    }

    /**
     * Test organisations (OrganisationProfile::TEST) after the others. Call it before the list's
     * own order. Other modules use it for lists of what an organisation owns.
     *
     * @param  string  $column  the organisation's id in the query, e.g. "events.organisation_id"
     */
    public static function testLast(Builder $query, string $column): Builder
    {
        return $query->orderBy(OrganisationMeta::query()->selectRaw('count(*) > 0')
            ->whereColumn('ref_parent', $column)
            ->where('meta_key', OrganisationProfile::TEST)->where('meta_value', '1'));
    }

    /** @param  array{q?: ?string}  $filters */
    public static function page(?Authenticatable $viewer, array $filters = [], int $page = 1, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $paginator = self::query($filters)->with('metas')->paginate($perPage, ['*'], 'page', $page);
        $memberOf = OrganisationAccess::memberOrganisationIds($viewer);

        return $paginator->through(fn (Organisation $o) => self::card($o, $memberOf));
    }

    /** One listed organisation, or null (not there, or not in the list). */
    public static function find(string $uid): ?Organisation
    {
        return self::query()->where('uid', $uid)->with('metas')->first();
    }

    /**
     * What a card shows; the website's page and the apps use the same keys.
     *
     * @param  array<int, int>  $memberOf  the viewer's organisation ids
     */
    public static function card(Organisation $organisation, array $memberOf = []): array
    {
        $values = $organisation->metas->pluck('meta_value', 'meta_key')->all();
        [$from, $to] = OrganisationProfile::themeColors($values['theme_color'] ?? null);
        $tagline = trim((string) ($values['tagline'] ?? ''));
        $about = trim((string) ($values['about'] ?? $organisation->description ?? ''));
        // The address's first line (the place, not the whole postal address).
        $place = trim((string) Str::of((string) ($values['address'] ?? ''))->explode("\n")->first());

        return [
            'uid' => $organisation->uid,
            'name' => $organisation->name,
            'tagline' => $tagline !== '' ? $tagline : null,
            // A line or two for the card: the tagline, else the start of the about text.
            'summary' => $tagline !== '' ? $tagline : ($about !== '' ? Str::limit(preg_replace('/\s+/', ' ', $about), 160) : null),
            'place' => $place !== '' ? Str::limit($place, 80) : null,
            'founded_year' => isset($values['founded_year']) ? (int) $values['founded_year'] : null,
            'logo_url' => OrganisationProfile::logoUrl($organisation, $values[OrganisationProfile::LOGO] ?? ''),
            'cover_url' => OrganisationProfile::coverUrl($organisation, $values[OrganisationProfile::COVER] ?? ''),
            'colors' => ['from' => $from, 'to' => $to],
            'member' => in_array((int) $organisation->id, $memberOf, true),
            'url' => PublicSite::route('organisations.public', $organisation->uid),
        ];
    }
}
