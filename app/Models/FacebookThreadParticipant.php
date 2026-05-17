<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacebookThreadParticipant extends Model
{
    protected $table = 'facebook_thread_participants';

    protected $guarded = [];

    /**
     * @return BelongsTo<FacebookThread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(FacebookThread::class, 'facebook_thread_id');
    }

    /**
     * @return BelongsTo<FacebookPerson, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(FacebookPerson::class, 'facebook_person_id');
    }
}
