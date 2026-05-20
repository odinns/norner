<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $plan_key
 * @property string $plan_path
 * @property string|null $title
 * @property string $body
 * @property string $content_sha256
 * @property CarbonImmutable|null $file_modified_at
 */
class ClaudeSavedPlan extends Model
{
    protected $table = 'claude_saved_plans';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'file_modified_at' => 'immutable_datetime',
        ];
    }
}
