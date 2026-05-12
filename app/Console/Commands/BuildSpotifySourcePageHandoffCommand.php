<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Import\BuildSpotifySourcePageHandoffAction;
use App\Console\Commands\Concerns\InteractsWithSourcePageHandoffConsole;
use Illuminate\Console\Command;

class BuildSpotifySourcePageHandoffCommand extends Command
{
    use InteractsWithSourcePageHandoffConsole;

    protected $signature = 'handoff:spotify-source-pages
        {--run-id= : Explicit successful Spotify import run id to build from}';

    protected $description = 'Build the compile-facing Spotify source-page handoff from canonical rows.';

    public function __construct(
        private readonly BuildSpotifySourcePageHandoffAction $buildSpotifySourcePageHandoffAction,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $runId = $this->resolveRequestedOrLatestRunId(
            operation: 'spotify-import',
            errorMessage: 'No successful Spotify import run is available for handoff.',
        );

        $handoff = ($this->buildSpotifySourcePageHandoffAction)($runId);

        $rowCounts = $handoff->canonicalScope['row_counts'] ?? [];
        $sourceLocator = $handoff->canonicalScope['source_locator'] ?? '';
        $eventKindCounts = $handoff->canonicalScope['event_kind_counts'] ?? [];

        $this->info('Building Spotify source-page handoff');
        $this->line("Using run id: {$runId}");

        if (is_string($sourceLocator) && $sourceLocator !== '') {
            $this->line("Source locator: {$sourceLocator}");
        }

        $this->line('Source set count: '.($rowCounts['source_sets'] ?? 0));
        $this->line('Event count: '.($rowCounts['events'] ?? 0));

        if (is_array($eventKindCounts)) {
            foreach ($eventKindCounts as $eventKind => $count) {
                $this->line("{$eventKind} events: {$count}");
            }
        }

        $this->info('Handoff ready');

        return self::SUCCESS;
    }
}
