<?php

declare(strict_types=1);

use App\Models\SpotifyListeningEvent;
use App\Models\SpotifyListeningEventObservation;
use App\Models\SpotifySourceSet;
use Carbon\CarbonImmutable;

it('maps spotify importer tables through explicit eloquent model contracts', function (): void {
    $sourceSet = new SpotifySourceSet([
        'source_files' => ['Streaming_History_Audio_2024_0.json'],
    ]);
    $event = new SpotifyListeningEvent([
        'ended_at' => '2024-02-01 21:15:30',
        'ms_played' => 201000,
        'shuffle' => false,
        'skipped' => true,
        'offline' => false,
        'incognito_mode' => true,
        'raw_payload' => ['ts' => '2024-02-01T21:15:30Z'],
    ]);
    $observation = new SpotifyListeningEventObservation;

    expect($sourceSet->getTable())->toBe('spotify_source_sets')
        ->and($sourceSet->source_files)->toBeArray()
        ->and($sourceSet->observations()->getForeignKeyName())->toBe('spotify_source_set_id');

    expect($event->getTable())->toBe('spotify_listening_events')
        ->and($event->ended_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($event->ms_played)->toBe(201000)
        ->and($event->shuffle)->toBeFalse()
        ->and($event->skipped)->toBeTrue()
        ->and($event->offline)->toBeFalse()
        ->and($event->incognito_mode)->toBeTrue()
        ->and($event->raw_payload)->toBeArray()
        ->and($event->observations()->getForeignKeyName())->toBe('spotify_listening_event_id');

    expect($observation->getTable())->toBe('spotify_listening_event_observations')
        ->and($observation->event()->getForeignKeyName())->toBe('spotify_listening_event_id')
        ->and($observation->sourceSet()->getForeignKeyName())->toBe('spotify_source_set_id');
});
