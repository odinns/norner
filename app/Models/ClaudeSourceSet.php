<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $source_key
 * @property string $source_locator
 * @property string $access_mode
 * @property bool $is_sensitive
 * @property array<int, string> $included_paths
 * @property array<int, string> $excluded_paths
 */
class ClaudeSourceSet extends Model
{
    protected $table = 'claude_source_sets';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_sensitive' => 'boolean',
            'included_paths' => 'array',
            'excluded_paths' => 'array',
        ];
    }
}
