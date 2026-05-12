<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Actions\Import\Support\ImportArtifactWriter;
use App\Actions\Import\Support\ImportRunExecutor;
use App\Actions\Import\Support\SourceObservationStore;
use App\Data\Import\SpotifyImportResultData;
use App\Data\Intake\ImporterDispatchData;
use App\Data\Shared\WriteProvenanceLinkData;
use App\Models\Run;
use App\Models\SpotifyListeningEvent;
use App\Services\Norner\ProvenanceWriter;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use JsonException;

/**
 * @phpstan-type SpotifyImportSummary array{source_file:string, source_set_id:int, source_files:int, events:int, inserted_events:int, reobserved_events:int, track_events:int, episode_events:int, audiobook_events:int, video_events:int, unknown_events:int}
 * @phpstan-type SpotifyEventPayload array<string, mixed>
 */
class ImportSpotifyAction
{
    public function __construct(
        private readonly ImportRunExecutor $importRunExecutor,
        private readonly ImportArtifactWriter $importArtifactWriter,
        private readonly SourceObservationStore $sourceObservationStore,
        private readonly ProvenanceWriter $provenanceWriter,
    ) {}

    public function __invoke(ImporterDispatchData $dispatchPayload): SpotifyImportResultData
    {
        $execution = $this->importRunExecutor->execute(
            dispatchPayload: $dispatchPayload,
            operation: 'spotify-import',
            import: fn (Run $run): array => $this->importExport($dispatchPayload, $run),
            writeArtifacts: function (Run $run, array $summary) use ($dispatchPayload): void {
                $this->writeArtifacts($run, $dispatchPayload, $summary);
            },
        );
        /** @var array{run:Run, summary:SpotifyImportSummary} $execution */

        return new SpotifyImportResultData(
            run: $execution['run'],
            summary: $execution['summary'],
        );
    }

    /**
     * @return SpotifyImportSummary
     */
    private function importExport(ImporterDispatchData $dispatchPayload, Run $run): array
    {
        $exportRootPath = $this->resolveExportRootPath($dispatchPayload);
        $sourceFiles = $this->resolveSourceFiles($exportRootPath);
        $sourceFileNames = array_map(basename(...), $sourceFiles);

        $sourceSetId = DB::transaction(function () use ($dispatchPayload, $exportRootPath, $sourceFileNames): int {
            return $this->sourceObservationStore->upsertAndReturnId(
                table: 'spotify_source_sets',
                unique: [
                    'source_key' => sha1($dispatchPayload->sourceLocator),
                ],
                values: [
                    'source_locator' => $dispatchPayload->sourceLocator,
                    'access_mode' => $dispatchPayload->accessMode,
                    'export_root_path' => $exportRootPath,
                    'export_kind' => 'extended-streaming-history',
                    'source_files' => json_encode($sourceFileNames, JSON_THROW_ON_ERROR),
                ],
            );
        });

        $summary = [
            'source_file' => basename($exportRootPath),
            'source_set_id' => $sourceSetId,
            'source_files' => count($sourceFiles),
            'events' => 0,
            'inserted_events' => 0,
            'reobserved_events' => 0,
            'track_events' => 0,
            'episode_events' => 0,
            'audiobook_events' => 0,
            'video_events' => 0,
            'unknown_events' => 0,
        ];

        foreach ($sourceFiles as $sourceFile) {
            foreach ($this->readSourceFile($sourceFile) as $rowIndex => $payload) {
                $this->importEvent($payload, $sourceFile, $rowIndex, $run, $sourceSetId, $summary);
            }
        }

        return $summary;
    }

    private function resolveExportRootPath(ImporterDispatchData $dispatchPayload): string
    {
        $locator = $dispatchPayload->sourceLocator;

        if (basename($locator) === 'spotify_history.db') {
            throw new InvalidArgumentException('spotify_history.db is derived analysis output, not a canonical Spotify export source.');
        }

        if ($dispatchPayload->accessMode === 'archive') {
            throw new InvalidArgumentException('Spotify v1 imports extracted Extended Streaming History folders, not archive files.');
        }

        if ($this->containsAccountDataStreamingHistory($locator)) {
            throw new InvalidArgumentException('Spotify Account Data StreamingHistory files are not canonical v1 input; use Extended Streaming History.');
        }

        $extendedChild = rtrim($locator, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'Spotify Extended Streaming History';

        if (File::isDirectory($extendedChild)) {
            return $extendedChild;
        }

        return $locator;
    }

    /**
     * @return list<string>
     */
    private function resolveSourceFiles(string $exportRootPath): array
    {
        $audioFiles = glob($exportRootPath.'/Streaming_History_Audio_*.json') ?: [];
        $videoFiles = glob($exportRootPath.'/Streaming_History_Video_*.json') ?: [];
        $sourceFiles = array_values(array_unique([...$audioFiles, ...$videoFiles]));
        sort($sourceFiles);

        if ($sourceFiles === []) {
            if ($this->containsAccountDataStreamingHistory($exportRootPath)) {
                throw new InvalidArgumentException('Spotify Account Data StreamingHistory files are not canonical v1 input; use Extended Streaming History.');
            }

            throw new InvalidArgumentException('No Spotify Extended Streaming History JSON files were found.');
        }

        return $sourceFiles;
    }

    private function containsAccountDataStreamingHistory(string $path): bool
    {
        if (! File::isDirectory($path)) {
            return false;
        }

        return (glob($path.'/StreamingHistory_*.json') ?: []) !== []
            || (glob($path.'/Spotify Account Data/StreamingHistory_*.json') ?: []) !== [];
    }

    /**
     * @return list<SpotifyEventPayload>
     */
    private function readSourceFile(string $sourceFile): array
    {
        try {
            $decoded = json_decode((string) File::get($sourceFile), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException(
                'Malformed Spotify source payload: '.basename($sourceFile).' could not be parsed.',
            );
        }

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            throw new InvalidArgumentException(
                'Malformed Spotify source payload: '.basename($sourceFile).' must contain a JSON array.',
            );
        }

        /** @var list<SpotifyEventPayload> */
        return array_values(array_filter($decoded, is_array(...)));
    }

    /**
     * @param  SpotifyEventPayload  $payload
     * @param  SpotifyImportSummary  &$summary
     */
    private function importEvent(
        array $payload,
        string $sourceFile,
        int $rowIndex,
        Run $run,
        int $sourceSetId,
        array &$summary,
    ): void {
        $eventKind = $this->deriveEventKind($payload, $sourceFile);
        $canonicalKey = $this->canonicalKey($payload, $eventKind);
        $sourceFileName = basename($sourceFile);
        $endedAt = $this->normalizeTimestamp($this->stringValue($payload, 'ts'));

        $event = SpotifyListeningEvent::query()->updateOrCreate(
            [
                'canonical_key' => $canonicalKey,
            ],
            [
                'event_kind' => $eventKind,
                'ended_at' => $endedAt,
                'source_ts' => $this->stringValue($payload, 'ts'),
                'source_file' => $sourceFileName,
                'source_row_index' => $rowIndex,
                'platform' => $this->stringValue($payload, 'platform'),
                'country' => $this->stringValue($payload, 'conn_country'),
                'ip_address' => $this->stringValue($payload, 'ip_addr'),
                'user_agent' => $this->stringValue($payload, 'user_agent_decrypted'),
                'ms_played' => $this->intValue($payload, 'ms_played'),
                'track_name' => $this->stringValue($payload, 'master_metadata_track_name'),
                'artist_name' => $this->stringValue($payload, 'master_metadata_album_artist_name'),
                'album_name' => $this->stringValue($payload, 'master_metadata_album_album_name'),
                'track_uri' => $this->stringValue($payload, 'spotify_track_uri'),
                'episode_name' => $this->stringValue($payload, 'episode_name'),
                'show_name' => $this->stringValue($payload, 'episode_show_name'),
                'episode_uri' => $this->stringValue($payload, 'spotify_episode_uri'),
                'audiobook_title' => $this->stringValue($payload, 'audiobook_title'),
                'audiobook_uri' => $this->stringValue($payload, 'audiobook_uri'),
                'audiobook_chapter_title' => $this->stringValue($payload, 'audiobook_chapter_title'),
                'reason_start' => $this->stringValue($payload, 'reason_start'),
                'reason_end' => $this->stringValue($payload, 'reason_end'),
                'shuffle' => $this->boolValue($payload, 'shuffle'),
                'skipped' => $this->boolValue($payload, 'skipped'),
                'offline' => $this->boolValue($payload, 'offline'),
                'offline_timestamp' => $this->stringValue($payload, 'offline_timestamp'),
                'incognito_mode' => $this->boolValue($payload, 'incognito_mode'),
                'raw_payload' => $payload,
                'updated_at' => now(),
            ],
        );

        if ($event->wasRecentlyCreated) {
            $summary['inserted_events']++;
        } else {
            $summary['reobserved_events']++;
        }

        $this->sourceObservationStore->record(
            table: 'spotify_listening_event_observations',
            unique: [
                'spotify_listening_event_id' => $event->id,
                'spotify_source_set_id' => $sourceSetId,
                'source_file' => $sourceFileName,
                'source_row_index' => $rowIndex,
            ],
            values: [
                'observation_source' => 'extended-streaming-history',
            ],
        );

        $summary['events']++;
        match ($eventKind) {
            'track' => $summary['track_events']++,
            'episode' => $summary['episode_events']++,
            'audiobook' => $summary['audiobook_events']++,
            'video' => $summary['video_events']++,
            default => $summary['unknown_events']++,
        };

        $this->provenanceWriter->link(new WriteProvenanceLinkData(
            runId: $run->id,
            outputTarget: 'spotify_listening_events:'.$event->id,
            claimKey: 'imported-listening-event',
            evidenceType: 'source-file',
            evidenceRef: $sourceFileName.'#row:'.$rowIndex,
        ));
    }

    /**
     * @param  SpotifyEventPayload  $payload
     */
    private function deriveEventKind(array $payload, string $sourceFile): string
    {
        if (str_contains(basename($sourceFile), 'Video')) {
            return 'video';
        }

        if ($this->stringValue($payload, 'spotify_episode_uri') !== null
            || $this->stringValue($payload, 'episode_name') !== null
            || $this->stringValue($payload, 'episode_show_name') !== null) {
            return 'episode';
        }

        if ($this->stringValue($payload, 'audiobook_uri') !== null
            || $this->stringValue($payload, 'audiobook_title') !== null
            || $this->stringValue($payload, 'audiobook_chapter_title') !== null) {
            return 'audiobook';
        }

        if ($this->stringValue($payload, 'spotify_track_uri') !== null
            || $this->stringValue($payload, 'master_metadata_track_name') !== null
            || $this->stringValue($payload, 'master_metadata_album_artist_name') !== null) {
            return 'track';
        }

        return 'unknown';
    }

    /**
     * @param  SpotifyEventPayload  $payload
     */
    private function canonicalKey(array $payload, string $eventKind): string
    {
        return sha1(json_encode([
            'event_kind' => $eventKind,
            'ts' => $this->stringValue($payload, 'ts'),
            'ms_played' => $this->intValue($payload, 'ms_played'),
            'track_uri' => $this->stringValue($payload, 'spotify_track_uri'),
            'track_name' => $this->stringValue($payload, 'master_metadata_track_name'),
            'artist_name' => $this->stringValue($payload, 'master_metadata_album_artist_name'),
            'album_name' => $this->stringValue($payload, 'master_metadata_album_album_name'),
            'episode_uri' => $this->stringValue($payload, 'spotify_episode_uri'),
            'episode_name' => $this->stringValue($payload, 'episode_name'),
            'show_name' => $this->stringValue($payload, 'episode_show_name'),
            'audiobook_uri' => $this->stringValue($payload, 'audiobook_uri'),
            'audiobook_title' => $this->stringValue($payload, 'audiobook_title'),
            'audiobook_chapter_title' => $this->stringValue($payload, 'audiobook_chapter_title'),
        ], JSON_THROW_ON_ERROR));
    }

    private function normalizeTimestamp(?string $timestamp): ?string
    {
        if ($timestamp === null || $timestamp === '') {
            return null;
        }

        return new DateTimeImmutable($timestamp)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');
    }

    /**
     * @param  SpotifyEventPayload  $payload
     */
    private function stringValue(array $payload, string $key): ?string
    {
        $value = $payload[$key] ?? null;

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        return $value;
    }

    /**
     * @param  SpotifyEventPayload  $payload
     */
    private function intValue(array $payload, string $key): ?int
    {
        $value = $payload[$key] ?? null;

        return is_int($value) ? $value : null;
    }

    /**
     * @param  SpotifyEventPayload  $payload
     */
    private function boolValue(array $payload, string $key): ?bool
    {
        $value = $payload[$key] ?? null;

        return is_bool($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function writeArtifacts(Run $run, ImporterDispatchData $dispatchPayload, array $summary): void
    {
        $this->importArtifactWriter->write(
            run: $run,
            dispatchPayload: $dispatchPayload,
            sourceType: 'spotify',
            artifactKind: 'spotify-import-summary',
            summary: $summary,
        );
    }
}
