<?php

declare(strict_types=1);

use App\Actions\Import\BuildCodexSourcePageHandoffAction;
use App\Actions\Import\ImportCodexCliHistoryAction;
use App\Actions\Intake\RecordIntakeAction;
use App\Data\Import\CodexImportResultData;
use App\Data\Intake\RecordIntakeData;
use App\Data\Intake\RecordIntakeResultData;
use App\Models\CodexPromptHistoryEntry;
use App\Models\CodexSessionManifest;
use App\Models\CodexSourceSet;
use App\Models\CodexThread;
use App\Models\Run;
use App\Models\SearchDocument;
use App\Search\SearchIndexer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

final class CodexImportFakeSearchIndexer implements SearchIndexer
{
    public function flush(?string $sourceType = null): void {}

    public function import(?string $sourceType = null): void {}
}

beforeEach(function (): void {
    app()->instance(SearchIndexer::class, new CodexImportFakeSearchIndexer);
    File::deleteDirectory(base_path('data/imports/codex'));
    File::deleteDirectory(base_path('data/runs'));
    File::deleteDirectory(base_path('data/intake'));
});

it('imports bounded codex cli history as sensitive local evidence', function (): void {
    $root = createCodexRoot();

    $result = importCodexRoot($root);

    expect($result->run->status)->toBe(Run::STATUS_SUCCEEDED);
    expect(CodexSourceSet::query()->count())->toBe(1);
    expect(CodexThread::query()->count())->toBe(1);
    expect(CodexPromptHistoryEntry::query()->count())->toBe(2);
    expect(CodexSessionManifest::query()->count())->toBe(1);

    $thread = CodexThread::query()->firstOrFail();
    expect($thread->thread_id)->toBe('thread-1')
        ->and($thread->cwd)->toBe('/Users/odinn/Projects/odinns/norner')
        ->and($thread->title)->toBe('Import Codex history')
        ->and($thread->model_provider)->toBe('openai')
        ->and($thread->model)->toBe('gpt-5.3-codex')
        ->and($thread->sandbox_policy)->toBe('danger-full-access')
        ->and($thread->approval_mode)->toBe('never')
        ->and($thread->has_user_event)->toBeTrue();

    expect($thread->metadata)->toBeArray()
        ->and($thread->metadata['sensitive'] ?? null)->toBeTrue();

    $manifest = CodexSessionManifest::query()->firstOrFail();
    expect($manifest->session_path)->toEndWith('sessions/2026/05/18/thread-1.jsonl')
        ->and($manifest->line_count)->toBe(3)
        ->and($manifest->event_type_counts)->toEqual(['system' => 1, 'user' => 1, 'assistant' => 1])
        ->and($manifest->content_sha256)->toBeString()
        ->and($manifest->raw_transcript)->toBeNull();

    expect($result->summary)->toMatchArray([
        'threads' => 1,
        'prompt_entries' => 2,
        'session_manifests' => 1,
    ]);
});

it('reruns idempotently for the same codex root', function (): void {
    $root = createCodexRoot();
    $intake = recordCodexIntake($root);
    $importer = app(ImportCodexCliHistoryAction::class);

    $first = $importer($intake->dispatchPayload);
    $second = $importer($intake->dispatchPayload);

    expect($second->run->is($first->run))->toBeTrue();
    expect(CodexSourceSet::query()->count())->toBe(1);
    expect(CodexThread::query()->count())->toBe(1);
    expect(CodexPromptHistoryEntry::query()->count())->toBe(2);
    expect(CodexSessionManifest::query()->count())->toBe(1);
});

it('allows missing optional history and sessions when the state database exists', function (): void {
    $root = createCodexRoot(withHistory: false, withSessions: false);

    $result = importCodexRoot($root);

    expect($result->run->status)->toBe(Run::STATUS_SUCCEEDED);
    expect(CodexThread::query()->count())->toBe(1);
    expect(CodexPromptHistoryEntry::query()->count())->toBe(0);
    expect(CodexSessionManifest::query()->count())->toBe(0);
});

it('fails loudly when state database is missing', function (): void {
    $root = createCodexRoot(withState: false);

    importCodexRoot($root);
})->throws(InvalidArgumentException::class, 'Codex state database is required: state_5.sqlite');

it('reports malformed jsonl with file and line context', function (): void {
    $root = createCodexRoot(historyLines: [
        ['session_id' => 'thread-1', 'text' => 'valid'],
        '{not-json',
    ]);

    importCodexRoot($root);
})->throws(InvalidArgumentException::class, 'Malformed Codex JSONL in history.jsonl on line 2');

it('scopes source handoff through codex source observations', function (): void {
    $firstRoot = createCodexRoot(threadId: 'thread-1');
    $secondRoot = createCodexRoot(threadId: 'thread-2', title: 'Other Codex work');

    $first = importCodexRoot($firstRoot);
    importCodexRoot($secondRoot);

    $handoff = app(BuildCodexSourcePageHandoffAction::class)($first->run->id);

    expect($handoff->sourceType)->toBe('codex');
    $rowCounts = $handoff->canonicalScope['row_counts'] ?? [];
    expect($rowCounts['threads'] ?? null)->toBe(1);
    expect($rowCounts['prompt_entries'] ?? null)->toBe(2);
    expect($rowCounts['session_manifests'] ?? null)->toBe(1);
});

it('builds useful search records without flattening transcript payloads', function (): void {
    importCodexRoot(createCodexRoot());

    artisanCommand($this, 'search:rebuild', ['--source' => 'codex'])->assertSuccessful();

    $documents = SearchDocument::query()->where('source_type', 'codex')->orderBy('source_table')->get();

    expect($documents)->toHaveCount(3);
    expect($documents->pluck('source_table')->unique()->values()->all())->toEqualCanonicalizing([
        'codex_prompt_history_entries',
        'codex_threads',
    ]);
    expect($documents->pluck('body')->implode("\n"))->toContain('please import codex');
    expect($documents->pluck('body')->implode("\n"))->not->toContain('assistant transcript payload');
});

it('imports codex history from the cli', function (): void {
    $root = createCodexRoot();

    artisanCommand($this, 'import:codex', ['source' => $root])
        ->expectsOutputToContain('Recording intake for Codex source')
        ->expectsOutputToContain('Importing Codex CLI history')
        ->expectsOutputToContain('Imported 1 threads, 2 prompt entries, 1 session manifests')
        ->expectsOutputToContain('Import complete')
        ->assertSuccessful();

    expect(CodexThread::query()->count())->toBe(1);
    expect(CodexPromptHistoryEntry::query()->count())->toBe(2);
    expect(CodexSessionManifest::query()->count())->toBe(1);
});

it('does not expose codex token analytics in storage or search', function (): void {
    importCodexRoot(createCodexRoot());

    artisanCommand($this, 'search:rebuild', ['--source' => 'codex'])->assertSuccessful();

    expect(Schema::hasColumn('codex_threads', 'tokens_used'))->toBeFalse();
    expect(SearchDocument::query()
        ->where('source_type', 'codex')
        ->get()
        ->pluck('metadata')
        ->contains(fn (array $metadata): bool => array_key_exists('tokens_used', $metadata))
    )->toBeFalse();
});

function importCodexRoot(string $root): CodexImportResultData
{
    $intake = recordCodexIntake($root);

    return app(ImportCodexCliHistoryAction::class)($intake->dispatchPayload);
}

function recordCodexIntake(string $root): RecordIntakeResultData
{
    return app(RecordIntakeAction::class)(new RecordIntakeData(
        sourceType: 'codex',
        accessMode: 'local-path',
        sourceLocator: $root,
        scopeSnapshot: [
            'accepted_root_paths' => [$root],
            'v1_files' => ['state_5.sqlite', 'history.jsonl', 'sessions/**/*.jsonl'],
            'sensitive' => true,
        ],
        importerOptions: [],
    ));
}

/**
 * @param  list<array<string, mixed>|string>|null  $historyLines
 */
function createCodexRoot(
    bool $withState = true,
    bool $withHistory = true,
    bool $withSessions = true,
    ?array $historyLines = null,
    string $threadId = 'thread-1',
    string $title = 'Import Codex history',
): string {
    $root = storage_path('framework/testing/codex-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists($root);

    if ($withState) {
        createCodexStateDatabase($root.'/state_5.sqlite', $threadId, $title);
    }

    if ($withHistory) {
        $lines = $historyLines ?? [
            ['session_id' => $threadId, 'cwd' => '/Users/odinn/Projects/odinns/norner', 'text' => 'please import codex', 'ts' => 1_779_031_200],
            ['session_id' => $threadId, 'cwd' => '/Users/odinn/Projects/odinns/norner', 'text' => 'status?', 'ts' => 1_779_031_260],
        ];
        writeCodexJsonl($root.'/history.jsonl', $lines);
    }

    if ($withSessions) {
        File::ensureDirectoryExists($root.'/sessions/2026/05/18');
        writeCodexJsonl($root.'/sessions/2026/05/18/'.$threadId.'.jsonl', [
            ['type' => 'system', 'payload' => ['cwd' => '/Users/odinn/Projects/odinns/norner']],
            ['type' => 'user', 'message' => ['content' => 'please import codex']],
            ['type' => 'assistant', 'message' => ['content' => 'assistant transcript payload']],
        ]);
    }

    File::ensureDirectoryExists($root.'/log');
    File::put($root.'/log/ignored.log', 'runtime noise');
    File::put($root.'/auth.json', '{"secret":"ignored"}');

    return $root;
}

function createCodexStateDatabase(string $path, string $threadId, string $title): void
{
    $pdo = new PDO('sqlite:'.$path);
    $pdo->exec('CREATE TABLE threads (
        id TEXT PRIMARY KEY,
        rollout_path TEXT NOT NULL,
        created_at INTEGER NOT NULL,
        updated_at INTEGER NOT NULL,
        source TEXT NOT NULL,
        model_provider TEXT NOT NULL,
        cwd TEXT NOT NULL,
        title TEXT NOT NULL,
        sandbox_policy TEXT NOT NULL,
        approval_mode TEXT NOT NULL,
        has_user_event INTEGER NOT NULL DEFAULT 0,
        archived INTEGER NOT NULL DEFAULT 0,
        archived_at INTEGER,
        git_sha TEXT,
        git_branch TEXT,
        git_origin_url TEXT,
        cli_version TEXT NOT NULL DEFAULT "",
        first_user_message TEXT NOT NULL DEFAULT "",
        agent_nickname TEXT,
        agent_role TEXT,
        memory_mode TEXT NOT NULL DEFAULT "enabled",
        model TEXT,
        reasoning_effort TEXT,
        agent_path TEXT,
        created_at_ms INTEGER,
        updated_at_ms INTEGER,
        thread_source TEXT,
        preview TEXT NOT NULL DEFAULT ""
    )');

    $statement = $pdo->prepare('INSERT INTO threads (
        id, rollout_path, created_at, updated_at, source, model_provider, cwd, title,
        sandbox_policy, approval_mode, has_user_event, archived, git_sha,
        git_branch, git_origin_url, cli_version, first_user_message, agent_nickname,
        agent_role, memory_mode, model, reasoning_effort, agent_path, created_at_ms,
        updated_at_ms, thread_source, preview
    ) VALUES (
        :id, :rollout_path, 1779031200, 1779031500, "codex-cli", "openai", "/Users/odinn/Projects/odinns/norner", :title,
        "danger-full-access", "never", 1, 0, "abc123",
        "main", "git@example.com:norner.git", "0.42.0", "please import codex", "Ash",
        "worker", "enabled", "gpt-5.3-codex", "medium", "/tmp/agent", 1779031200000,
        1779031500000, "cli", "preview text"
    )');
    $statement->execute([
        'id' => $threadId,
        'rollout_path' => 'sessions/2026/05/18/'.$threadId.'.jsonl',
        'title' => $title,
    ]);
}

/**
 * @param  list<array<string, mixed>|string>  $lines
 */
function writeCodexJsonl(string $path, array $lines): void
{
    File::put($path, collect($lines)->map(
        static fn (array|string $line): string => is_string($line) ? $line : json_encode($line, JSON_THROW_ON_ERROR),
    )->implode("\n")."\n");
}
