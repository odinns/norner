<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('codex_source_sets', function (Blueprint $table): void {
            $table->id();
            $table->string('source_key')->unique();
            $table->string('source_locator');
            $table->string('access_mode');
            $table->boolean('is_sensitive')->default(true);
            $table->json('included_paths');
            $table->json('excluded_paths');
            $table->timestamps();
        });

        Schema::create('codex_threads', function (Blueprint $table): void {
            $table->id();
            $table->string('thread_id')->unique();
            $table->text('session_path')->nullable();
            $table->text('cwd')->nullable();
            $table->text('title')->nullable();
            $table->dateTime('thread_created_at')->nullable();
            $table->dateTime('thread_updated_at')->nullable();
            $table->text('source')->nullable();
            $table->string('model_provider')->nullable();
            $table->string('model')->nullable();
            $table->string('cli_version')->nullable();
            $table->text('sandbox_policy')->nullable();
            $table->string('approval_mode')->nullable();
            $table->unsignedBigInteger('tokens_used')->default(0);
            $table->boolean('has_user_event')->default(false);
            $table->boolean('archived')->default(false);
            $table->dateTime('archived_at')->nullable();
            $table->string('git_sha')->nullable();
            $table->text('git_branch')->nullable();
            $table->text('git_origin_url')->nullable();
            $table->string('agent_nickname')->nullable();
            $table->string('agent_role')->nullable();
            $table->string('memory_mode')->nullable();
            $table->string('reasoning_effort')->nullable();
            $table->text('agent_path')->nullable();
            $table->text('first_user_message')->nullable();
            $table->text('preview')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('codex_prompt_history_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('entry_key')->unique();
            $table->string('thread_id')->nullable()->index();
            $table->text('cwd')->nullable();
            $table->dateTime('prompted_at')->nullable();
            $table->text('prompt');
            $table->json('raw_entry')->nullable();
            $table->timestamps();
        });

        Schema::create('codex_session_manifests', function (Blueprint $table): void {
            $table->id();
            $table->string('session_key')->unique();
            $table->string('thread_id')->nullable()->index();
            $table->text('session_path');
            $table->string('content_sha256');
            $table->unsignedInteger('line_count');
            $table->json('event_type_counts');
            $table->dateTime('file_modified_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('codex_thread_observations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('codex_source_set_id')->constrained('codex_source_sets')->cascadeOnDelete();
            $table->foreignId('codex_thread_id')->constrained('codex_threads')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['codex_source_set_id', 'codex_thread_id'], 'codex_thread_observations_unique');
        });

        Schema::create('codex_prompt_history_observations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('codex_source_set_id');
            $table->unsignedBigInteger('codex_prompt_history_entry_id');
            $table->timestamps();

            $table->unique(['codex_source_set_id', 'codex_prompt_history_entry_id'], 'codex_prompt_observations_unique');
            $table->foreign('codex_source_set_id', 'codex_prompt_obs_source_fk')->references('id')->on('codex_source_sets')->cascadeOnDelete();
            $table->foreign('codex_prompt_history_entry_id', 'codex_prompt_obs_entry_fk')->references('id')->on('codex_prompt_history_entries')->cascadeOnDelete();
        });

        Schema::create('codex_session_manifest_observations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('codex_source_set_id');
            $table->unsignedBigInteger('codex_session_manifest_id');
            $table->timestamps();

            $table->unique(['codex_source_set_id', 'codex_session_manifest_id'], 'codex_session_observations_unique');
            $table->foreign('codex_source_set_id', 'codex_session_obs_source_fk')->references('id')->on('codex_source_sets')->cascadeOnDelete();
            $table->foreign('codex_session_manifest_id', 'codex_session_obs_manifest_fk')->references('id')->on('codex_session_manifests')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('codex_session_manifest_observations');
        Schema::dropIfExists('codex_prompt_history_observations');
        Schema::dropIfExists('codex_thread_observations');
        Schema::dropIfExists('codex_session_manifests');
        Schema::dropIfExists('codex_prompt_history_entries');
        Schema::dropIfExists('codex_threads');
        Schema::dropIfExists('codex_source_sets');
    }
};
