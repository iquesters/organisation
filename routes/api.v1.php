<?php

/*
|--------------------------------------------------------------------------
| Organisation API v1  →  /api/organisation/v1/...
|--------------------------------------------------------------------------
| Loaded by foundation's ModuleApi (declared in composer.json extra.platform.api),
| which adds the /api/organisation/v1 prefix, the api middleware, the rate limit and
| the "api.organisation.v1." name prefix.
|
| The public list of communities (Http\Controllers\Api\PublicOrganisationApiController),
| for the website's list page (/explore/communities) and the apps. No sign-in needed:
| organisations are in it only when their admins chose so.
*/

use Illuminate\Support\Facades\Route;
use Iquesters\Organisation\Http\Controllers\Api\PublicOrganisationApiController;
use Iquesters\Foundation\Support\Uid;

Route::prefix('public')->name('public.')
    ->middleware('throttle:60,1')
    ->group(function () {
        Route::get('organisations', [PublicOrganisationApiController::class, 'index'])->name('organisations.index');
        Route::get('organisations/{uid}', [PublicOrganisationApiController::class, 'show'])->where('uid', Uid::PATTERN)->name('organisations.show');
    });
