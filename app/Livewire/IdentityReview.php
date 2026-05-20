<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\Identity\BuildIdentityReviewDashboardAction;
use App\Actions\Identity\ReviewIdentityAction;
use App\Models\IdentityMergeCandidate;
use App\Models\IdentitySourceIdentity;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\View\View;
use Livewire\Component;

class IdentityReview extends Component
{
    public string $queue = 'messenger';

    public string $search = '';

    /**
     * @var array<int, string>
     */
    public array $candidateNotes = [];

    /**
     * @var array<string, string>
     */
    public array $bundleDisplayNames = [];

    /**
     * @var array<string, string>
     */
    public array $bundleSortNames = [];

    /**
     * @var array<string, string>
     */
    public array $bundleNotes = [];

    /**
     * @var array<string, list<int>>
     */
    public array $bundleSelections = [];

    public string $newPersonDisplayName = '';

    public string $newPersonSortName = '';

    public function mount(string $queue = 'messenger', string $search = ''): void
    {
        $this->queue = $queue;
        $this->search = $search;
    }

    public function setQueue(string $queue): void
    {
        $this->queue = $queue;
    }

    public function resetQueue(): void
    {
        $this->queue = 'messenger';
        $this->search = '';
    }

    public function acceptCandidate(int $candidateId, ?string $personNotes = null): void
    {
        $candidate = IdentityMergeCandidate::query()->findOrFail($candidateId);
        $notes = $personNotes ?? ($this->candidateNotes[$candidateId] ?? null);

        app(ReviewIdentityAction::class)->acceptCandidate(
            candidate: $candidate,
            personNotes: is_string($notes) && trim($notes) !== '' ? trim($notes) : null,
        );

        unset($this->candidateNotes[$candidateId]);
    }

    public function rejectCandidate(int $candidateId): void
    {
        app(ReviewIdentityAction::class)->markCandidate(
            candidate: IdentityMergeCandidate::query()->findOrFail($candidateId),
            status: 'rejected',
        );
    }

    public function ignoreCandidate(int $candidateId): void
    {
        app(ReviewIdentityAction::class)->markCandidate(
            candidate: IdentityMergeCandidate::query()->findOrFail($candidateId),
            status: 'ignored',
        );
    }

    public function undoCandidate(int $candidateId): void
    {
        app(ReviewIdentityAction::class)->undoCandidateAcceptance(
            IdentityMergeCandidate::query()->findOrFail($candidateId),
        );
    }

    public function acceptBundle(string $bundleKey): void
    {
        $sourceIdentityIds = $this->bundleSelections[$bundleKey] ?? [];
        $displayName = trim($this->bundleDisplayNames[$bundleKey] ?? '');
        $sortName = trim($this->bundleSortNames[$bundleKey] ?? '');
        $notes = trim($this->bundleNotes[$bundleKey] ?? '');

        if ($displayName === '') {
            $this->addError('bundleDisplayNames.'.$bundleKey, 'Person display name is required.');

            return;
        }

        /** @var EloquentCollection<int, IdentitySourceIdentity> $sourceIdentities */
        $sourceIdentities = IdentitySourceIdentity::query()
            ->whereIn('id', $sourceIdentityIds)
            ->get();

        app(ReviewIdentityAction::class)->acceptSourceIdentityBundle(
            sourceIdentities: $sourceIdentities,
            displayName: $displayName,
            sortName: $sortName !== '' ? $sortName : null,
            personNotes: $notes !== '' ? $notes : null,
        );

        unset(
            $this->bundleDisplayNames[$bundleKey],
            $this->bundleSortNames[$bundleKey],
            $this->bundleNotes[$bundleKey],
            $this->bundleSelections[$bundleKey],
        );
    }

    public function createPerson(): void
    {
        $displayName = trim($this->newPersonDisplayName);
        $sortName = trim($this->newPersonSortName);

        if ($displayName === '') {
            $this->addError('newPersonDisplayName', 'Display name is required.');

            return;
        }

        app(ReviewIdentityAction::class)->createPerson(
            displayName: $displayName,
            sortName: $sortName !== '' ? $sortName : null,
        );

        $this->newPersonDisplayName = '';
        $this->newPersonSortName = '';
    }

    public function render(): View
    {
        $dashboard = app(BuildIdentityReviewDashboardAction::class)(
            queue: $this->queue,
            search: $this->search,
        );

        $this->hydrateBundleState($dashboard['bundles']);

        return view('livewire.identity-review', $dashboard);
    }

    /**
     * @param  list<array{label:string, candidate_ids:list<int>, sources_by_type:array<string, list<array{id:int}>>}>  $bundles
     */
    private function hydrateBundleState(array $bundles): void
    {
        foreach ($bundles as $bundle) {
            $key = $this->bundleKey($bundle['candidate_ids']);

            $this->bundleDisplayNames[$key] ??= $bundle['label'];
            $this->bundleSortNames[$key] ??= '';
            $this->bundleNotes[$key] ??= '';
            $this->bundleSelections[$key] ??= $this->bundleSourceIdentityIds($bundle);
        }
    }

    /**
     * @param  list<int>  $candidateIds
     */
    public function bundleKey(array $candidateIds): string
    {
        return 'bundle_'.md5(implode('-', $candidateIds));
    }

    /**
     * @param  array{sources_by_type:array<string, list<array{id:int}>>}  $bundle
     * @return list<int>
     */
    private function bundleSourceIdentityIds(array $bundle): array
    {
        $sourceIdentityIds = [];

        foreach ($bundle['sources_by_type'] as $sources) {
            foreach ($sources as $source) {
                $sourceIdentityIds[] = $source['id'];
            }
        }

        return $sourceIdentityIds;
    }
}
