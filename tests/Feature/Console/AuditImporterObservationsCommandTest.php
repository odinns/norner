<?php

declare(strict_types=1);

use App\Models\Run;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('reports zero missing rows when twitter observations exist', function (): void {
    $archivePath = storage_path('framework/testing/twitter-audit-existing');
    File::ensureDirectoryExists($archivePath);

    $archiveId = DB::table('twitter_archives')->insertGetId([
        'archive_key' => 'twitter-audit-existing',
        'source_locator' => $archivePath,
        'access_mode' => 'local-path',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $tweetId = DB::table('twitter_tweets')->insertGetId([
        'first_seen_twitter_archive_id' => $archiveId,
        'tweet_id' => 'audit-tweet-1',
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

    $report = runAuditJson(['--source' => 'twitter']);

    expect(data_get($report, 'sources.twitter.source_set_count'))->toBe(1)
        ->and(data_get($report, 'sources.twitter.families.tweets.canonical_rows'))->toBe(1)
        ->and(data_get($report, 'sources.twitter.families.tweets.observation_rows'))->toBe(1)
        ->and(data_get($report, 'sources.twitter.families.tweets.missing_minimum_observations'))->toBe(0)
        ->and(data_get($report, 'sources.twitter.missing_minimum_observations'))->toBe(0)
        ->and(data_get($report, 'sources.twitter.source_archives.existing'))->toBe([$archivePath]);
});

it('reports missing rows for legacy twitter canonical rows with first seen archives', function (): void {
    $archiveId = DB::table('twitter_archives')->insertGetId([
        'archive_key' => 'twitter-audit-missing',
        'source_locator' => '/missing/twitter/archive',
        'access_mode' => 'local-path',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('twitter_tweets')->insert([
        'first_seen_twitter_archive_id' => $archiveId,
        'tweet_id' => 'audit-tweet-2',
        'source_surface' => 'tweets',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('twitter_note_tweets')->insert([
        'first_seen_twitter_archive_id' => $archiveId,
        'note_tweet_id' => 'audit-note-1',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('twitter_media_refs')->insert([
        'twitter_archive_id' => $archiveId,
        'media_key' => 'audit-media-1',
        'owner_type' => 'tweet',
        'owner_id' => 'audit-tweet-2',
        'source_surface' => 'tweets',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $report = runAuditJson(['--source' => 'twitter']);

    expect(data_get($report, 'sources.twitter.families.tweets.missing_minimum_observations'))->toBe(1)
        ->and(data_get($report, 'sources.twitter.families.note_tweets.missing_minimum_observations'))->toBe(1)
        ->and(data_get($report, 'sources.twitter.families.media_refs.missing_minimum_observations'))->toBe(1)
        ->and(data_get($report, 'sources.twitter.missing_minimum_observations'))->toBe(3)
        ->and(data_get($report, 'sources.twitter.source_archives.missing'))->toBe(['/missing/twitter/archive']);
});

it('reports missing rows for legacy linkedin canonical rows with first seen archives', function (): void {
    $archiveId = DB::table('linkedin_archives')->insertGetId([
        'archive_key' => 'linkedin-audit-missing',
        'source_locator' => '/missing/linkedin/archive',
        'access_mode' => 'local-path',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('linkedin_positions')->insert([
        'first_seen_linkedin_archive_id' => $archiveId,
        'canonical_key' => 'linkedin-position-audit',
        'company_name' => 'Moxso',
        'title' => 'Senior Backend Engineer',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $report = runAuditJson(['--source' => 'linkedin']);

    expect(data_get($report, 'sources.linkedin.source_set_count'))->toBe(1)
        ->and(data_get($report, 'sources.linkedin.families.positions.canonical_rows'))->toBe(1)
        ->and(data_get($report, 'sources.linkedin.families.positions.missing_minimum_observations'))->toBe(1)
        ->and(data_get($report, 'sources.linkedin.missing_minimum_observations'))->toBe(1);
});

it('reports instagram rows recoverable through provenance links', function (): void {
    $sourceSetId = DB::table('instagram_source_sets')->insertGetId([
        'source_locator' => '/missing/instagram/archive',
        'access_mode' => 'local-path',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $accountId = DB::table('instagram_accounts')->insertGetId([
        'account_key' => sha1('audit-account'),
        'username' => 'audit_user',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $postId = DB::table('instagram_posts')->insertGetId([
        'instagram_account_id' => $accountId,
        'post_key' => sha1('audit-post'),
        'media_count' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $runId = DB::table('runs')->insertGetId([
        'subsystem' => 'muninn',
        'operation' => 'instagram-import',
        'status' => Run::STATUS_SUCCEEDED,
        'input_scope' => json_encode(['source_locator' => '/missing/instagram/archive'], JSON_THROW_ON_ERROR),
        'idempotency_key' => 'instagram-audit-run',
        'started_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('provenance_links')->insert([
        'run_id' => $runId,
        'output_target' => 'instagram_posts:'.$postId,
        'claim_key' => 'imported-post',
        'evidence_type' => 'archive-file',
        'evidence_ref' => 'instagram-archive#posts_1',
        'dedupe_key' => hash('sha256', 'instagram-audit-link'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $report = runAuditJson(['--source' => 'instagram']);

    expect($sourceSetId)->toBeInt()
        ->and(data_get($report, 'sources.instagram.families.posts.canonical_rows'))->toBe(1)
        ->and(data_get($report, 'sources.instagram.families.posts.missing_minimum_observations'))->toBe(1)
        ->and(data_get($report, 'sources.instagram.families.posts.unrecoverable_by_inferred_backfill'))->toBe(0);
});

it('reports instagram rows without provenance as unrecoverable', function (): void {
    $accountId = DB::table('instagram_accounts')->insertGetId([
        'account_key' => sha1('audit-account-no-provenance'),
        'username' => 'audit_user_without_provenance',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('instagram_posts')->insert([
        'instagram_account_id' => $accountId,
        'post_key' => sha1('audit-post-no-provenance'),
        'media_count' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $report = runAuditJson(['--source' => 'instagram']);

    expect(data_get($report, 'sources.instagram.families.posts.missing_minimum_observations'))->toBe(0)
        ->and(data_get($report, 'sources.instagram.families.posts.unrecoverable_by_inferred_backfill'))->toBe(1);
});

it('refuses cleanly when required observation tables are absent', function (): void {
    Schema::drop('twitter_tweet_observations');

    artisanCommand($this, 'importer-observations:audit', ['--source' => 'twitter'])
        ->expectsOutputToContain('Missing required observation audit tables: twitter_tweet_observations')
        ->assertFailed();
});

/**
 * @param  array<string, mixed>  $parameters
 * @return array{sources:array<string, mixed>}
 */
function runAuditJson(array $parameters = []): array
{
    $exitCode = Artisan::call('importer-observations:audit', [...$parameters, '--json' => true]);

    expect($exitCode)->toBe(0);

    $decoded = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($decoded)->toBeArray();

    return $decoded;
}
