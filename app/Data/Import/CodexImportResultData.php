<?php

declare(strict_types=1);

namespace App\Data\Import;

use App\Models\Run;

final readonly class CodexImportResultData
{
    /**
     * @param  array{
     *     source_root:string,
     *     source_set_id:int,
     *     threads:int,
     *     prompt_entries:int,
     *     session_manifests:int
     * }  $summary
     */
    public function __construct(
        public Run $run,
        public array $summary,
    ) {}
}
