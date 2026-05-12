<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Actions\Import\Support\SourcePageHandoffSupport;
use App\Data\Import\WikiCompilationHandoffData;
use App\Models\SpotifyListeningEvent;
use App\Models\SpotifyListeningEventObservation;
use InvalidArgumentException;

class BuildSpotifySourcePageHandoffAction
{
    private const array CANONICAL_TABLES = [
        'spotify_source_sets',
        'spotify_listening_events',
        'spotify_listening_event_observations',
    ];

    public function __construct(
        private readonly SourcePageHandoffSupport $sourcePageHandoffSupport,
    ) {}

    public function __invoke(int $runId): WikiCompilationHandoffData
    {
        $boundary = $this->sourcePageHandoffSupport->resolveRunBoundary(
            runId: $runId,
            operation: 'spotify-import',
            errorMessage: 'Run does not describe a successful Spotify import.',
        );
        $run = $boundary['run'];
        $sourceLocator = $boundary['source_locator'];
        $scopeSnapshot = $boundary['scope_snapshot'];
        $sourceSetIds = $this->sourcePageHandoffSupport->resolveSourceSetIds('spotify_source_sets', $sourceLocator);

        if ($sourceSetIds === []) {
            throw new InvalidArgumentException('No canonical Spotify rows were found for the requested run.');
        }

        $eventIds = SpotifyListeningEventObservation::query()
            ->whereIn('spotify_source_set_id', $sourceSetIds)
            ->pluck('spotify_listening_event_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $eventQuery = SpotifyListeningEvent::query()->whereIn('id', $eventIds);
        $firstEndedAt = (clone $eventQuery)->orderBy('ended_at')->first()?->ended_at;
        $lastEndedAt = (clone $eventQuery)->orderByDesc('ended_at')->first()?->ended_at;
        $eventKindCounts = (clone $eventQuery)
            ->selectRaw('event_kind, count(*) as aggregate')
            ->groupBy('event_kind')
            ->get()
            ->mapWithKeys(static fn (SpotifyListeningEvent $event): array => [
                $event->event_kind => (int) $event->getAttribute('aggregate'),
            ])
            ->all();

        return new WikiCompilationHandoffData(
            sourceType: 'spotify',
            handoffType: 'source-pages',
            owningRunId: $run->id,
            canonicalScope: [
                'source_locator' => $this->sourcePageHandoffSupport->normalizePath($sourceLocator),
                'accepted_root_paths' => $this->sourcePageHandoffSupport->normalizePaths(
                    $scopeSnapshot['accepted_root_paths'] ?? [],
                ),
                'tables' => self::CANONICAL_TABLES,
                'source_set_ids' => $sourceSetIds,
                'handoff_scope' => [
                    'source_set_ids' => $sourceSetIds,
                ],
                'row_counts' => [
                    'source_sets' => count($sourceSetIds),
                    'events' => count($eventIds),
                ],
                'first_ended_at' => $firstEndedAt?->toIso8601String(),
                'last_ended_at' => $lastEndedAt?->toIso8601String(),
                'event_kind_counts' => $eventKindCounts,
            ],
        );
    }
}
