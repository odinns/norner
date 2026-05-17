<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Identity\DiscoverPeopleAction;
use Illuminate\Console\Command;

class DiscoverPeopleCommand extends Command
{
    protected $signature = 'people:discover';

    protected $description = 'Discover source identities and deterministic merge candidates from imported evidence.';

    public function __construct(
        private readonly DiscoverPeopleAction $discoverPeople,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $summary = ($this->discoverPeople)();

        $this->info('People discovery complete');
        $this->line('Source identities: '.$summary['source_identities']);
        $this->line('Merge candidates: '.$summary['merge_candidates']);

        return self::SUCCESS;
    }
}
