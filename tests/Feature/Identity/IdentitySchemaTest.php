<?php

declare(strict_types=1);

use App\Models\IdentityAlias;
use App\Models\IdentityPerson;
use App\Models\IdentitySourceIdentity;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('creates the identity tables with the lookup contracts identity review needs', function (): void {
    expect(Schema::hasTable('identity_people'))->toBeTrue()
        ->and(Schema::hasTable('identity_source_identities'))->toBeTrue()
        ->and(Schema::hasTable('identity_aliases'))->toBeTrue()
        ->and(Schema::hasTable('identity_merge_candidates'))->toBeTrue();

    expect(mysqlIndexColumns('identity_source_identities')['identity_source_record_unique'] ?? null)->toBe([
        'source_type',
        'source_table',
        'source_record_id',
    ]);
    expect(mysqlIndexColumns('identity_aliases')['identity_aliases_type_normalized_idx'] ?? null)->toBe([
        'alias_type',
        'normalized_value',
    ]);
    expect(mysqlIndexColumns('identity_aliases')['identity_aliases_person_type_value_unique'] ?? null)->toBe([
        'identity_person_id',
        'alias_type',
        'normalized_value',
    ]);
});

it('keeps source identities unique and allows source-derived or operator-curated aliases', function (): void {
    $person = IdentityPerson::query()->create([
        'display_name' => 'Alma Ducheyne',
        'sort_name' => 'Ducheyne, Alma',
        'review_state' => 'reviewed',
    ]);
    $sourceIdentity = IdentitySourceIdentity::query()->create([
        'source_type' => 'facebook',
        'source_table' => 'facebook_people',
        'source_record_id' => '42',
        'source_ref' => 'facebook_people:42',
        'display_label' => 'Alma Dragon',
        'normalized_label' => 'alma dragon',
        'identity_person_id' => $person->id,
    ]);

    IdentityAlias::query()->create([
        'identity_person_id' => $person->id,
        'source_identity_id' => $sourceIdentity->id,
        'alias_type' => 'name',
        'value' => 'Alma Dragon',
        'normalized_value' => 'alma dragon',
        'source_channel' => 'facebook',
        'confidence' => 'high',
        'provenance' => ['source_ref' => 'facebook_people:42'],
    ]);
    IdentityAlias::query()->create([
        'identity_person_id' => $person->id,
        'source_identity_id' => null,
        'alias_type' => 'name',
        'value' => 'Alma Ducheyne',
        'normalized_value' => 'alma ducheyne',
        'source_channel' => 'operator',
        'confidence' => 'high',
        'provenance' => ['review' => 'operator curated'],
    ]);

    expect($person->sourceIdentities)->toHaveCount(1)
        ->and($person->aliases)->toHaveCount(2)
        ->and($sourceIdentity->person?->is($person))->toBeTrue();
});

it('rejects duplicate source identities and duplicate person aliases', function (): void {
    $person = IdentityPerson::query()->create([
        'display_name' => 'Alma Ducheyne',
        'review_state' => 'reviewed',
    ]);

    IdentitySourceIdentity::query()->create([
        'source_type' => 'facebook',
        'source_table' => 'facebook_people',
        'source_record_id' => '42',
        'source_ref' => 'facebook_people:42',
        'display_label' => 'Duplicate',
        'normalized_label' => 'duplicate',
    ]);
    expect(fn () => IdentitySourceIdentity::query()->create([
        'source_type' => 'facebook',
        'source_table' => 'facebook_people',
        'source_record_id' => '42',
        'source_ref' => 'facebook_people:42',
        'display_label' => 'Duplicate',
        'normalized_label' => 'duplicate',
    ]))->toThrow(QueryException::class);

    IdentityAlias::query()->create([
        'identity_person_id' => $person->id,
        'alias_type' => 'name',
        'value' => 'Alma',
        'normalized_value' => 'alma',
        'source_channel' => 'operator',
        'confidence' => 'high',
    ]);
    expect(fn () => IdentityAlias::query()->create([
        'identity_person_id' => $person->id,
        'alias_type' => 'name',
        'value' => 'Alma',
        'normalized_value' => 'alma',
        'source_channel' => 'operator',
        'confidence' => 'high',
    ]))->toThrow(QueryException::class);
});

/**
 * @return array<string, list<string>>
 */
function mysqlIndexColumns(string $table): array
{
    $indexes = Schema::getIndexes($table);
    $columnsByIndex = [];

    foreach ($indexes as $index) {
        if (! isset($index['name'], $index['columns'])) {
            continue;
        }
        if (! is_array($index['columns'])) {
            continue;
        }
        $columnsByIndex[(string) $index['name']] = array_values($index['columns']);
    }

    return $columnsByIndex;
}
