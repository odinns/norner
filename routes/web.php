<?php

declare(strict_types=1);

use App\Http\Controllers\IdentityCurationBundleController;
use App\Http\Controllers\IdentityDashboardController;
use App\Http\Controllers\IdentityMergeCandidateController;
use App\Http\Controllers\IdentityPersonAliasController;
use App\Http\Controllers\IdentityPersonController;
use App\Http\Controllers\IdentitySourceIdentityController;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

$sitePageResponse = function (): Response {
    return response((string) file_get_contents(base_path('docs/site/index.html')), 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
    ]);
};

$siteAssetResponse = function (string $path): Response {
    $assetRoot = realpath(base_path('docs/site/assets'));
    $assetPath = realpath(base_path('docs/site/assets/'.$path));

    if (! is_string($assetRoot) || ! is_string($assetPath) || ! str_starts_with($assetPath, $assetRoot.DIRECTORY_SEPARATOR)) {
        abort(404);
    }

    $contentType = match (strtolower(pathinfo($assetPath, PATHINFO_EXTENSION))) {
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
        default => 'application/octet-stream',
    };

    return response((string) file_get_contents($assetPath), 200, [
        'Content-Type' => $contentType,
    ]);
};

Route::get('/', function () use ($sitePageResponse): Response {
    return $sitePageResponse();
});

Route::get('/norner', function () use ($sitePageResponse): Response {
    return $sitePageResponse();
});

Route::get('/norner/assets/{path}', function (string $path) use ($siteAssetResponse): Response {
    return $siteAssetResponse($path);
})->where('path', '.*');

Route::get('/assets/{path}', function (string $path) use ($siteAssetResponse): Response {
    return $siteAssetResponse($path);
})->where('path', '.*');

Route::get('/norner/{path}', function () use ($sitePageResponse): Response {
    return $sitePageResponse();
})->where('path', '.*');

Route::prefix('identity')->middleware('identity.local')->group(function (): void {
    Route::get('/', [IdentityDashboardController::class, 'index']);
    Route::post('/curation-bundles', [IdentityCurationBundleController::class, 'store']);
    Route::post('/people', [IdentityPersonController::class, 'store']);
    Route::get('/people/{person}', [IdentityPersonController::class, 'show']);
    Route::patch('/people/{person}', [IdentityPersonController::class, 'update']);
    Route::post('/people/{person}/aliases', [IdentityPersonAliasController::class, 'store']);
    Route::get('/source-identities/{sourceIdentity}', [IdentitySourceIdentityController::class, 'show']);
    Route::post('/source-identities/{sourceIdentity}/attach', [IdentitySourceIdentityController::class, 'update']);
    Route::delete('/source-identities/{sourceIdentity}/detach', [IdentitySourceIdentityController::class, 'destroy']);
    Route::post('/merge-candidates/{candidate}/undo', [IdentityMergeCandidateController::class, 'destroy']);
    Route::post('/merge-candidates/{candidate}/{decision}', [IdentityMergeCandidateController::class, 'update']);
});
