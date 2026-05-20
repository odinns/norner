<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claude_source_sets', function (Blueprint $table): void {
            $table->id();
            $table->string('source_key')->unique();
            $table->string('source_locator');
            $table->string('access_mode');
            $table->boolean('is_sensitive')->default(true);
            $table->json('included_paths');
            $table->json('excluded_paths');
            $table->timestamps();
        });

        Schema::create('claude_prompt_history_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('entry_key')->unique();
            $table->string('session_id')->nullable()->index();
            $table->text('cwd')->nullable();
            $table->dateTime('prompted_at')->nullable();
            $table->longText('prompt');
            $table->json('raw_entry')->nullable();
            $table->timestamps();
        });

        Schema::create('claude_transcripts', function (Blueprint $table): void {
            $table->id();
            $table->string('transcript_key')->unique();
            $table->string('transcript_type')->index();
            $table->foreignId('parent_session_id')->nullable()->constrained('claude_transcripts')->nullOnDelete();
            $table->string('session_id')->nullable()->index();
            $table->text('transcript_path');
            $table->text('project_path')->nullable();
            $table->text('cwd')->nullable();
            $table->string('agent_id')->nullable()->index();
            $table->text('title')->nullable();
            $table->longText('first_user_text')->nullable();
            $table->unsignedInteger('event_count')->default(0);
            $table->unsignedInteger('user_event_count')->default(0);
            $table->unsignedInteger('assistant_event_count')->default(0);
            $table->unsignedInteger('sidechain_event_count')->default(0);
            $table->json('event_type_counts');
            $table->string('content_sha256');
            $table->dateTime('first_event_at')->nullable();
            $table->dateTime('last_event_at')->nullable();
            $table->dateTime('file_modified_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('claude_transcript_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('claude_transcript_id')->constrained('claude_transcripts')->cascadeOnDelete();
            $table->string('event_key')->unique();
            $table->unsignedInteger('line_number');
            $table->string('event_type')->nullable()->index();
            $table->string('role')->nullable()->index();
            $table->dateTime('occurred_at')->nullable();
            $table->text('cwd')->nullable();
            $table->string('uuid')->nullable()->index();
            $table->string('parent_uuid')->nullable()->index();
            $table->boolean('is_sidechain')->default(false);
            $table->string('agent_id')->nullable()->index();
            $table->longText('user_text')->nullable();
            $table->longText('assistant_text')->nullable();
            $table->json('raw_event');
            $table->timestamps();
        });

        Schema::create('claude_saved_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('plan_key')->unique();
            $table->text('plan_path');
            $table->text('title')->nullable();
            $table->longText('body');
            $table->string('content_sha256');
            $table->dateTime('file_modified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('claude_prompt_history_observations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('claude_source_set_id');
            $table->unsignedBigInteger('claude_prompt_history_entry_id');
            $table->timestamps();
            $table->unique(['claude_source_set_id', 'claude_prompt_history_entry_id'], 'claude_prompt_observations_unique');
            $table->foreign('claude_source_set_id', 'claude_prompt_obs_source_fk')->references('id')->on('claude_source_sets')->cascadeOnDelete();
            $table->foreign('claude_prompt_history_entry_id', 'claude_prompt_obs_entry_fk')->references('id')->on('claude_prompt_history_entries')->cascadeOnDelete();
        });

        Schema::create('claude_transcript_observations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('claude_source_set_id');
            $table->unsignedBigInteger('claude_transcript_id');
            $table->timestamps();
            $table->unique(['claude_source_set_id', 'claude_transcript_id'], 'claude_transcript_observations_unique');
            $table->foreign('claude_source_set_id', 'claude_transcript_obs_source_fk')->references('id')->on('claude_source_sets')->cascadeOnDelete();
            $table->foreign('claude_transcript_id', 'claude_transcript_obs_transcript_fk')->references('id')->on('claude_transcripts')->cascadeOnDelete();
        });

        Schema::create('claude_transcript_event_observations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('claude_source_set_id');
            $table->unsignedBigInteger('claude_transcript_event_id');
            $table->timestamps();
            $table->unique(['claude_source_set_id', 'claude_transcript_event_id'], 'claude_event_observations_unique');
            $table->foreign('claude_source_set_id', 'claude_event_obs_source_fk')->references('id')->on('claude_source_sets')->cascadeOnDelete();
            $table->foreign('claude_transcript_event_id', 'claude_event_obs_event_fk')->references('id')->on('claude_transcript_events')->cascadeOnDelete();
        });

        Schema::create('claude_saved_plan_observations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('claude_source_set_id');
            $table->unsignedBigInteger('claude_saved_plan_id');
            $table->timestamps();
            $table->unique(['claude_source_set_id', 'claude_saved_plan_id'], 'claude_plan_observations_unique');
            $table->foreign('claude_source_set_id', 'claude_plan_obs_source_fk')->references('id')->on('claude_source_sets')->cascadeOnDelete();
            $table->foreign('claude_saved_plan_id', 'claude_plan_obs_plan_fk')->references('id')->on('claude_saved_plans')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claude_saved_plan_observations');
        Schema::dropIfExists('claude_transcript_event_observations');
        Schema::dropIfExists('claude_transcript_observations');
        Schema::dropIfExists('claude_prompt_history_observations');
        Schema::dropIfExists('claude_saved_plans');
        Schema::dropIfExists('claude_transcript_events');
        Schema::dropIfExists('claude_transcripts');
        Schema::dropIfExists('claude_prompt_history_entries');
        Schema::dropIfExists('claude_source_sets');
    }
};
