<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $candidate_key
 * @property string $proposed_person_label
 * @property list<string> $source_identity_refs
 * @property string $reason
 * @property string $confidence
 * @property array<string, mixed> $evidence_summary
 * @property string $status
 * @property string|null $review_note
 * @property CarbonImmutable|null $reviewed_at
 */
class IdentityMergeCandidate extends Model
{
    protected $table = 'identity_merge_candidates';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'source_identity_refs' => 'array',
            'evidence_summary' => 'array',
            'reviewed_at' => 'immutable_datetime',
        ];
    }
}
