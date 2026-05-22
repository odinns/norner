<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Import\AuditImporterObservationsAction;
use Illuminate\Console\Command;
use InvalidArgumentException;

class AuditImporterObservationsCommand extends Command
{
    protected $signature = 'importer-observations:audit
        {--source= : Limit audit to twitter, instagram, or linkedin}
        {--json : Print machine-readable JSON}';

    protected $description = 'Audit importer observation coverage for Twitter, Instagram, and LinkedIn.';

    public function __construct(
        private readonly AuditImporterObservationsAction $auditImporterObservationsAction,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $source = $this->option('source');
        $source = is_string($source) && $source !== '' ? $source : null;

        try {
            $report = ($this->auditImporterObservationsAction)($source);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($this->option('json') === true) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $this->info('Importer observation audit');

        /** @var array<string, array{source_set_count:int, families:array<string, array{canonical_rows:int, observation_rows:int, missing_minimum_observations:int, unrecoverable_by_inferred_backfill?:int}>, missing_minimum_observations:int, source_archives:array{existing:list<string>, missing:list<string>}}> $sourceReports */
        $sourceReports = $report['sources'];

        foreach ($sourceReports as $sourceName => $sourceReport) {
            $this->newLine();
            $this->line(strtoupper((string) $sourceName));
            $this->line('Source set count: '.$sourceReport['source_set_count']);
            $this->line('Missing minimum observations: '.$sourceReport['missing_minimum_observations']);
            $this->line('Replay candidates on disk: '.count($sourceReport['source_archives']['existing']));
            $this->line('Missing source archives: '.count($sourceReport['source_archives']['missing']));

            foreach ($sourceReport['families'] as $family => $familyReport) {
                $line = sprintf(
                    '- %s: canonical=%d observed=%d missing_minimum=%d',
                    (string) $family,
                    $familyReport['canonical_rows'],
                    $familyReport['observation_rows'],
                    $familyReport['missing_minimum_observations'],
                );

                if (array_key_exists('unrecoverable_by_inferred_backfill', $familyReport)) {
                    $line .= ' unrecoverable='.$familyReport['unrecoverable_by_inferred_backfill'];
                }

                $this->line($line);
            }
        }

        return self::SUCCESS;
    }
}
