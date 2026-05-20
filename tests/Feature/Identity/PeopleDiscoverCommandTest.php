<?php

declare(strict_types=1);

use App\Models\AppleMessagesConversation;
use App\Models\AppleMessagesMessage;
use App\Models\AppleMessagesParticipant;
use App\Models\ContactAlias;
use App\Models\ContactPerson;
use App\Models\ContactSourceSet;
use App\Models\FacebookArchive;
use App\Models\FacebookMessage;
use App\Models\FacebookPerson;
use App\Models\FacebookThread;
use App\Models\GmailAccount;
use App\Models\GmailMessage;
use App\Models\GmailThread;
use App\Models\IdentityMergeCandidate;
use App\Models\IdentitySourceIdentity;
use App\Models\LinkedinArchive;
use App\Models\LinkedinConnection;
use App\Models\LinkedinPerson;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

it('discovers source identities and merge candidates idempotently from communication evidence', function (): void {
    createFacebookIdentityEvidence('Alma Dragon');
    createApplePhoneEvidence('+45 25 30 34 58');
    createContactEvidence('Alma Ducheyne', '+45 25 30 34 58', 'alma@example.test');
    createGmailIdentityEvidence('Alma Ducheyne <alma@example.test>');
    createLinkedinIdentityEvidence('Alma Ducheyne', 'https://www.linkedin.com/in/alma');

    Artisan::call('people:discover');
    Artisan::call('people:discover');

    expect(IdentitySourceIdentity::query()->count())->toBe(5)
        ->and(IdentitySourceIdentity::query()->where('source_type', 'facebook')->where('display_label', 'Alma Dragon')->exists())->toBeTrue()
        ->and(IdentitySourceIdentity::query()->where('source_type', 'apple_messages')->where('display_label', '+45 25 30 34 58')->exists())->toBeTrue()
        ->and(IdentitySourceIdentity::query()->where('source_type', 'contacts')->where('display_label', 'Alma Ducheyne')->exists())->toBeTrue()
        ->and(IdentitySourceIdentity::query()->where('source_type', 'gmail')->where('display_label', 'Alma Ducheyne')->exists())->toBeTrue()
        ->and(IdentitySourceIdentity::query()->where('source_type', 'linkedin')->where('display_label', 'Alma Ducheyne')->exists())->toBeTrue();

    $facebook = IdentitySourceIdentity::query()->where('source_type', 'facebook')->firstOrFail();
    $appleMessages = IdentitySourceIdentity::query()->where('source_type', 'apple_messages')->firstOrFail();
    $gmail = IdentitySourceIdentity::query()->where('source_type', 'gmail')->firstOrFail();

    expect($facebook->source_metadata['evidence_counts']['messages'] ?? null)->toBe(1)
        ->and($facebook->source_metadata['last_interaction_at'] ?? null)->toBe('2026-01-02T10:20:00+00:00')
        ->and($appleMessages->source_metadata['last_interaction_at'] ?? null)->toBe('2026-02-03T11:30:00+00:00')
        ->and($gmail->source_metadata['last_interaction_at'] ?? null)->toBe('2026-03-04T12:40:00+00:00');

    $phoneCandidate = IdentityMergeCandidate::query()
        ->where('reason', 'exact-phone')
        ->firstOrFail();

    expect($phoneCandidate->confidence)->toBe('high')
        ->and($phoneCandidate->status)->toBe('pending')
        ->and($phoneCandidate->source_identity_refs)->toHaveCount(2);

    $emailCandidate = IdentityMergeCandidate::query()
        ->where('reason', 'exact-email')
        ->firstOrFail();

    expect($emailCandidate->confidence)->toBe('high');
});

it('does not turn contacts-only rows into review candidates', function (): void {
    createContactEvidence('Quiet Contact', '+45 11 22 33 44', 'quiet@example.test');

    Artisan::call('people:discover');

    expect(IdentitySourceIdentity::query()->count())->toBe(0)
        ->and(IdentityMergeCandidate::query()->count())->toBe(0);
});

it('does not create exact phone candidates from junk-short phone keys', function (): void {
    createApplePhoneEvidence('3');
    createApplePhoneEvidence('3Kontakt');
    createContactEvidence('Three Support', '3', null);

    Artisan::call('people:discover');

    expect(IdentityMergeCandidate::query()->where('reason', 'exact-phone')->exists())->toBeFalse()
        ->and(IdentityMergeCandidate::query()->where('reason', 'display-name')->exists())->toBeFalse();
});

it('keeps rejected and ignored candidates from reappearing as pending', function (): void {
    createApplePhoneEvidence('+45 25 30 34 58');
    createContactEvidence('Alma Ducheyne', '+45 25 30 34 58', null);

    Artisan::call('people:discover');

    $candidate = IdentityMergeCandidate::query()->firstOrFail();
    $candidate->update(['status' => 'rejected', 'review_note' => 'not the same person']);

    Artisan::call('people:discover');

    expect(IdentityMergeCandidate::query()->count())->toBe(1)
        ->and($candidate->fresh()?->status)->toBe('rejected');
});

function createFacebookIdentityEvidence(string $displayName): void
{
    $archive = FacebookArchive::query()->create([
        'source_key' => 'facebook-archive',
        'source_locator' => 'fixture/facebook',
        'access_mode' => 'fixture',
    ]);
    $person = FacebookPerson::query()->create([
        'person_key' => 'fb-'.md5($displayName),
        'display_name' => $displayName,
        'normalized_name' => strtolower($displayName),
    ]);
    $thread = FacebookThread::query()->create([
        'facebook_archive_id' => $archive->id,
        'thread_key' => 'thread-'.md5($displayName),
        'category' => 'inbox',
    ]);
    FacebookMessage::query()->create([
        'facebook_thread_id' => $thread->id,
        'sender_facebook_person_id' => $person->id,
        'canonical_key' => 'fb-message-'.md5($displayName),
        'timestamp_ms' => 1,
        'sent_at' => CarbonImmutable::parse('2026-01-02 10:20:00', 'UTC'),
        'content' => 'hello',
    ]);
}

function createApplePhoneEvidence(string $phone): void
{
    $conversation = AppleMessagesConversation::query()->create([
        'conversation_key' => 'apple-conversation-'.md5($phone),
        'display_name' => $phone,
    ]);
    $participant = AppleMessagesParticipant::query()->create([
        'identifier' => $phone,
        'display_name' => null,
    ]);
    AppleMessagesMessage::query()->create([
        'apple_messages_conversation_id' => $conversation->id,
        'sender_participant_id' => $participant->id,
        'canonical_key' => 'apple-message-'.md5($phone),
        'sent_at' => CarbonImmutable::parse('2026-02-03 11:30:00', 'UTC'),
        'from_me' => false,
        'text_body' => 'hello',
    ]);
}

function createContactEvidence(string $name, ?string $phone, ?string $email): void
{
    $sourceSet = ContactSourceSet::query()->create([
        'source_key' => 'contacts-'.md5($name),
        'source_locator' => 'fixture/contacts/'.md5($name),
        'access_mode' => 'fixture',
    ]);
    $person = ContactPerson::query()->create([
        'contact_source_set_id' => $sourceSet->id,
        'source_record_id' => md5($name),
        'display_name' => $name,
    ]);

    foreach ([['phone', $phone], ['email', $email], ['name', $name]] as [$type, $value]) {
        if (! is_string($value)) {
            continue;
        }

        ContactAlias::query()->create([
            'contact_person_id' => $person->id,
            'alias_type' => $type,
            'value' => $value,
            'normalized_value' => $type === 'phone' ? preg_replace('/\D+/', '', $value) : strtolower($value),
            'source_table' => 'fixture',
            'source_record_id' => md5($type.$value),
        ]);
    }
}

function createGmailIdentityEvidence(string $fromHeader): void
{
    $account = GmailAccount::query()->create([
        'account_key' => 'gmail-account',
        'account_email' => 'odinn@example.test',
    ]);
    $thread = GmailThread::query()->create([
        'gmail_account_id' => $account->id,
        'thread_id' => 'thread-1',
    ]);
    GmailMessage::query()->create([
        'gmail_thread_id' => $thread->id,
        'message_id' => 'gmail-message-1',
        'from_header' => $fromHeader,
        'to_header' => 'Odinn <odinn@example.test>',
        'message_received_at' => CarbonImmutable::parse('2026-03-04 12:40:00', 'UTC'),
        'subject' => 'hello',
    ]);
}

function createLinkedinIdentityEvidence(string $displayName, string $profileUrl): void
{
    $archive = LinkedinArchive::query()->create([
        'archive_key' => 'linkedin-archive',
        'source_locator' => 'fixture/linkedin',
        'access_mode' => 'fixture',
    ]);
    $person = LinkedinPerson::query()->create([
        'person_key' => 'linkedin-person',
        'display_name' => $displayName,
        'normalized_name' => strtolower($displayName),
        'profile_url' => $profileUrl,
    ]);
    LinkedinConnection::query()->create([
        'first_seen_linkedin_archive_id' => $archive->id,
        'linkedin_person_id' => $person->id,
        'canonical_key' => 'linkedin-connection',
        'email_address' => 'alma@example.test',
    ]);
}
