<?php

declare(strict_types=1);

use App\Actions\Import\ImportSpotifyAction;
use App\Actions\Intake\RecordIntakeAction;
use App\Data\Intake\RecordIntakeData;
use App\Models\Run;
use App\Models\SpotifyListeningEvent;
use App\Models\SpotifyListeningEventObservation;
use App\Models\SpotifySourceSet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    File::deleteDirectory(base_path('data/imports/spotify'));
    File::deleteDirectory(base_path('data/runs'));
    File::deleteDirectory(base_path('data/intake'));
});

it('imports spotify extended streaming history events into canonical tables', function (): void {
    $fixture = createSpotifyFixtureExport('spotify-import-primary', [
        'audio' => [
            spotifyTrackFixtureEvent(),
            [
                'ts' => '2024-02-01T22:00:00Z',
                'platform' => 'web_player',
                'ms_played' => 1800000,
                'conn_country' => 'DK',
                'episode_name' => 'The Useful Bit',
                'episode_show_name' => 'A Podcast With A Hat',
                'spotify_episode_uri' => 'spotify:episode:useful-bit',
                'reason_start' => 'clickrow',
                'reason_end' => 'endplay',
                'shuffle' => null,
                'skipped' => false,
                'offline' => false,
                'incognito_mode' => false,
            ],
            [
                'ts' => '2024-02-02T01:30:00Z',
                'platform' => 'android',
                'ms_played' => 600000,
                'conn_country' => 'DK',
                'audiobook_title' => 'Mostly Harmless',
                'audiobook_uri' => 'spotify:audiobook:mostly-harmless',
                'audiobook_chapter_title' => 'Chapter 3',
                'reason_start' => 'fwdbtn',
                'reason_end' => 'logout',
                'offline' => true,
                'offline_timestamp' => 1706837400000,
                'incognito_mode' => true,
            ],
        ],
        'video' => [[
            'ts' => '2024-02-02T12:00:00Z',
            'platform' => 'desktop',
            'ms_played' => 300000,
            'conn_country' => 'DK',
            'master_metadata_track_name' => 'A Video Thing',
            'spotify_track_uri' => 'spotify:video:a-video-thing',
            'reason_start' => 'clickrow',
            'reason_end' => 'endplay',
            'shuffle' => false,
            'skipped' => false,
            'offline' => false,
            'incognito_mode' => false,
        ]],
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

    $result = app(ImportSpotifyAction::class)($intake->dispatchPayload);

    expect($result->run->status)->toBe(Run::STATUS_SUCCEEDED);
    expect($result->summary['source_set_id'])->toBeInt();
    expect($result->summary)->toMatchArray([
        'source_files' => 2,
        'events' => 4,
        'inserted_events' => 4,
        'reobserved_events' => 0,
        'track_events' => 1,
        'episode_events' => 1,
        'audiobook_events' => 1,
        'video_events' => 1,
    ]);
    expect(SpotifySourceSet::query()->count())->toBe(1);
    expect(SpotifyListeningEvent::query()->count())->toBe(4);
    expect(SpotifyListeningEventObservation::query()->count())->toBe(4);

    $track = SpotifyListeningEvent::query()
        ->where('event_kind', 'track')
        ->firstOrFail();

    expect($track->ended_at?->toIso8601String())->toBe('2024-02-01T21:15:30+00:00');
    expect($track->source_ts)->toBe('2024-02-01T21:15:30Z');
    expect($track->track_name)->toBe('Fake Plastic Trees');
    expect($track->artist_name)->toBe('Radiohead');
    expect($track->album_name)->toBe('The Bends');
    expect($track->track_uri)->toBe('spotify:track:fake-plastic-trees');
    expect($track->shuffle)->toBeFalse();
    expect($track->raw_payload)->toBeArray();

    $episode = SpotifyListeningEvent::query()
        ->where('event_kind', 'episode')
        ->firstOrFail();

    expect($episode->episode_name)->toBe('The Useful Bit');
    expect($episode->show_name)->toBe('A Podcast With A Hat');

    $audiobook = SpotifyListeningEvent::query()
        ->where('event_kind', 'audiobook')
        ->firstOrFail();

    expect($audiobook->audiobook_title)->toBe('Mostly Harmless');
    expect($audiobook->offline)->toBeTrue();
    expect($audiobook->incognito_mode)->toBeTrue();

    $video = SpotifyListeningEvent::query()
        ->where('event_kind', 'video')
        ->firstOrFail();

    expect($video->source_file)->toBe('Streaming_History_Video_2024_0.json');
});

it('reruns idempotently and records source observations', function (): void {
    $fixture = createSpotifyFixtureExport('spotify-import-repeat', [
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

    $importer = app(ImportSpotifyAction::class);

    $firstResult = $importer($intake->dispatchPayload);
    $secondResult = $importer($intake->dispatchPayload);

    expect($secondResult->run->is($firstResult->run))->toBeTrue();
    expect(SpotifySourceSet::query()->count())->toBe(1);
    expect(SpotifyListeningEvent::query()->count())->toBe(1);
    expect(SpotifyListeningEventObservation::query()->count())->toBe(1);
    expect($secondResult->summary['inserted_events'])->toBe(0);
    expect($secondResult->summary['reobserved_events'])->toBe(1);
});

it('keeps older canonical events when a later export is thinner', function (): void {
    $fullFixture = createSpotifyFixtureExport('spotify-import-full', [
        'audio' => [
            spotifyTrackFixtureEvent(['ts' => '2024-03-01T10:00:00Z', 'spotify_track_uri' => 'spotify:track:first']),
            spotifyTrackFixtureEvent(['ts' => '2024-03-02T10:00:00Z', 'spotify_track_uri' => 'spotify:track:second']),
        ],
    ]);
    $thinFixture = createSpotifyFixtureExport('spotify-import-thin', [
        'audio' => [
            spotifyTrackFixtureEvent(['ts' => '2024-03-02T10:00:00Z', 'spotify_track_uri' => 'spotify:track:second']),
        ],
    ]);

    $recordIntake = app(RecordIntakeAction::class);
    $importer = app(ImportSpotifyAction::class);

    $fullIntake = $recordIntake(new RecordIntakeData(
        sourceType: 'spotify',
        accessMode: 'local-path',
        sourceLocator: $fullFixture['extended_path'],
        scopeSnapshot: ['accepted_root_paths' => [$fullFixture['extended_path']]],
        importerOptions: [],
    ));
    $thinIntake = $recordIntake(new RecordIntakeData(
        sourceType: 'spotify',
        accessMode: 'local-path',
        sourceLocator: $thinFixture['extended_path'],
        scopeSnapshot: ['accepted_root_paths' => [$thinFixture['extended_path']]],
        importerOptions: [],
    ));

    $importer($fullIntake->dispatchPayload);
    $importer($thinIntake->dispatchPayload);

    expect(SpotifySourceSet::query()->count())->toBe(2);
    expect(SpotifyListeningEvent::query()->count())->toBe(2);
    expect(SpotifyListeningEventObservation::query()->count())->toBe(3);
});

it('rejects derived sqlite and account data streaming history as canonical v1 input', function (): void {
    $sqlitePath = storage_path('framework/testing/spotify_history.db');
    File::put($sqlitePath, 'nope');

    $accountFixture = createSpotifyFixtureExport('spotify-account-data-only', [
        'account_data' => true,
        'audio' => [spotifyTrackFixtureEvent()],
    ]);

    expect(fn () => app(ImportSpotifyAction::class)(app(RecordIntakeAction::class)(new RecordIntakeData(
        sourceType: 'spotify',
        accessMode: 'archive',
        sourceLocator: $sqlitePath,
        scopeSnapshot: ['accepted_root_paths' => [dirname($sqlitePath)]],
        importerOptions: [],
    ))->dispatchPayload))->toThrow(InvalidArgumentException::class, 'spotify_history.db is derived analysis output, not a canonical Spotify export source.');

    expect(fn () => app(ImportSpotifyAction::class)(app(RecordIntakeAction::class)(new RecordIntakeData(
        sourceType: 'spotify',
        accessMode: 'local-path',
        sourceLocator: $accountFixture['account_data_path'],
        scopeSnapshot: ['accepted_root_paths' => [$accountFixture['account_data_path']]],
        importerOptions: [],
    ))->dispatchPayload))->toThrow(InvalidArgumentException::class, 'Spotify Account Data StreamingHistory files are not canonical v1 input; use Extended Streaming History.');
});

it('fails clearly for malformed json and missing extended streaming history files', function (): void {
    $malformed = createSpotifyFixtureExport('spotify-malformed');
    File::put($malformed['extended_path'].'/Streaming_History_Audio_2024_0.json', '{no');

    expect(fn () => app(ImportSpotifyAction::class)(app(RecordIntakeAction::class)(new RecordIntakeData(
        sourceType: 'spotify',
        accessMode: 'local-path',
        sourceLocator: $malformed['extended_path'],
        scopeSnapshot: ['accepted_root_paths' => [$malformed['extended_path']]],
        importerOptions: [],
    ))->dispatchPayload))->toThrow(InvalidArgumentException::class, 'Malformed Spotify source payload: Streaming_History_Audio_2024_0.json could not be parsed.');

    $missing = createSpotifyFixtureExport('spotify-missing-files');

    expect(fn () => app(ImportSpotifyAction::class)(app(RecordIntakeAction::class)(new RecordIntakeData(
        sourceType: 'spotify',
        accessMode: 'local-path',
        sourceLocator: $missing['extended_path'],
        scopeSnapshot: ['accepted_root_paths' => [$missing['extended_path']]],
        importerOptions: [],
    ))->dispatchPayload))->toThrow(InvalidArgumentException::class, 'No Spotify Extended Streaming History JSON files were found.');
});
