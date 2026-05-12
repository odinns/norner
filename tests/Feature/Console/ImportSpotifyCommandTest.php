<?php

declare(strict_types=1);

use App\Models\SpotifyListeningEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('imports an extracted spotify extended streaming history folder from the console', function (): void {
    $fixture = createSpotifyFixtureExport('spotify-console-import', [
        'audio' => [spotifyTrackFixtureEvent()],
    ]);

    artisanCommand($this, 'import:spotify', [
        'source' => $fixture['extended_path'],
    ])
        ->expectsOutputToContain('Recording intake for Spotify source:')
        ->expectsOutputToContain('Importing Spotify listening history')
        ->expectsOutputToContain('Import complete')
        ->assertSuccessful();

    expect(SpotifyListeningEvent::query()->count())->toBe(1);
});
