<?php

declare(strict_types=1);

use App\Livewire\IdentityReview;
use App\Models\IdentityAlias;
use App\Models\IdentityMergeCandidate;
use App\Models\IdentityPerson;
use App\Models\IdentitySourceIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('blocks non-local access to the identity review UI', function (): void {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->get('/identity')
        ->assertForbidden();

    $candidate = IdentityMergeCandidate::query()->create([
        'candidate_key' => 'remote-candidate',
        'proposed_person_label' => 'Remote Person',
        'source_identity_refs' => [],
        'reason' => 'display-name',
        'confidence' => 'low',
        'evidence_summary' => [],
    ]);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->post('/identity/merge-candidates/'.$candidate->id.'/accept')
        ->assertForbidden();
});

it('prepares the review dashboard around actionable queues instead of a raw candidate dump', function (): void {
    [$candidate, $facebook, $gmail] = createIdentityCandidateFixture();
    $lowCandidate = IdentityMergeCandidate::query()->create([
        'candidate_key' => 'weak-name-only',
        'proposed_person_label' => 'Alma Maybe',
        'source_identity_refs' => [],
        'reason' => 'display-name',
        'confidence' => 'low',
        'evidence_summary' => ['match_key' => 'display-name:alma maybe'],
    ]);
    $noiseCandidate = IdentityMergeCandidate::query()->create([
        'candidate_key' => 'short-phone',
        'proposed_person_label' => '3Kontakt',
        'source_identity_refs' => [],
        'reason' => 'exact-phone',
        'confidence' => 'high',
        'evidence_summary' => ['match_key' => 'exact-phone:3'],
    ]);
    IdentityMergeCandidate::query()->create([
        'candidate_key' => 'facebook-name',
        'proposed_person_label' => 'Messenger Person',
        'source_identity_refs' => [$facebook->source_ref],
        'reason' => 'display-name',
        'confidence' => 'low',
        'evidence_summary' => ['match_key' => 'display-name:messenger person'],
    ]);
    $messengerOnly = IdentitySourceIdentity::query()->create([
        'source_type' => 'facebook',
        'source_table' => 'facebook_people',
        'source_record_id' => '99',
        'source_ref' => 'facebook_people:99',
        'display_label' => 'Standalone Messenger',
        'normalized_label' => 'standalone messenger',
    ]);
    IdentityMergeCandidate::query()->create([
        'candidate_key' => 'standalone-facebook-name',
        'proposed_person_label' => 'Standalone Messenger',
        'source_identity_refs' => [$messengerOnly->source_ref],
        'reason' => 'display-name',
        'confidence' => 'low',
        'evidence_summary' => ['match_key' => 'display-name:standalone messenger'],
    ]);

    $this->get('/identity')
        ->assertOk()
        ->assertSee('Messenger')
        ->assertSee('Curate Alma Ducheyne')
        ->assertSee('Accept selected sources')
        ->assertSee('fast lane')
        ->assertSee('Alma Ducheyne')
        ->assertSee('Standalone Messenger')
        ->assertSee('Alma Dragon')
        ->assertSee('gmail_messages:email:alma@example.test')
        ->assertSee('Person notes')
        ->assertSee('2 selectable sources')
        ->assertSee('source identities')
        ->assertSee('unresolved sources')
        ->assertSee('messages: 12')
        ->assertSee('threads: 2')
        ->assertSee('last: 2026-01-02 10:20')
        ->assertSee('is-exiting')
        ->assertSee('x-on:submit')
        ->assertSee('x-on:click')
        ->assertSee('exiting = true')
        ->assertDontSee('Alma Maybe')
        ->assertDontSee('3Kontakt');

    $this->get('/identity?queue=low')
        ->assertOk()
        ->assertSee($lowCandidate->proposed_person_label)
        ->assertDontSee('exact-email');

    $this->get('/identity?queue=noise')
        ->assertOk()
        ->assertSee($noiseCandidate->proposed_person_label)
        ->assertSee('needs cleanup');

    expect($facebook->fresh())->toBeInstanceOf(IdentitySourceIdentity::class)
        ->and($gmail->fresh())->toBeInstanceOf(IdentitySourceIdentity::class);
});

it('lets a local operator accept selected source identities as one curation bundle', function (): void {
    [$candidate, $facebook, $gmail] = createIdentityCandidateFixture();
    $phone = IdentitySourceIdentity::query()->create([
        'source_type' => 'apple_messages',
        'source_table' => 'apple_messages_participants',
        'source_record_id' => '7',
        'source_ref' => 'apple_messages_participants:7',
        'display_label' => 'Alma Phone',
        'normalized_label' => 'alma phone',
    ]);
    $phoneCandidate = IdentityMergeCandidate::query()->create([
        'candidate_key' => 'phone-overlap',
        'proposed_person_label' => 'Alma Phone',
        'source_identity_refs' => [$gmail->source_ref, $phone->source_ref],
        'reason' => 'display-name',
        'confidence' => 'low',
        'evidence_summary' => [],
    ]);

    $this->post('/identity/curation-bundles', [
        'display_name' => 'Alma Ducheyne',
        'sort_name' => 'Ducheyne, Alma',
        'person_notes' => 'Curated from overlapping evidence.',
        'source_identity_ids' => [$facebook->id, $gmail->id],
    ])->assertRedirect();

    $person = IdentityPerson::query()->where('display_name', 'Alma Ducheyne')->firstOrFail();

    expect($person->sort_name)->toBe('Ducheyne, Alma')
        ->and($person->notes)->toBe('Curated from overlapping evidence.')
        ->and($facebook->fresh()?->identity_person_id)->toBe($person->id)
        ->and($gmail->fresh()?->identity_person_id)->toBe($person->id)
        ->and($phone->fresh()?->identity_person_id)->toBeNull()
        ->and($candidate->fresh()?->status)->toBe('accepted')
        ->and($phoneCandidate->fresh()?->status)->toBe('pending');
});

it('lets a local operator accept reject and ignore merge candidates', function (): void {
    [$candidate, $facebook, $gmail] = createIdentityCandidateFixture();

    $this->post('/identity/merge-candidates/'.$candidate->id.'/accept', [
        'person_notes' => 'Met through the old archive.',
    ])
        ->assertRedirect();

    $person = IdentityPerson::query()->where('display_name', 'Alma Ducheyne')->firstOrFail();

    expect($candidate->fresh()?->status)->toBe('accepted')
        ->and($person->notes)->toBe('Met through the old archive.')
        ->and($facebook->fresh()?->identity_person_id)->toBe($person->id)
        ->and($gmail->fresh()?->identity_person_id)->toBe($person->id)
        ->and(IdentityAlias::query()->where('identity_person_id', $person->id)->where('source_identity_id', $facebook->id)->exists())->toBeTrue();

    $this->post('/identity/merge-candidates/'.$candidate->id.'/accept')
        ->assertRedirect();

    expect(IdentityPerson::query()->count())->toBe(1);

    $rejected = IdentityMergeCandidate::query()->create([
        'candidate_key' => 'reject-me',
        'proposed_person_label' => 'Wrong Person',
        'source_identity_refs' => ['facebook_people:99'],
        'reason' => 'display-name',
        'confidence' => 'low',
        'evidence_summary' => [],
    ]);
    $ignored = IdentityMergeCandidate::query()->create([
        'candidate_key' => 'ignore-me',
        'proposed_person_label' => 'Noisy Person',
        'source_identity_refs' => ['facebook_people:100'],
        'reason' => 'display-name',
        'confidence' => 'low',
        'evidence_summary' => [],
    ]);

    $this->post('/identity/merge-candidates/'.$rejected->id.'/reject', ['review_note' => 'nope'])->assertRedirect();
    $this->post('/identity/merge-candidates/'.$ignored->id.'/ignore')->assertRedirect();

    expect($rejected->fresh()?->status)->toBe('rejected')
        ->and($rejected->fresh()?->review_note)->toBe('nope')
        ->and($ignored->fresh()?->status)->toBe('ignored');
});

it('lets a local operator undo the latest accepted merge candidate', function (): void {
    [$candidate, $facebook, $gmail] = createIdentityCandidateFixture();

    $this->post('/identity/merge-candidates/'.$candidate->id.'/accept')
        ->assertRedirect();

    $person = IdentityPerson::query()->where('display_name', 'Alma Ducheyne')->firstOrFail();
    $this->post('/identity/people/'.$person->id.'/aliases', [
        'alias_type' => 'name',
        'value' => 'Alma',
        'source_channel' => 'operator',
        'confidence' => 'high',
    ])->assertRedirect();

    $this->get('/identity')
        ->assertOk()
        ->assertSee('Undo last accept')
        ->assertSee('Alma Ducheyne');

    $this->post('/identity/merge-candidates/'.$candidate->id.'/undo')
        ->assertRedirect('/identity');

    expect($candidate->fresh()?->status)->toBe('pending')
        ->and($candidate->fresh()?->reviewed_at)->toBeNull()
        ->and($facebook->fresh()?->identity_person_id)->toBeNull()
        ->and($gmail->fresh()?->identity_person_id)->toBeNull()
        ->and(IdentityAlias::query()->where('source_identity_id', $facebook->id)->exists())->toBeFalse()
        ->and(IdentityAlias::query()->whereNull('source_identity_id')->where('value', 'Alma')->exists())->toBeTrue()
        ->and(IdentityPerson::query()->whereKey($person->id)->exists())->toBeTrue();
});

it('accepts a merge candidate through Livewire without a full page form post', function (): void {
    [$candidate, $facebook, $gmail] = createIdentityCandidateFixture();

    Livewire::test(IdentityReview::class)
        ->assertSee('Alma Ducheyne')
        ->call('acceptCandidate', $candidate->id, 'Curated quickly.')
        ->assertDontSee('Accept merge')
        ->assertSee('Undo last accept: Alma Ducheyne')
        ->assertNoRedirect();

    $person = IdentityPerson::query()->where('display_name', 'Alma Ducheyne')->firstOrFail();

    expect($candidate->fresh()?->status)->toBe('accepted')
        ->and($person->notes)->toBe('Curated quickly.')
        ->and($facebook->fresh()?->identity_person_id)->toBe($person->id)
        ->and($gmail->fresh()?->identity_person_id)->toBe($person->id);
});

it('rejects and ignores merge candidates through Livewire without redirects', function (): void {
    [$rejectedCandidate] = createIdentityCandidateFixture();
    $ignoredCandidate = IdentityMergeCandidate::query()->create([
        'candidate_key' => 'ignore-livewire',
        'proposed_person_label' => 'Ignore Livewire',
        'source_identity_refs' => [],
        'reason' => 'display-name',
        'confidence' => 'low',
        'evidence_summary' => [],
    ]);

    Livewire::test(IdentityReview::class, ['queue' => 'all'])
        ->call('rejectCandidate', $rejectedCandidate->id)
        ->call('ignoreCandidate', $ignoredCandidate->id)
        ->assertNoRedirect();

    expect($rejectedCandidate->fresh()?->status)->toBe('rejected')
        ->and($ignoredCandidate->fresh()?->status)->toBe('ignored');
});

it('accepts a curation bundle through Livewire without a full page form post', function (): void {
    [$candidate, $facebook, $gmail] = createIdentityCandidateFixture();
    $phone = IdentitySourceIdentity::query()->create([
        'source_type' => 'apple_messages',
        'source_table' => 'apple_messages_participants',
        'source_record_id' => '7',
        'source_ref' => 'apple_messages_participants:7',
        'display_label' => 'Alma Phone',
        'normalized_label' => 'alma phone',
    ]);
    IdentityMergeCandidate::query()->create([
        'candidate_key' => 'phone-overlap-livewire',
        'proposed_person_label' => 'Alma Phone',
        'source_identity_refs' => [$gmail->source_ref, $phone->source_ref],
        'reason' => 'display-name',
        'confidence' => 'low',
        'evidence_summary' => [],
    ]);
    $bundleKey = 'bundle_'.md5((string) $candidate->id.'-2');

    Livewire::test(IdentityReview::class)
        ->set('bundleDisplayNames.'.$bundleKey, 'Alma Curated')
        ->set('bundleNotes.'.$bundleKey, 'Accepted as a bundled person.')
        ->set('bundleSelections.'.$bundleKey, [$facebook->id, $gmail->id])
        ->call('acceptBundle', $bundleKey)
        ->assertNoRedirect()
        ->assertDontSee('Curate Alma Ducheyne');

    $person = IdentityPerson::query()->where('display_name', 'Alma Curated')->firstOrFail();

    expect($person->notes)->toBe('Accepted as a bundled person.')
        ->and($facebook->fresh()?->identity_person_id)->toBe($person->id)
        ->and($gmail->fresh()?->identity_person_id)->toBe($person->id)
        ->and($phone->fresh()?->identity_person_id)->toBeNull();
});

it('creates a person through Livewire without leaving the dashboard', function (): void {
    Livewire::test(IdentityReview::class)
        ->set('newPersonDisplayName', 'Manual Person')
        ->set('newPersonSortName', 'Person, Manual')
        ->call('createPerson')
        ->assertNoRedirect()
        ->assertSee('Manual Person');

    expect(IdentityPerson::query()->where('display_name', 'Manual Person')->exists())->toBeTrue();
});

it('lets a local operator create and maintain people source identities and aliases', function (): void {
    $sourceIdentity = IdentitySourceIdentity::query()->create([
        'source_type' => 'apple_messages',
        'source_table' => 'apple_messages_participants',
        'source_record_id' => '7',
        'source_ref' => 'apple_messages_participants:7',
        'display_label' => '+4525303458',
        'normalized_label' => '+4525303458',
        'source_metadata' => ['normalized_phone' => '4525303458'],
    ]);

    $this->post('/identity/people', [
        'display_name' => 'Alma Ducheyne',
        'sort_name' => 'Ducheyne, Alma',
    ])->assertRedirect();

    $person = IdentityPerson::query()->firstOrFail();

    $this->patch('/identity/people/'.$person->id, [
        'display_name' => 'Alma Dragon',
        'sort_name' => 'Dragon, Alma',
        'notes' => 'Known from Messages.',
    ])->assertRedirect();
    $this->post('/identity/source-identities/'.$sourceIdentity->id.'/attach', [
        'identity_person_id' => $person->id,
    ])->assertRedirect();
    $this->post('/identity/people/'.$person->id.'/aliases', [
        'alias_type' => 'name',
        'value' => 'Alma D',
        'source_channel' => 'operator',
        'confidence' => 'high',
    ])->assertRedirect();

    $this->get('/identity/people/'.$person->id)
        ->assertOk()
        ->assertSee('Save person')
        ->assertSee('Source Identities')
        ->assertSee('Attach Unresolved Source')
        ->assertSee('Alma D');

    expect($person->fresh()?->display_name)->toBe('Alma Dragon')
        ->and($sourceIdentity->fresh()?->identity_person_id)->toBe($person->id)
        ->and(IdentityAlias::query()->whereNull('source_identity_id')->where('value', 'Alma D')->exists())->toBeTrue();
});

it('detaches source identities by removing only aliases derived from that source identity', function (): void {
    $person = IdentityPerson::query()->create([
        'display_name' => 'Alma Ducheyne',
        'review_state' => 'reviewed',
    ]);
    $sourceIdentity = IdentitySourceIdentity::query()->create([
        'identity_person_id' => $person->id,
        'source_type' => 'facebook',
        'source_table' => 'facebook_people',
        'source_record_id' => '42',
        'source_ref' => 'facebook_people:42',
        'display_label' => 'Alma Dragon',
        'normalized_label' => 'alma dragon',
    ]);
    IdentityAlias::query()->create([
        'identity_person_id' => $person->id,
        'source_identity_id' => $sourceIdentity->id,
        'alias_type' => 'name',
        'value' => 'Alma Dragon',
        'normalized_value' => 'alma dragon',
        'source_channel' => 'facebook',
        'confidence' => 'high',
    ]);
    IdentityAlias::query()->create([
        'identity_person_id' => $person->id,
        'source_identity_id' => null,
        'alias_type' => 'name',
        'value' => 'Alma',
        'normalized_value' => 'alma',
        'source_channel' => 'operator',
        'confidence' => 'high',
    ]);

    $this->delete('/identity/source-identities/'.$sourceIdentity->id.'/detach')
        ->assertRedirect();

    expect($sourceIdentity->fresh()?->identity_person_id)->toBeNull()
        ->and(IdentityAlias::query()->where('value', 'Alma Dragon')->exists())->toBeFalse()
        ->and(IdentityAlias::query()->where('value', 'Alma')->exists())->toBeTrue();
});

it('appends person notes when accepting into an existing person', function (): void {
    $person = IdentityPerson::query()->create([
        'display_name' => 'Alma Ducheyne',
        'review_state' => 'reviewed',
        'notes' => 'Known from Facebook.',
    ]);
    $sourceIdentity = IdentitySourceIdentity::query()->create([
        'identity_person_id' => $person->id,
        'source_type' => 'facebook',
        'source_table' => 'facebook_people',
        'source_record_id' => '42',
        'source_ref' => 'facebook_people:42',
        'display_label' => 'Alma Dragon',
        'normalized_label' => 'alma dragon',
    ]);
    $gmail = IdentitySourceIdentity::query()->create([
        'source_type' => 'gmail',
        'source_table' => 'gmail_messages',
        'source_record_id' => 'email:alma@example.test',
        'source_ref' => 'gmail_messages:email:alma@example.test',
        'display_label' => 'Alma Ducheyne',
        'normalized_label' => 'alma ducheyne',
    ]);
    $candidate = IdentityMergeCandidate::query()->create([
        'candidate_key' => 'existing-person-note',
        'proposed_person_label' => 'Alma Ducheyne',
        'source_identity_refs' => [$sourceIdentity->source_ref, $gmail->source_ref],
        'reason' => 'exact-email',
        'confidence' => 'high',
        'evidence_summary' => [],
    ]);

    $this->post('/identity/merge-candidates/'.$candidate->id.'/accept', [
        'person_notes' => 'Also appears in Gmail.',
    ])->assertRedirect();

    expect($person->fresh()?->notes)->toBe("Known from Facebook.\n\nAlso appears in Gmail.");
});

it('refuses to accept a candidate whose source identities are already split across people', function (): void {
    $firstPerson = IdentityPerson::query()->create([
        'display_name' => 'First Person',
        'review_state' => 'reviewed',
    ]);
    $secondPerson = IdentityPerson::query()->create([
        'display_name' => 'Second Person',
        'review_state' => 'reviewed',
    ]);
    $firstSource = IdentitySourceIdentity::query()->create([
        'identity_person_id' => $firstPerson->id,
        'source_type' => 'facebook',
        'source_table' => 'facebook_people',
        'source_record_id' => '1',
        'source_ref' => 'facebook_people:1',
        'display_label' => 'Shared Label',
        'normalized_label' => 'shared label',
    ]);
    $secondSource = IdentitySourceIdentity::query()->create([
        'identity_person_id' => $secondPerson->id,
        'source_type' => 'gmail',
        'source_table' => 'gmail_messages',
        'source_record_id' => 'email:shared@example.test',
        'source_ref' => 'gmail_messages:email:shared@example.test',
        'display_label' => 'Shared Label',
        'normalized_label' => 'shared label',
    ]);
    $candidate = IdentityMergeCandidate::query()->create([
        'candidate_key' => 'split-candidate',
        'proposed_person_label' => 'Shared Label',
        'source_identity_refs' => [$firstSource->source_ref, $secondSource->source_ref],
        'reason' => 'display-name',
        'confidence' => 'low',
        'evidence_summary' => [],
    ]);

    $this->post('/identity/merge-candidates/'.$candidate->id.'/accept')
        ->assertStatus(409);

    expect($candidate->fresh()?->status)->toBe('pending')
        ->and($firstSource->fresh()?->identity_person_id)->toBe($firstPerson->id)
        ->and($secondSource->fresh()?->identity_person_id)->toBe($secondPerson->id);
});

it('refuses to accept a candidate with stale source identity refs', function (): void {
    $candidate = IdentityMergeCandidate::query()->create([
        'candidate_key' => 'stale-candidate',
        'proposed_person_label' => 'Missing Person',
        'source_identity_refs' => ['facebook_people:missing'],
        'reason' => 'display-name',
        'confidence' => 'low',
        'evidence_summary' => [],
    ]);

    $this->post('/identity/merge-candidates/'.$candidate->id.'/accept')
        ->assertStatus(409);

    expect($candidate->fresh()?->status)->toBe('pending')
        ->and(IdentityPerson::query()->count())->toBe(0);
});

it('does not convert source-derived aliases into operator aliases when adding a duplicate alias', function (): void {
    $person = IdentityPerson::query()->create([
        'display_name' => 'Alma Ducheyne',
        'review_state' => 'reviewed',
    ]);
    $sourceIdentity = IdentitySourceIdentity::query()->create([
        'identity_person_id' => $person->id,
        'source_type' => 'facebook',
        'source_table' => 'facebook_people',
        'source_record_id' => '42',
        'source_ref' => 'facebook_people:42',
        'display_label' => 'Alma Dragon',
        'normalized_label' => 'alma dragon',
    ]);
    $alias = IdentityAlias::query()->create([
        'identity_person_id' => $person->id,
        'source_identity_id' => $sourceIdentity->id,
        'alias_type' => 'name',
        'value' => 'Alma Dragon',
        'normalized_value' => 'alma dragon',
        'source_channel' => 'facebook',
        'confidence' => 'high',
    ]);

    $this->post('/identity/people/'.$person->id.'/aliases', [
        'alias_type' => 'name',
        'value' => 'Alma Dragon',
        'source_channel' => 'operator',
        'confidence' => 'high',
    ])->assertRedirect();

    expect($alias->fresh()?->source_identity_id)->toBe($sourceIdentity->id);
});

/**
 * @return array{IdentityMergeCandidate, IdentitySourceIdentity, IdentitySourceIdentity}
 */
function createIdentityCandidateFixture(): array
{
    $facebook = IdentitySourceIdentity::query()->create([
        'source_type' => 'facebook',
        'source_table' => 'facebook_people',
        'source_record_id' => '42',
        'source_ref' => 'facebook_people:42',
        'display_label' => 'Alma Dragon',
        'normalized_label' => 'alma dragon',
        'source_metadata' => [
            'evidence_counts' => [
                'messages' => 12,
                'threads' => 2,
            ],
            'last_interaction_at' => '2026-01-02T10:20:00+00:00',
        ],
    ]);
    $gmail = IdentitySourceIdentity::query()->create([
        'source_type' => 'gmail',
        'source_table' => 'gmail_messages',
        'source_record_id' => 'email:alma@example.test',
        'source_ref' => 'gmail_messages:email:alma@example.test',
        'display_label' => 'Alma Ducheyne',
        'normalized_label' => 'alma ducheyne',
        'source_metadata' => ['email' => 'alma@example.test'],
    ]);
    $candidate = IdentityMergeCandidate::query()->create([
        'candidate_key' => 'candidate-1',
        'proposed_person_label' => 'Alma Ducheyne',
        'source_identity_refs' => [$facebook->source_ref, $gmail->source_ref],
        'reason' => 'exact-email',
        'confidence' => 'high',
        'evidence_summary' => [],
    ]);

    return [$candidate, $facebook, $gmail];
}
