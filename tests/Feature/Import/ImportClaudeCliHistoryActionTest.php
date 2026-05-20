<?php

declare(strict_types=1);

use App\Actions\Import\BuildClaudeSourcePageHandoffAction;
use App\Actions\Import\ImportClaudeCliHistoryAction;
use App\Actions\Intake\RecordIntakeAction;
use App\Data\Import\ClaudeImportResultData;
use App\Data\Intake\RecordIntakeData;
use App\Data\Intake\RecordIntakeResultData;
use App\Models\ClaudePromptHistoryEntry;
use App\Models\ClaudeSavedPlan;
use App\Models\ClaudeSourceSet;
use App\Models\ClaudeTranscript;
use App\Models\ClaudeTranscriptEvent;
use App\Models\Run;
use App\Models\SearchDocument;
use App\Search\SearchIndexer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

final class ClaudeImportFakeSearchIndexer implements SearchIndexer
{
    public function flush(?string $sourceType = null): void {}

    public function import(?string $sourceType = null): void {}
}

beforeEach(function (): void {
    app()->instance(SearchIndexer::class, new ClaudeImportFakeSearchIndexer);
    File::deleteDirectory(base_path('data/imports/claude'));
    File::deleteDirectory(base_path('data/runs'));
    File::deleteDirectory(base_path('data/intake'));
});

it('imports bounded claude cli history as sensitive local evidence', function (): void {
    $root = createClaudeRoot();

    $result = importClaudeRoot($root);

    expect($result->run->status)->toBe(Run::STATUS_SUCCEEDED);
    expect(ClaudeSourceSet::query()->count())->toBe(1);
    expect(ClaudePromptHistoryEntry::query()->count())->toBe(2);
    expect(ClaudeTranscript::query()->count())->toBe(2);
    expect(ClaudeTranscriptEvent::query()->count())->toBe(5);
    expect(ClaudeSavedPlan::query()->count())->toBe(1);

    $main = ClaudeTranscript::query()->where('transcript_type', 'session')->firstOrFail();
    expect($main->session_id)->toBe('session-1')
        ->and($main->project_path)->toBe('/Users/odinn/Projects/odinns/norner')
        ->and($main->cwd)->toBe('/Users/odinn/Projects/odinns/norner')
        ->and($main->event_count)->toBe(3)
        ->and($main->user_event_count)->toBe(1)
        ->and($main->assistant_event_count)->toBe(1)
        ->and($main->sidechain_event_count)->toBe(0)
        ->and($main->first_user_text)->toBe('please import claude')
        ->and($main->title)->toBe('please import claude');

    $subagent = ClaudeTranscript::query()->where('transcript_type', 'subagent')->firstOrFail();
    expect($subagent->parent_session_id)->toBe($main->id)
        ->and($subagent->agent_id)->toBe('researcher')
        ->and($subagent->sidechain_event_count)->toBe(1);

    $event = ClaudeTranscriptEvent::query()->where('role', 'assistant')->firstOrFail();
    expect($event->assistant_text)->toBe('assistant transcript payload')
        ->and($event->raw_event)->toBeArray();

    $plan = ClaudeSavedPlan::query()->firstOrFail();
    expect($plan->title)->toBe('Claude Import Plan')
        ->and($plan->body)->toContain('Import saved plans with full text.');

    expect($result->summary)->toMatchArray([
        'prompt_entries' => 2,
        'transcripts' => 2,
        'events' => 5,
        'user_events' => 2,
        'assistant_events' => 2,
        'sidechain_events' => 1,
        'plans' => 1,
    ]);
});

it('reruns idempotently for the same claude root', function (): void {
    $root = createClaudeRoot();
    $intake = recordClaudeIntake($root);
    $importer = app(ImportClaudeCliHistoryAction::class);

    $first = $importer($intake->dispatchPayload);
    $second = $importer($intake->dispatchPayload);

    expect($second->run->is($first->run))->toBeTrue();
    expect(ClaudeSourceSet::query()->count())->toBe(1);
    expect(ClaudePromptHistoryEntry::query()->count())->toBe(2);
    expect(ClaudeTranscript::query()->count())->toBe(2);
    expect(ClaudeTranscriptEvent::query()->count())->toBe(5);
    expect(ClaudeSavedPlan::query()->count())->toBe(1);
});

it('allows missing optional sources when at least one claude v1 source exists', function (): void {
    $root = createClaudeRoot(withHistory: false, withProjects: false);

    $result = importClaudeRoot($root);

    expect($result->run->status)->toBe(Run::STATUS_SUCCEEDED);
    expect(ClaudePromptHistoryEntry::query()->count())->toBe(0);
    expect(ClaudeTranscript::query()->count())->toBe(0);
    expect(ClaudeSavedPlan::query()->count())->toBe(1);
});

it('fails loudly when claude root is empty', function (): void {
    $root = storage_path('framework/testing/claude-empty-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists($root);

    importClaudeRoot($root);
})->throws(InvalidArgumentException::class, 'Claude root does not contain history.jsonl, projects/*.jsonl, or plans/*.md');

it('reports malformed jsonl with relative file and line context', function (): void {
    $root = createClaudeRoot(projectLines: [
        ['type' => 'user', 'sessionId' => 'session-1', 'uuid' => 'u1', 'message' => ['role' => 'user', 'content' => 'valid']],
        '{not-json',
    ]);

    importClaudeRoot($root);
})->throws(InvalidArgumentException::class, 'Malformed Claude JSONL in projects/-Users-odinn-Projects-odinns-norner/session-1.jsonl on line 2');

it('ignores excluded claude directories and files', function (): void {
    $root = createClaudeRoot();

    File::ensureDirectoryExists($root.'/plugins/nope');
    writeClaudeJsonl($root.'/plugins/nope/ignored.jsonl', [
        ['type' => 'user', 'sessionId' => 'ignored', 'message' => ['role' => 'user', 'content' => 'plugin text']],
    ]);
    File::put($root.'/settings.json', '{"secret":"ignored"}');

    importClaudeRoot($root);

    expect(ClaudeTranscript::query()->where('session_id', 'ignored')->exists())->toBeFalse();
    expect(ClaudeTranscriptEvent::query()->where('user_text', 'plugin text')->exists())->toBeFalse();
});

it('builds useful search records without indexing assistant transcript text', function (): void {
    importClaudeRoot(createClaudeRoot());

    artisanCommand($this, 'search:rebuild', ['--source' => 'claude'])->assertSuccessful();

    $documents = SearchDocument::query()->where('source_type', 'claude')->orderBy('source_table')->get();

    expect($documents)->toHaveCount(6);
    expect($documents->pluck('source_table')->unique()->values()->all())->toEqualCanonicalizing([
        'claude_prompt_history_entries',
        'claude_saved_plans',
        'claude_transcript_events',
        'claude_transcripts',
    ]);
    expect($documents->pluck('body')->implode("\n"))->toContain('please import claude');
    expect($documents->pluck('body')->implode("\n"))->toContain('Import saved plans with full text.');
    expect($documents->pluck('body')->implode("\n"))->not->toContain('assistant transcript payload');
});

it('scopes source handoff through claude source observations', function (): void {
    $firstRoot = createClaudeRoot(sessionId: 'session-1');
    $secondRoot = createClaudeRoot(sessionId: 'session-2', firstPrompt: 'other claude work');

    $first = importClaudeRoot($firstRoot);
    importClaudeRoot($secondRoot);

    $handoff = app(BuildClaudeSourcePageHandoffAction::class)($first->run->id);

    expect($handoff->sourceType)->toBe('claude');
    $rowCounts = $handoff->canonicalScope['row_counts'] ?? [];
    expect($rowCounts['prompt_entries'] ?? null)->toBe(2);
    expect($rowCounts['transcripts'] ?? null)->toBe(2);
    expect($rowCounts['events'] ?? null)->toBe(5);
    expect($rowCounts['plans'] ?? null)->toBe(1);
});

it('imports claude history from the cli', function (): void {
    $root = createClaudeRoot();

    artisanCommand($this, 'import:claude', ['source' => $root])
        ->expectsOutputToContain('Recording intake for Claude source')
        ->expectsOutputToContain('Importing Claude CLI history')
        ->expectsOutputToContain('Imported 2 prompt entries, 2 transcripts, 5 events, 1 plans')
        ->expectsOutputToContain('Import complete')
        ->assertSuccessful();

    expect(ClaudePromptHistoryEntry::query()->count())->toBe(2);
    expect(ClaudeTranscript::query()->count())->toBe(2);
    expect(ClaudeTranscriptEvent::query()->count())->toBe(5);
    expect(ClaudeSavedPlan::query()->count())->toBe(1);
});

function importClaudeRoot(string $root): ClaudeImportResultData
{
    $intake = recordClaudeIntake($root);

    return app(ImportClaudeCliHistoryAction::class)($intake->dispatchPayload);
}

function recordClaudeIntake(string $root): RecordIntakeResultData
{
    return app(RecordIntakeAction::class)(new RecordIntakeData(
        sourceType: 'claude',
        accessMode: 'local-path',
        sourceLocator: $root,
        scopeSnapshot: [
            'accepted_root_paths' => [$root],
            'v1_files' => ['history.jsonl', 'projects/**/*.jsonl', 'plans/*.md'],
            'sensitive' => true,
        ],
        importerOptions: [],
    ));
}

/**
 * @param  list<array<string, mixed>|string>|null  $projectLines
 */
function createClaudeRoot(
    bool $withHistory = true,
    bool $withProjects = true,
    bool $withPlans = true,
    ?array $projectLines = null,
    string $sessionId = 'session-1',
    string $firstPrompt = 'please import claude',
): string {
    $root = storage_path('framework/testing/claude-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists($root);

    if ($withHistory) {
        writeClaudeJsonl($root.'/history.jsonl', [
            ['sessionId' => $sessionId, 'cwd' => '/Users/odinn/Projects/odinns/norner', 'prompt' => $firstPrompt, 'timestamp' => '2026-05-18T10:00:00Z'],
            ['sessionId' => $sessionId, 'cwd' => '/Users/odinn/Projects/odinns/norner', 'display' => 'status?', 'timestamp' => '2026-05-18T10:01:00Z'],
        ]);
    }

    if ($withProjects) {
        $projectRoot = $root.'/projects/-Users-odinn-Projects-odinns-norner';
        File::ensureDirectoryExists($projectRoot.'/'.$sessionId.'/subagents');
        writeClaudeJsonl($projectRoot.'/'.$sessionId.'.jsonl', $projectLines ?? [
            ['type' => 'system', 'sessionId' => $sessionId, 'uuid' => 's1', 'cwd' => '/Users/odinn/Projects/odinns/norner', 'timestamp' => '2026-05-18T10:00:00Z'],
            ['type' => 'user', 'sessionId' => $sessionId, 'uuid' => 'u1', 'parentUuid' => 's1', 'cwd' => '/Users/odinn/Projects/odinns/norner', 'timestamp' => '2026-05-18T10:00:10Z', 'message' => ['role' => 'user', 'content' => $firstPrompt]],
            ['type' => 'assistant', 'sessionId' => $sessionId, 'uuid' => 'a1', 'parentUuid' => 'u1', 'cwd' => '/Users/odinn/Projects/odinns/norner', 'timestamp' => '2026-05-18T10:00:20Z', 'message' => ['role' => 'assistant', 'content' => 'assistant transcript payload']],
        ]);
        writeClaudeJsonl($projectRoot.'/'.$sessionId.'/subagents/researcher.jsonl', [
            ['type' => 'user', 'sessionId' => $sessionId, 'uuid' => 'su1', 'cwd' => '/Users/odinn/Projects/odinns/norner', 'isSidechain' => true, 'agentId' => 'researcher', 'timestamp' => '2026-05-18T10:02:00Z', 'message' => ['role' => 'user', 'content' => 'research this importer']],
            ['type' => 'assistant', 'sessionId' => $sessionId, 'uuid' => 'sa1', 'parentUuid' => 'su1', 'cwd' => '/Users/odinn/Projects/odinns/norner', 'agentId' => 'researcher', 'timestamp' => '2026-05-18T10:03:00Z', 'message' => ['role' => 'assistant', 'content' => 'subagent answer']],
        ]);
    }

    if ($withPlans) {
        File::ensureDirectoryExists($root.'/plans');
        File::put($root.'/plans/claude-import-plan.md', "# Claude Import Plan\n\nImport saved plans with full text.\n");
    }

    return $root;
}

/**
 * @param  list<array<string, mixed>|string>  $lines
 */
function writeClaudeJsonl(string $path, array $lines): void
{
    File::put($path, collect($lines)->map(
        static fn (array|string $line): string => is_string($line) ? $line : json_encode($line, JSON_THROW_ON_ERROR),
    )->implode("\n")."\n");
}
