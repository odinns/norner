<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Actions\Import\Support\SourcePageHandoffSupport;
use App\Data\Import\WikiCompilationHandoffData;
use App\Models\LinkedinProfileSnapshot;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BuildLinkedInSourcePageHandoffAction
{
    private const array OBSERVATION_TABLES = [
        'positions' => ['table' => 'linkedin_position_observations', 'column' => 'linkedin_position_id'],
        'education_records' => ['table' => 'linkedin_education_record_observations', 'column' => 'linkedin_education_record_id'],
        'projects' => ['table' => 'linkedin_project_observations', 'column' => 'linkedin_project_id'],
        'skills' => ['table' => 'linkedin_skill_observations', 'column' => 'linkedin_skill_id'],
        'languages' => ['table' => 'linkedin_language_observations', 'column' => 'linkedin_language_id'],
        'connections' => ['table' => 'linkedin_connection_observations', 'column' => 'linkedin_connection_id'],
        'invitations' => ['table' => 'linkedin_invitation_observations', 'column' => 'linkedin_invitation_id'],
        'recommendations' => ['table' => 'linkedin_recommendation_observations', 'column' => 'linkedin_recommendation_id'],
        'endorsements' => ['table' => 'linkedin_endorsement_observations', 'column' => 'linkedin_endorsement_id'],
        'conversations' => ['table' => 'linkedin_conversation_observations', 'column' => 'linkedin_conversation_id'],
        'messages' => ['table' => 'linkedin_message_observations', 'column' => 'linkedin_message_id'],
        'shares' => ['table' => 'linkedin_share_observations', 'column' => 'linkedin_share_id'],
        'comments' => ['table' => 'linkedin_comment_observations', 'column' => 'linkedin_comment_id'],
        'reactions' => ['table' => 'linkedin_reaction_observations', 'column' => 'linkedin_reaction_id'],
        'rich_media' => ['table' => 'linkedin_rich_media_observations', 'column' => 'linkedin_rich_media_id'],
    ];

    private const array CANONICAL_TABLES = [
        'linkedin_archives',
        'linkedin_people',
        'linkedin_profile_snapshots',
        'linkedin_positions',
        'linkedin_position_observations',
        'linkedin_education_records',
        'linkedin_education_record_observations',
        'linkedin_projects',
        'linkedin_project_observations',
        'linkedin_skills',
        'linkedin_skill_observations',
        'linkedin_languages',
        'linkedin_language_observations',
        'linkedin_connections',
        'linkedin_connection_observations',
        'linkedin_invitations',
        'linkedin_invitation_observations',
        'linkedin_recommendations',
        'linkedin_recommendation_observations',
        'linkedin_endorsements',
        'linkedin_endorsement_observations',
        'linkedin_conversations',
        'linkedin_conversation_observations',
        'linkedin_messages',
        'linkedin_message_observations',
        'linkedin_message_attachments',
        'linkedin_shares',
        'linkedin_share_observations',
        'linkedin_comments',
        'linkedin_comment_observations',
        'linkedin_reactions',
        'linkedin_reaction_observations',
        'linkedin_rich_media',
        'linkedin_rich_media_observations',
    ];

    public function __construct(
        private readonly SourcePageHandoffSupport $sourcePageHandoffSupport,
    ) {}

    public function __invoke(int $runId): WikiCompilationHandoffData
    {
        $boundary = $this->sourcePageHandoffSupport->resolveRunBoundary(
            runId: $runId,
            operation: 'linkedin-import',
            errorMessage: 'Run does not describe a successful LinkedIn import.',
        );

        $run = $boundary['run'];
        $sourceLocator = $boundary['source_locator'];
        $scopeSnapshot = $boundary['scope_snapshot'];
        $archiveIds = $this->sourcePageHandoffSupport->resolveSourceSetIds('linkedin_archives', $sourceLocator);

        if ($archiveIds === []) {
            throw new InvalidArgumentException('No canonical LinkedIn rows were found for the requested run.');
        }

        $rowCounts = [
            'source_sets' => count($archiveIds),
            'profile_snapshots' => LinkedinProfileSnapshot::query()->whereIn('linkedin_archive_id', $archiveIds)->count(),
            'attachments' => $this->countAttachmentsForObservedMessages($archiveIds),
        ];

        foreach (self::OBSERVATION_TABLES as $key => $config) {
            $rowCounts[$key] = $this->countObserved($config['table'], $config['column'], $archiveIds);
        }

        $canonicalScope = [
            'source_locator' => $this->sourcePageHandoffSupport->normalizePath($sourceLocator),
            'accepted_root_paths' => $this->sourcePageHandoffSupport->normalizePaths(
                $scopeSnapshot['accepted_root_paths'] ?? []
            ),
            'tables' => self::CANONICAL_TABLES,
            'source_set_ids' => $archiveIds,
            'handoff_scope' => [
                'source_set_ids' => $archiveIds,
            ],
            'row_counts' => $rowCounts,
        ];

        return new WikiCompilationHandoffData(
            sourceType: 'linkedin',
            handoffType: 'source-pages',
            owningRunId: $run->id,
            canonicalScope: $canonicalScope,
        );
    }

    /**
     * @param  list<int>  $archiveIds
     */
    private function countObserved(string $observationTable, string $observedColumn, array $archiveIds): int
    {
        return DB::table($observationTable)
            ->whereIn('linkedin_archive_id', $archiveIds)
            ->distinct()
            ->count($observedColumn);
    }

    /**
     * @param  list<int>  $archiveIds
     */
    private function countAttachmentsForObservedMessages(array $archiveIds): int
    {
        return DB::table('linkedin_message_attachments')
            ->join('linkedin_message_observations', 'linkedin_message_observations.linkedin_message_id', '=', 'linkedin_message_attachments.linkedin_message_id')
            ->whereIn('linkedin_message_observations.linkedin_archive_id', $archiveIds)
            ->count();
    }
}
