<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Import\ImportCodexCliHistoryAction;
use App\Actions\Intake\RecordIntakeAction;
use App\Console\Commands\Concerns\InteractsWithImportConsole;
use Illuminate\Console\Command;

class ImportCodexCommand extends Command
{
    use InteractsWithImportConsole;

    protected $signature = 'import:codex
        {source : Path to a Codex CLI data directory, usually ~/.codex}';

    protected $description = 'Import bounded Codex CLI thread metadata, prompt history, and transcript manifests.';

    public function __construct(
        private readonly RecordIntakeAction $recordIntakeAction,
        private readonly ImportCodexCliHistoryAction $importCodexCliHistoryAction,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $source = $this->sourceArgument();
        $accessMode = $this->resolveFilesystemAccessMode($source);

        $this->info("Recording intake for Codex source: {$source}");
        $intakeResult = $this->recordImportIntake(
            recordIntakeAction: $this->recordIntakeAction,
            sourceType: 'codex',
            accessMode: $accessMode,
            sourceLocator: $source,
            scopeSnapshot: [
                'accepted_root_paths' => [$source],
                'v1_files' => ['state_5.sqlite', 'history.jsonl', 'sessions/**/*.jsonl'],
                'excluded_paths' => ['logs_2.sqlite', 'log/', 'auth.json', 'cache/', 'images/', 'shell-snapshots/'],
                'sensitive' => true,
            ],
        );

        $this->printIntakeSummary($intakeResult->intakeRecord->id, $intakeResult->reviewManifestPath);
        $this->info('Importing Codex CLI history');

        $importResult = ($this->importCodexCliHistoryAction)(
            $intakeResult->dispatchPayload,
            function (string $event, array $payload): void {
                if ($event !== 'import_completed') {
                    return;
                }

                $this->line(sprintf(
                    'Imported %d threads, %d prompt entries, %d session manifests',
                    $payload['threads'] ?? 0,
                    $payload['prompt_entries'] ?? 0,
                    $payload['session_manifests'] ?? 0,
                ));
            },
        );

        $this->printImportCompletion(
            runId: $importResult->run->id,
            runStatus: $importResult->run->status,
            summary: $importResult->summary,
            labels: [
                'source_root' => 'Source root',
                'threads' => 'Imported threads',
                'prompt_entries' => 'Imported prompt entries',
                'session_manifests' => 'Imported session manifests',
            ],
        );

        return self::SUCCESS;
    }
}
