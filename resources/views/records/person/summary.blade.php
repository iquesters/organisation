{{--
    Record component "person.summary": one row of People and roles. The person's picture (or initials),
    their role as a badge, their email; the organisation only in a list of several. Filled in the
    browser from the row (see
    user-interface docs/record-components.md).
--}}
@use('Iquesters\UserInterface\Support\RecordParts')
@php
    $bindings = [
        '__NAME__' => ['type' => 'text', 'paths' => ['name', 'email'], 'fallback' => '—', 'skeleton' => '8rem'],
        '__PICTURE__' => RecordParts::picture(['picture'], ['name', 'email']),
        '__STATUS__' => RecordParts::status(['role_label'], ['role_tone']),
        '__EMAIL__' => RecordParts::text('envelope', ['email'], '10rem'),
        '__ORGANISATION__' => RecordParts::text('building', ['organisation_label'], false),
    ];
@endphp
<x-userinterface::record-summary title="__NAME__" picture="__PICTURE__">
    <div class="text-truncate">__EMAIL__</div>
    <div class="text-truncate">__ORGANISATION__</div>
</x-userinterface::record-summary>
<script type="application/json" data-component-bindings>@json($bindings)</script>
