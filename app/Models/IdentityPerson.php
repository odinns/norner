<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $display_name
 * @property string|null $sort_name
 * @property string $review_state
 * @property string|null $notes
 * @property-read Collection<int, IdentitySourceIdentity> $sourceIdentities
 * @property-read Collection<int, IdentityAlias> $aliases
 */
class IdentityPerson extends Model
{
    protected $table = 'identity_people';

    protected $guarded = [];

    /**
     * @return HasMany<IdentitySourceIdentity, $this>
     */
    public function sourceIdentities(): HasMany
    {
        return $this->hasMany(IdentitySourceIdentity::class, 'identity_person_id');
    }

    /**
     * @return HasMany<IdentityAlias, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(IdentityAlias::class, 'identity_person_id');
    }
}
