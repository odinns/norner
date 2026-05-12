<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $canonical_key
 * @property string $event_kind
 * @property CarbonImmutable|null $ended_at
 * @property string|null $source_ts
 * @property string $source_file
 * @property int $source_row_index
 * @property string|null $platform
 * @property string|null $country
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property int|null $ms_played
 * @property string|null $track_name
 * @property string|null $artist_name
 * @property string|null $album_name
 * @property string|null $track_uri
 * @property string|null $episode_name
 * @property string|null $show_name
 * @property string|null $episode_uri
 * @property string|null $audiobook_title
 * @property string|null $audiobook_uri
 * @property string|null $audiobook_chapter_title
 * @property string|null $reason_start
 * @property string|null $reason_end
 * @property bool|null $shuffle
 * @property bool|null $skipped
 * @property bool|null $offline
 * @property string|null $offline_timestamp
 * @property bool|null $incognito_mode
 * @property array<string, mixed> $raw_payload
 * @property-read Collection<int, SpotifyListeningEventObservation> $observations
 */
class SpotifyListeningEvent extends Model
{
    protected $table = 'spotify_listening_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'ended_at' => 'immutable_datetime',
            'ms_played' => 'integer',
            'shuffle' => 'boolean',
            'skipped' => 'boolean',
            'offline' => 'boolean',
            'incognito_mode' => 'boolean',
            'raw_payload' => 'array',
        ];
    }

    /**
     * @return HasMany<SpotifyListeningEventObservation, $this>
     */
    public function observations(): HasMany
    {
        return $this->hasMany(SpotifyListeningEventObservation::class, 'spotify_listening_event_id');
    }
}
