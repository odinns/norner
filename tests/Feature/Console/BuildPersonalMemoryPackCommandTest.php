<?php

declare(strict_types=1);

use App\Models\AppleMessagesConversation;
use App\Models\AppleMessagesMessage;
use App\Models\AppleMessagesParticipant;
use App\Models\ChatGptArchive;
use App\Models\ChatGptConversation;
use App\Models\ChatGptMessage;
use App\Models\ChatGptMessagePart;
use App\Models\ChatGptNode;
use App\Models\ContactAlias;
use App\Models\ContactPerson;
use App\Models\FacebookArchive;
use App\Models\FacebookMessage;
use App\Models\FacebookPerson;
use App\Models\FacebookThread;
use App\Models\GmailAccount;
use App\Models\GmailMessage;
use App\Models\GmailThread;
use App\Models\IdentityPerson;
use App\Models\IdentitySourceIdentity;
use App\Models\LinkedinArchive;
use App\Models\LinkedinConversation;
use App\Models\LinkedinMessage;
use App\Models\LinkedinPerson;
use App\Models\LinkedinPosition;
use App\Models\MediaFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    cleanupPersonalMemoryPackTestFiles();
});

afterEach(function (): void {
    cleanupPersonalMemoryPackTestFiles();
});

it('builds the default markdown personal memory pack from imported database evidence', function (): void {
    $refs = createPersonalMemoryPackEvidence();

    Artisan::call('huginn:personal-memory-pack');

    $basePath = base_path('data/reviews/personal-memory-pack');

    expect(Artisan::output())->toContain('Personal memory pack ready');
    expect(File::exists($basePath.'/README.md'))->toBeTrue();
    expect(File::exists($basePath.'/timeline.md'))->toBeTrue();
    expect(File::exists($basePath.'/people.md'))->toBeTrue();
    expect(File::exists($basePath.'/relationship-arcs.md'))->toBeTrue();
    expect(File::exists($basePath.'/projects-and-work.md'))->toBeTrue();
    expect(File::exists($basePath.'/open-questions.md'))->toBeTrue();
    expect(File::exists($basePath.'/source-map.md'))->toBeTrue();

    expect(File::get($basePath.'/timeline.md'))
        ->toContain('gmail_messages:gmail-msg-1')
        ->toContain($refs['apple_message'])
        ->toContain($refs['facebook_message'])
        ->toContain('chatgpt_messages:chatgpt-msg-1');
    expect(File::get($basePath.'/projects-and-work.md'))->toContain($refs['linkedin_position']);
    expect(File::get($basePath.'/source-map.md'))->toContain($refs['media_file']);

    $relationshipArcs = File::get($basePath.'/relationship-arcs.md');

    expect($relationshipArcs)
        ->toContain('gmail_messages:gmail-msg-1')
        ->toContain($refs['apple_message']);
    expect(str_contains($relationshipArcs, 'The garden plan moved forward with a clear task list.'))->toBeFalse();
});

it('writes to a requested path and can include meilisearch jsonl files', function (): void {
    createPersonalMemoryPackEvidence();
    $outputPath = base_path('storage/framework/testing/personal-memory-pack/custom');

    Artisan::call('huginn:personal-memory-pack', [
        '--path' => $outputPath,
        '--jsonl' => true,
    ]);

    expect(File::exists($outputPath.'/README.md'))->toBeTrue();
    expect(File::exists($outputPath.'/search/documents.jsonl'))->toBeTrue();
    expect(File::exists($outputPath.'/search/index-settings.json'))->toBeTrue();
    expect(File::exists($outputPath.'/search/README.md'))->toBeTrue();
    expect(File::get($outputPath.'/search/index-settings.json'))->not->toContain('primaryKey');

    $rows = personalMemoryPackJsonlRows($outputPath.'/search/documents.jsonl');

    expect($rows)->not->toBeEmpty();
    foreach ($rows as $row) {
        expect($row)->toHaveKeys([
            'id',
            'type',
            'title',
            'body',
            'occurred_at',
            'people',
            'topics',
            'confidence',
            'sensitive',
            'source_refs',
            'markdown_file',
        ]);
        expect($row['source_refs'])->not->toBeEmpty();
        expect($row['body'])->not->toBe('');
    }
    expect(collect($rows)->pluck('id')->all())->toBe(collect($rows)->pluck('id')->unique()->values()->all());
});

it('writes review scaffolding and an empty valid jsonl file when no sources exist', function (): void {
    $outputPath = base_path('storage/framework/testing/personal-memory-pack/empty');

    Artisan::call('huginn:personal-memory-pack', [
        '--path' => $outputPath,
        '--jsonl' => true,
    ]);

    expect(File::exists($outputPath.'/source-map.md'))->toBeTrue();
    expect(File::exists($outputPath.'/open-questions.md'))->toBeTrue();
    expect(File::exists($outputPath.'/search/documents.jsonl'))->toBeTrue();
    expect(File::get($outputPath.'/search/documents.jsonl'))->toBe('');
    expect(File::get($outputPath.'/open-questions.md'))->toContain('No imported evidence rows were available');
});

it('uses curation files so later important people are not starved by old source rows', function (): void {
    $gmailAccount = GmailAccount::query()->create([
        'account_key' => 'gmail-account',
        'account_email' => 'odinn@example.test',
        'display_name' => 'Odinn',
        'access_mode' => 'fixture',
    ]);
    $gmailThread = GmailThread::query()->create([
        'gmail_account_id' => $gmailAccount->id,
        'thread_id' => 'thread-1',
    ]);

    foreach (range(1, 260) as $index) {
        GmailMessage::query()->create([
            'gmail_thread_id' => $gmailThread->id,
            'message_id' => 'old-spam-'.$index,
            'from_header' => 'Best Replica Shop <spam-'.$index.'@example.test>',
            'to_header' => 'Odinn <odinn@example.test>',
            'subject' => 'Replica watch '.$index,
            'body_plain' => 'Old low-value mail.',
            'message_received_at' => '2002-01-01 00:00:00',
        ]);
    }

    GmailMessage::query()->create([
        'gmail_thread_id' => $gmailThread->id,
        'message_id' => 'alma-message',
        'from_header' => 'Alma Dragon❤ <alma@example.test>',
        'to_header' => 'Odinn <odinn@example.test>',
        'subject' => 'Birthday',
        'body_plain' => 'Kære Odinn. Kh Alma',
        'message_received_at' => '2019-02-17 20:39:27',
    ]);
    GmailMessage::query()->create([
        'gmail_thread_id' => $gmailThread->id,
        'message_id' => 'recent-base-message',
        'from_header' => 'Neutral Sender <neutral@example.test>',
        'to_header' => 'Odinn <odinn@example.test>',
        'subject' => 'Recent useful context',
        'body_plain' => 'A recent row should beat ancient low-value rows in the bounded base sample.',
        'message_received_at' => '2024-01-01 12:00:00',
    ]);

    $outputPath = base_path('storage/framework/testing/personal-memory-pack/curated');
    File::ensureDirectoryExists($outputPath);
    File::put($outputPath.'/curated-people.md', "# Curated\n\n### Alma Ducheyne / Alma Dragon\n\nAliases:\n\n- Alma\n- Alma Dragon❤\n- Alma Ducheyne\n");
    File::put($outputPath.'/ignore-people.md', "# Ignore\n\n- Best Replica Shop\n");

    Artisan::call('huginn:personal-memory-pack', [
        '--path' => $outputPath,
        '--jsonl' => true,
    ]);

    $timeline = File::get($outputPath.'/timeline.md');

    expect($timeline)->toContain('gmail_messages:alma-message');
    expect($timeline)->toContain('gmail_messages:recent-base-message');
    expect(str_contains($timeline, 'old-spam-1'))->toBeFalse();
    $people = File::get($outputPath.'/people.md');

    expect($people)->toContain('Alma Ducheyne');
    expect(str_contains($people, 'Alma Dragon❤'))->toBeFalse();

    $rows = personalMemoryPackJsonlRows($outputPath.'/search/documents.jsonl');

    $sourceRefs = collect($rows)->pluck('source_refs')->flatten()->all();

    expect($sourceRefs)->toContain('gmail_messages:alma-message');
    expect($sourceRefs)->toContain('gmail_messages:recent-base-message');
    expect(in_array('gmail_messages:old-spam-1', $sourceRefs, true))->toBeFalse();
});

it('uses imported contacts to normalize standalone phone number people', function (): void {
    $contactsDatabase = createAddressBookFixtureDatabase('personal-memory-pack-contacts', [[
        'first_name' => 'Alma',
        'last_name' => 'Ducheyne',
        'organization' => null,
        'phones' => ['+45 25 30 34 58'],
        'emails' => ['alma@example.test'],
    ]]);

    Artisan::call('import:contacts', [
        'source' => $contactsDatabase,
    ]);

    $person = ContactPerson::query()->firstOrFail();
    expect($person->display_name)->toBe('Alma Ducheyne');
    expect(ContactAlias::query()->where('alias_type', 'phone')->where('normalized_value', '4525303458')->exists())->toBeTrue();

    $conversation = AppleMessagesConversation::query()->create([
        'conversation_key' => 'alma-phone-conversation',
        'display_name' => '+4525303458',
    ]);
    $sender = AppleMessagesParticipant::query()->create([
        'identifier' => '+4525303458',
        'display_name' => null,
    ]);
    $appleMessage = AppleMessagesMessage::query()->create([
        'apple_messages_conversation_id' => $conversation->id,
        'sender_participant_id' => $sender->id,
        'canonical_key' => 'alma-phone-message',
        'sent_at' => '2014-05-15 09:00:00',
        'from_me' => false,
        'text_body' => 'Phone-only message from Alma.',
    ]);

    $outputPath = base_path('storage/framework/testing/personal-memory-pack/contacts');
    File::ensureDirectoryExists($outputPath);
    File::put($outputPath.'/curated-people.md', "# Curated\n\n### Alma Ducheyne / Alma Dragon\n\nAliases:\n\n- Alma Ducheyne\n");

    Artisan::call('huginn:personal-memory-pack', [
        '--path' => $outputPath,
        '--jsonl' => true,
    ]);

    $people = File::get($outputPath.'/people.md');
    $relationshipArcs = File::get($outputPath.'/relationship-arcs.md');
    $rows = personalMemoryPackJsonlRows($outputPath.'/search/documents.jsonl');

    expect($people)->toContain('Alma Ducheyne');
    expect($relationshipArcs)->toContain('Alma Ducheyne');
    expect(str_contains($people, '+4525303458'))->toBeFalse();
    expect(str_contains($relationshipArcs, '+4525303458'))->toBeFalse();
    expect(collect($rows)->pluck('people')->flatten()->contains('Alma Ducheyne'))->toBeTrue();
    expect(collect($rows)->pluck('people')->flatten()->contains('+4525303458'))->toBeFalse();
});

it('resolves communication people through accepted source identities before raw labels', function (): void {
    $person = IdentityPerson::query()->create([
        'display_name' => 'Alma Ducheyne',
        'review_state' => 'reviewed',
    ]);

    $gmailAccount = GmailAccount::query()->create([
        'account_key' => 'gmail-account',
        'account_email' => 'odinn@example.test',
    ]);
    $gmailThread = GmailThread::query()->create([
        'gmail_account_id' => $gmailAccount->id,
        'thread_id' => 'thread-identity',
    ]);
    GmailMessage::query()->create([
        'gmail_thread_id' => $gmailThread->id,
        'message_id' => 'gmail-identity',
        'from_header' => 'Alma Raw <alma@example.test>',
        'to_header' => 'Odinn <odinn@example.test>',
        'subject' => 'Identity email',
        'body_plain' => 'Email body.',
        'message_received_at' => '2024-01-01 12:00:00',
    ]);
    GmailMessage::query()->create([
        'gmail_thread_id' => $gmailThread->id,
        'message_id' => 'gmail-unresolved',
        'from_header' => 'Noisy Header <noisy@example.test>',
        'to_header' => 'Odinn <odinn@example.test>',
        'subject' => 'Unresolved email',
        'body_plain' => 'Email body.',
        'message_received_at' => '2024-01-02 12:00:00',
    ]);
    GmailMessage::query()->create([
        'gmail_thread_id' => $gmailThread->id,
        'message_id' => 'gmail-raw',
        'from_header' => 'Raw Sender <raw@example.test>',
        'to_header' => 'Odinn <odinn@example.test>',
        'subject' => 'Raw email',
        'body_plain' => 'Email body.',
        'message_received_at' => '2024-01-03 12:00:00',
    ]);

    $conversation = AppleMessagesConversation::query()->create([
        'conversation_key' => 'identity-apple-conversation',
    ]);
    $appleSender = AppleMessagesParticipant::query()->create([
        'identifier' => '+4525303458',
        'display_name' => 'Phone Raw',
    ]);
    $appleMessage = AppleMessagesMessage::query()->create([
        'apple_messages_conversation_id' => $conversation->id,
        'sender_participant_id' => $appleSender->id,
        'canonical_key' => 'identity-apple-message',
        'from_me' => false,
        'text_body' => 'Apple body.',
        'sent_at' => '2024-01-04 12:00:00',
    ]);

    $facebookArchive = FacebookArchive::query()->create([
        'source_key' => 'identity-facebook',
        'source_locator' => 'fixture/facebook/identity',
        'access_mode' => 'fixture',
    ]);
    $facebookSender = FacebookPerson::query()->create([
        'person_key' => 'identity-facebook-person',
        'display_name' => 'Facebook Raw',
    ]);
    $facebookThread = FacebookThread::query()->create([
        'facebook_archive_id' => $facebookArchive->id,
        'thread_key' => 'identity-facebook-thread',
        'category' => 'inbox',
    ]);
    $facebookMessage = FacebookMessage::query()->create([
        'facebook_thread_id' => $facebookThread->id,
        'sender_facebook_person_id' => $facebookSender->id,
        'canonical_key' => 'identity-facebook-message',
        'timestamp_ms' => 1,
        'content' => 'Facebook body.',
        'sent_at' => '2024-01-05 12:00:00',
    ]);

    $linkedinArchive = LinkedinArchive::query()->create([
        'archive_key' => 'identity-linkedin',
        'source_locator' => 'fixture/linkedin/identity',
        'access_mode' => 'fixture',
    ]);
    $linkedinSender = LinkedinPerson::query()->create([
        'person_key' => 'identity-linkedin-person',
        'display_name' => 'LinkedIn Raw',
    ]);
    $linkedinConversation = LinkedinConversation::query()->create([
        'first_seen_linkedin_archive_id' => $linkedinArchive->id,
        'conversation_key' => 'identity-linkedin-conversation',
        'source_conversation_id' => 'li-conversation',
    ]);
    $linkedinMessage = LinkedinMessage::query()->create([
        'linkedin_conversation_id' => $linkedinConversation->id,
        'first_seen_linkedin_archive_id' => $linkedinArchive->id,
        'sender_linkedin_person_id' => $linkedinSender->id,
        'canonical_key' => 'identity-linkedin-message',
        'sent_at' => '2024-01-06 12:00:00',
        'content' => 'LinkedIn body.',
    ]);

    foreach ([
        ['gmail', 'gmail_messages', 'email:alma@example.test', 'gmail_messages:email:alma@example.test', 'Alma Gmail', $person->id],
        ['apple_messages', 'apple_messages_participants', (string) $appleSender->id, 'apple_messages_participants:'.$appleSender->id, 'Alma Phone', $person->id],
        ['facebook', 'facebook_people', (string) $facebookSender->id, 'facebook_people:'.$facebookSender->id, 'Alma Facebook', $person->id],
        ['linkedin', 'linkedin_people', (string) $linkedinSender->id, 'linkedin_people:'.$linkedinSender->id, 'Alma LinkedIn', $person->id],
        ['gmail', 'gmail_messages', 'email:noisy@example.test', 'gmail_messages:email:noisy@example.test', 'Clean Source Label', null],
    ] as [$sourceType, $sourceTable, $sourceRecordId, $sourceRef, $displayLabel, $personId]) {
        IdentitySourceIdentity::query()->create([
            'source_type' => $sourceType,
            'source_table' => $sourceTable,
            'source_record_id' => $sourceRecordId,
            'source_ref' => $sourceRef,
            'display_label' => $displayLabel,
            'normalized_label' => strtolower($displayLabel),
            'identity_person_id' => $personId,
        ]);
    }

    $outputPath = base_path('storage/framework/testing/personal-memory-pack/identity-resolution');

    Artisan::call('huginn:personal-memory-pack', [
        '--path' => $outputPath,
        '--jsonl' => true,
    ]);

    $people = File::get($outputPath.'/people.md');
    $relationshipArcs = File::get($outputPath.'/relationship-arcs.md');
    $rows = personalMemoryPackJsonlRows($outputPath.'/search/documents.jsonl');
    $jsonPeople = collect($rows)->pluck('people')->flatten();

    expect($people)->toContain('Alma Ducheyne')
        ->and($relationshipArcs)->toContain('Alma Ducheyne')
        ->and($jsonPeople->contains('Alma Ducheyne'))->toBeTrue()
        ->and($jsonPeople->contains('Clean Source Label'))->toBeTrue()
        ->and($jsonPeople->contains('Raw Sender'))->toBeTrue()
        ->and($people)->not->toContain('Alma Raw')
        ->and($people)->not->toContain('Phone Raw')
        ->and($people)->not->toContain('Facebook Raw')
        ->and($people)->not->toContain('LinkedIn Raw');
    expect($relationshipArcs)
        ->toContain('gmail_messages:gmail-identity')
        ->toContain('apple_messages_messages:'.$appleMessage->id)
        ->toContain('facebook_messages:'.$facebookMessage->id)
        ->toContain('linkedin_messages:'.$linkedinMessage->id);
});

it('does not read local personal context files while building the pack', function (): void {
    File::partialMock()
        ->shouldNotReceive('get')
        ->with('/Users/odinn/.codex/Sofie.md');

    Artisan::call('huginn:personal-memory-pack', [
        '--path' => base_path('storage/framework/testing/personal-memory-pack/no-personal-context'),
    ]);
});

function cleanupPersonalMemoryPackTestFiles(): void
{
    File::deleteDirectory(base_path('data/reviews/personal-memory-pack'));
    File::deleteDirectory(base_path('storage/framework/testing/personal-memory-pack'));
}

/**
 * @return array{apple_message:string, facebook_message:string, linkedin_position:string, media_file:string}
 */
function createPersonalMemoryPackEvidence(): array
{
    $gmailAccount = GmailAccount::query()->create([
        'account_key' => 'gmail-account',
        'account_email' => 'odinn@example.test',
        'display_name' => 'Odinn',
        'access_mode' => 'fixture',
    ]);
    $gmailThread = GmailThread::query()->create([
        'gmail_account_id' => $gmailAccount->id,
        'thread_id' => 'thread-1',
        'snippet' => 'Planning a useful project with Sofie.',
    ]);
    GmailMessage::query()->create([
        'gmail_thread_id' => $gmailThread->id,
        'message_id' => 'gmail-msg-1',
        'from_header' => 'Sofie <sofie@example.test>',
        'to_header' => 'Odinn <odinn@example.test>',
        'subject' => 'Garden plan',
        'snippet' => 'The garden plan moved forward.',
        'body_plain' => 'The garden plan moved forward with a clear task list.',
        'message_received_at' => '2026-04-01 10:00:00',
    ]);

    $appleConversation = AppleMessagesConversation::query()->create([
        'conversation_key' => 'apple-conversation',
        'display_name' => 'Sofie',
    ]);
    $appleSender = AppleMessagesParticipant::query()->create([
        'identifier' => 'sofie@example.test',
        'display_name' => 'Sofie',
    ]);
    $appleMessage = AppleMessagesMessage::query()->create([
        'apple_messages_conversation_id' => $appleConversation->id,
        'sender_participant_id' => $appleSender->id,
        'canonical_key' => 'apple-message-1',
        'sent_at' => '2026-04-02 11:00:00',
        'from_me' => false,
        'text_body' => 'Remember the print deadline.',
    ]);

    $facebookArchive = FacebookArchive::query()->create([
        'source_key' => 'facebook-archive',
        'source_locator' => 'facebook.zip',
        'access_mode' => 'fixture',
    ]);
    $facebookPerson = FacebookPerson::query()->create([
        'person_key' => 'facebook-sofie',
        'display_name' => 'Sofie',
    ]);
    $facebookThread = FacebookThread::query()->create([
        'facebook_archive_id' => $facebookArchive->id,
        'thread_key' => 'facebook-thread',
        'category' => 'inbox',
        'title' => 'Sofie',
        'message_count' => 1,
    ]);
    $facebookMessage = FacebookMessage::query()->create([
        'facebook_thread_id' => $facebookThread->id,
        'sender_facebook_person_id' => $facebookPerson->id,
        'canonical_key' => 'facebook-message-1',
        'timestamp_ms' => 1_775_120_400_000,
        'sent_at' => '2026-04-03 12:00:00',
        'content' => 'Birthday logistics need decisions.',
    ]);

    $chatGptArchive = ChatGptArchive::query()->create([
        'archive_key' => 'chatgpt-archive',
        'source_locator' => 'conversations.json',
        'source_file' => 'conversations.json',
    ]);
    $chatGptConversation = ChatGptConversation::query()->create([
        'chatgpt_archive_id' => $chatGptArchive->id,
        'conversation_id' => 'conversation-1',
        'title' => 'Norner planning',
    ]);
    $chatGptNode = ChatGptNode::query()->create([
        'chatgpt_conversation_id' => $chatGptConversation->id,
        'node_id' => 'node-1',
    ]);
    $chatGptMessage = ChatGptMessage::query()->create([
        'chatgpt_conversation_id' => $chatGptConversation->id,
        'chatgpt_node_id' => $chatGptNode->id,
        'message_id' => 'chatgpt-msg-1',
        'author_role' => 'user',
        'content_type' => 'text',
        'source_create_time' => 1_775_123_600,
    ]);
    ChatGptMessagePart::query()->create([
        'chatgpt_message_id' => $chatGptMessage->id,
        'part_index' => 0,
        'part_type' => 'text',
        'text_part' => 'Make Norner useful as an evidence substrate.',
    ]);
    ChatGptMessage::query()->create([
        'chatgpt_conversation_id' => $chatGptConversation->id,
        'chatgpt_node_id' => $chatGptNode->id,
        'message_id' => 'chatgpt-empty-msg',
        'author_role' => 'user',
        'content_type' => 'text',
        'source_create_time' => 1_775_123_700,
    ]);

    $linkedinArchive = LinkedinArchive::query()->create([
        'archive_key' => 'linkedin-archive',
        'source_locator' => 'linkedin.zip',
        'access_mode' => 'fixture',
    ]);
    $linkedinPosition = LinkedinPosition::query()->create([
        'first_seen_linkedin_archive_id' => $linkedinArchive->id,
        'canonical_key' => 'linkedin-position-1',
        'company_name' => 'Moxso',
        'title' => 'Senior Engineer',
        'description' => 'Built Laravel systems and evidence workflows.',
        'started_on' => '2024-01-01 00:00:00',
    ]);

    $mediaFile = MediaFile::query()->create([
        'source_file_id' => 123,
        'volume_label' => 'Archive',
        'directory_full_path' => '/Photos/Garden',
        'event_label' => 'Allotment garden',
        'event_date' => '2026-04-04',
        'basename' => 'garden-plan.jpg',
        'extension' => 'jpg',
        'normalized_file_type' => 'image',
    ]);

    return [
        'apple_message' => 'apple_messages_messages:'.$appleMessage->id,
        'facebook_message' => 'facebook_messages:'.$facebookMessage->id,
        'linkedin_position' => 'linkedin_positions:'.$linkedinPosition->id,
        'media_file' => 'media_files:'.$mediaFile->id,
    ];
}

/**
 * @return list<array{id:string, type:string, title:string, body:string, occurred_at:string|null, people:list<string>, topics:list<string>, confidence:string, sensitive:bool, source_refs:list<string>, markdown_file:string}>
 */
function personalMemoryPackJsonlRows(string $path): array
{
    $rows = [];

    foreach (array_filter(explode("\n", File::get($path))) as $line) {
        $decoded = json_decode($line, true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($decoded)) {
            throw new RuntimeException('JSONL row did not decode to an object.');
        }

        $rows[] = personalMemoryPackJsonlRow($decoded);
    }

    return $rows;
}

/**
 * @param  array<mixed>  $decoded
 * @return array{id:string, type:string, title:string, body:string, occurred_at:string|null, people:list<string>, topics:list<string>, confidence:string, sensitive:bool, source_refs:list<string>, markdown_file:string}
 */
function personalMemoryPackJsonlRow(array $decoded): array
{
    $id = $decoded['id'] ?? null;
    $type = $decoded['type'] ?? null;
    $title = $decoded['title'] ?? null;
    $body = $decoded['body'] ?? null;
    $occurredAt = $decoded['occurred_at'] ?? null;
    $people = $decoded['people'] ?? null;
    $topics = $decoded['topics'] ?? null;
    $confidence = $decoded['confidence'] ?? null;
    $sensitive = $decoded['sensitive'] ?? null;
    $sourceRefs = $decoded['source_refs'] ?? null;
    $markdownFile = $decoded['markdown_file'] ?? null;

    foreach ([
        'id' => $id,
        'type' => $type,
        'title' => $title,
        'body' => $body,
        'confidence' => $confidence,
        'markdown_file' => $markdownFile,
    ] as $key => $value) {
        if (! is_string($value)) {
            throw new RuntimeException("JSONL row has invalid [{$key}].");
        }
    }

    if (! is_string($occurredAt) && $occurredAt !== null) {
        throw new RuntimeException('JSONL row has invalid [occurred_at].');
    }

    if (! is_bool($sensitive)) {
        throw new RuntimeException('JSONL row has invalid [sensitive].');
    }

    foreach ([
        'people' => $people,
        'topics' => $topics,
        'source_refs' => $sourceRefs,
    ] as $key => $value) {
        if (! is_array($value) || array_filter($value, fn (mixed $item): bool => ! is_string($item)) !== []) {
            throw new RuntimeException("JSONL row has invalid [{$key}].");
        }
    }

    return [
        'id' => $id,
        'type' => $type,
        'title' => $title,
        'body' => $body,
        'occurred_at' => $occurredAt,
        'people' => array_values($people),
        'topics' => array_values($topics),
        'confidence' => $confidence,
        'sensitive' => $sensitive,
        'source_refs' => array_values($sourceRefs),
        'markdown_file' => $markdownFile,
    ];
}
