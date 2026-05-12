<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Spotify\BuildSpotifyListeningWindowEvidenceAction;
use App\Console\Commands\Concerns\InteractsWithSourcePageHandoffConsole;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

class BuildSpotifyListeningWindowEvidenceCommand extends Command
{
    use InteractsWithSourcePageHandoffConsole;

    protected $signature = 'evidence:spotify-listening-window
        {--run-id= : Explicit successful Spotify import run id to build from}
        {--from= : UTC start date, YYYY-MM-DD}
        {--to= : UTC end date, YYYY-MM-DD}
        {--json : Print the generated artifact JSON}';

    protected $description = 'Build bounded Spotify listening-window evidence from canonical rows.';

    public function __construct(
        private readonly BuildSpotifyListeningWindowEvidenceAction $buildSpotifyListeningWindowEvidenceAction,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $runId = $this->resolveRequestedOrLatestRunId(
            operation: 'spotify-import',
            errorMessage: 'No successful Spotify import run is available for listening-window evidence.',
        );
        $fromOption = $this->option('from');
        $toOption = $this->option('to');
        $from = is_string($fromOption) && $fromOption !== '' ? $fromOption : null;
        $to = is_string($toOption) && $toOption !== '' ? $toOption : null;

        if ($from === null || $to === null) {
            throw new InvalidArgumentException('Both --from and --to are required for Spotify listening-window evidence.');
        }

        $this->info('Building Spotify listening-window evidence');
        $this->line("Using run id: {$runId}");
        $this->line("Window: {$from} through {$to}");

        $result = ($this->buildSpotifyListeningWindowEvidenceAction)(
            runId: $runId,
            from: $from,
            to: $to,
        );

        $this->line('Matched events: '.$result->matchedCount);
        $this->line('Artifact: '.$result->path);

        if ($this->option('json') === true) {
            $this->line((string) File::get($result->path));
        }

        return self::SUCCESS;
    }
}
