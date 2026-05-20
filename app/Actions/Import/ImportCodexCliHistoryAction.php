<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Actions\Import\Support\ImportArtifactWriter;
use App\Actions\Import\Support\ImportRunExecutor;
use App\Actions\Import\Support\SourceObservationStore;
use App\Data\Import\CodexImportResultData;
use App\Data\Intake\ImporterDispatchData;
use App\Models\CodexPromptHistoryEntry;
use App\Models\CodexSessionManifest;
use App\Models\CodexThread;
use App\Models\Run;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

class ImportCodexCliHistoryAction
{
    private const array INCLUDED_PATHS = ['state_5.sqlite', 'history.jsonl', 'sessions/**/*.jsonl'];

    private const array EXCLUDED_PATHS = ['logs_2.sqlite', 'log/', 'auth.json', 'cache/', 'images/', 'shell-snapshots/'];

    public function __construct(
        private readonly ImportRunExecutor $importRunExecutor,
        private readonly ImportArtifactWriter $importArtifactWriter,
        private readonly SourceObservationStore $sourceObservationStore,
    ) {}

    public function __invoke(ImporterDispatchData $dispatchPayload, ?callable $progress = null): CodexImportResultData
    {
        $execution = $this->importRunExecutor->execute(
            dispatchPayload: $dispatchPayload,
            operation: 'codex-import',
            import: fn (Run $run): array => DB::transaction(fn (): array => $this->importRoot($dispatchPayload, $progress)),
            writeArtifacts: function (Run $run, array $summary) use ($dispatchPayload): void {
                $this->importArtifactWriter->write(
                    $run,
                    $dispatchPayload,
                    'codex',
                    'codex-import-summary',
                    $summary,
                );
            },
        );

        /** @var array{run:Run, summary:array{source_root:string, source_set_id:int, threads:int, prompt_entries:int, session_manifests:int}} $execution */
        return new CodexImportResultData($execution['run'], $execution['summary']);
    }

    /**
     * @return array{source_root:string, source_set_id:int, threads:int, prompt_entries:int, session_manifests:int}
     */
    private function importRoot(ImporterDispatchData $dispatchPayload, ?callable $progress): array
    {
        $root = rtrim($dispatchPayload->sourceLocator, DIRECTORY_SEPARATOR);
        $statePath = $root.'/state_5.sqlite';

        if (! is_file($statePath)) {
            throw new InvalidArgumentException('Codex state database is required: state_5.sqlite');
        }

        $sourceSetId = $this->resolveSourceSetId($dispatchPayload);
        $threads = $this->importThreads($sourceSetId, $statePath, $root);
        $promptEntries = $this->importPromptHistory($sourceSetId, $root.'/history.jsonl');
        $sessionManifests = $this->importSessionManifests($sourceSetId, $root);

        if ($progress !== null) {
            $progress('import_completed', [
                'threads' => $threads,
                'prompt_entries' => $promptEntries,
                'session_manifests' => $sessionManifests,
            ]);
        }

        return [
            'source_root' => $root,
            'source_set_id' => $sourceSetId,
            'threads' => $threads,
            'prompt_entries' => $promptEntries,
            'session_manifests' => $sessionManifests,
        ];
    }

    private function resolveSourceSetId(ImporterDispatchData $dispatchPayload): int
    {
        $sourceKey = sha1($dispatchPayload->accessMode.'|'.$dispatchPayload->sourceLocator.'|codex-v1');

        return $this->sourceObservationStore->upsertAndReturnId(
            table: 'codex_source_sets',
            unique: ['source_key' => $sourceKey],
            values: [
                'source_locator' => $dispatchPayload->sourceLocator,
                'access_mode' => $dispatchPayload->accessMode,
                'is_sensitive' => true,
                'included_paths' => json_encode(self::INCLUDED_PATHS, JSON_THROW_ON_ERROR),
                'excluded_paths' => json_encode(self::EXCLUDED_PATHS, JSON_THROW_ON_ERROR),
            ],
        );
    }

    private function importThreads(int $sourceSetId, string $statePath, string $root): int
    {
        $pdo = new PDO('sqlite:'.$statePath);
        $statement = $pdo->query('SELECT * FROM threads ORDER BY created_at, id');
        if ($statement === false) {
            throw new RuntimeException('Unable to read Codex threads table.');
        }

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $count = 0;

        foreach ($rows as $row) {
            $thread = CodexThread::query()->updateOrCreate(
                ['thread_id' => $this->stringValue($row['id'] ?? null) ?? ''],
                [
                    'session_path' => $this->relativeSessionPath($root, $this->stringValue($row['rollout_path'] ?? null)),
                    'cwd' => $this->stringValue($row['cwd'] ?? null),
                    'title' => $this->stringValue($row['title'] ?? null),
                    'thread_created_at' => $this->timestampValue($row['created_at_ms'] ?? null) ?? $this->timestampValue($row['created_at'] ?? null),
                    'thread_updated_at' => $this->timestampValue($row['updated_at_ms'] ?? null) ?? $this->timestampValue($row['updated_at'] ?? null),
                    'source' => $this->stringValue($row['source'] ?? null),
                    'model_provider' => $this->stringValue($row['model_provider'] ?? null),
                    'model' => $this->stringValue($row['model'] ?? null),
                    'cli_version' => $this->stringValue($row['cli_version'] ?? null),
                    'sandbox_policy' => $this->stringValue($row['sandbox_policy'] ?? null),
                    'approval_mode' => $this->stringValue($row['approval_mode'] ?? null),
                    'tokens_used' => (int) ($row['tokens_used'] ?? 0),
                    'has_user_event' => (bool) ($row['has_user_event'] ?? false),
                    'archived' => (bool) ($row['archived'] ?? false),
                    'archived_at' => $this->timestampValue($row['archived_at'] ?? null),
                    'git_sha' => $this->stringValue($row['git_sha'] ?? null),
                    'git_branch' => $this->stringValue($row['git_branch'] ?? null),
                    'git_origin_url' => $this->stringValue($row['git_origin_url'] ?? null),
                    'agent_nickname' => $this->stringValue($row['agent_nickname'] ?? null),
                    'agent_role' => $this->stringValue($row['agent_role'] ?? null),
                    'memory_mode' => $this->stringValue($row['memory_mode'] ?? null),
                    'reasoning_effort' => $this->stringValue($row['reasoning_effort'] ?? null),
                    'agent_path' => $this->stringValue($row['agent_path'] ?? null),
                    'first_user_message' => $this->stringValue($row['first_user_message'] ?? null),
                    'preview' => $this->stringValue($row['preview'] ?? null),
                    'metadata' => [
                        'sensitive' => true,
                        'thread_source' => $this->stringValue($row['thread_source'] ?? null),
                    ],
                ],
            );

            $this->sourceObservationStore->record('codex_thread_observations', [
                'codex_source_set_id' => $sourceSetId,
                'codex_thread_id' => $thread->id,
            ]);
            $count++;
        }

        return $count;
    }

    private function importPromptHistory(int $sourceSetId, string $path): int
    {
        if (! is_file($path)) {
            return 0;
        }

        $count = 0;
        foreach ($this->readJsonLines($path) as $lineNumber => $entry) {
            $prompt = $this->stringValue($entry['text'] ?? $entry['prompt'] ?? null);
            if ($prompt === null) {
                continue;
            }
            if ($prompt === '') {
                continue;
            }

            $row = CodexPromptHistoryEntry::query()->updateOrCreate(
                ['entry_key' => sha1('history.jsonl|'.$lineNumber.'|'.$prompt)],
                [
                    'thread_id' => $this->stringValue($entry['session_id'] ?? $entry['thread_id'] ?? null),
                    'cwd' => $this->stringValue($entry['cwd'] ?? null),
                    'prompted_at' => $this->timestampValue($entry['ts'] ?? $entry['timestamp'] ?? null),
                    'prompt' => $prompt,
                    'raw_entry' => $entry,
                ],
            );
            $this->sourceObservationStore->record('codex_prompt_history_observations', [
                'codex_source_set_id' => $sourceSetId,
                'codex_prompt_history_entry_id' => $row->id,
            ]);
            $count++;
        }

        return $count;
    }

    private function importSessionManifests(int $sourceSetId, string $root): int
    {
        $sessionsRoot = $root.'/sessions';
        if (! is_dir($sessionsRoot)) {
            return 0;
        }

        $count = 0;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sessionsRoot));
        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo) {
                continue;
            }
            if (! $file->isFile()) {
                continue;
            }
            if ($file->getExtension() !== 'jsonl') {
                continue;
            }
            $relativePath = ltrim(str_replace($root, '', $file->getPathname()), DIRECTORY_SEPARATOR);
            $eventTypeCounts = [];
            $lineCount = 0;
            foreach ($this->readJsonLines($file->getPathname()) as $event) {
                $lineCount++;
                $type = $this->stringValue($event['type'] ?? $event['event_type'] ?? null) ?? 'unknown';
                $eventTypeCounts[$type] = ($eventTypeCounts[$type] ?? 0) + 1;
            }

            $row = CodexSessionManifest::query()->updateOrCreate(
                ['session_key' => sha1($relativePath)],
                [
                    'thread_id' => pathinfo($file->getFilename(), PATHINFO_FILENAME),
                    'session_path' => $relativePath,
                    'content_sha256' => hash_file('sha256', $file->getPathname()),
                    'line_count' => $lineCount,
                    'event_type_counts' => $eventTypeCounts,
                    'file_modified_at' => CarbonImmutable::createFromTimestamp($file->getMTime()),
                    'metadata' => ['sensitive' => true],
                ],
            );
            $this->sourceObservationStore->record('codex_session_manifest_observations', [
                'codex_source_set_id' => $sourceSetId,
                'codex_session_manifest_id' => $row->id,
            ]);
            $count++;
        }

        return $count;
    }

    /**
     * @return iterable<int, array<string, mixed>>
     */
    private function readJsonLines(string $path): iterable
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return;
        }

        $lineNumber = 0;
        while (($line = fgets($handle)) !== false) {
            $lineNumber++;
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $payload = json_decode($line, true);
            if (! is_array($payload)) {
                fclose($handle);
                throw new InvalidArgumentException(sprintf(
                    'Malformed Codex JSONL in %s on line %d',
                    basename($path),
                    $lineNumber,
                ));
            }

            yield $lineNumber => $payload;
        }

        fclose($handle);
    }

    private function relativeSessionPath(string $root, ?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        if (str_starts_with($path, $root)) {
            return ltrim(substr($path, strlen($root)), DIRECTORY_SEPARATOR);
        }

        return $path;
    }

    private function stringValue(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function timestampValue(mixed $value): ?CarbonImmutable
    {
        if (! is_numeric($value) || (int) $value === 0) {
            return null;
        }

        $timestamp = (int) $value;
        if ($timestamp > 10_000_000_000) {
            $timestamp = (int) floor($timestamp / 1000);
        }

        return CarbonImmutable::createFromTimestamp($timestamp);
    }
}
