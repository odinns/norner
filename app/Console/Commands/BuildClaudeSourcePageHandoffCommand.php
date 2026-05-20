<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Import\BuildClaudeSourcePageHandoffAction;
use App\Console\Commands\Concerns\InteractsWithSourcePageHandoffConsole;
use Illuminate\Console\Command;

class BuildClaudeSourcePageHandoffCommand extends Command
{
    use InteractsWithSourcePageHandoffConsole;

    protected $signature = 'handoff:claude-source-pages
        {--run-id= : Explicit successful Claude import run id to build from}';

    protected $description = 'Build a source-page handoff scope for an imported Claude CLI source set.';

    public function __construct(
        private readonly BuildClaudeSourcePageHandoffAction $buildClaudeSourcePageHandoffAction,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $runId = $this->resolveRequestedOrLatestRunId(
            operation: 'claude-import',
            errorMessage: 'No successful Claude import run is available for handoff.',
        );

        $handoff = ($this->buildClaudeSourcePageHandoffAction)($runId);

        $rowCounts = $handoff->canonicalScope['row_counts'] ?? [];
        $sourceLocator = $handoff->canonicalScope['source_locator'] ?? '';

        $this->printHandoffSummary('Claude', $runId, $rowCounts, is_string($sourceLocator) ? $sourceLocator : null);

        return self::SUCCESS;
    }
}
