<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $claude_transcript_id
 * @property string $event_key
 * @property int $line_number
 * @property string|null $event_type
 * @property string|null $role
 * @property CarbonImmutable|null $occurred_at
 * @property string|null $cwd
 * @property string|null $uuid
 * @property string|null $parent_uuid
 * @property bool $is_sidechain
 * @property string|null $agent_id
 * @property string|null $user_text
 * @property string|null $assistant_text
 * @property array<string, mixed> $raw_event
 */
class ClaudeTranscriptEvent extends Model
{
    protected $table = 'claude_transcript_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'line_number' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'is_sidechain' => 'boolean',
            'raw_event' => 'array',
        ];
    }
}
