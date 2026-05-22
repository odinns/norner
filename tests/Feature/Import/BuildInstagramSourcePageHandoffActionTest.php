<?php

declare(strict_types=1);

use App\Actions\Import\BuildInstagramSourcePageHandoffAction;
use App\Actions\Import\ImportInstagramArchiveAction;
use App\Actions\Intake\RecordIntakeAction;
use App\Data\Intake\RecordIntakeData;
use App\Models\Run;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    File::deleteDirectory(base_path('data/imports/instagram'));
    File::deleteDirectory(base_path('data/runs'));
});

it('builds a compile-facing handoff from canonical instagram rows', function (): void {
    $fixture = createInstagramFixtureArchive('instagram-handoff-basic', [
        'username' => 'handoff_user',
        'posts' => [
            [
                'media' => [[
                    'uri' => 'media/posts/202401/post-a.jpg',
                    'creation_timestamp' => 1_704_362_115,
                    'title' => 'Post A',
                ]],
            ],
            [
                'media' => [[
                    'uri' => 'media/posts/202401/post-b.jpg',
                    'creation_timestamp' => 1_704_462_115,
                    'title' => 'Post B',
                ]],
            ],
        ],
        'profile_photos' => [
            ['uri' => 'media/profile/202207/profile.jpg', 'creation_timestamp' => 1_656_831_379],
        ],
        'stories' => [
            ['uri' => 'media/stories/202401/story-1.mp4', 'creation_timestamp' => 1_704_362_200, 'title' => ''],
        ],
    ]);

    $intake = app(RecordIntakeAction::class)(new RecordIntakeData(
        sourceType: 'instagram',
        accessMode: 'local-path',
        sourceLocator: $fixture['archive_path'],
        scopeSnapshot: ['archive_root' => $fixture['archive_path']],
        importerOptions: [],
    ));

    $importResult = app(ImportInstagramArchiveAction::class)($intake->dispatchPayload);
    $handoff = app(BuildInstagramSourcePageHandoffAction::class)($importResult->run->id);
    /** @var array{username:string, tables:list<string>, source_set_ids:list<int>, handoff_scope:array{source_set_ids:list<int>}, row_counts:array{source_sets:int, profile_snapshots:int, posts:int, media_refs:int}} $scope */
    $scope = $handoff->canonicalScope;

    expect($handoff->sourceType)->toBe('instagram');
    expect($handoff->handoffType)->toBe('source-pages');
    expect($handoff->owningRunId)->toBe($importResult->run->id);
    expect($scope['username'])->toBe('handoff_user');
    expect($scope['tables'])->toBe([
        'instagram_source_sets',
        'instagram_accounts',
        'instagram_profile_snapshots',
        'instagram_profile_snapshot_observations',
        'instagram_posts',
        'instagram_post_observations',
        'instagram_media_refs',
        'instagram_media_ref_observations',
    ]);
    expect($scope['source_set_ids'])->toBe([$importResult->summary['source_set_id']]);
    expect($scope['handoff_scope'])->toBe([
        'source_set_ids' => [$importResult->summary['source_set_id']],
    ]);
    expect($scope['row_counts'])->toBe([
        'source_sets' => 1,
        'profile_snapshots' => 1,
        'posts' => 2,
        'media_refs' => 4,
    ]);
});

it('builds instagram handoff without rereading raw archive files', function (): void {
    $fixture = createInstagramFixtureArchive('instagram-handoff-canonical-only', [
        'username' => 'canonical_only_user',
    ]);

    $intake = app(RecordIntakeAction::class)(new RecordIntakeData(
        sourceType: 'instagram',
        accessMode: 'local-path',
        sourceLocator: $fixture['archive_path'],
        scopeSnapshot: ['archive_root' => $fixture['archive_path']],
        importerOptions: [],
    ));

    $importResult = app(ImportInstagramArchiveAction::class)($intake->dispatchPayload);

    File::delete($fixture['archive_path'].'/personal_information/personal_information/personal_information.json');

    $handoff = app(BuildInstagramSourcePageHandoffAction::class)($importResult->run->id);

    /** @var array{username:string, row_counts:array{posts:int}} $scope */
    $scope = $handoff->canonicalScope;
    expect($scope['username'])->toBe('canonical_only_user');
    expect($scope['row_counts']['posts'])->toBe(1);
});

it('bounds instagram handoff counts to rows observed in the requested source set', function (): void {
    $largeFixture = createInstagramFixtureArchive('instagram-handoff-large', [
        'username' => 'bounded_user',
        'posts' => [
            [
                'media' => [[
                    'uri' => 'media/posts/202401/kept.jpg',
                    'creation_timestamp' => 1_704_362_115,
                    'title' => 'Kept post',
                ]],
            ],
            [
                'media' => [[
                    'uri' => 'media/posts/202402/older-only.jpg',
                    'creation_timestamp' => 1_706_000_000,
                    'title' => 'Older only',
                ]],
            ],
        ],
        'profile_photos' => [],
        'stories' => false,
    ]);
    $thinFixture = createInstagramFixtureArchive('instagram-handoff-thin', [
        'username' => 'bounded_user',
        'posts' => [
            [
                'media' => [[
                    'uri' => 'media/posts/202401/kept.jpg',
                    'creation_timestamp' => 1_704_362_115,
                    'title' => 'Kept post',
                ]],
            ],
        ],
        'profile_photos' => [],
        'stories' => false,
    ]);

    $recordIntake = app(RecordIntakeAction::class);
    $importer = app(ImportInstagramArchiveAction::class);

    $importer($recordIntake(new RecordIntakeData(
        sourceType: 'instagram',
        accessMode: 'local-path',
        sourceLocator: $largeFixture['archive_path'],
        scopeSnapshot: ['archive_root' => $largeFixture['archive_path']],
        importerOptions: [],
    ))->dispatchPayload);

    $thinResult = $importer($recordIntake(new RecordIntakeData(
        sourceType: 'instagram',
        accessMode: 'local-path',
        sourceLocator: $thinFixture['archive_path'],
        scopeSnapshot: ['archive_root' => $thinFixture['archive_path']],
        importerOptions: [],
    ))->dispatchPayload);

    $handoff = app(BuildInstagramSourcePageHandoffAction::class)($thinResult->run->id);
    /** @var array{source_set_ids:list<int>, row_counts:array{posts:int, media_refs:int}} $scope */
    $scope = $handoff->canonicalScope;

    expect(DB::table('instagram_posts')->count())->toBe(2);
    expect($scope['source_set_ids'])->toBe([$thinResult->summary['source_set_id']]);
    expect($scope['row_counts'])->toMatchArray([
        'posts' => 1,
        'media_refs' => 1,
    ]);
});

it('rejects runs that are not successful instagram imports', function (): void {
    $run = Run::query()->create([
        'subsystem' => 'import',
        'operation' => 'apple-messages-import',
        'status' => Run::STATUS_SUCCEEDED,
        'input_scope' => ['source_locator' => '/tmp/chat.db', 'scope_snapshot' => []],
        'idempotency_key' => 'apple-messages-import:irrelevant',
        'started_at' => now(),
        'finished_at' => now(),
    ]);

    expect(fn () => app(BuildInstagramSourcePageHandoffAction::class)($run->id))
        ->toThrow(InvalidArgumentException::class, 'Run does not describe a successful Instagram import.');
});
