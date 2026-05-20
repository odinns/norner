<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $thread_id
 * @property string|null $session_path
 * @property string|null $cwd
 * @property string|null $title
 * @property CarbonImmutable|null $thread_created_at
 * @property CarbonImmutable|null $thread_updated_at
 * @property string|null $source
 * @property string|null $model_provider
 * @property string|null $model
 * @property string|null $cli_version
 * @property string|null $sandbox_policy
 * @property string|null $approval_mode
 * @property int $tokens_used
 * @property bool $has_user_event
 * @property bool $archived
 * @property CarbonImmutable|null $archived_at
 * @property string|null $git_sha
 * @property string|null $git_branch
 * @property string|null $git_origin_url
 * @property string|null $agent_nickname
 * @property string|null $agent_role
 * @property string|null $memory_mode
 * @property string|null $reasoning_effort
 * @property string|null $agent_path
 * @property string|null $first_user_message
 * @property string|null $preview
 * @property array<string, mixed>|null $metadata
 */
class CodexThread extends Model
{
    protected $table = 'codex_threads';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'thread_created_at' => 'immutable_datetime',
            'thread_updated_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'tokens_used' => 'integer',
            'has_user_event' => 'boolean',
            'archived' => 'boolean',
            'metadata' => 'array',
        ];
    }
}
