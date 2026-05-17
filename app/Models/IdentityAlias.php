<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $identity_person_id
 * @property int|null $source_identity_id
 * @property string $alias_type
 * @property string $value
 * @property string $normalized_value
 * @property string $source_channel
 * @property string $confidence
 * @property array<string, mixed>|null $provenance
 * @property-read IdentityPerson $person
 * @property-read IdentitySourceIdentity|null $sourceIdentity
 */
class IdentityAlias extends Model
{
    protected $table = 'identity_aliases';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'provenance' => 'array',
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
     * @return BelongsTo<IdentitySourceIdentity, $this>
     */
    public function sourceIdentity(): BelongsTo
    {
        return $this->belongsTo(IdentitySourceIdentity::class, 'source_identity_id');
    }
}
