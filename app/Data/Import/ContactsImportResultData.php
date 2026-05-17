<?php

declare(strict_types=1);

namespace App\Data\Import;

use App\Models\Run;

/**
 * @phpstan-type ContactsImportSummary array{
 *     source_file:string,
 *     source_set_id:int,
 *     people:int,
 *     aliases:int,
 *     phone_aliases:int,
 *     email_aliases:int
 * }
 */
final readonly class ContactsImportResultData
{
    /**
     * @param  ContactsImportSummary  $summary
     */
    public function __construct(
        public Run $run,
        public array $summary,
    ) {}
}
