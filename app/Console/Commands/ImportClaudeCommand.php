<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Import\ImportClaudeCliHistoryAction;
use App\Actions\Intake\RecordIntakeAction;
use App\Console\Commands\Concerns\InteractsWithImportConsole;
use Illuminate\Console\Command;

class ImportClaudeCommand extends Command
{
    use InteractsWithImportConsole;

    protected $signature = 'import:claude
        {source : Path to a Claude CLI data directory, usually ~/.claude}';

    protected $description = 'Import bounded Claude CLI prompt history, transcripts, subagents, and saved plans.';

    public function __construct(
        private readonly RecordIntakeAction $recordIntakeAction,
        private readonly ImportClaudeCliHistoryAction $importClaudeCliHistoryAction,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $source = $this->sourceArgument();
        $accessMode = $this->resolveFilesystemAccessMode($source);

        $this->info("Recording intake for Claude source: {$source}");
        $intakeResult = $this->recordImportIntake(
            recordIntakeAction: $this->recordIntakeAction,
            sourceType: 'claude',
            accessMode: $accessMode,
            sourceLocator: $source,
            scopeSnapshot: [
                'accepted_root_paths' => [$source],
                'v1_files' => ['history.jsonl', 'projects/**/*.jsonl', 'plans/*.md'],
                'excluded_paths' => ['plugins/', 'file-history/', 'cache/', 'debug/', 'paste-cache/', 'settings.json', 'auth.json', 'ide/', 'telemetry/', 'shell-snapshots/', 'tasks/'],
                'sensitive' => true,
            ],
        );

        $this->printIntakeSummary($intakeResult->intakeRecord->id, $intakeResult->reviewManifestPath);
        $this->info('Importing Claude CLI history');

        $importResult = ($this->importClaudeCliHistoryAction)(
            $intakeResult->dispatchPayload,
            function (string $event, array $payload): void {
                if ($event !== 'import_completed') {
                    return;
                }

                $this->line(sprintf(
                    'Imported %d prompt entries, %d transcripts, %d events, %d plans',
                    $payload['prompt_entries'] ?? 0,
                    $payload['transcripts'] ?? 0,
                    $payload['events'] ?? 0,
                    $payload['plans'] ?? 0,
                ));
            },
        );

        $this->printImportCompletion(
            runId: $importResult->run->id,
            runStatus: $importResult->run->status,
            summary: array_filter(
                $importResult->summary,
                static fn (mixed $value): bool => is_int($value) || is_string($value),
            ),
            labels: [
                'source_root' => 'Source root',
                'prompt_entries' => 'Imported prompt entries',
                'transcripts' => 'Imported transcripts',
                'events' => 'Imported events',
                'plans' => 'Imported plans',
            ],
        );

        return self::SUCCESS;
    }
}
