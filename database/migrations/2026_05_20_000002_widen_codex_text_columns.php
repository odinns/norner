<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('codex_threads', function (Blueprint $table): void {
            $table->text('session_path')->nullable()->change();
            $table->text('cwd')->nullable()->change();
            $table->text('title')->nullable()->change();
            $table->text('source')->nullable()->change();
            $table->text('sandbox_policy')->nullable()->change();
            $table->text('git_branch')->nullable()->change();
        });

        Schema::table('codex_prompt_history_entries', function (Blueprint $table): void {
            $table->text('cwd')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('codex_threads', function (Blueprint $table): void {
            $table->string('session_path')->nullable()->change();
            $table->string('cwd')->nullable()->change();
            $table->string('title')->nullable()->change();
            $table->string('source')->nullable()->change();
            $table->string('sandbox_policy')->nullable()->change();
            $table->string('git_branch')->nullable()->change();
        });

        Schema::table('codex_prompt_history_entries', function (Blueprint $table): void {
            $table->string('cwd')->nullable()->change();
        });
    }
};
