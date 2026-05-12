<?php

declare(strict_types=1);

use App\Actions\Import\BuildSpotifySourcePageHandoffAction;
use App\Actions\Import\ImportSpotifyAction;
use App\Actions\Intake\RecordIntakeAction;
use App\Data\Intake\RecordIntakeData;
use App\Models\Run;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

it('builds a compile-facing handoff from canonical spotify rows', function (): void {
    $fixture = createSpotifyFixtureExport('spotify-handoff', [
        'audio' => [
            spotifyTrackFixtureEvent(['ts' => '2024-02-01T21:15:30Z']),
            spotifyTrackFixtureEvent(['ts' => '2024-02-02T21:15:30Z', 'spotify_track_uri' => 'spotify:track:second']),
        ],
    ]);

    $intake = app(RecordIntakeAction::class)(new RecordIntakeData(
        sourceType: 'spotify',
        accessMode: 'local-path',
        sourceLocator: $fixture['root_path'],
        scopeSnapshot: [
            'accepted_root_paths' => [$fixture['root_path']],
        ],
        importerOptions: [],
    ));

    $importResult = app(ImportSpotifyAction::class)($intake->dispatchPayload);
    $handoff = app(BuildSpotifySourcePageHandoffAction::class)($importResult->run->id);
    /** @var array{source_locator:string, accepted_root_paths:list<string>, tables:list<string>, source_set_ids:list<int>, handoff_scope:array{source_set_ids:list<int>}, row_counts:array{source_sets:int, events:int}, first_ended_at:string|null, last_ended_at:string|null, event_kind_counts:array<string, int>} $scope */
    $scope = $handoff->canonicalScope;
    $sourceSetIds = $scope['source_set_ids'];

    expect($handoff->sourceType)->toBe('spotify');
    expect($handoff->handoffType)->toBe('source-pages');
    expect($handoff->owningRunId)->toBe($importResult->run->id);
    expect($scope)->toMatchArray([
        'source_locator' => $fixture['root_path'],
        'accepted_root_paths' => [$fixture['root_path']],
        'tables' => [
            'spotify_source_sets',
            'spotify_listening_events',
            'spotify_listening_event_observations',
        ],
        'source_set_ids' => $sourceSetIds,
        'handoff_scope' => [
            'source_set_ids' => $sourceSetIds,
        ],
        'row_counts' => [
            'source_sets' => 1,
            'events' => 2,
        ],
        'first_ended_at' => '2024-02-01T21:15:30+00:00',
        'last_ended_at' => '2024-02-02T21:15:30+00:00',
        'event_kind_counts' => [
            'track' => 2,
        ],
    ]);
});

it('builds the spotify handoff from canonical rows without rescanning the raw source path', function (): void {
    $fixture = createSpotifyFixtureExport('spotify-handoff-no-raw', [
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

    File::deleteDirectory($fixture['extended_path']);

    $handoff = app(BuildSpotifySourcePageHandoffAction::class)($importResult->run->id);

    /** @var array{row_counts:array{source_sets:int, events:int}} $scope */
    $scope = $handoff->canonicalScope;
    expect($scope['row_counts'])->toMatchArray([
        'source_sets' => 1,
        'events' => 1,
    ]);
});

it('rejects runs that are not successful spotify imports', function (): void {
    $run = Run::query()->create([
        'subsystem' => 'muninn',
        'operation' => 'timeline-pass',
        'status' => Run::STATUS_SUCCEEDED,
        'input_scope' => ['person' => 'odinn'],
        'idempotency_key' => 'timeline-pass:odinn',
        'started_at' => now(),
        'finished_at' => now(),
    ]);

    expect(fn () => app(BuildSpotifySourcePageHandoffAction::class)($run->id))
        ->toThrow(InvalidArgumentException::class, 'Run does not describe a successful Spotify import.');
});
