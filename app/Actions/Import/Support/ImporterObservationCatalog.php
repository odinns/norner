<?php

declare(strict_types=1);

namespace App\Actions\Import\Support;

/**
 * @phpstan-type FamilyConfig array{canonical_table:string, observation_table:string, observed_key:string, canonical_key?:string, source_set_key?:string, observation_source_set_key?:string}
 */
class ImporterObservationCatalog
{
    public const array SOURCES = ['twitter', 'instagram', 'linkedin'];

    public const array TWITTER_FAMILIES = [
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

    public const array INSTAGRAM_FAMILIES = [
        'profile_snapshots' => [
            'canonical_table' => 'instagram_profile_snapshots',
            'observation_table' => 'instagram_profile_snapshot_observations',
            'observed_key' => 'instagram_profile_snapshot_id',
            'observation_source_set_key' => 'instagram_source_set_id',
        ],
        'posts' => [
            'canonical_table' => 'instagram_posts',
            'observation_table' => 'instagram_post_observations',
            'observed_key' => 'instagram_post_id',
            'observation_source_set_key' => 'instagram_source_set_id',
        ],
        'media_refs' => [
            'canonical_table' => 'instagram_media_refs',
            'observation_table' => 'instagram_media_ref_observations',
            'observed_key' => 'instagram_media_ref_id',
            'observation_source_set_key' => 'instagram_source_set_id',
        ],
    ];

    public const array LINKEDIN_FAMILIES = [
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
}
