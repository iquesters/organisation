@php
    $layout = class_exists(\Iquesters\UserInterface\UserInterfaceServiceProvider::class)
        ? 'userinterface::layouts.app'
        : \Iquesters\Foundation\Support\ConfProvider::from(\Iquesters\Foundation\Enums\Module::ORGANISATION)->organisation_layout;
@endphp

@extends($layout)

@section('page-title', \Iquesters\Foundation\Helpers\MetaHelper::make(['Start hosting']))
@section('meta-description', \Iquesters\Foundation\Helpers\MetaHelper::description('Create your page and host events'))

@section('content')
<div class="mx-auto d-grid gap-3" style="max-width: 560px;">
    <div>
        <h1 class="h4 mb-1">Start hosting</h1>
        <p class="text-muted mb-0">{{ ($personal ?? true) ? 'Create your page in a moment.' : "Create your organisation's page in a moment." }} You'll be its admin, and can then create events, take registrations and payments, and check people in.</p>
    </div>

    {{-- Form schema organisation-start-hosting (posts to /start). --}}
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            @include('userinterface::components.form', [
                'id' => \Iquesters\Organisation\Support\OrganisationForms::START,
                'form_mode' => 'create',
                'formData' => $formData,
            ])
        </div>
    </div>
</div>
@endsection
