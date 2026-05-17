<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_people', function (Blueprint $table): void {
            $table->id();
            $table->string('display_name');
            $table->string('sort_name')->nullable()->index();
            $table->string('review_state', 32)->default('pending')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('identity_source_identities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('identity_person_id')->nullable()->constrained('identity_people')->nullOnDelete();
            $table->string('source_type', 64);
            $table->string('source_table', 96);
            $table->string('source_record_id');
            $table->string('source_ref')->unique();
            $table->string('display_label');
            $table->string('normalized_label')->index();
            $table->json('source_metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['source_type', 'source_table', 'source_record_id'],
                'identity_source_record_unique',
            );
            $table->index('identity_person_id', 'identity_source_person_idx');
        });

        Schema::create('identity_aliases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('identity_person_id')->constrained('identity_people')->cascadeOnDelete();
            $table->foreignId('source_identity_id')->nullable()->constrained('identity_source_identities')->nullOnDelete();
            $table->string('alias_type', 32);
            $table->string('value');
            $table->string('normalized_value');
            $table->string('source_channel', 64);
            $table->string('confidence', 32);
            $table->json('provenance')->nullable();
            $table->timestamps();

            $table->index(['alias_type', 'normalized_value'], 'identity_aliases_type_normalized_idx');
            $table->unique(
                ['identity_person_id', 'alias_type', 'normalized_value'],
                'identity_aliases_person_type_value_unique',
            );
        });

        Schema::create('identity_merge_candidates', function (Blueprint $table): void {
            $table->id();
            $table->string('candidate_key')->unique();
            $table->string('proposed_person_label');
            $table->json('source_identity_refs');
            $table->string('reason');
            $table->string('confidence', 32)->index();
            $table->json('evidence_summary');
            $table->string('status', 32)->default('pending')->index();
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_merge_candidates');
        Schema::dropIfExists('identity_aliases');
        Schema::dropIfExists('identity_source_identities');
        Schema::dropIfExists('identity_people');
    }
};
