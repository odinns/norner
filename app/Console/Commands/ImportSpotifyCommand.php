<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Import\ImportSpotifyAction;
use App\Actions\Intake\RecordIntakeAction;
use App\Console\Commands\Concerns\InteractsWithImportConsole;
use Illuminate\Console\Command;

class ImportSpotifyCommand extends Command
{
    use InteractsWithImportConsole;

    protected $signature = 'import:spotify
        {source : Path to an extracted Spotify export root or Spotify Extended Streaming History folder}';

    protected $description = 'Import Spotify Extended Streaming History JSON into canonical MySQL tables.';

    public function __construct(
        private readonly RecordIntakeAction $recordIntakeAction,
        private readonly ImportSpotifyAction $importSpotifyAction,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $source = $this->sourceArgument();
        $accessMode = $this->resolveFilesystemAccessMode($source);
        $scopeSnapshot = [
            'accepted_root_paths' => [is_file($source) ? dirname($source) : $source],
        ];

        $this->info("Recording intake for Spotify source: {$source}");

        $intakeResult = $this->recordImportIntake(
            recordIntakeAction: $this->recordIntakeAction,
            sourceType: 'spotify',
            accessMode: $accessMode,
            sourceLocator: $source,
            scopeSnapshot: $scopeSnapshot,
        );

        $this->printIntakeSummary($intakeResult->intakeRecord->id, $intakeResult->reviewManifestPath);
        $this->info('Importing Spotify listening history');

        $importResult = ($this->importSpotifyAction)($intakeResult->dispatchPayload);

        $this->printImportCompletion(
            runId: $importResult->run->id,
            runStatus: $importResult->run->status,
            summary: $importResult->summary,
            labels: [
                'source_files' => 'Source files',
                'events' => 'Imported events',
                'inserted_events' => 'Inserted events',
                'reobserved_events' => 'Reobserved events',
                'track_events' => 'Track events',
                'episode_events' => 'Episode events',
                'audiobook_events' => 'Audiobook events',
                'video_events' => 'Video events',
                'unknown_events' => 'Unknown events',
            ],
        );

        return self::SUCCESS;
    }
}
