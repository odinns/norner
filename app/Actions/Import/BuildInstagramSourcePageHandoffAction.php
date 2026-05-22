<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Actions\Import\Support\SourcePageHandoffSupport;
use App\Data\Import\WikiCompilationHandoffData;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BuildInstagramSourcePageHandoffAction
{
    private const string TABLE_ACCOUNTS = 'instagram_accounts';

    private const string TABLE_SOURCE_SETS = 'instagram_source_sets';

    private const string TABLE_POSTS = 'instagram_posts';

    private const string TABLE_POST_OBSERVATIONS = 'instagram_post_observations';

    private const string TABLE_MEDIA_REFS = 'instagram_media_refs';

    private const string TABLE_MEDIA_REF_OBSERVATIONS = 'instagram_media_ref_observations';

    private const string TABLE_PROFILE_SNAPSHOTS = 'instagram_profile_snapshots';

    private const string TABLE_PROFILE_SNAPSHOT_OBSERVATIONS = 'instagram_profile_snapshot_observations';

    private const array CANONICAL_TABLES = [
        self::TABLE_SOURCE_SETS,
        self::TABLE_ACCOUNTS,
        self::TABLE_PROFILE_SNAPSHOTS,
        self::TABLE_PROFILE_SNAPSHOT_OBSERVATIONS,
        self::TABLE_POSTS,
        self::TABLE_POST_OBSERVATIONS,
        self::TABLE_MEDIA_REFS,
        self::TABLE_MEDIA_REF_OBSERVATIONS,
    ];

    public function __construct(
        private readonly SourcePageHandoffSupport $sourcePageHandoffSupport,
    ) {}

    public function __invoke(int $runId): WikiCompilationHandoffData
    {
        $boundary = $this->sourcePageHandoffSupport->resolveRunBoundary(
            runId: $runId,
            operation: 'instagram-import',
            errorMessage: 'Run does not describe a successful Instagram import.',
        );

        $run = $boundary['run'];
        $sourceLocator = $boundary['source_locator'];
        $sourceSetIds = $this->sourcePageHandoffSupport->resolveSourceSetIds(self::TABLE_SOURCE_SETS, $sourceLocator);

        $accountIds = array_values(DB::table(self::TABLE_PROFILE_SNAPSHOT_OBSERVATIONS)
            ->join(self::TABLE_PROFILE_SNAPSHOTS, self::TABLE_PROFILE_SNAPSHOTS.'.id', '=', self::TABLE_PROFILE_SNAPSHOT_OBSERVATIONS.'.instagram_profile_snapshot_id')
            ->whereIn(self::TABLE_PROFILE_SNAPSHOT_OBSERVATIONS.'.instagram_source_set_id', $sourceSetIds)
            ->distinct()
            ->pluck(self::TABLE_PROFILE_SNAPSHOTS.'.instagram_account_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());

        if (count($accountIds) > 1) {
            throw new InvalidArgumentException('Instagram handoff run resolved to multiple canonical accounts.');
        }

        if ($accountIds === []) {
            throw new InvalidArgumentException('No canonical Instagram rows were found for the requested run.');
        }

        $account = DB::table(self::TABLE_ACCOUNTS)->where('id', $accountIds[0])->first();

        if ($account === null) {
            throw new InvalidArgumentException('No canonical Instagram rows were found for the requested run.');
        }

        $canonicalScope = [
            'username' => (string) $account->username,
            'tables' => self::CANONICAL_TABLES,
            'source_set_ids' => $sourceSetIds,
            'handoff_scope' => [
                'source_set_ids' => $sourceSetIds,
            ],
            'row_counts' => [
                'source_sets' => count($sourceSetIds),
                'profile_snapshots' => $this->countObserved(self::TABLE_PROFILE_SNAPSHOT_OBSERVATIONS, 'instagram_profile_snapshot_id', $sourceSetIds),
                'posts' => $this->countObserved(self::TABLE_POST_OBSERVATIONS, 'instagram_post_id', $sourceSetIds),
                'media_refs' => $this->countObserved(self::TABLE_MEDIA_REF_OBSERVATIONS, 'instagram_media_ref_id', $sourceSetIds),
            ],
        ];

        return new WikiCompilationHandoffData(
            sourceType: 'instagram',
            handoffType: 'source-pages',
            owningRunId: $run->id,
            canonicalScope: $canonicalScope,
        );
    }

    /**
     * @param  list<int>  $sourceSetIds
     */
    private function countObserved(string $observationTable, string $observedColumn, array $sourceSetIds): int
    {
        return DB::table($observationTable)
            ->whereIn('instagram_source_set_id', $sourceSetIds)
            ->distinct()
            ->count($observedColumn);
    }
}
