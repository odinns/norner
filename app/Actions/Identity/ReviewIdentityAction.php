<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Models\IdentityAlias;
use App\Models\IdentityMergeCandidate;
use App\Models\IdentityPerson;
use App\Models\IdentitySourceIdentity;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

class ReviewIdentityAction
{
    public function acceptCandidate(IdentityMergeCandidate $candidate, ?string $reviewNote = null, ?string $personNotes = null): void
    {
        DB::transaction(function () use ($candidate, $reviewNote, $personNotes): void {
            $sourceIdentities = IdentitySourceIdentity::query()
                ->whereIn('source_ref', $candidate->source_identity_refs)
                ->get();

            if ($sourceIdentities->count() !== count($candidate->source_identity_refs)) {
                abort(409, 'Candidate source identities are missing.');
            }

            $person = $this->personForCandidate($candidate);
            $this->applyPersonNotes($person, $personNotes);

            foreach ($sourceIdentities as $sourceIdentity) {
                $sourceIdentity->update(['identity_person_id' => $person->id]);
                $this->sourceAlias($person, $sourceIdentity);
            }

            $candidate->update([
                'status' => 'accepted',
                'review_note' => $reviewNote ?: $candidate->review_note,
                'reviewed_at' => now(),
            ]);
        });
    }

    public function markCandidate(IdentityMergeCandidate $candidate, string $status, ?string $reviewNote = null): void
    {
        $candidate->update([
            'status' => $status,
            'review_note' => $reviewNote,
            'reviewed_at' => now(),
        ]);
    }

    public function undoCandidateAcceptance(IdentityMergeCandidate $candidate): void
    {
        abort_unless($candidate->status === 'accepted', 409, 'Only accepted candidates can be undone.');

        DB::transaction(function () use ($candidate): void {
            $sourceIdentities = IdentitySourceIdentity::query()
                ->whereIn('source_ref', $candidate->source_identity_refs)
                ->get();
            $personIds = $sourceIdentities
                ->pluck('identity_person_id')
                ->filter()
                ->unique()
                ->values();

            IdentityAlias::query()
                ->whereIn('source_identity_id', $sourceIdentities->pluck('id'))
                ->delete();

            IdentitySourceIdentity::query()
                ->whereIn('id', $sourceIdentities->pluck('id'))
                ->update(['identity_person_id' => null]);

            $candidate->update([
                'status' => 'pending',
                'review_note' => null,
                'reviewed_at' => null,
            ]);

            foreach ($personIds as $personId) {
                if (! is_int($personId)) {
                    continue;
                }

                $person = IdentityPerson::query()
                    ->withCount(['sourceIdentities', 'aliases'])
                    ->find($personId);

                if ($person instanceof IdentityPerson && $person->source_identities_count === 0 && $person->aliases_count === 0) {
                    $person->delete();
                }
            }
        });
    }

    /**
     * @param  EloquentCollection<int, IdentitySourceIdentity>  $sourceIdentities
     */
    public function acceptSourceIdentityBundle(
        EloquentCollection $sourceIdentities,
        string $displayName,
        ?string $sortName = null,
        ?string $personNotes = null,
    ): IdentityPerson {
        if ($sourceIdentities->isEmpty()) {
            abort(422, 'Choose at least one source identity.');
        }

        return DB::transaction(function () use ($sourceIdentities, $displayName, $sortName, $personNotes): IdentityPerson {
            $existingPersonIds = $sourceIdentities
                ->pluck('identity_person_id')
                ->filter()
                ->unique()
                ->values();

            if ($existingPersonIds->count() > 1) {
                abort(409, 'Selected source identities are already attached to different people.');
            }

            $personId = $existingPersonIds->first();
            $person = is_int($personId)
                ? IdentityPerson::query()->findOrFail($personId)
                : IdentityPerson::query()->firstOrCreate(
                    ['display_name' => $displayName],
                    [
                        'sort_name' => $sortName ?: $displayName,
                        'review_state' => 'reviewed',
                    ],
                );

            $this->applyPersonNotes($person, $personNotes);

            foreach ($sourceIdentities as $sourceIdentity) {
                $sourceIdentity->update(['identity_person_id' => $person->id]);
                $this->sourceAlias($person, $sourceIdentity);
            }

            $refs = $sourceIdentities->pluck('source_ref')->all();

            IdentityMergeCandidate::query()
                ->where('status', 'pending')
                ->get()
                ->each(function (IdentityMergeCandidate $candidate) use ($refs): void {
                    if (array_diff($candidate->source_identity_refs, $refs) !== []) {
                        return;
                    }

                    $candidate->update([
                        'status' => 'accepted',
                        'review_note' => 'Accepted through curation bundle.',
                        'reviewed_at' => now(),
                    ]);
                });

            return $person;
        });
    }

    public function createPerson(string $displayName, ?string $sortName = null, ?string $notes = null): IdentityPerson
    {
        return IdentityPerson::query()->create([
            'display_name' => $displayName,
            'sort_name' => $sortName,
            'review_state' => 'reviewed',
            'notes' => $notes,
        ]);
    }

    public function addAlias(IdentityPerson $person, string $aliasType, string $value, string $sourceChannel, string $confidence): void
    {
        $existingAlias = IdentityAlias::query()
            ->where('identity_person_id', $person->id)
            ->where('alias_type', $aliasType)
            ->where('normalized_value', $this->normalized($value))
            ->first();

        if ($existingAlias !== null) {
            return;
        }

        IdentityAlias::query()->create([
            'identity_person_id' => $person->id,
            'alias_type' => $aliasType,
            'normalized_value' => $this->normalized($value),
            'source_identity_id' => null,
            'value' => $value,
            'source_channel' => $sourceChannel,
            'confidence' => $confidence,
            'provenance' => ['review' => 'operator curated'],
        ]);
    }

    public function attachSourceIdentity(IdentitySourceIdentity $sourceIdentity, IdentityPerson $person): void
    {
        $sourceIdentity->update(['identity_person_id' => $person->id]);
        $this->sourceAlias($person, $sourceIdentity);
    }

    public function detachSourceIdentity(IdentitySourceIdentity $sourceIdentity): ?int
    {
        $personId = $sourceIdentity->identity_person_id;

        DB::transaction(function () use ($sourceIdentity): void {
            IdentityAlias::query()
                ->where('source_identity_id', $sourceIdentity->id)
                ->delete();
            $sourceIdentity->update(['identity_person_id' => null]);
        });

        return $personId;
    }

    private function personForCandidate(IdentityMergeCandidate $candidate): IdentityPerson
    {
        $existingPersonIds = IdentitySourceIdentity::query()
            ->whereIn('source_ref', $candidate->source_identity_refs)
            ->whereNotNull('identity_person_id')
            ->pluck('identity_person_id')
            ->unique()
            ->values();

        if ($existingPersonIds->count() > 1) {
            abort(409, 'Candidate source identities are already attached to different people.');
        }

        $existingPersonId = $existingPersonIds->first();

        if (is_int($existingPersonId)) {
            return IdentityPerson::query()->findOrFail($existingPersonId);
        }

        return IdentityPerson::query()->firstOrCreate(
            ['display_name' => $candidate->proposed_person_label],
            [
                'sort_name' => $candidate->proposed_person_label,
                'review_state' => 'reviewed',
            ],
        );
    }

    private function applyPersonNotes(IdentityPerson $person, ?string $notes): void
    {
        if ($notes === null) {
            return;
        }

        if ($person->notes === null || trim($person->notes) === '') {
            $person->update(['notes' => $notes]);

            return;
        }

        if (str_contains($person->notes, $notes)) {
            return;
        }

        $person->update(['notes' => trim($person->notes)."\n\n".$notes]);
    }

    private function sourceAlias(IdentityPerson $person, IdentitySourceIdentity $sourceIdentity): void
    {
        IdentityAlias::query()->updateOrCreate(
            [
                'identity_person_id' => $person->id,
                'alias_type' => 'name',
                'normalized_value' => $sourceIdentity->normalized_label,
            ],
            [
                'source_identity_id' => $sourceIdentity->id,
                'value' => $sourceIdentity->display_label,
                'source_channel' => $sourceIdentity->source_type,
                'confidence' => 'high',
                'provenance' => ['source_ref' => $sourceIdentity->source_ref],
            ],
        );
    }

    private function normalized(string $value): string
    {
        return (string) str($value)
            ->lower()
            ->replaceMatches('/[<>"\']/', '')
            ->replaceMatches('/\s+/', ' ')
            ->trim();
    }
}
