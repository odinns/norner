<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_source_sets', function (Blueprint $table): void {
            $table->id();
            $table->string('source_locator')->unique();
            $table->string('access_mode', 32);
            $table->timestamps();
        });

        $this->createObservationTable('instagram_profile_snapshot_observations', 'instagram_profile_snapshot_id', 'instagram_profile_snapshots', 'instagram_source_set_id', 'instagram_source_sets', 'ig_profile_snapshot_obs_unique');
        $this->createObservationTable('instagram_post_observations', 'instagram_post_id', 'instagram_posts', 'instagram_source_set_id', 'instagram_source_sets', 'ig_post_obs_unique');
        $this->createObservationTable('instagram_media_ref_observations', 'instagram_media_ref_id', 'instagram_media_refs', 'instagram_source_set_id', 'instagram_source_sets', 'ig_media_ref_obs_unique');

        foreach ($this->linkedinObservationTables() as $table => $foreign) {
            $this->createObservationTable(
                table: $table,
                observedColumn: $foreign['column'],
                observedTable: $foreign['table'],
                sourceSetColumn: 'linkedin_archive_id',
                sourceSetTable: 'linkedin_archives',
                uniqueName: $foreign['unique'],
            );
        }
    }

    public function down(): void
    {
        foreach (array_reverse(array_keys($this->linkedinObservationTables())) as $table) {
            Schema::dropIfExists($table);
        }

        Schema::dropIfExists('instagram_media_ref_observations');
        Schema::dropIfExists('instagram_post_observations');
        Schema::dropIfExists('instagram_profile_snapshot_observations');
        Schema::dropIfExists('instagram_source_sets');
    }

    private function createObservationTable(
        string $table,
        string $observedColumn,
        string $observedTable,
        string $sourceSetColumn,
        string $sourceSetTable,
        string $uniqueName,
    ): void {
        Schema::create($table, function (Blueprint $table) use ($observedColumn, $observedTable, $sourceSetColumn, $sourceSetTable, $uniqueName): void {
            $table->id();
            $table->unsignedBigInteger($observedColumn);
            $table->unsignedBigInteger($sourceSetColumn);
            $table->string('source')->default('import');
            $table->timestamps();

            $table->unique([$observedColumn, $sourceSetColumn], $uniqueName);
            $table->foreign($observedColumn, $uniqueName.'_row_fk')->references('id')->on($observedTable)->cascadeOnDelete();
            $table->foreign($sourceSetColumn, $uniqueName.'_source_fk')->references('id')->on($sourceSetTable)->cascadeOnDelete();
        });
    }

    /**
     * @return array<string, array{column:string, table:string, unique:string}>
     */
    private function linkedinObservationTables(): array
    {
        return [
            'linkedin_position_observations' => ['column' => 'linkedin_position_id', 'table' => 'linkedin_positions', 'unique' => 'li_position_obs_unique'],
            'linkedin_education_record_observations' => ['column' => 'linkedin_education_record_id', 'table' => 'linkedin_education_records', 'unique' => 'li_education_obs_unique'],
            'linkedin_project_observations' => ['column' => 'linkedin_project_id', 'table' => 'linkedin_projects', 'unique' => 'li_project_obs_unique'],
            'linkedin_skill_observations' => ['column' => 'linkedin_skill_id', 'table' => 'linkedin_skills', 'unique' => 'li_skill_obs_unique'],
            'linkedin_language_observations' => ['column' => 'linkedin_language_id', 'table' => 'linkedin_languages', 'unique' => 'li_language_obs_unique'],
            'linkedin_connection_observations' => ['column' => 'linkedin_connection_id', 'table' => 'linkedin_connections', 'unique' => 'li_connection_obs_unique'],
            'linkedin_invitation_observations' => ['column' => 'linkedin_invitation_id', 'table' => 'linkedin_invitations', 'unique' => 'li_invitation_obs_unique'],
            'linkedin_recommendation_observations' => ['column' => 'linkedin_recommendation_id', 'table' => 'linkedin_recommendations', 'unique' => 'li_recommendation_obs_unique'],
            'linkedin_endorsement_observations' => ['column' => 'linkedin_endorsement_id', 'table' => 'linkedin_endorsements', 'unique' => 'li_endorsement_obs_unique'],
            'linkedin_conversation_observations' => ['column' => 'linkedin_conversation_id', 'table' => 'linkedin_conversations', 'unique' => 'li_conversation_obs_unique'],
            'linkedin_message_observations' => ['column' => 'linkedin_message_id', 'table' => 'linkedin_messages', 'unique' => 'li_message_obs_unique'],
            'linkedin_share_observations' => ['column' => 'linkedin_share_id', 'table' => 'linkedin_shares', 'unique' => 'li_share_obs_unique'],
            'linkedin_comment_observations' => ['column' => 'linkedin_comment_id', 'table' => 'linkedin_comments', 'unique' => 'li_comment_obs_unique'],
            'linkedin_reaction_observations' => ['column' => 'linkedin_reaction_id', 'table' => 'linkedin_reactions', 'unique' => 'li_reaction_obs_unique'],
            'linkedin_rich_media_observations' => ['column' => 'linkedin_rich_media_id', 'table' => 'linkedin_rich_media', 'unique' => 'li_rich_media_obs_unique'],
        ];
    }
};
