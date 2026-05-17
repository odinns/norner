<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $contact_source_set_id
 * @property string $source_record_id
 * @property string $display_name
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $organization
 * @property-read ContactSourceSet $sourceSet
 * @property-read Collection<int, ContactAlias> $aliases
 */
class ContactPerson extends Model
{
    protected $table = 'contact_people';

    protected $guarded = [];

    /**
     * @return BelongsTo<ContactSourceSet, $this>
     */
    public function sourceSet(): BelongsTo
    {
        return $this->belongsTo(ContactSourceSet::class, 'contact_source_set_id');
    }

    /**
     * @return HasMany<ContactAlias, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(ContactAlias::class, 'contact_person_id');
    }
}
