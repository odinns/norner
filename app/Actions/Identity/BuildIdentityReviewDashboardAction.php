<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Models\IdentityMergeCandidate;
use App\Models\IdentityPerson;
use App\Models\IdentitySourceIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class BuildIdentityReviewDashboardAction
{
    /**
     * @return array{
     *     queue: string,
     *     search: string,
     *     stats: array{pending:int, accepted:int, rejected:int, ignored:int, messenger:int, fast:int, low:int, noise:int, people:int, source_identities:int, linked_source_identities:int, unresolved_source_identities:int},
     *     candidates: list<array{
     *         candidate: IdentityMergeCandidate,
     *         source_count: int,
     *         total_evidence_count: int,
     *         last_interaction_at: string|null,
     *         source_types: list<string>,
     *         match_key: string|null,
     *         is_noisy: bool,
     *         sources_by_type: array<string, list<array{id:int, label:string, ref:string, metadata:list<string>, person:string|null}>>
     *     }>,
     *     bundles: list<array{
     *         label: string,
     *         candidate_count: int,
     *         candidate_ids: list<int>,
     *         source_count: int,
     *         total_evidence_count: int,
     *         last_interaction_at: string|null,
     *         reasons: list<string>,
     *         sources_by_type: array<string, list<array{id:int, label:string, ref:string, metadata:list<string>, person:string|null}>>
     *     }>,
     *     bundledCandidateIds: list<int>,
     *     latestAcceptedCandidate: IdentityMergeCandidate|null,
     *     people: EloquentCollection<int, IdentityPerson>,
     *     unresolvedSourceIdentities: EloquentCollection<int, IdentitySourceIdentity>
     * }
     */
    public function __invoke(string $queue, string $search): array
    {
        $queue = in_array($queue, ['messenger', 'fast', 'low', 'noise', 'all'], true) ? $queue : 'messenger';
        $search = trim($search);

        $pending = IdentityMergeCandidate::query()
            ->where('status', 'pending')
            ->get();

        $filtered = $this->filterCandidates($pending, $queue, $search)
            ->sortBy([
                fn (IdentityMergeCandidate $left, IdentityMergeCandidate $right): int => $this->candidateRank($left) <=> $this->candidateRank($right),
                fn (IdentityMergeCandidate $left, IdentityMergeCandidate $right): int => strcasecmp($left->proposed_person_label, $right->proposed_person_label),
            ])
            ->values();
        $bundles = $this->curationBundles($filtered);
        $bundledCandidateIds = $this->bundledCandidateIds($bundles);
        $visible = $filtered
            ->reject(fn (IdentityMergeCandidate $candidate): bool => in_array($candidate->id, $bundledCandidateIds, true))
            ->take(50)
            ->values();

        return [
            'queue' => $queue,
            'search' => $search,
            'stats' => [
                'pending' => $pending->count(),
                'accepted' => IdentityMergeCandidate::query()->where('status', 'accepted')->count(),
                'rejected' => IdentityMergeCandidate::query()->where('status', 'rejected')->count(),
                'ignored' => IdentityMergeCandidate::query()->where('status', 'ignored')->count(),
                'messenger' => $pending->filter(fn (IdentityMergeCandidate $candidate): bool => $this->isMessengerCandidate($candidate))->count(),
                'fast' => $pending->filter(fn (IdentityMergeCandidate $candidate): bool => $this->isFastLane($candidate))->count(),
                'low' => $pending->where('reason', 'display-name')->count(),
                'noise' => $pending->filter(fn (IdentityMergeCandidate $candidate): bool => $this->isNoisy($candidate))->count(),
                'people' => IdentityPerson::query()->count(),
                'source_identities' => IdentitySourceIdentity::query()->count(),
                'linked_source_identities' => IdentitySourceIdentity::query()->whereNotNull('identity_person_id')->count(),
                'unresolved_source_identities' => IdentitySourceIdentity::query()->whereNull('identity_person_id')->count(),
            ],
            'candidates' => $this->candidateCards($visible),
            'bundles' => $bundles,
            'bundledCandidateIds' => $bundledCandidateIds,
            'latestAcceptedCandidate' => IdentityMergeCandidate::query()
                ->where('status', 'accepted')
                ->orderByDesc('reviewed_at')
                ->orderByDesc('id')
                ->first(),
            'people' => IdentityPerson::query()
                ->withCount('sourceIdentities')
                ->orderBy('sort_name')
                ->orderBy('display_name')
                ->limit(100)
                ->get(),
            'unresolvedSourceIdentities' => IdentitySourceIdentity::query()
                ->whereNull('identity_person_id')
                ->orderBy('source_type')
                ->orderBy('display_label')
                ->limit(100)
                ->get(),
        ];
    }

    /**
     * @param  Collection<int, IdentityMergeCandidate>  $candidates
     * @return list<array{
     *     label: string,
     *     candidate_count: int,
     *     candidate_ids: list<int>,
     *     source_count: int,
     *     total_evidence_count: int,
     *     last_interaction_at: string|null,
     *     reasons: list<string>,
     *     sources_by_type: array<string, list<array{id:int, label:string, ref:string, metadata:list<string>, person:string|null}>>
     * }>
     */
    private function curationBundles(Collection $candidates): array
    {
        if ($candidates->count() < 2) {
            return [];
        }

        $groups = $this->overlapGroups($candidates);

        $bundles = collect($groups)
            ->filter(fn (array $group): bool => count($group) > 1)
            ->map(function (array $group) use ($candidates): array {
                $bundleCandidates = $candidates
                    ->filter(fn (IdentityMergeCandidate $candidate): bool => in_array($candidate->id, $group, true))
                    ->values();

                return $this->bundleCard($bundleCandidates);
            })
            ->take(10)
            ->values();

        return array_values($bundles->all());
    }

    /**
     * @param  Collection<int, IdentityMergeCandidate>  $candidates
     * @return array<int, list<int>>
     */
    private function overlapGroups(Collection $candidates): array
    {
        $groups = [];

        foreach ($candidates as $candidate) {
            $matchedKey = null;

            foreach ($groups as $key => $group) {
                foreach ($group['refs'] as $ref) {
                    if (in_array($ref, $candidate->source_identity_refs, true)) {
                        $matchedKey = $key;
                        break 2;
                    }
                }
            }

            $matchedKey ??= count($groups);
            $groups[$matchedKey]['ids'][] = $candidate->id;
            $groups[$matchedKey]['refs'] = array_values(array_unique([
                ...($groups[$matchedKey]['refs'] ?? []),
                ...$candidate->source_identity_refs,
            ]));
        }

        return array_map(
            fn (array $group): array => $group['ids'],
            $groups,
        );
    }

    /**
     * @param  Collection<int, IdentityMergeCandidate>  $candidates
     * @return array{
     *     label: string,
     *     candidate_count: int,
     *     candidate_ids: list<int>,
     *     source_count: int,
     *     total_evidence_count: int,
     *     last_interaction_at: string|null,
     *     reasons: list<string>,
     *     sources_by_type: array<string, list<array{id:int, label:string, ref:string, metadata:list<string>, person:string|null}>>
     * }
     */
    private function bundleCard(Collection $candidates): array
    {
        $refs = $candidates
            ->flatMap(fn (IdentityMergeCandidate $candidate): array => $candidate->source_identity_refs)
            ->unique()
            ->values();
        $sourceIdentities = IdentitySourceIdentity::query()
            ->with('person')
            ->whereIn('source_ref', $refs)
            ->get();
        $sourcesByType = [];

        foreach ($sourceIdentities as $identity) {
            $sourcesByType[$identity->source_type] ??= [];
            $sourcesByType[$identity->source_type][] = [
                'id' => $identity->id,
                'label' => $identity->display_label,
                'ref' => $identity->source_ref,
                'metadata' => $this->metadataBadges($identity),
                'person' => $identity->person?->display_name,
            ];
        }

        ksort($sourcesByType);

        $reasons = [];

        foreach ($candidates as $candidate) {
            $reasons[$candidate->reason] = $candidate->reason;
        }

        sort($reasons);
        $candidateIds = [];

        foreach ($candidates as $candidate) {
            $candidateIds[] = $candidate->id;
        }

        return [
            'label' => $this->bundleLabel($candidates),
            'candidate_count' => $candidates->count(),
            'candidate_ids' => $candidateIds,
            'source_count' => $sourceIdentities->count(),
            'total_evidence_count' => $sourceIdentities->sum(fn (IdentitySourceIdentity $identity): int => $this->totalEvidenceCount($identity)),
            'last_interaction_at' => $this->latestInteractionLabel($sourceIdentities),
            'reasons' => $reasons,
            'sources_by_type' => $sourcesByType,
        ];
    }

    /**
     * @param  list<array{candidate_ids:list<int>}>  $bundles
     * @return list<int>
     */
    private function bundledCandidateIds(array $bundles): array
    {
        $candidateIds = [];

        foreach ($bundles as $bundle) {
            foreach ($bundle['candidate_ids'] as $candidateId) {
                $candidateIds[$candidateId] = $candidateId;
            }
        }

        sort($candidateIds);

        return $candidateIds;
    }

    /**
     * @param  Collection<int, IdentityMergeCandidate>  $candidates
     */
    private function bundleLabel(Collection $candidates): string
    {
        $candidate = $candidates
            ->sortBy(fn (IdentityMergeCandidate $candidate): int => $this->candidateRank($candidate))
            ->first();

        return $candidate instanceof IdentityMergeCandidate ? $candidate->proposed_person_label : 'Unknown Person';
    }

    /**
     * @param  Collection<int, IdentityMergeCandidate>  $candidates
     * @return Collection<int, IdentityMergeCandidate>
     */
    private function filterCandidates(Collection $candidates, string $queue, string $search): Collection
    {
        return $candidates
            ->filter(function (IdentityMergeCandidate $candidate) use ($queue): bool {
                return match ($queue) {
                    'messenger' => $this->isMessengerCandidate($candidate) && ! $this->isNoisy($candidate),
                    'fast' => $this->isFastLane($candidate),
                    'low' => $candidate->reason === 'display-name' && ! $this->isNoisy($candidate),
                    'noise' => $this->isNoisy($candidate),
                    default => true,
                };
            })
            ->filter(function (IdentityMergeCandidate $candidate) use ($search): bool {
                if ($search === '') {
                    return true;
                }

                $haystack = strtolower(implode(' ', [
                    $candidate->proposed_person_label,
                    $candidate->reason,
                    $candidate->confidence,
                    $this->matchKey($candidate) ?? '',
                    implode(' ', $candidate->source_identity_refs),
                ]));

                return str_contains($haystack, strtolower($search));
            });
    }

    private function isFastLane(IdentityMergeCandidate $candidate): bool
    {
        return $candidate->confidence === 'high'
            && in_array($candidate->reason, ['exact-email', 'exact-phone', 'exact-profile-url'], true)
            && ! $this->isNoisy($candidate);
    }

    private function isMessengerCandidate(IdentityMergeCandidate $candidate): bool
    {
        return in_array('facebook', $this->evidenceSourceTypes($candidate), true)
            || collect($candidate->source_identity_refs)->contains(
                fn (string $ref): bool => str_starts_with($ref, 'facebook_people:'),
            );
    }

    private function isNoisy(IdentityMergeCandidate $candidate): bool
    {
        if ($candidate->reason === 'exact-phone') {
            $phone = Str::after($this->matchKey($candidate) ?? '', 'exact-phone:');

            return strlen(preg_replace('/\D+/', '', $phone) ?? '') < 8;
        }

        return $candidate->reason === 'display-name' && $this->sourceCount($candidate) > 10;
    }

    private function candidateRank(IdentityMergeCandidate $candidate): int
    {
        if ($this->isNoisy($candidate)) {
            return 900;
        }

        return match ($candidate->reason) {
            'exact-email' => 10,
            'exact-profile-url' => 20,
            'exact-phone' => 30,
            'display-name' => $this->isMessengerCandidate($candidate) ? 40 : 80,
            default => 100,
        };
    }

    /**
     * @param  Collection<int, IdentityMergeCandidate>  $candidates
     * @return list<array{
     *     candidate: IdentityMergeCandidate,
     *     source_count: int,
     *     total_evidence_count: int,
     *     last_interaction_at: string|null,
     *     source_types: list<string>,
     *     match_key: string|null,
     *     is_noisy: bool,
     *     sources_by_type: array<string, list<array{id:int, label:string, ref:string, metadata:list<string>, person:string|null}>>
     * }>
     */
    private function candidateCards(Collection $candidates): array
    {
        $refs = $candidates
            ->flatMap(fn (IdentityMergeCandidate $candidate): array => $candidate->source_identity_refs)
            ->unique()
            ->values();

        $sourceIdentities = IdentitySourceIdentity::query()
            ->with('person')
            ->whereIn('source_ref', $refs)
            ->get()
            ->keyBy('source_ref');

        $cards = [];

        foreach ($candidates as $candidate) {
            $sourcesByType = [];
            $sourceTypes = [];
            $cardSourceIdentities = collect();

            foreach ($candidate->source_identity_refs as $ref) {
                $identity = $sourceIdentities->get($ref);

                if (! $identity instanceof IdentitySourceIdentity) {
                    continue;
                }

                $sourceTypes[$identity->source_type] = $identity->source_type;
                $cardSourceIdentities->push($identity);
                $sourcesByType[$identity->source_type] ??= [];
                $sourcesByType[$identity->source_type][] = [
                    'id' => $identity->id,
                    'label' => $identity->display_label,
                    'ref' => $identity->source_ref,
                    'metadata' => $this->metadataBadges($identity),
                    'person' => $identity->person?->display_name,
                ];
            }

            ksort($sourceTypes);
            ksort($sourcesByType);

            $cards[] = [
                'candidate' => $candidate,
                'source_count' => $this->sourceCount($candidate),
                'total_evidence_count' => $cardSourceIdentities->sum(fn (IdentitySourceIdentity $identity): int => $this->totalEvidenceCount($identity)),
                'last_interaction_at' => $this->latestInteractionLabel($cardSourceIdentities),
                'source_types' => array_values($sourceTypes),
                'match_key' => $this->matchKey($candidate),
                'is_noisy' => $this->isNoisy($candidate),
                'sources_by_type' => $sourcesByType,
            ];
        }

        return $cards;
    }

    private function sourceCount(IdentityMergeCandidate $candidate): int
    {
        return count($candidate->source_identity_refs);
    }

    private function matchKey(IdentityMergeCandidate $candidate): ?string
    {
        $matchKey = $candidate->evidence_summary['match_key'] ?? null;

        return is_string($matchKey) ? $matchKey : null;
    }

    /**
     * @return list<string>
     */
    private function evidenceSourceTypes(IdentityMergeCandidate $candidate): array
    {
        $sources = $candidate->evidence_summary['sources'] ?? [];

        if (! is_array($sources)) {
            return [];
        }

        $sourceTypes = [];

        foreach ($sources as $source) {
            if (! is_array($source)) {
                continue;
            }

            $sourceType = $source['source_type'] ?? null;

            if (is_string($sourceType) && $sourceType !== '') {
                $sourceTypes[$sourceType] = $sourceType;
            }
        }

        sort($sourceTypes);

        return $sourceTypes;
    }

    /**
     * @return list<string>
     */
    private function metadataBadges(IdentitySourceIdentity $identity): array
    {
        $metadata = $identity->source_metadata ?? [];
        $badges = [];

        foreach (['email', 'normalized_phone', 'profile_url'] as $key) {
            $value = $metadata[$key] ?? null;

            if (is_scalar($value) && (string) $value !== '') {
                $badges[] = str_replace('_', ' ', $key).': '.$value;
            }
        }

        $messageCount = $metadata['message_count'] ?? null;

        if (is_numeric($messageCount) && (int) $messageCount > 0) {
            $badges[] = 'messages: '.(int) $messageCount;
        }

        $evidenceCounts = $metadata['evidence_counts'] ?? [];

        if (is_array($evidenceCounts)) {
            ksort($evidenceCounts);

            foreach ($evidenceCounts as $key => $value) {
                if (! is_string($key)) {
                    continue;
                }
                if (! is_numeric($value)) {
                    continue;
                }
                if ((int) $value < 1) {
                    continue;
                }
                $badges[] = str_replace('_', ' ', $key).': '.(int) $value;
            }
        }

        $matchedAliases = $metadata['matched_aliases'] ?? [];

        if (is_array($matchedAliases) && $matchedAliases !== []) {
            $badges[] = 'matched aliases: '.count($matchedAliases);
        }

        $lastInteractionAt = $this->interactionLabel($metadata['last_interaction_at'] ?? null);

        if ($lastInteractionAt !== null) {
            $badges[] = 'last: '.$lastInteractionAt;
        }

        return $badges;
    }

    private function totalEvidenceCount(IdentitySourceIdentity $identity): int
    {
        $metadata = $identity->source_metadata ?? [];
        $total = 0;
        $messageCount = $metadata['message_count'] ?? null;

        if (is_numeric($messageCount)) {
            $total += (int) $messageCount;
        }

        $evidenceCounts = $metadata['evidence_counts'] ?? [];

        if (is_array($evidenceCounts)) {
            foreach ($evidenceCounts as $value) {
                if (is_numeric($value)) {
                    $total += (int) $value;
                }
            }
        }

        $matchedAliases = $metadata['matched_aliases'] ?? [];

        if (is_array($matchedAliases)) {
            $total += count($matchedAliases);
        }

        return $total;
    }

    /**
     * @param  Collection<int, IdentitySourceIdentity>  $sourceIdentities
     */
    private function latestInteractionLabel(Collection $sourceIdentities): ?string
    {
        $latest = $sourceIdentities
            ->map(fn (IdentitySourceIdentity $identity): ?string => $this->interactionLabel($identity->source_metadata['last_interaction_at'] ?? null))
            ->filter()
            ->sortDesc()
            ->first();

        return is_string($latest) ? $latest : null;
    }

    private function interactionLabel(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return CarbonImmutable::parse($value)
            ->timezone(config('app.timezone'))
            ->format('Y-m-d H:i');
    }
}
