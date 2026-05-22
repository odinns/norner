<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Models\Run;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * @phpstan-type FamilyConfig array{canonical_table:string, observation_table:string, observed_key:string, canonical_key?:string, source_set_key?:string, observation_source_set_key?:string}
 * @phpstan-type FamilyReport array{canonical_rows:int, observation_rows:int, missing_minimum_observations:int, unrecoverable_by_inferred_backfill?:int}
 * @phpstan-type SourceArchiveReport array{existing:list<string>, missing:list<string>}
 * @phpstan-type SourceReport array{source_set_count:int, families:array<string, FamilyReport>, missing_minimum_observations:int, source_archives:SourceArchiveReport}
 * @phpstan-type AuditReport array{sources:array<string, SourceReport>}
 */
class AuditImporterObservationsAction
{
    private const array SOURCES = ['twitter', 'instagram', 'linkedin'];

    private const array TWITTER_FAMILIES = [
        'tweets' => [
            'canonical_table' => 'twitter_tweets',
            'canonical_key' => 'id',
            'source_set_key' => 'first_seen_twitter_archive_id',
            'observation_table' => 'twitter_tweet_observations',
            'observed_key' => 'twitter_tweet_id',
            'observation_source_set_key' => 'twitter_archive_id',
        ],
        'note_tweets' => [
            'canonical_table' => 'twitter_note_tweets',
            'canonical_key' => 'id',
            'source_set_key' => 'first_seen_twitter_archive_id',
            'observation_table' => 'twitter_note_tweet_observations',
            'observed_key' => 'twitter_note_tweet_id',
            'observation_source_set_key' => 'twitter_archive_id',
        ],
        'media_refs' => [
            'canonical_table' => 'twitter_media_refs',
            'canonical_key' => 'id',
            'source_set_key' => 'twitter_archive_id',
            'observation_table' => 'twitter_media_ref_observations',
            'observed_key' => 'twitter_media_ref_id',
            'observation_source_set_key' => 'twitter_archive_id',
        ],
    ];

    private const array INSTAGRAM_FAMILIES = [
        'profile_snapshots' => [
            'canonical_table' => 'instagram_profile_snapshots',
            'observation_table' => 'instagram_profile_snapshot_observations',
            'observed_key' => 'instagram_profile_snapshot_id',
        ],
        'posts' => [
            'canonical_table' => 'instagram_posts',
            'observation_table' => 'instagram_post_observations',
            'observed_key' => 'instagram_post_id',
        ],
        'media_refs' => [
            'canonical_table' => 'instagram_media_refs',
            'observation_table' => 'instagram_media_ref_observations',
            'observed_key' => 'instagram_media_ref_id',
        ],
    ];

    private const array LINKEDIN_FAMILIES = [
        'positions' => ['canonical_table' => 'linkedin_positions', 'observation_table' => 'linkedin_position_observations', 'observed_key' => 'linkedin_position_id'],
        'education_records' => ['canonical_table' => 'linkedin_education_records', 'observation_table' => 'linkedin_education_record_observations', 'observed_key' => 'linkedin_education_record_id'],
        'projects' => ['canonical_table' => 'linkedin_projects', 'observation_table' => 'linkedin_project_observations', 'observed_key' => 'linkedin_project_id'],
        'skills' => ['canonical_table' => 'linkedin_skills', 'observation_table' => 'linkedin_skill_observations', 'observed_key' => 'linkedin_skill_id'],
        'languages' => ['canonical_table' => 'linkedin_languages', 'observation_table' => 'linkedin_language_observations', 'observed_key' => 'linkedin_language_id'],
        'connections' => ['canonical_table' => 'linkedin_connections', 'observation_table' => 'linkedin_connection_observations', 'observed_key' => 'linkedin_connection_id'],
        'invitations' => ['canonical_table' => 'linkedin_invitations', 'observation_table' => 'linkedin_invitation_observations', 'observed_key' => 'linkedin_invitation_id'],
        'recommendations' => ['canonical_table' => 'linkedin_recommendations', 'observation_table' => 'linkedin_recommendation_observations', 'observed_key' => 'linkedin_recommendation_id'],
        'endorsements' => ['canonical_table' => 'linkedin_endorsements', 'observation_table' => 'linkedin_endorsement_observations', 'observed_key' => 'linkedin_endorsement_id'],
        'conversations' => ['canonical_table' => 'linkedin_conversations', 'observation_table' => 'linkedin_conversation_observations', 'observed_key' => 'linkedin_conversation_id'],
        'messages' => ['canonical_table' => 'linkedin_messages', 'observation_table' => 'linkedin_message_observations', 'observed_key' => 'linkedin_message_id'],
        'shares' => ['canonical_table' => 'linkedin_shares', 'observation_table' => 'linkedin_share_observations', 'observed_key' => 'linkedin_share_id'],
        'comments' => ['canonical_table' => 'linkedin_comments', 'observation_table' => 'linkedin_comment_observations', 'observed_key' => 'linkedin_comment_id'],
        'reactions' => ['canonical_table' => 'linkedin_reactions', 'observation_table' => 'linkedin_reaction_observations', 'observed_key' => 'linkedin_reaction_id'],
        'rich_media' => ['canonical_table' => 'linkedin_rich_media', 'observation_table' => 'linkedin_rich_media_observations', 'observed_key' => 'linkedin_rich_media_id'],
    ];

    /**
     * @return AuditReport
     */
    public function __invoke(?string $source = null): array
    {
        $sources = $source === null ? self::SOURCES : [$source];

        if ($source !== null && ! in_array($source, self::SOURCES, true)) {
            throw new InvalidArgumentException('Invalid source. Expected twitter, instagram, or linkedin.');
        }

        $this->ensureRequiredTablesExist($sources);

        $report = [];

        foreach ($sources as $sourceName) {
            $report[$sourceName] = match ($sourceName) {
                'twitter' => $this->auditFirstSeenSource('twitter_archives', self::TWITTER_FAMILIES),
                'linkedin' => $this->auditFirstSeenSource('linkedin_archives', self::LINKEDIN_FAMILIES),
                'instagram' => $this->auditInstagram(),
                default => throw new InvalidArgumentException('Invalid source. Expected twitter, instagram, or linkedin.'),
            };
        }

        return ['sources' => $report];
    }

    /**
     * @param  list<string>  $sources
     */
    private function ensureRequiredTablesExist(array $sources): void
    {
        $tables = [];

        foreach ($sources as $source) {
            $tables = [
                ...$tables,
                ...match ($source) {
                    'twitter' => ['twitter_archives', ...$this->tablesFor(self::TWITTER_FAMILIES)],
                    'instagram' => ['runs', 'provenance_links', 'instagram_source_sets', ...$this->tablesFor(self::INSTAGRAM_FAMILIES)],
                    'linkedin' => ['linkedin_archives', ...$this->tablesFor(self::LINKEDIN_FAMILIES)],
                    default => [],
                },
            ];
        }

        $missingTables = array_values(array_unique(array_filter(
            $tables,
            static fn (string $table): bool => ! Schema::hasTable($table),
        )));

        if ($missingTables !== []) {
            throw new InvalidArgumentException('Missing required observation audit tables: '.implode(', ', $missingTables));
        }
    }

    /**
     * @param  array<string, FamilyConfig>  $families
     * @return list<string>
     */
    private function tablesFor(array $families): array
    {
        $tables = [];

        foreach ($families as $family) {
            $tables[] = $family['canonical_table'];
            $tables[] = $family['observation_table'];
        }

        return $tables;
    }

    /**
     * @param  array<string, FamilyConfig>  $families
     * @return SourceReport
     */
    private function auditFirstSeenSource(string $sourceSetTable, array $families): array
    {
        $archives = $this->sourceArchiveReport($sourceSetTable);
        $familyReports = [];
        $missingMinimum = 0;

        foreach ($families as $name => $family) {
            $canonicalKey = $family['canonical_key'] ?? 'id';
            $sourceSetKey = $family['source_set_key'] ?? 'first_seen_linkedin_archive_id';
            $observationSourceSetKey = $family['observation_source_set_key'] ?? 'linkedin_archive_id';
            $canonicalCount = DB::table($family['canonical_table'])->count();
            $observationCount = DB::table($family['observation_table'])->count();
            $missingCount = DB::table($family['canonical_table'])
                ->whereNotNull($sourceSetKey)
                ->whereNotExists(function ($query) use ($canonicalKey, $family, $observationSourceSetKey, $sourceSetKey): void {
                    $query->selectRaw('1')
                        ->from($family['observation_table'])
                        ->whereColumn($family['observation_table'].'.'.$family['observed_key'], $family['canonical_table'].'.'.$canonicalKey)
                        ->whereColumn($family['observation_table'].'.'.$observationSourceSetKey, $family['canonical_table'].'.'.$sourceSetKey);
                })
                ->count();

            $missingMinimum += $missingCount;
            $familyReports[$name] = [
                'canonical_rows' => $canonicalCount,
                'observation_rows' => $observationCount,
                'missing_minimum_observations' => $missingCount,
            ];
        }

        return [
            'source_set_count' => DB::table($sourceSetTable)->count(),
            'families' => $familyReports,
            'missing_minimum_observations' => $missingMinimum,
            'source_archives' => $archives,
        ];
    }

    /**
     * @return SourceReport
     */
    private function auditInstagram(): array
    {
        $archives = $this->sourceArchiveReport('instagram_source_sets');
        $sourceSetsByLocator = DB::table('instagram_source_sets')->pluck('id', 'source_locator');
        $successfulRuns = Run::query()
            ->where('operation', 'instagram-import')
            ->where('status', Run::STATUS_SUCCEEDED)
            ->get(['id', 'input_scope']);

        $recoverableByFamily = [];

        foreach ($successfulRuns as $run) {
            $sourceLocator = $this->sourceLocatorFromScope($run->input_scope);
            $sourceSetId = $sourceLocator === null ? null : $sourceSetsByLocator->get($sourceLocator);

            if (! is_int($sourceSetId)) {
                continue;
            }

            foreach (self::INSTAGRAM_FAMILIES as $name => $family) {
                $ids = DB::table('provenance_links')
                    ->where('run_id', $run->id)
                    ->where('output_target', 'like', $family['canonical_table'].':%')
                    ->pluck('output_target')
                    ->map(static fn (string $target): int => (int) substr($target, strrpos($target, ':') + 1))
                    ->filter(static fn (int $id): bool => $id > 0)
                    ->all();

                foreach ($ids as $id) {
                    $recoverableByFamily[$name][$id] = $sourceSetId;
                }
            }
        }

        $familyReports = [];
        $missingMinimum = 0;

        foreach (self::INSTAGRAM_FAMILIES as $name => $family) {
            $canonicalIds = DB::table($family['canonical_table'])->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
            $observedIds = DB::table($family['observation_table'])->pluck($family['observed_key'])->map(static fn (mixed $id): int => (int) $id)->unique()->all();
            $missingIds = array_values(array_diff($canonicalIds, $observedIds));
            $recoverableIds = array_values(array_intersect($missingIds, array_keys($recoverableByFamily[$name] ?? [])));
            $unrecoverableIds = array_values(array_diff($missingIds, $recoverableIds));

            $missingMinimum += count($recoverableIds);
            $familyReports[$name] = [
                'canonical_rows' => count($canonicalIds),
                'observation_rows' => count($observedIds),
                'missing_minimum_observations' => count($recoverableIds),
                'unrecoverable_by_inferred_backfill' => count($unrecoverableIds),
            ];
        }

        return [
            'source_set_count' => DB::table('instagram_source_sets')->count(),
            'families' => $familyReports,
            'missing_minimum_observations' => $missingMinimum,
            'source_archives' => $archives,
        ];
    }

    /**
     * @return array{existing:list<string>, missing:list<string>}
     */
    private function sourceArchiveReport(string $sourceSetTable): array
    {
        $existing = [];
        $missing = [];

        foreach (DB::table($sourceSetTable)->pluck('source_locator') as $locator) {
            $path = (string) $locator;

            if ($this->sourceExists($path)) {
                $existing[] = $path;
            } else {
                $missing[] = $path;
            }
        }

        sort($existing);
        sort($missing);

        return [
            'existing' => $existing,
            'missing' => $missing,
        ];
    }

    private function sourceExists(string $sourceLocator): bool
    {
        if (File::exists($sourceLocator)) {
            return true;
        }

        return File::exists(base_path($sourceLocator));
    }

    /**
     * @param  array<string, mixed>  $inputScope
     */
    private function sourceLocatorFromScope(array $inputScope): ?string
    {
        $sourceLocator = $inputScope['source_locator'] ?? $inputScope['archive_root'] ?? null;

        return is_string($sourceLocator) && $sourceLocator !== '' ? $sourceLocator : null;
    }
}
