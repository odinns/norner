<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $session_key
 * @property string|null $thread_id
 * @property string $session_path
 * @property string $content_sha256
 * @property int $line_count
 * @property array<string, int> $event_type_counts
 * @property CarbonImmutable|null $file_modified_at
 * @property array<string, mixed>|null $metadata
 * @property null $raw_transcript
 */
class CodexSessionManifest extends Model
{
    protected $table = 'codex_session_manifests';

    protected $guarded = [];

    public function getRawTranscriptAttribute(): null
    {
        return null;
    }

    protected function casts(): array
    {
        return [
            'line_count' => 'integer',
            'event_type_counts' => 'array',
            'file_modified_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }
}
