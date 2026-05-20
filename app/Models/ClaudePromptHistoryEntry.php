<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $entry_key
 * @property string|null $session_id
 * @property string|null $cwd
 * @property CarbonImmutable|null $prompted_at
 * @property string $prompt
 * @property array<string, mixed>|null $raw_entry
 */
class ClaudePromptHistoryEntry extends Model
{
    protected $table = 'claude_prompt_history_entries';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'prompted_at' => 'immutable_datetime',
            'raw_entry' => 'array',
        ];
    }
}
