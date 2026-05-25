<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Actions\Import\Support\ImporterObservationCatalog;
use App\Models\Run;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * @phpstan-import-type FamilyConfig from ImporterObservationCatalog
 *
 * @phpstan-type FamilyReport array{canonical_rows:int, observation_rows:int, missing_minimum_observations:int, unrecoverable_by_inferred_backfill?:int}
 * @phpstan-type SourceArchiveReport array{existing:list<string>, missing:list<string>}
 * @phpstan-type SourceReport array{source_set_count:int, families:array<string, FamilyReport>, missing_minimum_observations:int, source_archives:SourceArchiveReport}
 * @phpstan-type AuditReport array{sources:array<string, SourceReport>}
 */
class AuditImporterObservationsAction
{
    /**
     * @return AuditReport
     */
    public function __invoke(?string $source = null): array
    {
        $sources = $source === null ? ImporterObservationCatalog::SOURCES : [$source];

        if ($source !== null && ! in_array($source, ImporterObservationCatalog::SOURCES, true)) {
            throw new InvalidArgumentException('Invalid source. Expected twitter, instagram, or linkedin.');
        }

        $this->ensureRequiredTablesExist($sources);

        $report = [];

        foreach ($sources as $sourceName) {
            $report[$sourceName] = match ($sourceName) {
                'twitter' => $this->auditFirstSeenSource('twitter_archives', ImporterObservationCatalog::TWITTER_FAMILIES),
                'linkedin' => $this->auditFirstSeenSource('linkedin_archives', ImporterObservationCatalog::LINKEDIN_FAMILIES),
                'instagram' => $this->auditInstagram(),
                default => throw new InvalidArgumentException('Invalid source. Expected twitter, instagram, or linkedin.'),
            };
        }

        return ['sources' => $report];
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
            throw new InvalidArgumentException('Missing required observation audit tables: '.implode(', ', $missingTables));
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
     * @return SourceReport
     */
    private function auditFirstSeenSource(string $sourceSetTable, array $families): array
    {
        $archives = $this->sourceArchiveReport($sourceSetTable);
        $familyReports = [];
        $missingMinimum = 0;

        foreach ($families as $name => $family) {
            $canonicalKey = $family['canonical_key'] ?? 'id';
            $sourceSetKey = $family['source_set_key'] ?? 'first_seen_linkedin_archive_id';
            $observationSourceSetKey = $family['observation_source_set_key'] ?? 'linkedin_archive_id';
            $canonicalCount = DB::table($family['canonical_table'])->count();
            $observationCount = DB::table($family['observation_table'])->count();
            $missingCount = DB::table($family['canonical_table'])
                ->whereNotNull($sourceSetKey)
                ->whereNotExists(function ($query) use ($canonicalKey, $family, $observationSourceSetKey, $sourceSetKey): void {
                    $query->selectRaw('1')
                        ->from($family['observation_table'])
                        ->whereColumn($family['observation_table'].'.'.$family['observed_key'], $family['canonical_table'].'.'.$canonicalKey)
                        ->whereColumn($family['observation_table'].'.'.$observationSourceSetKey, $family['canonical_table'].'.'.$sourceSetKey);
                })
                ->count();

            $missingMinimum += $missingCount;
            $familyReports[$name] = [
                'canonical_rows' => $canonicalCount,
                'observation_rows' => $observationCount,
                'missing_minimum_observations' => $missingCount,
            ];
        }

        return [
            'source_set_count' => DB::table($sourceSetTable)->count(),
            'families' => $familyReports,
            'missing_minimum_observations' => $missingMinimum,
            'source_archives' => $archives,
        ];
    }

    /**
     * @return SourceReport
     */
    private function auditInstagram(): array
    {
        $archives = $this->sourceArchiveReport('instagram_source_sets');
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

        $familyReports = [];
        $missingMinimum = 0;

        foreach (ImporterObservationCatalog::INSTAGRAM_FAMILIES as $name => $family) {
            $canonicalIds = DB::table($family['canonical_table'])->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
            $observedIds = DB::table($family['observation_table'])->pluck($family['observed_key'])->map(static fn (mixed $id): int => (int) $id)->unique()->all();
            $missingIds = array_values(array_diff($canonicalIds, $observedIds));
            $recoverableIds = array_values(array_intersect($missingIds, array_keys($recoverableByFamily[$name] ?? [])));
            $unrecoverableIds = array_values(array_diff($missingIds, $recoverableIds));

            $missingMinimum += count($recoverableIds);
            $familyReports[$name] = [
                'canonical_rows' => count($canonicalIds),
                'observation_rows' => count($observedIds),
                'missing_minimum_observations' => count($recoverableIds),
                'unrecoverable_by_inferred_backfill' => count($unrecoverableIds),
            ];
        }

        return [
            'source_set_count' => DB::table('instagram_source_sets')->count(),
            'families' => $familyReports,
            'missing_minimum_observations' => $missingMinimum,
            'source_archives' => $archives,
        ];
    }

    /**
     * @return array{existing:list<string>, missing:list<string>}
     */
    private function sourceArchiveReport(string $sourceSetTable): array
    {
        $existing = [];
        $missing = [];

        foreach (DB::table($sourceSetTable)->pluck('source_locator') as $locator) {
            $path = (string) $locator;

            if ($this->sourceExists($path)) {
                $existing[] = $path;
            } else {
                $missing[] = $path;
            }
        }

        sort($existing);
        sort($missing);

        return [
            'existing' => $existing,
            'missing' => $missing,
        ];
    }

    private function sourceExists(string $sourceLocator): bool
    {
        if (File::exists($sourceLocator)) {
            return true;
        }

        return File::exists(base_path($sourceLocator));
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
