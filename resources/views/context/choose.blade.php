@extends('userinterface::layouts.app')

@section('page-title', \Iquesters\Foundation\Helpers\MetaHelper::make([$title]))

{{-- A page about one organisation, with none chosen in the header (or one the user doesn't manage). --}}
@section('content')
<div class="card border-0 shadow-sm">
    <div class="card-body text-center py-5">
        <i class="fas fa-building fa-2x text-muted mb-3" aria-hidden="true"></i>
        <h5 class="fs-6 mb-1">Choose an organisation first</h5>
        <p class="text-muted small mb-0">{{ $title }} is for one organisation at a time. Choose one you manage at the top of the page.</p>
    </div>
</div>
@endsection
