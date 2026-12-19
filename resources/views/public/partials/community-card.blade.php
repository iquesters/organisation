{{--
    One community card on /explore/communities. $card: an array from
    Support\PublicOrganisations::card(), or null for the page's <template>: the same markup,
    empty, which the page's script copies and fills from the API (data-f marks each part it
    fills), so the card is written only here.
--}}
@php($c = $card ?? null)
<a href="{{ $c['url'] ?? '#' }}" class="co-card"
   style="--from: {{ $c['colors']['from'] ?? '#4f46e5' }}; --to: {{ $c['colors']['to'] ?? '#9333ea' }};">
    <div class="co-cover">
        <img src="{{ $c['cover_url'] ?? '' }}" alt="" loading="lazy" data-f="cover" @unless ($c['cover_url'] ?? null) hidden @endunless>
        <span class="co-badge" data-f="member" @unless ($c['member'] ?? false) hidden @endunless><i class="fas fa-check"></i> You're a member</span>
    </div>
    <div class="co-body">
        <div class="co-logo-wrap">
            <img src="{{ $c['logo_url'] ?? '' }}" alt="" class="co-logo" data-f="logo" @unless ($c['logo_url'] ?? null) hidden @endunless>
            <span class="co-initial" data-f="initial" @if ($c['logo_url'] ?? null) hidden @endif>{{ mb_substr((string) ($c['name'] ?? ''), 0, 1) }}</span>
        </div>
        <h3 class="co-name" data-f="name">{{ $c['name'] ?? '' }}</h3>
        <p class="co-summary" data-f="summary" @unless ($c['summary'] ?? null) hidden @endunless>{{ $c['summary'] ?? '' }}</p>
        <div class="co-meta">
            <span data-f="place-wrap" @unless ($c['place'] ?? null) hidden @endunless><i class="fas fa-location-dot"></i> <span data-f="place">{{ $c['place'] ?? '' }}</span></span>
            <span data-f="founded-wrap" @unless ($c['founded_year'] ?? null) hidden @endunless><i class="far fa-flag"></i> Since <span data-f="founded">{{ $c['founded_year'] ?? '' }}</span></span>
        </div>
        <div class="co-foot">
            <span class="co-cta">View community <i class="fas fa-arrow-right"></i></span>
        </div>
    </div>
</a>
