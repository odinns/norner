<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $contact_person_id
 * @property string $alias_type
 * @property string $value
 * @property string $normalized_value
 * @property string $source_table
 * @property string $source_record_id
 * @property-read ContactPerson $person
 */
class ContactAlias extends Model
{
    protected $table = 'contact_aliases';

    protected $guarded = [];

    /**
     * @return BelongsTo<ContactPerson, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(ContactPerson::class, 'contact_person_id');
    }
}
