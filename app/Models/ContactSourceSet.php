<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $source_key
 * @property string $source_locator
 * @property string $access_mode
 * @property-read Collection<int, ContactPerson> $people
 */
class ContactSourceSet extends Model
{
    protected $table = 'contact_source_sets';

    protected $guarded = [];

    /**
     * @return HasMany<ContactPerson, $this>
     */
    public function people(): HasMany
    {
        return $this->hasMany(ContactPerson::class, 'contact_source_set_id');
    }
}
