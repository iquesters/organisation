{{--
    /explore/communities (ExploreCommunityController): the organisations that chose to be in
    the public list. The first page of cards is in the HTML (search engines, shared links);
    searching and "Load more" call the same API as the apps ($apiUrl) and fill copies of the
    card <template>. $cards, $total, $hasMore, $filters, $apiUrl.
--}}
@php
    $appName = \Iquesters\UserInterface\Support\Assets::appName();
    $signedIn = auth()->check();
    $signInUrl = \Illuminate\Support\Facades\Route::has('login') ? route('login', ['redirect_url' => request()->fullUrl()]) : null;
    // The events list, when the event module is installed: the two lists link to each other.
    $eventsUrl = \Illuminate\Support\Facades\Route::has('events.explore') ? route('events.explore') : null;
    $countText = fn (int $n) => $n === 1 ? '1 community' : $n.' communities';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Explore communities · {{ $appName }}</title>
    <link rel="icon" href="{{ \Iquesters\UserInterface\Support\Assets::faviconUrl() }}">
    <meta name="description" content="Communities on {{ $appName }}: find one, see what they do and join.">
    <link rel="canonical" href="{{ route('organisations.explore') }}">
    <meta property="og:title" content="Explore communities · {{ $appName }}">
    <meta property="og:description" content="{{ $total ? $countText($total) : 'Communities' }} on {{ $appName }}.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ route('organisations.explore') }}">
    @php($ogImage = collect($cards)->pluck('cover_url')->filter()->first())
    @if ($ogImage)<meta property="og:image" content="{{ $ogImage }}">@endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg==" crossorigin="anonymous" referrerpolicy="no-referrer">
    <style>
        :root {
            --ink: #171a24; --ink-soft: #5d6275; --line: rgba(20, 22, 35, .09);
            --accent: #4f46e5; --surface: #fff; --page: #f6f6f9;
        }
        * { -webkit-tap-highlight-color: transparent; }
        body { font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif; color: var(--ink); background: var(--page); min-height: 100vh; }
        .wrap { max-width: 1160px; margin: 0 auto; padding: 0 1rem; }

        /* Header */
        .top { position: sticky; top: 0; z-index: 20; background: rgba(246, 246, 249, .82); backdrop-filter: saturate(1.4) blur(14px); border-bottom: 1px solid var(--line); }
        .top-in { height: 4rem; display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
        .brand { display: inline-flex; align-items: center; gap: .6rem; color: var(--ink); text-decoration: none; font-weight: 700; }
        .brand img { height: 2rem; width: auto; max-width: 9rem; object-fit: contain; }
        .pill-btn { display: inline-flex; align-items: center; gap: .45rem; border-radius: 999px; padding: .5rem 1rem; font-weight: 600; font-size: .9rem; text-decoration: none; border: 1px solid var(--line); background: var(--surface); color: var(--ink); }
        .pill-btn:hover { border-color: rgba(20, 22, 35, .2); color: var(--ink); }
        .pill-btn.solid { background: var(--ink); color: #fff; border-color: var(--ink); }
        .pill-btn.solid:hover { color: #fff; opacity: .9; }

        /* Events | Communities */
        .switch { display: inline-flex; padding: .25rem; gap: .25rem; border-radius: 999px; background: rgba(20, 22, 35, .06); margin-bottom: 1.25rem; }
        .switch a { border-radius: 999px; padding: .4rem 1rem; font-weight: 600; font-size: .9rem; color: var(--ink-soft); text-decoration: none; }
        .switch a.on { background: var(--surface); color: var(--ink); box-shadow: 0 1px 4px rgba(20, 22, 35, .12); }

        /* Hero + search */
        .hero { padding: 2.5rem 0 1.25rem; }
        .hero h1 { font-weight: 800; letter-spacing: -.03em; font-size: clamp(2rem, 5vw, 3.1rem); line-height: 1.05; margin: 0 0 .5rem; }
        .hero p { color: var(--ink-soft); font-size: 1.05rem; margin: 0 0 1.5rem; }
        .search { position: relative; max-width: 640px; }
        .search i { position: absolute; left: 1.1rem; top: 50%; transform: translateY(-50%); color: var(--ink-soft); }
        .search input { width: 100%; height: 3.4rem; border-radius: 1rem; border: 1px solid var(--line); background: var(--surface); padding: 0 1rem 0 2.9rem; font-size: 1rem; box-shadow: 0 6px 20px rgba(20, 22, 35, .05); outline: none; transition: border-color .15s, box-shadow .15s; }
        .search input:focus { border-color: color-mix(in srgb, var(--accent) 55%, transparent); box-shadow: 0 0 0 4px color-mix(in srgb, var(--accent) 14%, transparent); }
        .count { color: var(--ink-soft); font-size: .9rem; padding: 1rem 0 0; }

        /* Cards */
        .grid { display: grid; gap: 1.25rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr)); padding: 1rem 0 2rem; }
        .co-card { display: flex; flex-direction: column; background: var(--surface); border: 1px solid var(--line); border-radius: 1.1rem; overflow: hidden; color: inherit; text-decoration: none; transition: transform .18s ease, box-shadow .18s ease; }
        .co-card:hover { transform: translateY(-3px); box-shadow: 0 18px 40px rgba(20, 22, 35, .1); color: inherit; }
        .co-card:focus-visible { outline: 3px solid color-mix(in srgb, var(--accent) 45%, transparent); outline-offset: 2px; }
        .co-cover { position: relative; overflow: hidden; aspect-ratio: 3 / 1; background: linear-gradient(135deg, var(--from), var(--to)); }
        .co-cover img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
        .co-badge { position: absolute; top: .75rem; right: .75rem; display: inline-flex; align-items: center; gap: .35rem; padding: .3rem .6rem; border-radius: 999px; font-size: .75rem; font-weight: 600; background: #e7f8ee; color: #136c3a; }
        .co-body { position: relative; padding: 2.4rem 1.1rem 1.1rem; display: flex; flex-direction: column; gap: .4rem; flex: 1; }
        .co-logo-wrap { position: absolute; top: -1.9rem; left: 1.1rem; width: 3.8rem; height: 3.8rem; border-radius: 1rem; background: var(--surface); padding: .2rem; box-shadow: 0 4px 14px rgba(20, 22, 35, .14); }
        .co-logo, .co-initial { width: 100%; height: 100%; border-radius: .8rem; object-fit: cover; display: block; }
        .co-initial { display: flex; align-items: center; justify-content: center; color: #fff; font-size: 1.4rem; font-weight: 800; background: linear-gradient(135deg, var(--from), var(--to)); }
        .co-name { font-size: 1.15rem; font-weight: 700; letter-spacing: -.01em; line-height: 1.3; margin: 0; }
        .co-summary { color: var(--ink-soft); font-size: .92rem; line-height: 1.45; margin: 0; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .co-meta { display: flex; flex-wrap: wrap; gap: .25rem 1rem; color: var(--ink-soft); font-size: .85rem; }
        .co-meta i { width: 1rem; text-align: center; }
        .co-foot { margin-top: auto; padding-top: .75rem; border-top: 1px solid var(--line); }
        .co-cta { font-size: .88rem; font-weight: 700; color: var(--from); }
        .co-cta i { transition: transform .18s ease; }
        .co-card:hover .co-cta i { transform: translateX(3px); }
        .co-card [hidden] { display: none !important; }

        /* Loading placeholders, empty state, load more */
        .ph { border-radius: 1.1rem; overflow: hidden; background: var(--surface); border: 1px solid var(--line); }
        .ph-cover { aspect-ratio: 3 / 1; }
        .ph-line { height: .8rem; margin: 1rem 1.1rem 0; border-radius: .4rem; }
        .ph-cover, .ph-line { background: linear-gradient(90deg, #eceef3 25%, #f6f7fa 50%, #eceef3 75%); background-size: 200% 100%; animation: shimmer 1.2s infinite linear; }
        .ph-line:last-child { margin-bottom: 1.2rem; width: 45%; }
        @keyframes shimmer { to { background-position: -200% 0; } }
        @media (prefers-reduced-motion: reduce) { .ph-cover, .ph-line { animation: none; } .co-card { transition: none; } }
        .empty { text-align: center; padding: 4rem 1rem; color: var(--ink-soft); }
        .empty .empty-icon { width: 4rem; height: 4rem; border-radius: 1.2rem; display: inline-flex; align-items: center; justify-content: center; font-size: 1.5rem; background: color-mix(in srgb, var(--accent) 10%, #fff); color: var(--accent); margin-bottom: 1rem; }
        .empty h2 { font-size: 1.2rem; font-weight: 700; color: var(--ink); }
        .more { display: flex; justify-content: center; padding: 0 0 3rem; }
        .more[hidden], .empty[hidden] { display: none; }
        .foot { border-top: 1px solid var(--line); padding: 1.5rem 0 2rem; color: var(--ink-soft); font-size: .85rem; }
    </style>
</head>
<body>
<header class="top">
    <div class="wrap top-in">
        <a class="brand" href="{{ url('/') }}">
            <img src="{{ \Iquesters\UserInterface\Support\Assets::logoUrl() }}" alt="{{ $appName }}">
        </a>
        @if ($signedIn)
            <a class="pill-btn" href="{{ url('/dashboard') }}"><i class="far fa-user"></i> My account</a>
        @elseif ($signInUrl)
            <a class="pill-btn solid" href="{{ $signInUrl }}">Sign in</a>
        @endif
    </div>
</header>

<main class="wrap">
    <section class="hero">
        @if ($eventsUrl)
            <nav class="switch" aria-label="Explore">
                <a href="{{ $eventsUrl }}">Events</a>
                <a href="{{ route('organisations.explore') }}" class="on" aria-current="page">Communities</a>
            </nav>
        @endif
        <h1>Explore communities</h1>
        <p>Find your people: see what they do, then join.</p>
        <form class="search" role="search" action="{{ route('organisations.explore') }}" method="GET" id="co-search-form">
            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" name="q" id="co-q" value="{{ $filters['q'] ?? '' }}" placeholder="Search communities or places" aria-label="Search communities" autocomplete="off" enterkeyhint="search">
        </form>
        <div class="count" id="co-count" aria-live="polite">{{ $countText($total) }}</div>
    </section>

    <section class="grid" id="co-grid" aria-label="Communities">
        @foreach ($cards as $card)
            @include('organisation::public.partials.community-card', ['card' => $card])
        @endforeach
    </section>

    <div class="empty" id="co-empty" @if (count($cards)) hidden @endif>
        <div class="empty-icon"><i class="fas fa-people-group"></i></div>
        <h2 id="co-empty-title">{{ ! empty($filters['q']) ? 'No communities match' : 'No communities yet' }}</h2>
        <p id="co-empty-text">{{ ! empty($filters['q']) ? 'Try another search.' : 'Check back soon.' }}</p>
    </div>

    <div class="more" id="co-more" @unless ($hasMore) hidden @endunless>
        <button type="button" class="pill-btn" id="co-more-btn">Load more</button>
    </div>
</main>

<footer class="foot">
    <div class="wrap">© {{ now()->year }} {{ $appName }}</div>
</footer>

<template id="co-card-template">@include('organisation::public.partials.community-card', ['card' => null])</template>

<script>
(function () {
    const api = @json($apiUrl);
    const grid = document.getElementById('co-grid');
    const template = document.getElementById('co-card-template');
    const count = document.getElementById('co-count');
    const empty = document.getElementById('co-empty');
    const more = document.getElementById('co-more');
    const moreBtn = document.getElementById('co-more-btn');
    const q = document.getElementById('co-q');

    // The search: kept in the address, so a link or a reload shows the same list.
    const state = Object.assign({ q: '' }, @json((object) $filters));
    let page = 1, loading = null;

    const show = (el, on) => { el.hidden = !on; };
    const set = (root, f, fn) => root.querySelectorAll('[data-f="' + f + '"]').forEach(fn);

    /** A card from the API's data, in the same markup as the server's (the <template>). */
    function card(c) {
        const node = template.content.firstElementChild.cloneNode(true);
        node.href = c.url;
        node.style.setProperty('--from', c.colors.from);
        node.style.setProperty('--to', c.colors.to);
        set(node, 'cover', (el) => { if (c.cover_url) { el.src = c.cover_url; show(el, true); } });
        set(node, 'member', (el) => show(el, !!c.member));
        set(node, 'logo', (el) => { if (c.logo_url) { el.src = c.logo_url; show(el, true); } });
        set(node, 'initial', (el) => { el.textContent = (c.name || '').charAt(0); show(el, !c.logo_url); });
        set(node, 'name', (el) => { el.textContent = c.name; });
        set(node, 'summary', (el) => { el.textContent = c.summary || ''; show(el, !!c.summary); });
        set(node, 'place', (el) => { el.textContent = c.place || ''; });
        set(node, 'place-wrap', (el) => show(el, !!c.place));
        set(node, 'founded', (el) => { el.textContent = c.founded_year || ''; });
        set(node, 'founded-wrap', (el) => show(el, !!c.founded_year));
        return node;
    }

    function placeholders(n) {
        const frag = document.createDocumentFragment();
        for (let i = 0; i < n; i++) {
            const ph = document.createElement('div');
            ph.className = 'ph';
            ph.setAttribute('aria-hidden', 'true');
            ph.innerHTML = '<div class="ph-cover"></div><div class="ph-line"></div><div class="ph-line" style="width:80%"></div><div class="ph-line"></div>';
            frag.appendChild(ph);
        }
        return frag;
    }

    function params(p) {
        const s = new URLSearchParams();
        if (state.q) s.set('q', state.q);
        if (p) s.set('page', p);
        return s;
    }

    async function load(append) {
        if (loading) loading.abort();
        loading = new AbortController();
        const want = append ? page + 1 : 1;
        if (!append) {
            grid.replaceChildren(placeholders(3));
            show(empty, false);
            history.replaceState(null, '', location.pathname + (params().toString() ? '?' + params() : ''));
        } else {
            moreBtn.disabled = true;
            moreBtn.textContent = 'Loading…';
        }
        try {
            const res = await fetch(api + '?' + params(want), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: loading.signal,
            });
            const body = await res.json();
            const schema = body.response_schema || {};
            const items = schema.data || [];
            const pg = (schema.meta && schema.meta.pagination) || {};
            if (!append) grid.replaceChildren();
            items.forEach((c) => grid.appendChild(card(c)));
            page = want;
            const total = pg.total || 0;
            count.textContent = total === 1 ? '1 community' : total + ' communities';
            document.getElementById('co-empty-title').textContent = state.q ? 'No communities match' : 'No communities yet';
            document.getElementById('co-empty-text').textContent = state.q ? 'Try another search.' : 'Check back soon.';
            show(empty, grid.children.length === 0);
            show(more, !!pg.has_more);
        } catch (e) {
            if (e.name === 'AbortError') return;
            if (!append) grid.replaceChildren();
            show(empty, true);
            document.getElementById('co-empty-title').textContent = 'Couldn’t load communities';
            document.getElementById('co-empty-text').textContent = 'Check your connection and try again.';
        } finally {
            moreBtn.disabled = false;
            moreBtn.textContent = 'Load more';
        }
    }

    let typing;
    q.addEventListener('input', () => {
        clearTimeout(typing);
        typing = setTimeout(() => { state.q = q.value.trim(); load(false); }, 300);
    });
    document.getElementById('co-search-form').addEventListener('submit', (e) => {
        e.preventDefault();
        clearTimeout(typing);
        state.q = q.value.trim();
        load(false);
        q.blur();
    });
    moreBtn.addEventListener('click', () => load(true));
})();
</script>
</body>
</html>
