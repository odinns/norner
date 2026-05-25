<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Actions\Import\Support\ImporterObservationCatalog;
use App\Models\Run;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * @phpstan-import-type FamilyConfig from ImporterObservationCatalog
 *
 * @phpstan-type FamilyBackfillReport array{candidates:int, inserted:int, already_covered:int, unrecoverable?:int}
 * @phpstan-type SourceBackfillReport array{families:array<string, FamilyBackfillReport>, candidates:int, inserted:int, already_covered:int, unrecoverable:int}
 * @phpstan-type BackfillReport array{sources:array<string, SourceBackfillReport>, totals:array{candidates:int, inserted:int, already_covered:int, unrecoverable:int, mode:'dry-run'|'write'}}
 */
class BackfillImporterObservationsAction
{
    /**
     * @return BackfillReport
     */
    public function __invoke(?string $source = null, bool $write = false): array
    {
        $sources = $source === null ? ImporterObservationCatalog::SOURCES : [$source];

        if ($source !== null && ! in_array($source, ImporterObservationCatalog::SOURCES, true)) {
            throw new InvalidArgumentException('Invalid source. Expected twitter, instagram, or linkedin.');
        }

        $this->ensureRequiredTablesExist($sources);

        $reports = [];
        $totals = [
            'candidates' => 0,
            'inserted' => 0,
            'already_covered' => 0,
            'unrecoverable' => 0,
            'mode' => $write ? 'write' : 'dry-run',
        ];

        foreach ($sources as $sourceName) {
            $reports[$sourceName] = match ($sourceName) {
                'twitter' => $this->backfillFirstSeenFamilies(ImporterObservationCatalog::TWITTER_FAMILIES, $write),
                'linkedin' => $this->backfillFirstSeenFamilies(ImporterObservationCatalog::LINKEDIN_FAMILIES, $write),
                'instagram' => $this->backfillInstagram($write),
                default => throw new InvalidArgumentException('Invalid source. Expected twitter, instagram, or linkedin.'),
            };

            $totals['candidates'] += $reports[$sourceName]['candidates'];
            $totals['inserted'] += $reports[$sourceName]['inserted'];
            $totals['already_covered'] += $reports[$sourceName]['already_covered'];
            $totals['unrecoverable'] += $reports[$sourceName]['unrecoverable'];
        }

        return [
            'sources' => $reports,
            'totals' => $totals,
        ];
    }

    /**
     * @param  list<string>  $sources
     */
    private function ensureRequiredTablesExist(array $sources): void
    {
        $tables = [];

        foreach ($sources as $source) {
            $tables = [
                ...$tables,
                ...match ($source) {
                    'twitter' => ['twitter_archives', ...$this->tablesFor(ImporterObservationCatalog::TWITTER_FAMILIES)],
                    'instagram' => ['runs', 'provenance_links', 'instagram_source_sets', ...$this->tablesFor(ImporterObservationCatalog::INSTAGRAM_FAMILIES)],
                    'linkedin' => ['linkedin_archives', ...$this->tablesFor(ImporterObservationCatalog::LINKEDIN_FAMILIES)],
                    default => [],
                },
            ];
        }

        $missingTables = array_values(array_unique(array_filter(
            $tables,
            static fn (string $table): bool => ! Schema::hasTable($table),
        )));

        if ($missingTables !== []) {
            throw new InvalidArgumentException('Missing required observation backfill tables: '.implode(', ', $missingTables));
        }
    }

    /**
     * @param  array<string, FamilyConfig>  $families
     * @return list<string>
     */
    private function tablesFor(array $families): array
    {
        $tables = [];

        foreach ($families as $family) {
            $tables[] = $family['canonical_table'];
            $tables[] = $family['observation_table'];
        }

        return $tables;
    }

    /**
     * @param  array<string, FamilyConfig>  $families
     * @return SourceBackfillReport
     */
    private function backfillFirstSeenFamilies(array $families, bool $write): array
    {
        $reports = [];
        $sourceReport = $this->emptySourceReport();

        foreach ($families as $name => $family) {
            $canonicalKey = $family['canonical_key'] ?? 'id';
            $sourceSetKey = $family['source_set_key'] ?? 'first_seen_linkedin_archive_id';
            $observationSourceSetKey = $family['observation_source_set_key'] ?? 'linkedin_archive_id';

            $alreadyCovered = DB::table($family['canonical_table'])
                ->whereNotNull($sourceSetKey)
                ->whereExists(function ($query) use ($canonicalKey, $family, $observationSourceSetKey, $sourceSetKey): void {
                    $query->selectRaw('1')
                        ->from($family['observation_table'])
                        ->whereColumn($family['observation_table'].'.'.$family['observed_key'], $family['canonical_table'].'.'.$canonicalKey)
                        ->whereColumn($family['observation_table'].'.'.$observationSourceSetKey, $family['canonical_table'].'.'.$sourceSetKey);
                })
                ->count();

            $candidateRows = DB::table($family['canonical_table'])
                ->select([$canonicalKey, $sourceSetKey])
                ->whereNotNull($sourceSetKey)
                ->whereNotExists(function ($query) use ($canonicalKey, $family, $observationSourceSetKey, $sourceSetKey): void {
                    $query->selectRaw('1')
                        ->from($family['observation_table'])
                        ->whereColumn($family['observation_table'].'.'.$family['observed_key'], $family['canonical_table'].'.'.$canonicalKey)
                        ->whereColumn($family['observation_table'].'.'.$observationSourceSetKey, $family['canonical_table'].'.'.$sourceSetKey);
                })
                ->get();

            $inserted = 0;

            if ($write && $candidateRows->isNotEmpty()) {
                $now = now();
                $rows = $candidateRows->map(static fn (object $row): array => [
                    $family['observed_key'] => (int) $row->{$canonicalKey},
                    $observationSourceSetKey => (int) $row->{$sourceSetKey},
                    'source' => 'backfill',
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                $inserted = DB::table($family['observation_table'])->insertOrIgnore($rows);
            }

            $reports[$name] = [
                'candidates' => $candidateRows->count(),
                'inserted' => $inserted,
                'already_covered' => $alreadyCovered,
            ];

            $sourceReport['candidates'] += $reports[$name]['candidates'];
            $sourceReport['inserted'] += $inserted;
            $sourceReport['already_covered'] += $alreadyCovered;
        }

        $sourceReport['families'] = $reports;

        return $sourceReport;
    }

    /**
     * @return SourceBackfillReport
     */
    private function backfillInstagram(bool $write): array
    {
        $recoverableByFamily = $this->recoverableInstagramRows();
        $reports = [];
        $sourceReport = $this->emptySourceReport();

        foreach (ImporterObservationCatalog::INSTAGRAM_FAMILIES as $name => $family) {
            $observedIds = DB::table($family['observation_table'])
                ->pluck($family['observed_key'])
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->all();
            $canonicalIds = DB::table($family['canonical_table'])
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();
            $missingIds = array_values(array_diff($canonicalIds, $observedIds));
            $recoverableRows = array_intersect_key($recoverableByFamily[$name] ?? [], array_flip($missingIds));
            $unrecoverable = count(array_diff($missingIds, array_keys($recoverableRows)));
            $inserted = 0;

            if ($write && $recoverableRows !== []) {
                $now = now();
                $rows = [];

                foreach ($recoverableRows as $canonicalId => $sourceSetId) {
                    $rows[] = [
                        $family['observed_key'] => $canonicalId,
                        'instagram_source_set_id' => $sourceSetId,
                        'source' => 'backfill',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                $inserted = DB::table($family['observation_table'])->insertOrIgnore($rows);
            }

            $reports[$name] = [
                'candidates' => count($recoverableRows),
                'inserted' => $inserted,
                'already_covered' => count($observedIds),
                'unrecoverable' => $unrecoverable,
            ];

            $sourceReport['candidates'] += $reports[$name]['candidates'];
            $sourceReport['inserted'] += $inserted;
            $sourceReport['already_covered'] += $reports[$name]['already_covered'];
            $sourceReport['unrecoverable'] += $unrecoverable;
        }

        $sourceReport['families'] = $reports;

        return $sourceReport;
    }

    /**
     * @return array<string, array<int, int>>
     */
    private function recoverableInstagramRows(): array
    {
        $sourceSetsByLocator = DB::table('instagram_source_sets')->pluck('id', 'source_locator');
        $successfulRuns = Run::query()
            ->where('operation', 'instagram-import')
            ->where('status', Run::STATUS_SUCCEEDED)
            ->get(['id', 'input_scope']);
        $recoverableByFamily = [];

        foreach ($successfulRuns as $run) {
            $sourceLocator = $this->sourceLocatorFromScope($run->input_scope);
            $sourceSetId = $sourceLocator === null ? null : $sourceSetsByLocator->get($sourceLocator);

            if (! is_int($sourceSetId)) {
                continue;
            }

            foreach (ImporterObservationCatalog::INSTAGRAM_FAMILIES as $name => $family) {
                $ids = DB::table('provenance_links')
                    ->where('run_id', $run->id)
                    ->where('output_target', 'like', $family['canonical_table'].':%')
                    ->pluck('output_target')
                    ->map(static fn (string $target): int => (int) substr($target, strrpos($target, ':') + 1))
                    ->filter(static fn (int $id): bool => $id > 0)
                    ->all();

                foreach ($ids as $id) {
                    $recoverableByFamily[$name][$id] = $sourceSetId;
                }
            }
        }

        return $recoverableByFamily;
    }

    /**
     * @return SourceBackfillReport
     */
    private function emptySourceReport(): array
    {
        return [
            'families' => [],
            'candidates' => 0,
            'inserted' => 0,
            'already_covered' => 0,
            'unrecoverable' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $inputScope
     */
    private function sourceLocatorFromScope(array $inputScope): ?string
    {
        $sourceLocator = $inputScope['source_locator'] ?? $inputScope['archive_root'] ?? null;

        return is_string($sourceLocator) && $sourceLocator !== '' ? $sourceLocator : null;
    }
}
