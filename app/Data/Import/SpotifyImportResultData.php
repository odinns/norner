<?php

declare(strict_types=1);

namespace App\Data\Import;

use App\Models\Run;

final readonly class SpotifyImportResultData
{
    /**
     * @param  array{
     *     source_file:string,
     *     source_set_id:int,
     *     source_files:int,
     *     events:int,
     *     inserted_events:int,
     *     reobserved_events:int,
     *     track_events:int,
     *     episode_events:int,
     *     audiobook_events:int,
     *     video_events:int,
     *     unknown_events:int
     * }  $summary
     */
    public function __construct(
        public Run $run,
        public array $summary,
    ) {}
}
