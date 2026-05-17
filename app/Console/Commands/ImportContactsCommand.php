<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Import\ImportContactsAction;
use App\Actions\Intake\RecordIntakeAction;
use App\Console\Commands\Concerns\InteractsWithImportConsole;
use App\Data\Intake\RecordIntakeData;
use Illuminate\Console\Command;

class ImportContactsCommand extends Command
{
    use InteractsWithImportConsole;

    protected $signature = 'import:contacts
        {source : Path to a MacBook AddressBook sqlite database, usually AddressBook-v22.abcddb}';

    protected $description = 'Import MacBook Contacts aliases for person normalization.';

    public function __construct(
        private readonly RecordIntakeAction $recordIntakeAction,
        private readonly ImportContactsAction $importContactsAction,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $source = $this->sourceArgument();

        $this->info("Recording intake for Contacts source: {$source}");

        $intakeResult = ($this->recordIntakeAction)(new RecordIntakeData(
            sourceType: 'contacts',
            accessMode: 'database',
            sourceLocator: $source,
            scopeSnapshot: [
                'accepted_root_paths' => [dirname($source)],
            ],
            importerOptions: [],
        ));

        $this->printIntakeSummary($intakeResult->intakeRecord->id, $intakeResult->reviewManifestPath);
        $this->info('Importing Contacts aliases');

        $importResult = ($this->importContactsAction)($intakeResult->dispatchPayload);

        $this->printImportCompletion(
            runId: $importResult->run->id,
            runStatus: $importResult->run->status,
            summary: $importResult->summary,
            labels: [
                'source_file' => 'Source file',
                'people' => 'Imported people',
                'aliases' => 'Imported aliases',
                'phone_aliases' => 'Phone aliases',
                'email_aliases' => 'Email aliases',
            ],
        );

        return self::SUCCESS;
    }
}
