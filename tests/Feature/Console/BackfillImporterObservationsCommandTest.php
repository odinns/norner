<?php

declare(strict_types=1);

use App\Actions\Import\BuildTwitterSourcePageHandoffAction;
use App\Models\Run;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('dry-runs twitter backfill candidates without writing rows', function (): void {
    $archiveId = createTwitterArchiveForBackfill();
    createTwitterTweetForBackfill($archiveId, 'dry-run-tweet');

    $report = runBackfillJson(['--source' => 'twitter']);

    expect(data_get($report, 'sources.twitter.families.tweets.candidates'))->toBe(1)
        ->and(data_get($report, 'sources.twitter.families.tweets.inserted'))->toBe(0)
        ->and(data_get($report, 'sources.twitter.families.tweets.already_covered'))->toBe(0)
        ->and(data_get($report, 'totals.candidates'))->toBe(1)
        ->and(data_get($report, 'totals.inserted'))->toBe(0)
        ->and(data_get($report, 'totals.mode'))->toBe('dry-run')
        ->and(DB::table('twitter_tweet_observations')->count())->toBe(0);
});

it('writes twitter inferred observations as backfill and leaves imported rows unchanged', function (): void {
    $archiveId = createTwitterArchiveForBackfill();
    $tweetId = createTwitterTweetForBackfill($archiveId, 'write-tweet');
    $noteTweetId = DB::table('twitter_note_tweets')->insertGetId([
        'first_seen_twitter_archive_id' => $archiveId,
        'note_tweet_id' => 'write-note',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $mediaRefId = DB::table('twitter_media_refs')->insertGetId([
        'twitter_archive_id' => $archiveId,
        'media_key' => 'write-media',
        'owner_type' => 'tweet',
        'owner_id' => 'write-tweet',
        'source_surface' => 'tweets',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('twitter_tweet_observations')->insert([
        'twitter_tweet_id' => $tweetId,
        'twitter_archive_id' => $archiveId,
        'source' => 'import',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $report = runBackfillJson(['--source' => 'twitter', '--write' => true]);

    expect(data_get($report, 'sources.twitter.families.tweets.candidates'))->toBe(0)
        ->and(data_get($report, 'sources.twitter.families.tweets.already_covered'))->toBe(1)
        ->and(data_get($report, 'sources.twitter.families.note_tweets.inserted'))->toBe(1)
        ->and(data_get($report, 'sources.twitter.families.media_refs.inserted'))->toBe(1)
        ->and(DB::table('twitter_tweet_observations')->where('twitter_tweet_id', $tweetId)->value('source'))->toBe('import')
        ->and(DB::table('twitter_note_tweet_observations')->where('twitter_note_tweet_id', $noteTweetId)->value('source'))->toBe('backfill')
        ->and(DB::table('twitter_media_ref_observations')->where('twitter_media_ref_id', $mediaRefId)->value('source'))->toBe('backfill');
});

it('is idempotent when twitter backfill is rerun', function (): void {
    $archiveId = createTwitterArchiveForBackfill();
    createTwitterTweetForBackfill($archiveId, 'rerun-tweet');

    runBackfillJson(['--source' => 'twitter', '--write' => true]);
    $secondReport = runBackfillJson(['--source' => 'twitter', '--write' => true]);

    expect(DB::table('twitter_tweet_observations')->count())->toBe(1)
        ->and(data_get($secondReport, 'sources.twitter.families.tweets.candidates'))->toBe(0)
        ->and(data_get($secondReport, 'sources.twitter.families.tweets.already_covered'))->toBe(1)
        ->and(data_get($secondReport, 'totals.inserted'))->toBe(0);
});

it('backfills linkedin families from first seen archives', function (): void {
    $archiveId = createLinkedinArchiveForBackfill();
    DB::table('linkedin_positions')->insert([
        'first_seen_linkedin_archive_id' => $archiveId,
        'canonical_key' => 'position-backfill',
        'company_name' => 'Moxso',
        'title' => 'Senior Backend Engineer',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('linkedin_skills')->insert([
        'first_seen_linkedin_archive_id' => $archiveId,
        'skill_name' => 'Laravel',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $report = runBackfillJson(['--source' => 'linkedin', '--write' => true]);

    expect(data_get($report, 'sources.linkedin.families.positions.inserted'))->toBe(1)
        ->and(data_get($report, 'sources.linkedin.families.skills.inserted'))->toBe(1)
        ->and(DB::table('linkedin_position_observations')->value('source'))->toBe('backfill')
        ->and(DB::table('linkedin_skill_observations')->value('source'))->toBe('backfill');
});

it('backfills instagram rows only when successful provenance and source set locator match', function (): void {
    $sourceSetId = createInstagramSourceSetForBackfill('/tmp/instagram-backfill');
    $accountId = createInstagramAccountForBackfill();
    $recoverablePostId = createInstagramPostForBackfill($accountId, 'recoverable-post');
    createInstagramPostForBackfill($accountId, 'unrecoverable-post');
    $runId = DB::table('runs')->insertGetId([
        'subsystem' => 'import',
        'operation' => 'instagram-import',
        'status' => Run::STATUS_SUCCEEDED,
        'input_scope' => json_encode(['source_locator' => '/tmp/instagram-backfill'], JSON_THROW_ON_ERROR),
        'idempotency_key' => 'instagram-backfill-run',
        'started_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('provenance_links')->insert([
        'run_id' => $runId,
        'output_target' => 'instagram_posts:'.$recoverablePostId,
        'claim_key' => 'imported-post',
        'evidence_type' => 'archive-file',
        'evidence_ref' => 'instagram-archive#posts',
        'dedupe_key' => hash('sha256', 'instagram-backfill-link'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $report = runBackfillJson(['--source' => 'instagram', '--write' => true]);

    expect($sourceSetId)->toBeInt()
        ->and(data_get($report, 'sources.instagram.families.posts.candidates'))->toBe(1)
        ->and(data_get($report, 'sources.instagram.families.posts.inserted'))->toBe(1)
        ->and(data_get($report, 'sources.instagram.families.posts.unrecoverable'))->toBe(1)
        ->and(DB::table('instagram_post_observations')->where('instagram_post_id', $recoverablePostId)->value('source'))->toBe('backfill');
});

it('refuses cleanly when required backfill tables are absent', function (): void {
    Schema::drop('twitter_tweet_observations');

    artisanCommand($this, 'importer-observations:backfill', ['--source' => 'twitter'])
        ->expectsOutputToContain('Missing required observation backfill tables: twitter_tweet_observations')
        ->assertFailed();
});

it('fails clearly for invalid sources and conflicting mode flags', function (): void {
    artisanCommand($this, 'importer-observations:backfill', ['--source' => 'facebook'])
        ->expectsOutputToContain('Invalid source. Expected twitter, instagram, or linkedin.')
        ->assertFailed();

    artisanCommand($this, 'importer-observations:backfill', ['--source' => 'twitter', '--dry-run' => true, '--write' => true])
        ->expectsOutputToContain('Choose either --dry-run or --write, not both.')
        ->assertFailed();
});

it('makes backfilled twitter rows visible to source-page handoff counts', function (): void {
    $archivePath = storage_path('framework/testing/twitter-backfill-handoff');
    $archiveId = createTwitterArchiveForBackfill($archivePath);
    createTwitterTweetForBackfill($archiveId, 'handoff-backfilled-tweet');
    $run = Run::query()->create([
        'subsystem' => 'import',
        'operation' => 'twitter-import',
        'status' => Run::STATUS_SUCCEEDED,
        'input_scope' => ['source_locator' => $archivePath, 'scope_snapshot' => []],
        'idempotency_key' => 'twitter-backfill-handoff-run',
        'started_at' => now(),
    ]);

    runBackfillJson(['--source' => 'twitter', '--write' => true]);

    $handoff = app(BuildTwitterSourcePageHandoffAction::class)($run->id);

    expect(data_get($handoff->canonicalScope, 'row_counts.tweets'))->toBe(1);
});

/**
 * @param  array<string, mixed>  $parameters
 * @return array{sources:array<string, mixed>, totals:array<string, mixed>}
 */
function runBackfillJson(array $parameters = []): array
{
    $exitCode = Artisan::call('importer-observations:backfill', [...$parameters, '--json' => true]);

    expect($exitCode)->toBe(0);

    $decoded = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($decoded)->toBeArray();

    return $decoded;
}

function createTwitterArchiveForBackfill(string $sourceLocator = '/tmp/twitter-backfill'): int
{
    return DB::table('twitter_archives')->insertGetId([
        'archive_key' => 'twitter-backfill-'.sha1($sourceLocator),
        'source_locator' => $sourceLocator,
        'access_mode' => 'local-path',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function createTwitterTweetForBackfill(int $archiveId, string $tweetId): int
{
    return DB::table('twitter_tweets')->insertGetId([
        'first_seen_twitter_archive_id' => $archiveId,
        'tweet_id' => $tweetId,
        'source_surface' => 'tweets',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function createLinkedinArchiveForBackfill(): int
{
    return DB::table('linkedin_archives')->insertGetId([
        'archive_key' => 'linkedin-backfill',
        'source_locator' => '/tmp/linkedin-backfill',
        'access_mode' => 'local-path',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function createInstagramSourceSetForBackfill(string $sourceLocator): int
{
    return DB::table('instagram_source_sets')->insertGetId([
        'source_locator' => $sourceLocator,
        'access_mode' => 'local-path',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function createInstagramAccountForBackfill(): int
{
    return DB::table('instagram_accounts')->insertGetId([
        'account_key' => sha1('instagram-backfill-account'),
        'username' => 'instagram_backfill',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function createInstagramPostForBackfill(int $accountId, string $key): int
{
    return DB::table('instagram_posts')->insertGetId([
        'instagram_account_id' => $accountId,
        'post_key' => sha1($key),
        'media_count' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}
