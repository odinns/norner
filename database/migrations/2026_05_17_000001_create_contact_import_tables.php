<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_source_sets', function (Blueprint $table): void {
            $table->id();
            $table->string('source_key')->unique();
            $table->string('source_locator')->unique();
            $table->string('access_mode', 32)->default('database');
            $table->timestamps();
        });

        Schema::create('contact_people', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_source_set_id')->constrained('contact_source_sets')->cascadeOnDelete();
            $table->string('source_record_id');
            $table->string('display_name');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('organization')->nullable();
            $table->timestamps();

            $table->unique(['contact_source_set_id', 'source_record_id']);
            $table->index('display_name');
        });

        Schema::create('contact_aliases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_person_id')->constrained('contact_people')->cascadeOnDelete();
            $table->string('alias_type', 32);
            $table->string('value');
            $table->string('normalized_value');
            $table->string('source_table', 64);
            $table->string('source_record_id');
            $table->timestamps();

            $table->unique(
                ['contact_person_id', 'alias_type', 'normalized_value'],
                'contact_aliases_person_type_value_unique',
            );
            $table->index(['alias_type', 'normalized_value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_aliases');
        Schema::dropIfExists('contact_people');
        Schema::dropIfExists('contact_source_sets');
    }
};
