{{--
    Record component "person.details": a person opened in People and roles; the role and removing them
    follow as forms. Filled in the browser from /organisation-people/data/{uid} (see user-interface
    docs/record-components.md).
--}}
@use('Iquesters\UserInterface\Support\RecordParts')
@php
    $bindings = [
        '__NAME__' => ['type' => 'text', 'paths' => ['name', 'email'], 'fallback' => '—', 'skeleton' => '11rem'],
        '__PICTURE__' => RecordParts::picture(['picture'], ['name', 'email'], [], 72),
        '__STATUS__' => RecordParts::status(['role_label'], ['role_tone']),
        '__EMAIL__' => ['type' => 'template', 'fields' => ['value' => ['paths' => ['email']]], 'condition' => 'value', 'fallback_template' => '', 'skeleton' => '12rem',
            'template' => '<a class="text-decoration-none text-break" href="mailto:__VALUE__"><i class="fas fa-fw fa-envelope me-1" aria-hidden="true"></i>__VALUE__</a>'],
        '__SELF__' => ['type' => 'template', 'fields' => ['value' => ['paths' => ['self_note']]], 'condition' => 'value', 'fallback_template' => '',
            'template' => '<div class="alert alert-info mb-0 py-2"><i class="fas fa-fw fa-circle-info me-1" aria-hidden="true"></i>__VALUE__</div>'],
        '__INFO__' => RecordParts::rows([
            ['building', 'Organisation', ['organisation']],
            ['user-shield', 'Role', ['role_label']],
            ['calendar', 'Since', ['since']],
        ]),
    ];
@endphp
<div class="d-grid gap-3 small">
    <x-userinterface::record-header title="__NAME__" picture="__PICTURE__">
        <div>__EMAIL__</div>
    </x-userinterface::record-header>

    __SELF__

    <x-userinterface::record-section icon="circle-info" title="Details" flush>__INFO__</x-userinterface::record-section>
</div>
<script type="application/json" data-component-bindings>@json($bindings)</script>
