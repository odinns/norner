<?php

declare(strict_types=1);

namespace App\Actions\Spotify;

use App\Actions\Import\Support\SourcePageHandoffSupport;
use App\Data\Shared\RecordArtifactData;
use App\Data\Shared\StartRunData;
use App\Data\Shared\WriteProvenanceLinkData;
use App\Data\Spotify\SpotifyListeningWindowEvidenceResultData;
use App\Models\Run;
use App\Models\SpotifyListeningEvent;
use App\Models\SpotifyListeningEventObservation;
use App\Services\Norner\ArtifactRecorder;
use App\Services\Norner\ProvenanceWriter;
use App\Services\Norner\RunRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Throwable;

/**
 * @phpstan-type SpotifyWindowItem array{name:string, plays:int}
 * @phpstan-type SpotifyTrackWindowItem array{name:string, artist:string|null, plays:int, skipped:int}
 * @phpstan-type SpotifyAlbumWindowItem array{name:string, artist:string|null, plays:int}
 * @phpstan-type SpotifyRepeatLoopItem array{kind:string, name:string, plays:int}
 * @phpstan-type SpotifySkipHeavyItem array{name:string, artist:string|null, plays:int, skipped:int, skip_rate:float}
 * @phpstan-type SpotifyListeningWindowBundle array{schema_version:1, bundle_type:string, source_type:string, source_run_id:int, evidence_run_id:int, generated_at:string, source_set_ids:list<int>, window:array{from:string, to:string, timezone:string, from_utc:string, to_utc_exclusive:string}, counts:array{events:int, late_night_events:int}, top_artists:list<SpotifyWindowItem>, top_tracks:list<SpotifyTrackWindowItem>, top_albums:list<SpotifyAlbumWindowItem>, top_shows:list<SpotifyWindowItem>, repeat_loops:list<SpotifyRepeatLoopItem>, skip_heavy_tracks:list<SpotifySkipHeavyItem>, platform_breakdown:array<string, int>, country_breakdown:array<string, int>, provenance_refs:list<string>, inference_boundary:string}
 */
class BuildSpotifyListeningWindowEvidenceAction
{
    public function __construct(
        private readonly SourcePageHandoffSupport $sourcePageHandoffSupport,
        private readonly RunRecorder $runRecorder,
        private readonly ArtifactRecorder $artifactRecorder,
        private readonly ProvenanceWriter $provenanceWriter,
    ) {}

    public function __invoke(int $runId, string $from, string $to): SpotifyListeningWindowEvidenceResultData
    {
        $fromDate = $this->parseDate($from, 'from');
        $toDate = $this->parseDate($to, 'to');

        if ($toDate->lt($fromDate)) {
            throw new InvalidArgumentException('The Spotify listening window to date must be on or after the from date.');
        }

        $boundary = $this->sourcePageHandoffSupport->resolveRunBoundary(
            runId: $runId,
            operation: 'spotify-import',
            errorMessage: 'Run does not describe a successful Spotify import.',
        );
        $sourceRun = $boundary['run'];
        $sourceLocator = $boundary['source_locator'];
        $sourceSetIds = $this->sourcePageHandoffSupport->resolveSourceSetIds('spotify_source_sets', $sourceLocator);

        if ($sourceSetIds === []) {
            throw new InvalidArgumentException('No canonical Spotify rows were found for the requested run.');
        }

        $eventIds = $this->resolveEventIds($sourceSetIds);
        $fromUtc = $fromDate->startOfDay();
        $toUtcExclusive = $toDate->addDay()->startOfDay();
        $events = $this->resolveWindowEvents($eventIds, $fromUtc, $toUtcExclusive);

        $evidenceRun = $this->runRecorder->start(new StartRunData(
            subsystem: 'muninn',
            operation: 'spotify-listening-window-evidence',
            inputScope: [
                'source_type' => 'spotify',
                'source_run_id' => $sourceRun->id,
                'source_set_ids' => $sourceSetIds,
                'window' => [
                    'from' => $from,
                    'to' => $to,
                    'timezone' => 'UTC',
                ],
            ],
            idempotencyKey: 'spotify-listening-window-evidence:source-run:'.$sourceRun->id.':'.$from.':'.$to,
            parentRunId: $sourceRun->id,
        ));

        try {
            $path = base_path('data/reviews/spotify-listening-window-run-'.$sourceRun->id.'-'.$from.'-'.$to.'.json');
            $bundle = $this->buildBundle(
                sourceRun: $sourceRun,
                evidenceRun: $evidenceRun,
                sourceSetIds: $sourceSetIds,
                from: $from,
                to: $to,
                fromUtc: $fromUtc,
                toUtcExclusive: $toUtcExclusive,
                events: $events,
            );

            File::ensureDirectoryExists(dirname($path));
            File::put($path, json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            $this->recordArtifact($evidenceRun, $path, $sourceRun->id, $sourceSetIds, count($events));
            $this->writeProvenance($evidenceRun, $path, $events);

            $completedRun = $this->runRecorder->complete($evidenceRun);

            return new SpotifyListeningWindowEvidenceResultData(
                run: $completedRun,
                path: $path,
                sourceRunId: $sourceRun->id,
                matchedCount: count($events),
                sourceSetIds: $sourceSetIds,
            );
        } catch (Throwable $throwable) {
            $this->runRecorder->fail($evidenceRun, $throwable->getMessage());

            throw $throwable;
        }
    }

    private function parseDate(string $value, string $label): CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new InvalidArgumentException("The Spotify listening window {$label} date must use YYYY-MM-DD.");
        }

        $date = CarbonImmutable::createFromFormat('Y-m-d', $value, 'UTC');

        if (! $date instanceof CarbonImmutable) {
            throw new InvalidArgumentException("The Spotify listening window {$label} date must use YYYY-MM-DD.");
        }

        return $date->startOfDay();
    }

    /**
     * @param  list<int>  $sourceSetIds
     * @return list<int>
     */
    private function resolveEventIds(array $sourceSetIds): array
    {
        return array_values(SpotifyListeningEventObservation::query()
            ->whereIn('spotify_source_set_id', $sourceSetIds)
            ->pluck('spotify_listening_event_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all());
    }

    /**
     * @param  list<int>  $eventIds
     * @return Collection<int, SpotifyListeningEvent>
     */
    private function resolveWindowEvents(array $eventIds, CarbonImmutable $fromUtc, CarbonImmutable $toUtcExclusive): Collection
    {
        return SpotifyListeningEvent::query()
            ->whereIn('id', $eventIds)
            ->where('ended_at', '>=', $fromUtc)
            ->where('ended_at', '<', $toUtcExclusive)
            ->orderBy('ended_at')
            ->get();
    }

    /**
     * @param  list<int>  $sourceSetIds
     * @param  Collection<int, SpotifyListeningEvent>  $events
     * @return SpotifyListeningWindowBundle
     */
    private function buildBundle(
        Run $sourceRun,
        Run $evidenceRun,
        array $sourceSetIds,
        string $from,
        string $to,
        CarbonImmutable $fromUtc,
        CarbonImmutable $toUtcExclusive,
        Collection $events,
    ): array {
        return [
            'schema_version' => 1,
            'bundle_type' => 'spotify-listening-window',
            'source_type' => 'spotify',
            'source_run_id' => $sourceRun->id,
            'evidence_run_id' => $evidenceRun->id,
            'generated_at' => now()->toIso8601String(),
            'source_set_ids' => $sourceSetIds,
            'window' => [
                'from' => $from,
                'to' => $to,
                'timezone' => 'Europe/Copenhagen',
                'from_utc' => $fromUtc->toIso8601String(),
                'to_utc_exclusive' => $toUtcExclusive->toIso8601String(),
            ],
            'counts' => [
                'events' => count($events),
                'late_night_events' => $this->lateNightCount($events),
            ],
            'top_artists' => $this->topNamedCounts($events, 'artist_name'),
            'top_tracks' => $this->topTracks($events),
            'top_albums' => $this->topAlbums($events),
            'top_shows' => $this->topNamedCounts($events, 'show_name'),
            'repeat_loops' => $this->repeatLoops($events),
            'skip_heavy_tracks' => $this->skipHeavyTracks($events),
            'platform_breakdown' => $this->breakdown($events, 'platform'),
            'country_breakdown' => $this->breakdown($events, 'country'),
            'provenance_refs' => array_values($events
                ->map(static fn (SpotifyListeningEvent $event): string => 'spotify_listening_events:'.$event->id)
                ->values()
                ->all()),
            'inference_boundary' => 'Spotify v1 reports listening signals only. This artifact does not label moods or infer emotional state.',
        ];
    }

    /**
     * @param  Collection<int, SpotifyListeningEvent>  $events
     */
    private function lateNightCount(Collection $events): int
    {
        return $events
            ->filter(function (SpotifyListeningEvent $event): bool {
                $hour = $event->ended_at?->setTimezone('Europe/Copenhagen')->hour;

                return $hour !== null && ($hour >= 0 && $hour < 5);
            })
            ->count();
    }

    /**
     * @param  Collection<int, SpotifyListeningEvent>  $events
     * @return list<SpotifyWindowItem>
     */
    private function topNamedCounts(Collection $events, string $attribute): array
    {
        return array_values($events
            ->pluck($attribute)
            ->filter(static fn (mixed $name): bool => is_string($name) && $name !== '')
            ->countBy()
            ->sortDesc()
            ->take(10)
            ->map(static fn (int $plays, string $name): array => [
                'name' => $name,
                'plays' => $plays,
            ])
            ->values()
            ->all());
    }

    /**
     * @param  Collection<int, SpotifyListeningEvent>  $events
     * @return list<SpotifyTrackWindowItem>
     */
    private function topTracks(Collection $events): array
    {
        return array_values($events
            ->filter(static fn (SpotifyListeningEvent $event): bool => $event->track_name !== null)
            ->groupBy(static fn (SpotifyListeningEvent $event): string => $event->track_name.'|'.$event->artist_name)
            ->map(static function (Collection $group): array {
                /** @var SpotifyListeningEvent $first */
                $first = $group->first();

                return [
                    'name' => (string) $first->track_name,
                    'artist' => $first->artist_name,
                    'plays' => $group->count(),
                    'skipped' => $group->where('skipped', true)->count(),
                ];
            })
            ->sortByDesc('plays')
            ->take(10)
            ->values()
            ->all());
    }

    /**
     * @param  Collection<int, SpotifyListeningEvent>  $events
     * @return list<SpotifyAlbumWindowItem>
     */
    private function topAlbums(Collection $events): array
    {
        return array_values($events
            ->filter(static fn (SpotifyListeningEvent $event): bool => $event->album_name !== null)
            ->groupBy(static fn (SpotifyListeningEvent $event): string => $event->album_name.'|'.$event->artist_name)
            ->map(static function (Collection $group): array {
                /** @var SpotifyListeningEvent $first */
                $first = $group->first();

                return [
                    'name' => (string) $first->album_name,
                    'artist' => $first->artist_name,
                    'plays' => $group->count(),
                ];
            })
            ->sortByDesc('plays')
            ->take(10)
            ->values()
            ->all());
    }

    /**
     * @param  Collection<int, SpotifyListeningEvent>  $events
     * @return list<SpotifyRepeatLoopItem>
     */
    private function repeatLoops(Collection $events): array
    {
        return array_values($events
            ->filter(static fn (SpotifyListeningEvent $event): bool => $event->track_name !== null)
            ->groupBy(static fn (SpotifyListeningEvent $event): string => (string) $event->track_name)
            ->filter(static fn (Collection $group): bool => $group->count() > 1)
            ->map(static function (Collection $group, string $name): array {
                return [
                    'kind' => 'track',
                    'name' => $name,
                    'plays' => $group->count(),
                ];
            })
            ->sortByDesc('plays')
            ->take(10)
            ->values()
            ->all());
    }

    /**
     * @param  Collection<int, SpotifyListeningEvent>  $events
     * @return list<SpotifySkipHeavyItem>
     */
    private function skipHeavyTracks(Collection $events): array
    {
        return array_values($events
            ->filter(static fn (SpotifyListeningEvent $event): bool => $event->track_name !== null)
            ->groupBy(static fn (SpotifyListeningEvent $event): string => $event->track_name.'|'.$event->artist_name)
            ->map(static function (Collection $group): array {
                /** @var SpotifyListeningEvent $first */
                $first = $group->first();
                $plays = $group->count();
                $skipped = $group->where('skipped', true)->count();

                return [
                    'name' => (string) $first->track_name,
                    'artist' => $first->artist_name,
                    'plays' => $plays,
                    'skipped' => $skipped,
                    'skip_rate' => $plays === 0 ? 0.0 : round($skipped / $plays, 2),
                ];
            })
            ->filter(static fn (array $item): bool => $item['skipped'] > 0)
            ->sortByDesc('skip_rate')
            ->take(10)
            ->values()
            ->all());
    }

    /**
     * @param  Collection<int, SpotifyListeningEvent>  $events
     * @return array<string, int>
     */
    private function breakdown(Collection $events, string $attribute): array
    {
        return $events
            ->pluck($attribute)
            ->filter(static fn (mixed $name): bool => is_string($name) && $name !== '')
            ->countBy()
            ->sortDesc()
            ->all();
    }

    /**
     * @param  list<int>  $sourceSetIds
     */
    private function recordArtifact(Run $run, string $path, int $sourceRunId, array $sourceSetIds, int $matchedCount): void
    {
        $metadata = [
            'source_run_id' => $sourceRunId,
            'source_set_ids' => $sourceSetIds,
            'matched_count' => $matchedCount,
        ];

        $artifact = $this->artifactRecorder->record(new RecordArtifactData(
            runId: $run->id,
            artifactKind: 'spotify-listening-window',
            locator: $path,
            classification: 'review',
            metadata: $metadata,
        ));

        $artifact->forceFill(['metadata' => $metadata])->save();
    }

    /**
     * @param  Collection<int, SpotifyListeningEvent>  $events
     */
    private function writeProvenance(Run $run, string $path, Collection $events): void
    {
        $run->provenanceLinks()
            ->where('output_target', 'like', $path.'#events.%')
            ->delete();

        foreach ($events->values() as $index => $event) {
            $this->provenanceWriter->link(new WriteProvenanceLinkData(
                runId: $run->id,
                outputTarget: $path.'#events.'.$index,
                claimKey: 'spotify-listening-window-event',
                evidenceType: 'canonical-row',
                evidenceRef: 'spotify_listening_events:'.$event->id,
                metadata: [
                    'event_id' => $event->id,
                    'ended_at' => $event->ended_at?->toIso8601String(),
                ],
            ));
        }
    }
}
