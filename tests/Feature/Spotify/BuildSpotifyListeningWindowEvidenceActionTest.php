<?php

declare(strict_types=1);

use App\Actions\Import\ImportSpotifyAction;
use App\Actions\Intake\RecordIntakeAction;
use App\Actions\Spotify\BuildSpotifyListeningWindowEvidenceAction;
use App\Data\Intake\RecordIntakeData;
use App\Models\ProvenanceLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    File::deleteDirectory(base_path('data/reviews'));
});

it('writes a bounded spotify listening window evidence artifact without mood labels', function (): void {
    $fixture = createSpotifyFixtureExport('spotify-window', [
        'audio' => [
            spotifyTrackFixtureEvent([
                'ts' => '2024-04-01T21:30:00Z',
                'master_metadata_track_name' => 'Repeatable',
                'master_metadata_album_artist_name' => 'The Loops',
                'master_metadata_album_album_name' => 'Again',
                'spotify_track_uri' => 'spotify:track:repeatable',
                'skipped' => false,
                'platform' => 'ios',
            ]),
            spotifyTrackFixtureEvent([
                'ts' => '2024-04-01T21:36:00Z',
                'master_metadata_track_name' => 'Repeatable',
                'master_metadata_album_artist_name' => 'The Loops',
                'master_metadata_album_album_name' => 'Again',
                'spotify_track_uri' => 'spotify:track:repeatable',
                'skipped' => true,
                'platform' => 'ios',
            ]),
            spotifyTrackFixtureEvent([
                'ts' => '2024-04-02T00:15:00Z',
                'master_metadata_track_name' => 'Night Static',
                'master_metadata_album_artist_name' => 'Sleepless',
                'master_metadata_album_album_name' => 'Ceiling',
                'spotify_track_uri' => 'spotify:track:night-static',
                'skipped' => true,
                'platform' => 'desktop',
            ]),
            [
                'ts' => '2024-04-02T09:00:00Z',
                'platform' => 'web_player',
                'ms_played' => 1200000,
                'conn_country' => 'DK',
                'episode_name' => 'Morning Episode',
                'episode_show_name' => 'The Daily Thing',
                'spotify_episode_uri' => 'spotify:episode:morning',
                'skipped' => false,
                'offline' => false,
                'incognito_mode' => false,
            ],
        ],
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

    $result = app(BuildSpotifyListeningWindowEvidenceAction::class)(
        runId: $importResult->run->id,
        from: '2024-04-01',
        to: '2024-04-02',
    );

    expect($result->sourceRunId)->toBe($importResult->run->id);
    expect($result->matchedCount)->toBe(4);
    expect(File::exists($result->path))->toBeTrue();

    /** @var array{
     *     bundle_type:string,
     *     source_type:string,
     *     window:array{from:string, to:string, timezone:string},
     *     counts:array{events:int, late_night_events:int},
     *     top_artists:list<array{name:string, plays:int}>,
     *     top_tracks:list<array{name:string, artist:string|null, plays:int, skipped:int}>,
     *     top_albums:list<array{name:string, artist:string|null, plays:int}>,
     *     top_shows:list<array{name:string, plays:int}>,
     *     repeat_loops:list<array{kind:string, name:string, plays:int}>,
     *     skip_heavy_tracks:list<array{name:string, artist:string|null, plays:int, skipped:int, skip_rate:float}>,
     *     platform_breakdown:array<string, int>,
     *     country_breakdown:array<string, int>,
     *     provenance_refs:list<string>,
     *     inference_boundary:string
     * } $payload */
    $payload = json_decode((string) File::get($result->path), true, flags: JSON_THROW_ON_ERROR);

    expect($payload['bundle_type'])->toBe('spotify-listening-window');
    expect($payload['source_type'])->toBe('spotify');
    expect($payload['window'])->toMatchArray([
        'from' => '2024-04-01',
        'to' => '2024-04-02',
        'timezone' => 'Europe/Copenhagen',
    ]);
    expect($payload['counts'])->toMatchArray([
        'events' => 4,
        'late_night_events' => 1,
    ]);
    expect($payload['top_artists'])->not->toBeEmpty();
    expect($payload['top_tracks'])->not->toBeEmpty();
    expect($payload['top_albums'])->not->toBeEmpty();
    expect($payload['top_shows'])->not->toBeEmpty();
    expect($payload['repeat_loops'])->not->toBeEmpty();
    expect($payload['skip_heavy_tracks'])->not->toBeEmpty();

    assert($payload['top_artists'] !== []);
    assert($payload['top_tracks'] !== []);
    assert($payload['top_albums'] !== []);
    assert($payload['top_shows'] !== []);
    assert($payload['repeat_loops'] !== []);
    assert($payload['skip_heavy_tracks'] !== []);

    $topArtist = $payload['top_artists'][0];
    $topTrack = $payload['top_tracks'][0];
    $topAlbum = $payload['top_albums'][0];
    $topShow = $payload['top_shows'][0];
    $repeatLoop = $payload['repeat_loops'][0];
    $skipHeavyTrack = $payload['skip_heavy_tracks'][0];

    expect($topArtist)->toMatchArray([
        'name' => 'The Loops',
        'plays' => 2,
    ]);
    expect($topTrack)->toMatchArray([
        'name' => 'Repeatable',
        'artist' => 'The Loops',
        'plays' => 2,
        'skipped' => 1,
    ]);
    expect($topAlbum)->toMatchArray([
        'name' => 'Again',
        'artist' => 'The Loops',
        'plays' => 2,
    ]);
    expect($topShow)->toMatchArray([
        'name' => 'The Daily Thing',
        'plays' => 1,
    ]);
    expect($repeatLoop)->toMatchArray([
        'kind' => 'track',
        'name' => 'Repeatable',
        'plays' => 2,
    ]);
    expect($skipHeavyTrack)->toMatchArray([
        'name' => 'Night Static',
        'skipped' => 1,
        'skip_rate' => 1.0,
    ]);
    expect($payload['platform_breakdown'])->toMatchArray([
        'ios' => 2,
        'desktop' => 1,
        'web_player' => 1,
    ]);
    expect($payload['country_breakdown'])->toMatchArray([
        'DK' => 4,
    ]);
    expect($payload['provenance_refs'])->toHaveCount(4);
    expect($payload['inference_boundary'])->toContain('does not label moods');
    expect(json_encode($payload, JSON_THROW_ON_ERROR))->not->toContain('happy');

    expect(ProvenanceLink::query()
        ->where('run_id', $result->run->id)
        ->where('claim_key', 'spotify-listening-window-event')
        ->count())->toBe(4);
});
