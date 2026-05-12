<?php

declare(strict_types=1);

use App\Actions\Import\ImportSpotifyAction;
use App\Actions\Intake\RecordIntakeAction;
use App\Data\Intake\RecordIntakeData;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('prints spotify source-page handoff scope from the console', function (): void {
    $fixture = createSpotifyFixtureExport('spotify-console-handoff', [
        'audio' => [spotifyTrackFixtureEvent()],
    ]);

    $intake = app(RecordIntakeAction::class)(new RecordIntakeData(
        sourceType: 'spotify',
        accessMode: 'local-path',
        sourceLocator: $fixture['extended_path'],
        scopeSnapshot: [
            'accepted_root_paths' => [$fixture['extended_path']],
        ],
        importerOptions: [],
    ));
    $importResult = app(ImportSpotifyAction::class)($intake->dispatchPayload);

    artisanCommand($this, 'handoff:spotify-source-pages', [
        '--run-id' => $importResult->run->id,
    ])
        ->expectsOutputToContain('Building Spotify source-page handoff')
        ->expectsOutputToContain('Event count: 1')
        ->expectsOutputToContain('Handoff ready')
        ->assertSuccessful();
});
