<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Actions\Import\Support\SourcePageHandoffSupport;
use App\Data\Import\WikiCompilationHandoffData;
use App\Models\ClaudePromptHistoryObservation;
use App\Models\ClaudeSavedPlanObservation;
use App\Models\ClaudeTranscriptEventObservation;
use App\Models\ClaudeTranscriptObservation;
use InvalidArgumentException;

class BuildClaudeSourcePageHandoffAction
{
    private const array CANONICAL_TABLES = [
        'claude_source_sets',
        'claude_prompt_history_entries',
        'claude_transcripts',
        'claude_transcript_events',
        'claude_saved_plans',
        'claude_prompt_history_observations',
        'claude_transcript_observations',
        'claude_transcript_event_observations',
        'claude_saved_plan_observations',
    ];

    public function __construct(
        private readonly SourcePageHandoffSupport $sourcePageHandoffSupport,
    ) {}

    public function __invoke(int $runId): WikiCompilationHandoffData
    {
        $boundary = $this->sourcePageHandoffSupport->resolveRunBoundary(
            runId: $runId,
            operation: 'claude-import',
            errorMessage: 'Run does not describe a successful Claude import.',
        );

        $sourceSetIds = $this->sourcePageHandoffSupport->resolveSourceSetIds('claude_source_sets', $boundary['source_locator']);
        if ($sourceSetIds === []) {
            throw new InvalidArgumentException('No canonical Claude rows were found for the requested run.');
        }

        $promptIds = ClaudePromptHistoryObservation::query()->whereIn('claude_source_set_id', $sourceSetIds)->pluck('claude_prompt_history_entry_id')->all();
        $transcriptIds = ClaudeTranscriptObservation::query()->whereIn('claude_source_set_id', $sourceSetIds)->pluck('claude_transcript_id')->all();
        $eventIds = ClaudeTranscriptEventObservation::query()->whereIn('claude_source_set_id', $sourceSetIds)->pluck('claude_transcript_event_id')->all();
        $planIds = ClaudeSavedPlanObservation::query()->whereIn('claude_source_set_id', $sourceSetIds)->pluck('claude_saved_plan_id')->all();

        return new WikiCompilationHandoffData(
            sourceType: 'claude',
            handoffType: 'source-pages',
            owningRunId: $boundary['run']->id,
            canonicalScope: [
                'source_locator' => $this->sourcePageHandoffSupport->normalizePath($boundary['source_locator']),
                'accepted_root_paths' => $this->sourcePageHandoffSupport->normalizePaths($boundary['scope_snapshot']['accepted_root_paths'] ?? [$boundary['source_locator']]),
                'tables' => self::CANONICAL_TABLES,
                'source_set_ids' => $sourceSetIds,
                'handoff_scope' => [
                    'source_set_ids' => $sourceSetIds,
                    'selection_mode' => 'canonical-broad',
                    'biography_filter_required' => true,
                ],
                'row_counts' => [
                    'prompt_entries' => count(array_unique($promptIds)),
                    'transcripts' => count(array_unique($transcriptIds)),
                    'events' => count(array_unique($eventIds)),
                    'plans' => count(array_unique($planIds)),
                ],
            ],
        );
    }
}
