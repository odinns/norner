<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $display_name
 * @property-read Collection<int, FacebookProfileSnapshot> $profileSnapshots
 * @property-read Collection<int, FacebookSocialEdge> $socialEdges
 * @property-read Collection<int, FacebookMessage> $messagesSent
 * @property-read Collection<int, FacebookThreadParticipant> $threadParticipations
 * @property-read Collection<int, FacebookReaction> $reactions
 * @property-read Collection<int, FacebookMessageReaction> $messageReactions
 */
class FacebookPerson extends Model
{
    protected $table = 'facebook_people';

    protected $guarded = [];

    /**
     * @return HasMany<FacebookProfileSnapshot, $this>
     */
    public function profileSnapshots(): HasMany
    {
        return $this->hasMany(FacebookProfileSnapshot::class, 'facebook_person_id');
    }

    /**
     * @return HasMany<FacebookSocialEdge, $this>
     */
    public function socialEdges(): HasMany
    {
        return $this->hasMany(FacebookSocialEdge::class, 'facebook_person_id');
    }

    /**
     * @return HasMany<FacebookMessage, $this>
     */
    public function messagesSent(): HasMany
    {
        return $this->hasMany(FacebookMessage::class, 'sender_facebook_person_id');
    }

    /**
     * @return HasMany<FacebookThreadParticipant, $this>
     */
    public function threadParticipations(): HasMany
    {
        return $this->hasMany(FacebookThreadParticipant::class, 'facebook_person_id');
    }

    /**
     * @return HasMany<FacebookReaction, $this>
     */
    public function reactions(): HasMany
    {
        return $this->hasMany(FacebookReaction::class, 'facebook_person_id');
    }

    /**
     * @return HasMany<FacebookMessageReaction, $this>
     */
    public function messageReactions(): HasMany
    {
        return $this->hasMany(FacebookMessageReaction::class, 'facebook_person_id');
    }
}
