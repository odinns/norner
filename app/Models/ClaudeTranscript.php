<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $transcript_key
 * @property string $transcript_type
 * @property int|null $parent_session_id
 * @property string|null $session_id
 * @property string $transcript_path
 * @property string|null $project_path
 * @property string|null $cwd
 * @property string|null $agent_id
 * @property string|null $title
 * @property string|null $first_user_text
 * @property int $event_count
 * @property int $user_event_count
 * @property int $assistant_event_count
 * @property int $sidechain_event_count
 * @property array<string, int> $event_type_counts
 * @property string $content_sha256
 * @property CarbonImmutable|null $first_event_at
 * @property CarbonImmutable|null $last_event_at
 * @property CarbonImmutable|null $file_modified_at
 * @property array<string, mixed>|null $metadata
 */
class ClaudeTranscript extends Model
{
    protected $table = 'claude_transcripts';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'event_count' => 'integer',
            'user_event_count' => 'integer',
            'assistant_event_count' => 'integer',
            'sidechain_event_count' => 'integer',
            'event_type_counts' => 'array',
            'first_event_at' => 'immutable_datetime',
            'last_event_at' => 'immutable_datetime',
            'file_modified_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }
}
