<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spotify_source_sets', function (Blueprint $table): void {
            $table->id();
            $table->string('source_key')->unique();
            $table->string('source_locator');
            $table->string('access_mode');
            $table->string('export_root_path');
            $table->string('export_kind');
            $table->json('source_files');
            $table->timestamps();
        });

        Schema::create('spotify_listening_events', function (Blueprint $table): void {
            $table->id();
            $table->string('canonical_key')->unique();
            $table->string('event_kind')->index();
            $table->timestamp('ended_at')->nullable()->index();
            $table->string('source_ts')->nullable()->index();
            $table->string('source_file')->index();
            $table->unsignedInteger('source_row_index');
            $table->string('platform')->nullable()->index();
            $table->string('country', 2)->nullable()->index();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->unsignedInteger('ms_played')->nullable()->index();
            $table->string('track_name')->nullable()->index();
            $table->string('artist_name')->nullable()->index();
            $table->string('album_name')->nullable()->index();
            $table->string('track_uri')->nullable()->index();
            $table->string('episode_name')->nullable()->index();
            $table->string('show_name')->nullable()->index();
            $table->string('episode_uri')->nullable()->index();
            $table->string('audiobook_title')->nullable()->index();
            $table->string('audiobook_uri')->nullable()->index();
            $table->string('audiobook_chapter_title')->nullable();
            $table->string('reason_start')->nullable()->index();
            $table->string('reason_end')->nullable()->index();
            $table->boolean('shuffle')->nullable()->index();
            $table->boolean('skipped')->nullable()->index();
            $table->boolean('offline')->nullable()->index();
            $table->string('offline_timestamp')->nullable();
            $table->boolean('incognito_mode')->nullable()->index();
            $table->json('raw_payload');
            $table->timestamps();

            $table->index(['ended_at', 'artist_name'], 'spotify_events_ended_artist_idx');
            $table->index(['ended_at', 'track_uri'], 'spotify_events_ended_track_uri_idx');
            $table->index(['ended_at', 'show_name'], 'spotify_events_ended_show_idx');
        });

        Schema::create('spotify_listening_event_observations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('spotify_listening_event_id');
            $table->unsignedBigInteger('spotify_source_set_id');
            $table->string('observation_source');
            $table->string('source_file');
            $table->unsignedInteger('source_row_index');
            $table->timestamps();

            $table->foreign('spotify_listening_event_id', 'spotify_event_obs_event_fk')
                ->references('id')
                ->on('spotify_listening_events')
                ->cascadeOnDelete();
            $table->foreign('spotify_source_set_id', 'spotify_event_obs_source_set_fk')
                ->references('id')
                ->on('spotify_source_sets')
                ->cascadeOnDelete();
            $table->unique(
                ['spotify_listening_event_id', 'spotify_source_set_id', 'source_file', 'source_row_index'],
                'spotify_event_observations_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spotify_listening_event_observations');
        Schema::dropIfExists('spotify_listening_events');
        Schema::dropIfExists('spotify_source_sets');
    }
};
