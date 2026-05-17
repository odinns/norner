<?php

declare(strict_types=1);

use App\Http\Controllers\IdentityDashboardController;
use App\Http\Controllers\IdentityMergeCandidateController;
use App\Http\Controllers\IdentityPersonAliasController;
use App\Http\Controllers\IdentityPersonController;
use App\Http\Controllers\IdentitySourceIdentityController;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;

Route::get('/', function (): Factory|View {
    return view('welcome');
});

Route::prefix('identity')->middleware('identity.local')->group(function (): void {
    Route::get('/', [IdentityDashboardController::class, 'index']);
    Route::post('/people', [IdentityPersonController::class, 'store']);
    Route::get('/people/{person}', [IdentityPersonController::class, 'show']);
    Route::patch('/people/{person}', [IdentityPersonController::class, 'update']);
    Route::post('/people/{person}/aliases', [IdentityPersonAliasController::class, 'store']);
    Route::get('/source-identities/{sourceIdentity}', [IdentitySourceIdentityController::class, 'show']);
    Route::post('/source-identities/{sourceIdentity}/attach', [IdentitySourceIdentityController::class, 'update']);
    Route::delete('/source-identities/{sourceIdentity}/detach', [IdentitySourceIdentityController::class, 'destroy']);
    Route::post('/merge-candidates/{candidate}/{decision}', [IdentityMergeCandidateController::class, 'update']);
});
