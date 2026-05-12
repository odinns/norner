<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/**
 * @phpstan-type SpotifyFixtureEvent array{
 *     ts:string,
 *     platform?:string|null,
 *     ms_played?:int|null,
 *     conn_country?:string|null,
 *     ip_addr?:string|null,
 *     user_agent_decrypted?:string|null,
 *     master_metadata_track_name?:string|null,
 *     master_metadata_album_artist_name?:string|null,
 *     master_metadata_album_album_name?:string|null,
 *     spotify_track_uri?:string|null,
 *     episode_name?:string|null,
 *     episode_show_name?:string|null,
 *     spotify_episode_uri?:string|null,
 *     audiobook_title?:string|null,
 *     audiobook_uri?:string|null,
 *     audiobook_chapter_title?:string|null,
 *     reason_start?:string|null,
 *     reason_end?:string|null,
 *     shuffle?:bool|null,
 *     skipped?:bool|null,
 *     offline?:bool|null,
 *     offline_timestamp?:int|string|null,
 *     incognito_mode?:bool|null
 * }
 *
 * @param  array{
 *     audio?:list<array<string, mixed>>,
 *     video?:list<array<string, mixed>>,
 *     account_data?:bool
 * }  $dataset
 * @return array{root_path:string, extended_path:string, account_data_path:string}
 */
function createSpotifyFixtureExport(string $name, array $dataset = []): array
{
    $root = storage_path('framework/testing/'.$name.'-'.bin2hex(random_bytes(4)));
    $extendedPath = $root.'/Spotify Extended Streaming History';
    $accountDataPath = $root.'/Spotify Account Data';

    File::ensureDirectoryExists($extendedPath);

    if (($dataset['audio'] ?? []) !== []) {
        File::put(
            $extendedPath.'/Streaming_History_Audio_2024_0.json',
            json_encode($dataset['audio'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
        );
    }

    if (($dataset['video'] ?? []) !== []) {
        File::put(
            $extendedPath.'/Streaming_History_Video_2024_0.json',
            json_encode($dataset['video'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
        );
    }

    if (($dataset['account_data'] ?? false) === true) {
        File::ensureDirectoryExists($accountDataPath);
        File::put(
            $accountDataPath.'/StreamingHistory_music_0.json',
            json_encode($dataset['audio'] ?? [], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
        );
    }

    return [
        'root_path' => $root,
        'extended_path' => $extendedPath,
        'account_data_path' => $accountDataPath,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function spotifyTrackFixtureEvent(array $overrides = []): array
{
    return [
        'ts' => '2024-02-01T21:15:30Z',
        'platform' => 'ios',
        'ms_played' => 201000,
        'conn_country' => 'DK',
        'ip_addr' => '192.0.2.10',
        'user_agent_decrypted' => 'Spotify/9.0',
        'master_metadata_track_name' => 'Fake Plastic Trees',
        'master_metadata_album_artist_name' => 'Radiohead',
        'master_metadata_album_album_name' => 'The Bends',
        'spotify_track_uri' => 'spotify:track:fake-plastic-trees',
        'reason_start' => 'trackdone',
        'reason_end' => 'trackdone',
        'shuffle' => false,
        'skipped' => false,
        'offline' => false,
        'offline_timestamp' => null,
        'incognito_mode' => false,
        ...$overrides,
    ];
}
