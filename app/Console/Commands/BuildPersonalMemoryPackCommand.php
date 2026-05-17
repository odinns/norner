<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Huginn\BuildPersonalMemoryPackAction;
use Illuminate\Console\Command;

class BuildPersonalMemoryPackCommand extends Command
{
    protected $signature = 'huginn:personal-memory-pack
        {--path= : Output directory, defaults to data/reviews/personal-memory-pack}
        {--jsonl : Also write local Meilisearch-ready JSONL files}';

    protected $description = 'Build a deterministic personal memory review pack from imported Norner evidence.';

    public function __construct(
        private readonly BuildPersonalMemoryPackAction $buildPersonalMemoryPackAction,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $result = ($this->buildPersonalMemoryPackAction)(
            path: $this->stringOption('path'),
            writeJsonl: $this->option('jsonl') === true,
        );

        $this->info('Personal memory pack ready');
        $this->line('Path: '.$result->path);
        $this->line('Documents: '.$result->documentCount);
        $this->line('Search files: '.($result->jsonlWritten ? 'yes' : 'no'));

        return self::SUCCESS;
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }
}
