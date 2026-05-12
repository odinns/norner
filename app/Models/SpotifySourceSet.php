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
 * @property string $export_root_path
 * @property string $export_kind
 * @property list<string> $source_files
 * @property-read Collection<int, SpotifyListeningEventObservation> $observations
 */
class SpotifySourceSet extends Model
{
    protected $table = 'spotify_source_sets';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'source_files' => 'array',
        ];
    }

    /**
     * @return HasMany<SpotifyListeningEventObservation, $this>
     */
    public function observations(): HasMany
    {
        return $this->hasMany(SpotifyListeningEventObservation::class, 'spotify_source_set_id');
    }
}
