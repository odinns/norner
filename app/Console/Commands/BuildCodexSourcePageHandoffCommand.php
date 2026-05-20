<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Import\BuildCodexSourcePageHandoffAction;
use App\Console\Commands\Concerns\InteractsWithSourcePageHandoffConsole;
use Illuminate\Console\Command;

class BuildCodexSourcePageHandoffCommand extends Command
{
    use InteractsWithSourcePageHandoffConsole;

    protected $signature = 'handoff:codex-source-pages
        {--run-id= : Explicit successful Codex import run id to build from}';

    protected $description = 'Build a source-page handoff scope for a Codex import run.';

    public function __construct(
        private readonly BuildCodexSourcePageHandoffAction $buildCodexSourcePageHandoffAction,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $runId = $this->resolveRequestedOrLatestRunId(
            operation: 'codex-import',
            errorMessage: 'No successful Codex import run is available for handoff.',
        );

        $handoff = ($this->buildCodexSourcePageHandoffAction)($runId);

        $rowCounts = $handoff->canonicalScope['row_counts'] ?? [];
        $sourceLocator = $handoff->canonicalScope['source_locator'] ?? '';

        $this->printHandoffSummary('Codex', $runId, $rowCounts, is_string($sourceLocator) ? $sourceLocator : null);

        return self::SUCCESS;
    }
}
