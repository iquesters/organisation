@php
    $profile = \Iquesters\Organisation\Support\OrganisationProfile::class;
    $logoUrl = ! empty($values[$profile::LOGO]) ? route('organisations.logo', $organisation->uid) : null;
    $pageUrl = route('organisations.public', $organisation->uid);
    $value = fn (string $id) => trim((string) ($values[$id] ?? ''));
    $initial = mb_strtoupper(mb_substr($organisation->name, 0, 1));
    [$from, $to] = $profile::themeColors($value('theme_color') ?: null);
    // Short facts under the name: Est. 1950 · CISCE (ICSE / ISC) · Reg. no. …
    $chips = array_values(array_filter([
        $value('founded_year') !== '' ? ['fa-calendar', 'Est. '.$value('founded_year')] : null,
        $value('affiliation') !== '' ? ['fa-building-columns', $value('affiliation')] : null,
        $value('registration_number') !== '' ? ['fa-id-card', 'Reg. no. '.$value('registration_number')] : null,
    ]));
    $contact = collect($fields)->where('group', 'contact')->filter(fn ($f) => $value($f['id']) !== '');
    $social = collect($fields)->where('group', 'social')->filter(fn ($f) => $value($f['id']) !== '');
    $socialIcons = ['facebook' => 'fa-facebook-f', 'instagram' => 'fa-instagram', 'linkedin' => 'fa-linkedin-in', 'x' => 'fa-x-twitter', 'youtube' => 'fa-youtube'];
    $contactIcons = ['email' => 'fa-envelope', 'phone' => 'fa-phone', 'website' => 'fa-globe', 'address' => 'fa-location-dot'];
    $description = \Illuminate\Support\Str::limit($value('tagline') ?: ($value('about') ?: $organisation->name), 160);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $organisation->name }}</title>
    <link rel="icon" href="{{ \Iquesters\UserInterface\Support\Assets::faviconUrl() }}">
    <meta name="description" content="{{ $description }}">
    {{-- Shared links show the name, the tagline and the cover (else the logo). --}}
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $organisation->name }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $pageUrl }}">
    @if ($coverUrl ?? $logoUrl)<meta property="og:image" content="{{ $coverUrl ?? $logoUrl }}">@endif
    <meta name="theme-color" content="{{ $from }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg==" crossorigin="anonymous" referrerpolicy="no-referrer">
    <style>
        /* Shared with the sections other modules add (events, donation): .op-card, .op-label, .op-btn, --op-from / --op-to. */
        :root { --op-from: {{ $from }}; --op-to: {{ $to }}; --op-ink: #1f2330; --op-muted: #6b7083; --op-line: #eceef3; }
        body { font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif; color: var(--op-ink); background: #f5f6fa; min-height: 100vh; overflow-x: hidden; }
        a { color: var(--op-from); }


        /* Cover, logo, name */
        .op-cover { position: relative; height: clamp(170px, 30vw, 340px); border-radius: 1.75rem; overflow: hidden; background: linear-gradient(135deg, var(--op-from), var(--op-to)); }
        .op-cover img { width: 100%; height: 100%; object-fit: cover; }
        .op-share { position: absolute; top: 1rem; right: 1rem; z-index: 2; display: inline-flex; align-items: center; gap: .45rem; border: 1px solid rgba(255, 255, 255, .6); border-radius: 999px; padding: .5rem 1rem; font-weight: 600; font-size: .9rem; color: var(--op-ink); background: rgba(255, 255, 255, .85); backdrop-filter: blur(10px); box-shadow: 0 6px 18px rgba(0, 0, 0, .12); }
        .op-share:hover { background: #fff; }
        .op-cover::after { content: ""; position: absolute; inset: 0; background: linear-gradient(180deg, rgba(0,0,0,0) 55%, rgba(0,0,0,.18)); }
        .op-blob { position: absolute; border-radius: 50%; background: rgba(255, 255, 255, .13); }
        .op-identity { position: relative; }
        .op-identity .op-logo { margin-top: -3.75rem; }
        .op-logo { width: 7.5rem; height: 7.5rem; border-radius: 1.75rem; background: #fff; object-fit: contain; border: 5px solid #fff; box-shadow: 0 14px 34px rgba(20, 20, 40, .16); flex-shrink: 0; }
        .op-mini { display: inline-flex; align-items: center; justify-content: center; color: #fff; background: linear-gradient(135deg, var(--op-from), var(--op-to)); font-weight: 800; }
        .op-logo.op-mini { font-size: 3rem; border: 5px solid #fff !important; }
        h1.op-title { font-weight: 800; letter-spacing: -.025em; line-height: 1.1; font-size: clamp(1.7rem, 4.2vw, 2.6rem); margin: 0; }
        .op-tagline { color: #4b5064; font-size: clamp(1rem, 2vw, 1.15rem); }
        .op-chip { display: inline-flex; align-items: center; gap: .4rem; font-size: .8rem; font-weight: 500; color: #4b5064; background: #fff; border: 1px solid var(--op-line); border-radius: 999px; padding: .3rem .75rem; }
        .op-chip i { color: var(--op-from); }

        /* Cards and buttons (also used by the modules' sections) */
        .op-card { background: #fff; border: 1px solid var(--op-line); border-radius: 1.25rem; box-shadow: 0 8px 24px rgba(20, 20, 40, .04); }
        .op-label { font-size: .75rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--op-muted); }
        .op-btn { border-radius: .85rem; padding: .7rem 1.25rem; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; gap: .5rem; transition: transform .12s ease, filter .12s ease; }
        .op-btn:hover { transform: translateY(-1px); }
        .op-btn-primary { background: linear-gradient(135deg, var(--op-from), var(--op-to)); color: #fff; border: 0; box-shadow: 0 10px 22px color-mix(in srgb, var(--op-from) 28%, transparent); }
        .op-btn-primary:hover { color: #fff; filter: brightness(1.07); }
        .op-btn-outline { background: #fff; color: var(--op-from); border: 1.5px solid color-mix(in srgb, var(--op-from) 35%, transparent); }
        .op-btn-outline:hover { background: color-mix(in srgb, var(--op-from) 7%, #fff); color: var(--op-from); }
        .op-btn-success { background: #e8f7ee; color: #157347; border: 1.5px solid #b7e4c7; }
        .op-btn-success:hover { color: #0f5132; }
        .op-btn-muted { background: #f1f2f6; color: #4b5064; border: 1.5px solid #e2e4ec; }
        .op-btn-muted:hover { color: var(--op-ink); }
        .op-action-note { font-size: .75rem; color: var(--op-muted); max-width: 12rem; }
        @media (min-width: 768px) { .op-actions { max-width: 26rem; } }
        .op-fact-icon { width: 2.25rem; height: 2.25rem; border-radius: .7rem; display: inline-flex; align-items: center; justify-content: center; background: color-mix(in srgb, var(--op-from) 10%, #fff); color: var(--op-from); flex-shrink: 0; }
        .op-fact { display: flex; gap: .75rem; align-items: flex-start; }
        .op-social a { width: 2.5rem; height: 2.5rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: #fff; color: var(--op-from); border: 1px solid var(--op-line); text-decoration: none; }
        .op-social a:hover { background: var(--op-from); color: #fff; }
        .op-bearer { display: flex; align-items: center; gap: .75rem; }
        .op-bearer + .op-bearer { border-top: 1px solid var(--op-line); }
        .op-bearer-initial { width: 2.5rem; height: 2.5rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; color: var(--op-from); background: color-mix(in srgb, var(--op-from) 10%, #fff); flex-shrink: 0; }
        .text-break-anywhere { overflow-wrap: anywhere; }
        .min-w-0 { min-width: 0; }
        @media (max-width: 767.98px) {
            .op-identity .op-logo { margin-top: -3rem; }
            .op-logo { width: 6rem; height: 6rem; border-radius: 1.4rem; }
            .op-actions .op-btn { width: 100%; }
            .op-actions > div { flex: 1 1 100%; }
            /* Full-width buttons: the note under them on one line, not squeezed to the desktop width. */
            .op-action-note { max-width: none; }
        }
        .op-footer { border-top: 1px solid var(--op-line); }
        .op-footer a { color: var(--op-muted); }
        .op-footer a:hover { color: var(--op-from); }
    </style>
</head>
<body>

<header class="container pt-3" style="max-width: 1120px;">
    {{-- Cover: their picture (Profile → Cover image), else a band in the page colour --}}
    <div class="op-cover">
        {{-- Share the page: the phone's share sheet (WhatsApp…), else copy the link. --}}
        <button type="button" id="share-organisation" class="op-share" data-url="{{ $pageUrl }}" data-title="{{ $organisation->name }}">
            <i class="fas fa-share-nodes"></i><span data-label>Share</span>
        </button>
        @if ($coverUrl ?? null)
            <img src="{{ $coverUrl }}" alt="">
        @else
            <span class="op-blob" style="width: 46%; aspect-ratio: 1; right: -10%; top: -60%;"></span>
            <span class="op-blob" style="width: 26%; aspect-ratio: 1; left: -6%; bottom: -55%;"></span>
            <span class="op-blob" style="width: 9%; aspect-ratio: 1; left: 30%; top: 14%;"></span>
        @endif
    </div>
</header>

<main class="container pb-5" style="max-width: 1120px;">
    {{-- Who they are, and what you can do --}}
    <section class="op-identity px-md-4 mb-4">
        <div class="d-flex flex-column flex-md-row gap-3 gap-md-4 align-items-stretch align-items-md-start">
            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ $organisation->name }} logo" class="op-logo">
            @else
                <span class="op-logo op-mini" aria-hidden="true">{{ $initial }}</span>
            @endif
            <div class="flex-grow-1 min-w-0 pt-md-3">
                <h1 class="op-title text-break-anywhere">{{ $organisation->name }}</h1>
                @if ($value('tagline'))<div class="op-tagline mt-1">{{ $value('tagline') }}</div>@endif
                @if ($chips !== [])
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        @foreach ($chips as [$icon, $text])<span class="op-chip"><i class="fas {{ $icon }}"></i>{{ $text }}</span>@endforeach
                    </div>
                @endif
            </div>
            {{-- On the right (computers); full width under the name on phones. --}}
            <div class="op-actions d-flex flex-wrap gap-2 justify-content-md-end align-items-start flex-shrink-0 pt-md-3">
                    @foreach ($actions as $action)
                        <div class="d-flex flex-column gap-1">
                            <a href="{{ $action['url'] }}" class="op-btn op-btn-{{ $action['variant'] }} text-decoration-none" data-action="{{ $action['key'] }}">
                                @if ($action['icon'])<i class="fas {{ $action['icon'] }}"></i>@endif{{ $action['label'] }}
                            </a>
                            @if ($action['note'])<span class="op-action-note">{{ $action['note'] }}</span>@endif
                        </div>
                    @endforeach
            </div>
        </div>
    </section>

    <div class="row g-4">
        <div class="col-12 col-lg-8 d-grid gap-4 align-content-start">
            @if ($value('about'))
                <section id="about" class="op-card p-3 p-md-4">
                    <div class="op-label mb-2">About</div>
                    <div class="fs-6 lh-lg text-break-anywhere" style="white-space: pre-line;">{{ $value('about') }}</div>
                </section>
            @endif

            {{-- From other modules: events, the donation… --}}
            @foreach ($sections as $section)
                <div id="{{ $section['key'] }}" data-section="{{ $section['key'] }}">{!! $section['html'] !!}</div>
            @endforeach
        </div>

        <aside class="col-12 col-lg-4 d-grid gap-4 align-content-start">

            @if ($contact->isNotEmpty() || $social->isNotEmpty())
                <section id="contact" class="op-card p-3 p-md-4 d-grid gap-3">
                    <div class="op-label">Get in touch</div>
                    @foreach ($contact as $field)
                        @php($v = $value($field['id']))
                        <div class="op-fact">
                            <span class="op-fact-icon"><i class="fas {{ $contactIcons[$field['id']] ?? 'fa-circle-info' }}"></i></span>
                            <div class="min-w-0 text-break-anywhere pt-1" style="white-space: pre-line;">@if ($field['type'] === 'email')<a href="mailto:{{ $v }}" class="text-decoration-none">{{ $v }}</a>@elseif ($field['type'] === 'tel')<a href="tel:{{ preg_replace('/[^0-9+]/', '', $v) }}" class="text-decoration-none">{{ $v }}</a>@elseif ($field['type'] === 'url')<a href="{{ $v }}" target="_blank" rel="noopener nofollow" class="text-decoration-none">{{ preg_replace('#^https?://(www\.)?#', '', rtrim($v, '/')) }}</a>@else{{ $v }}@endif</div>
                        </div>
                    @endforeach
                    @if ($social->isNotEmpty())
                        <div class="op-social d-flex flex-wrap gap-2">
                            @foreach ($social as $field)
                                <a href="{{ $value($field['id']) }}" target="_blank" rel="noopener nofollow" aria-label="{{ $field['label'] }}" title="{{ $field['label'] }}"><i class="fab {{ $socialIcons[$field['id']] ?? 'fa-link' }}"></i></a>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif
            @if ($officeBearers->isNotEmpty())
                <section class="op-card p-3 p-md-4">
                    <div class="op-label mb-2">Office bearers</div>
                    @foreach ($officeBearers as $bearer)
                        <div class="op-bearer py-2">
                            <span class="op-bearer-initial">{{ mb_strtoupper(mb_substr((string) $bearer->name, 0, 1)) }}</span>
                            <div class="min-w-0">
                                <div class="fw-semibold text-truncate">{{ $bearer->name }}</div>
                                <div class="small text-muted">{{ $bearer->title }}</div>
                            </div>
                        </div>
                    @endforeach
                </section>
            @endif
        </aside>
    </div>
</main>

{{-- What members agree to (read before joining): at the very end of the page, on every screen size. --}}
@if (! empty($policyLinks))
    <footer class="container pb-4" style="max-width: 1120px;">
        <div class="op-footer small pt-3 d-flex flex-wrap justify-content-center gap-2 gap-md-4 text-center">
            @foreach ($policyLinks as $link)
                <a href="{{ $link['url'] }}" class="text-decoration-none" data-policy-link><i class="fas fa-file-lines me-1"></i>{{ $link['label'] }}</a>
            @endforeach
        </div>
    </footer>
@endif

<script>
    (function () {
        const button = document.getElementById('share-organisation');
        if (!button) return;
        const label = button.querySelector('[data-label]');
        const done = (text) => { label.textContent = text; setTimeout(() => { label.textContent = 'Share'; }, 2000); };
        button.addEventListener('click', async () => {
            const url = button.dataset.url, title = button.dataset.title;
            if (navigator.share) {
                try { await navigator.share({ title, url }); } catch (e) { /* closed */ }
                return;
            }
            try { await navigator.clipboard.writeText(url); done('Link copied'); }
            catch (e) { window.prompt('Copy this link', url); }
        });
    })();
</script>
</body>
</html>
