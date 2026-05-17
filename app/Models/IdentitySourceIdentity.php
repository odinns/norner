<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $identity_person_id
 * @property string $source_type
 * @property string $source_table
 * @property string $source_record_id
 * @property string $source_ref
 * @property string $display_label
 * @property string $normalized_label
 * @property array<string, mixed>|null $source_metadata
 * @property-read IdentityPerson|null $person
 * @property-read Collection<int, IdentityAlias> $aliases
 */
class IdentitySourceIdentity extends Model
{
    protected $table = 'identity_source_identities';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'source_metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<IdentityPerson, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(IdentityPerson::class, 'identity_person_id');
    }

    /**
     * @return HasMany<IdentityAlias, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(IdentityAlias::class, 'source_identity_id');
    }
}
