<?php

declare(strict_types=1);

use App\Actions\Import\ImportSpotifyAction;
use App\Actions\Intake\RecordIntakeAction;
use App\Data\Intake\RecordIntakeData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

it('writes spotify listening window evidence from the console', function (): void {
    File::deleteDirectory(base_path('data/reviews'));

    $fixture = createSpotifyFixtureExport('spotify-console-window', [
        'audio' => [spotifyTrackFixtureEvent(['ts' => '2024-05-01T21:15:30Z'])],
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

    artisanCommand($this, 'evidence:spotify-listening-window', [
        '--run-id' => $importResult->run->id,
        '--from' => '2024-05-01',
        '--to' => '2024-05-01',
    ])
        ->expectsOutputToContain('Building Spotify listening-window evidence')
        ->expectsOutputToContain('Matched events: 1')
        ->assertSuccessful();

    expect(File::exists(base_path('data/reviews/spotify-listening-window-run-'.$importResult->run->id.'-2024-05-01-2024-05-01.json')))
        ->toBeTrue();
});
