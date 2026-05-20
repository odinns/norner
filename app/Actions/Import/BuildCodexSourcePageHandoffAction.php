<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Actions\Import\Support\SourcePageHandoffSupport;
use App\Data\Import\WikiCompilationHandoffData;
use App\Models\CodexPromptHistoryObservation;
use App\Models\CodexSessionManifestObservation;
use App\Models\CodexThreadObservation;
use InvalidArgumentException;

class BuildCodexSourcePageHandoffAction
{
    private const array CANONICAL_TABLES = [
        'codex_source_sets',
        'codex_threads',
        'codex_prompt_history_entries',
        'codex_session_manifests',
        'codex_thread_observations',
        'codex_prompt_history_observations',
        'codex_session_manifest_observations',
    ];

    public function __construct(
        private readonly SourcePageHandoffSupport $sourcePageHandoffSupport,
    ) {}

    public function __invoke(int $runId): WikiCompilationHandoffData
    {
        $boundary = $this->sourcePageHandoffSupport->resolveRunBoundary(
            runId: $runId,
            operation: 'codex-import',
            errorMessage: 'Run does not describe a successful Codex import.',
        );

        $sourceSetIds = $this->sourcePageHandoffSupport->resolveSourceSetIds('codex_source_sets', $boundary['source_locator']);
        if ($sourceSetIds === []) {
            throw new InvalidArgumentException('No canonical Codex rows were found for the requested run.');
        }

        $threadIds = CodexThreadObservation::query()->whereIn('codex_source_set_id', $sourceSetIds)->pluck('codex_thread_id')->all();
        $promptIds = CodexPromptHistoryObservation::query()->whereIn('codex_source_set_id', $sourceSetIds)->pluck('codex_prompt_history_entry_id')->all();
        $sessionIds = CodexSessionManifestObservation::query()->whereIn('codex_source_set_id', $sourceSetIds)->pluck('codex_session_manifest_id')->all();

        return new WikiCompilationHandoffData(
            sourceType: 'codex',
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
                    'threads' => count(array_unique($threadIds)),
                    'prompt_entries' => count(array_unique($promptIds)),
                    'session_manifests' => count(array_unique($sessionIds)),
                ],
            ],
        );
    }
}
