<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $spotify_listening_event_id
 * @property int $spotify_source_set_id
 * @property string $observation_source
 * @property string $source_file
 * @property int $source_row_index
 * @property-read SpotifyListeningEvent $event
 * @property-read SpotifySourceSet $sourceSet
 */
class SpotifyListeningEventObservation extends Model
{
    protected $table = 'spotify_listening_event_observations';

    protected $guarded = [];

    /**
     * @return BelongsTo<SpotifyListeningEvent, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(SpotifyListeningEvent::class, 'spotify_listening_event_id');
    }

    /**
     * @return BelongsTo<SpotifySourceSet, $this>
     */
    public function sourceSet(): BelongsTo
    {
        return $this->belongsTo(SpotifySourceSet::class, 'spotify_source_set_id');
    }
}
