<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('codex_threads', 'tokens_used')) {
            return;
        }

        Schema::table('codex_threads', function (Blueprint $table): void {
            $table->dropColumn('tokens_used');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('codex_threads', 'tokens_used')) {
            return;
        }

        Schema::table('codex_threads', function (Blueprint $table): void {
            $table->unsignedBigInteger('tokens_used')->default(0)->after('approval_mode');
        });
    }
};
