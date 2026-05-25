<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Import\BackfillImporterObservationsAction;
use Illuminate\Console\Command;
use InvalidArgumentException;

class BackfillImporterObservationsCommand extends Command
{
    protected $signature = 'importer-observations:backfill
        {--source= : Limit backfill to twitter, instagram, or linkedin}
        {--dry-run : Report candidates without writing rows}
        {--write : Insert inferred backfill rows}
        {--json : Print machine-readable JSON}';

    protected $description = 'Backfill inferred minimum importer observations for Twitter, Instagram, and LinkedIn.';

    public function __construct(
        private readonly BackfillImporterObservationsAction $backfillImporterObservationsAction,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if ($this->option('dry-run') === true && $this->option('write') === true) {
            $this->error('Choose either --dry-run or --write, not both.');

            return self::FAILURE;
        }

        $source = $this->option('source');
        $source = is_string($source) && $source !== '' ? $source : null;
        $write = $this->option('write') === true;

        try {
            $report = ($this->backfillImporterObservationsAction)($source, $write);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($this->option('json') === true) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $this->info('Importer observation backfill');
        $this->line('Mode: '.$report['totals']['mode']);
        $this->line('Candidates: '.$report['totals']['candidates']);
        $this->line('Inserted: '.$report['totals']['inserted']);
        $this->line('Already covered: '.$report['totals']['already_covered']);
        $this->line('Unrecoverable: '.$report['totals']['unrecoverable']);

        foreach ($report['sources'] as $sourceName => $sourceReport) {
            $this->newLine();
            $this->line(strtoupper($sourceName));

            foreach ($sourceReport['families'] as $family => $familyReport) {
                $line = sprintf(
                    '- %s: candidates=%d inserted=%d already_covered=%d',
                    $family,
                    $familyReport['candidates'],
                    $familyReport['inserted'],
                    $familyReport['already_covered'],
                );

                if (array_key_exists('unrecoverable', $familyReport)) {
                    $line .= ' unrecoverable='.$familyReport['unrecoverable'];
                }

                $this->line($line);
            }
        }

        return self::SUCCESS;
    }
}
