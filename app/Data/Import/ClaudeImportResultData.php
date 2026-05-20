<?php

declare(strict_types=1);

namespace App\Data\Import;

use App\Models\Run;

final readonly class ClaudeImportResultData
{
    /**
     * @param  array{
     *     source_root:string,
     *     source_set_id:int,
     *     files:int,
     *     prompt_entries:int,
     *     transcripts:int,
     *     events:int,
     *     user_events:int,
     *     assistant_events:int,
     *     sidechain_events:int,
     *     plans:int,
     *     event_type_counts:array<string, int>
     * }  $summary
     */
    public function __construct(
        public Run $run,
        public array $summary,
    ) {}
}
