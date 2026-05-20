<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Actions\Import\Support\ImportArtifactWriter;
use App\Actions\Import\Support\ImportRunExecutor;
use App\Actions\Import\Support\SourceObservationStore;
use App\Data\Import\ClaudeImportResultData;
use App\Data\Intake\ImporterDispatchData;
use App\Models\ClaudePromptHistoryEntry;
use App\Models\ClaudeSavedPlan;
use App\Models\ClaudeTranscript;
use App\Models\ClaudeTranscriptEvent;
use App\Models\Run;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class ImportClaudeCliHistoryAction
{
    private const array INCLUDED_PATHS = ['history.jsonl', 'projects/**/*.jsonl', 'plans/*.md'];

    private const array EXCLUDED_PATHS = [
        'plugins/',
        'file-history/',
        'cache/',
        'debug/',
        'paste-cache/',
        'settings.json',
        'auth.json',
        'ide/',
        'telemetry/',
        'shell-snapshots/',
        'tasks/',
    ];

    public function __construct(
        private readonly ImportRunExecutor $importRunExecutor,
        private readonly ImportArtifactWriter $importArtifactWriter,
        private readonly SourceObservationStore $sourceObservationStore,
    ) {}

    public function __invoke(ImporterDispatchData $dispatchPayload, ?callable $progress = null): ClaudeImportResultData
    {
        $execution = $this->importRunExecutor->execute(
            dispatchPayload: $dispatchPayload,
            operation: 'claude-import',
            import: fn (Run $run): array => DB::transaction(fn (): array => $this->importRoot($dispatchPayload, $progress)),
            writeArtifacts: function (Run $run, array $summary) use ($dispatchPayload): void {
                $this->importArtifactWriter->write(
                    $run,
                    $dispatchPayload,
                    'claude',
                    'claude-import-summary',
                    $summary,
                );
            },
        );

        /** @var array{run:Run, summary:array{source_root:string, source_set_id:int, files:int, prompt_entries:int, transcripts:int, events:int, user_events:int, assistant_events:int, sidechain_events:int, plans:int, event_type_counts:array<string, int>}} $execution */
        return new ClaudeImportResultData($execution['run'], $execution['summary']);
    }

    /**
     * @return array{source_root:string, source_set_id:int, files:int, prompt_entries:int, transcripts:int, events:int, user_events:int, assistant_events:int, sidechain_events:int, plans:int, event_type_counts:array<string, int>}
     */
    private function importRoot(ImporterDispatchData $dispatchPayload, ?callable $progress): array
    {
        $root = rtrim($dispatchPayload->sourceLocator, DIRECTORY_SEPARATOR);
        $files = $this->v1Files($root);

        if ($files === []) {
            throw new InvalidArgumentException('Claude root does not contain history.jsonl, projects/*.jsonl, or plans/*.md');
        }

        $sourceSetId = $this->resolveSourceSetId($dispatchPayload);
        $summary = [
            'source_root' => $root,
            'source_set_id' => $sourceSetId,
            'files' => count($files),
            'prompt_entries' => $this->importPromptHistory($sourceSetId, $root),
            'transcripts' => 0,
            'events' => 0,
            'user_events' => 0,
            'assistant_events' => 0,
            'sidechain_events' => 0,
            'plans' => $this->importPlans($sourceSetId, $root),
            'event_type_counts' => [],
        ];

        foreach ($this->transcriptFiles($root) as $file) {
            $transcriptSummary = $this->importTranscript($sourceSetId, $root, $file);
            $summary['transcripts']++;
            $summary['events'] += $transcriptSummary['events'];
            $summary['user_events'] += $transcriptSummary['user_events'];
            $summary['assistant_events'] += $transcriptSummary['assistant_events'];
            $summary['sidechain_events'] += $transcriptSummary['sidechain_events'];

            foreach ($transcriptSummary['event_type_counts'] as $type => $count) {
                $summary['event_type_counts'][$type] = ($summary['event_type_counts'][$type] ?? 0) + $count;
            }
        }

        if ($progress !== null) {
            $progress('import_completed', $summary);
        }

        return $summary;
    }

    private function resolveSourceSetId(ImporterDispatchData $dispatchPayload): int
    {
        $sourceKey = sha1($dispatchPayload->accessMode.'|'.$dispatchPayload->sourceLocator.'|claude-v1');

        return $this->sourceObservationStore->upsertAndReturnId(
            table: 'claude_source_sets',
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

    private function importPromptHistory(int $sourceSetId, string $root): int
    {
        $path = $root.'/history.jsonl';
        if (! is_file($path)) {
            return 0;
        }

        $count = 0;
        foreach ($this->readJsonLines($root, $path) as $lineNumber => $entry) {
            $prompt = $this->stringValue($entry['prompt'] ?? $entry['display'] ?? $entry['text'] ?? null);
            if ($prompt === null) {
                continue;
            }

            $row = ClaudePromptHistoryEntry::query()->updateOrCreate(
                ['entry_key' => sha1('history.jsonl|'.$lineNumber.'|'.$prompt)],
                [
                    'session_id' => $this->stringValue($entry['sessionId'] ?? $entry['session_id'] ?? null),
                    'cwd' => $this->stringValue($entry['cwd'] ?? null),
                    'prompted_at' => $this->timestampValue($entry['timestamp'] ?? $entry['ts'] ?? null),
                    'prompt' => $prompt,
                    'raw_entry' => $entry,
                ],
            );
            $this->sourceObservationStore->record('claude_prompt_history_observations', [
                'claude_source_set_id' => $sourceSetId,
                'claude_prompt_history_entry_id' => $row->id,
            ]);
            $count++;
        }

        return $count;
    }

    /**
     * @return array{events:int, user_events:int, assistant_events:int, sidechain_events:int, event_type_counts:array<string, int>}
     */
    private function importTranscript(int $sourceSetId, string $root, SplFileInfo $file): array
    {
        $relativePath = $this->relativePath($root, $file->getPathname());
        $events = iterator_to_array($this->readJsonLines($root, $file->getPathname()), true);
        $stats = $this->transcriptStats($events);
        $transcriptType = str_contains($relativePath, '/subagents/') ? 'subagent' : 'session';
        $sessionId = $stats['session_id'] ?? pathinfo($file->getFilename(), PATHINFO_FILENAME);
        $projectPath = $this->decodeProjectPath($relativePath);
        $parent = $transcriptType === 'subagent' ? $this->resolveParentSession($sessionId, $relativePath) : null;

        $transcript = ClaudeTranscript::query()->updateOrCreate(
            ['transcript_key' => sha1($relativePath)],
            [
                'transcript_type' => $transcriptType,
                'parent_session_id' => $parent?->id,
                'session_id' => $sessionId,
                'transcript_path' => $relativePath,
                'project_path' => $stats['cwd'] ?? $projectPath,
                'cwd' => $stats['cwd'],
                'agent_id' => $stats['agent_id'] ?? ($transcriptType === 'subagent' ? pathinfo($file->getFilename(), PATHINFO_FILENAME) : null),
                'title' => $stats['first_user_text'] !== null ? mb_strimwidth($stats['first_user_text'], 0, 120, '') : null,
                'first_user_text' => $stats['first_user_text'],
                'event_count' => $stats['events'],
                'user_event_count' => $stats['user_events'],
                'assistant_event_count' => $stats['assistant_events'],
                'sidechain_event_count' => $stats['sidechain_events'],
                'event_type_counts' => $stats['event_type_counts'],
                'content_sha256' => hash_file('sha256', $file->getPathname()),
                'first_event_at' => $stats['first_event_at'],
                'last_event_at' => $stats['last_event_at'],
                'file_modified_at' => CarbonImmutable::createFromTimestamp($file->getMTime()),
                'metadata' => ['sensitive' => true],
            ],
        );

        $this->sourceObservationStore->record('claude_transcript_observations', [
            'claude_source_set_id' => $sourceSetId,
            'claude_transcript_id' => $transcript->id,
        ]);

        foreach ($events as $lineNumber => $event) {
            $this->importTranscriptEvent($sourceSetId, $transcript, $relativePath, $lineNumber, $event);
        }

        return [
            'events' => $stats['events'],
            'user_events' => $stats['user_events'],
            'assistant_events' => $stats['assistant_events'],
            'sidechain_events' => $stats['sidechain_events'],
            'event_type_counts' => $stats['event_type_counts'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $events
     * @return array{events:int, user_events:int, assistant_events:int, sidechain_events:int, event_type_counts:array<string, int>, session_id:string|null, cwd:string|null, agent_id:string|null, first_user_text:string|null, first_event_at:CarbonImmutable|null, last_event_at:CarbonImmutable|null}
     */
    private function transcriptStats(array $events): array
    {
        $stats = [
            'events' => 0,
            'user_events' => 0,
            'assistant_events' => 0,
            'sidechain_events' => 0,
            'event_type_counts' => [],
            'session_id' => null,
            'cwd' => null,
            'agent_id' => null,
            'first_user_text' => null,
            'first_event_at' => null,
            'last_event_at' => null,
        ];

        foreach ($events as $event) {
            $stats['events']++;
            $type = $this->stringValue($event['type'] ?? null) ?? 'unknown';
            $role = $this->role($event);
            $timestamp = $this->timestampValue($event['timestamp'] ?? null);
            $stats['event_type_counts'][$type] = ($stats['event_type_counts'][$type] ?? 0) + 1;
            $stats['session_id'] ??= $this->stringValue($event['sessionId'] ?? $event['session_id'] ?? null);
            $stats['cwd'] ??= $this->stringValue($event['cwd'] ?? null);
            $stats['agent_id'] ??= $this->stringValue($event['agentId'] ?? $event['agent_id'] ?? null);

            if ($role === 'user') {
                $stats['user_events']++;
                $stats['first_user_text'] ??= $this->messageText($event);
            }
            if ($role === 'assistant') {
                $stats['assistant_events']++;
            }
            if ((bool) ($event['isSidechain'] ?? $event['is_sidechain'] ?? false)) {
                $stats['sidechain_events']++;
            }
            if ($timestamp instanceof CarbonImmutable) {
                $stats['first_event_at'] ??= $timestamp;
                $stats['last_event_at'] = $timestamp;
            }
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function importTranscriptEvent(int $sourceSetId, ClaudeTranscript $transcript, string $relativePath, int $lineNumber, array $event): void
    {
        $role = $this->role($event);
        $text = $this->messageText($event);
        $row = ClaudeTranscriptEvent::query()->updateOrCreate(
            ['event_key' => sha1($relativePath.'|'.$lineNumber)],
            [
                'claude_transcript_id' => $transcript->id,
                'line_number' => $lineNumber,
                'event_type' => $this->stringValue($event['type'] ?? null),
                'role' => $role,
                'occurred_at' => $this->timestampValue($event['timestamp'] ?? null),
                'cwd' => $this->stringValue($event['cwd'] ?? null),
                'uuid' => $this->stringValue($event['uuid'] ?? null),
                'parent_uuid' => $this->stringValue($event['parentUuid'] ?? $event['parent_uuid'] ?? null),
                'is_sidechain' => (bool) ($event['isSidechain'] ?? $event['is_sidechain'] ?? false),
                'agent_id' => $this->stringValue($event['agentId'] ?? $event['agent_id'] ?? null) ?? $transcript->agent_id,
                'user_text' => $role === 'user' ? $text : null,
                'assistant_text' => $role === 'assistant' ? $text : null,
                'raw_event' => $event,
            ],
        );

        $this->sourceObservationStore->record('claude_transcript_event_observations', [
            'claude_source_set_id' => $sourceSetId,
            'claude_transcript_event_id' => $row->id,
        ]);
    }

    private function importPlans(int $sourceSetId, string $root): int
    {
        $plansRoot = $root.'/plans';
        if (! is_dir($plansRoot)) {
            return 0;
        }

        $count = 0;
        foreach (glob($plansRoot.'/*.md') ?: [] as $path) {
            $body = file_get_contents($path);
            if ($body === false) {
                continue;
            }

            $relativePath = $this->relativePath($root, $path);
            $plan = ClaudeSavedPlan::query()->updateOrCreate(
                ['plan_key' => sha1($relativePath)],
                [
                    'plan_path' => $relativePath,
                    'title' => $this->planTitle($body),
                    'body' => $body,
                    'content_sha256' => hash('sha256', $body),
                    'file_modified_at' => CarbonImmutable::createFromTimestamp(filemtime($path) ?: time()),
                ],
            );
            $this->sourceObservationStore->record('claude_saved_plan_observations', [
                'claude_source_set_id' => $sourceSetId,
                'claude_saved_plan_id' => $plan->id,
            ]);
            $count++;
        }

        return $count;
    }

    private function resolveParentSession(?string $sessionId, string $relativePath): ?ClaudeTranscript
    {
        $pathSessionId = preg_match('#/([^/]+)/subagents/#', $relativePath, $matches) === 1 ? $matches[1] : null;
        $id = $sessionId ?? $pathSessionId;

        if ($id === null) {
            return null;
        }

        return ClaudeTranscript::query()
            ->where('transcript_type', 'session')
            ->where('session_id', $id)
            ->first();
    }

    /**
     * @return list<string>
     */
    private function v1Files(string $root): array
    {
        $files = [];
        if (is_file($root.'/history.jsonl')) {
            $files[] = 'history.jsonl';
        }
        foreach ($this->transcriptFiles($root) as $file) {
            $files[] = $this->relativePath($root, $file->getPathname());
        }
        foreach (glob($root.'/plans/*.md') ?: [] as $path) {
            $files[] = $this->relativePath($root, $path);
        }

        return $files;
    }

    /**
     * @return iterable<SplFileInfo>
     */
    private function transcriptFiles(string $root): iterable
    {
        $projectsRoot = $root.'/projects';
        if (! is_dir($projectsRoot)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($projectsRoot));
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
            yield $file;
        }
    }

    /**
     * @return iterable<int, array<string, mixed>>
     */
    private function readJsonLines(string $root, string $path): iterable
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
                    'Malformed Claude JSONL in %s on line %d',
                    $this->relativePath($root, $path),
                    $lineNumber,
                ));
            }

            yield $lineNumber => $payload;
        }

        fclose($handle);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function role(array $event): ?string
    {
        $message = $event['message'] ?? null;

        return $this->stringValue(is_array($message) ? ($message['role'] ?? null) : null)
            ?? $this->stringValue($event['role'] ?? null)
            ?? $this->stringValue($event['type'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function messageText(array $event): ?string
    {
        $message = $event['message'] ?? null;
        $content = is_array($message) ? ($message['content'] ?? null) : ($event['content'] ?? null);

        if (is_string($content) && $content !== '') {
            return $content;
        }

        if (! is_array($content)) {
            return null;
        }

        $parts = [];
        foreach ($content as $part) {
            if (is_array($part) && is_string($part['text'] ?? null)) {
                $parts[] = $part['text'];
            }
        }

        return $parts === [] ? null : implode("\n", $parts);
    }

    private function planTitle(string $body): ?string
    {
        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            return trim(ltrim($line, '# '));
        }

        return null;
    }

    private function decodeProjectPath(string $relativePath): ?string
    {
        if (preg_match('#^projects/([^/]+)#', $relativePath, $matches) !== 1) {
            return null;
        }

        $encoded = $matches[1];
        if (! str_starts_with($encoded, '-')) {
            return $encoded;
        }

        return str_replace('-', '/', $encoded);
    }

    private function relativePath(string $root, string $path): string
    {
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
        if (is_string($value) && $value !== '') {
            return CarbonImmutable::parse($value);
        }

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
