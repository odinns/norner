<?php

declare(strict_types=1);

use App\Actions\Import\BuildLinkedInSourcePageHandoffAction;
use App\Actions\Import\ImportLinkedInArchiveAction;
use App\Actions\Intake\RecordIntakeAction;
use App\Data\Intake\RecordIntakeData;
use App\Models\LinkedinMessageAttachment;
use App\Models\Run;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

it('builds a compile-facing handoff from canonical linkedin rows', function (): void {
    $fixture = createLinkedInFixtureArchive('linkedin-handoff');

    $intake = app(RecordIntakeAction::class)(new RecordIntakeData(
        sourceType: 'linkedin',
        accessMode: 'local-path',
        sourceLocator: $fixture['archive_path'],
        scopeSnapshot: [
            'accepted_root_paths' => [$fixture['archive_path']],
        ],
        importerOptions: [],
    ));

    $importResult = app(ImportLinkedInArchiveAction::class)($intake->dispatchPayload);
    $handoff = app(BuildLinkedInSourcePageHandoffAction::class)($importResult->run->id);

    expect($handoff->sourceType)->toBe('linkedin');
    expect($handoff->handoffType)->toBe('source-pages');
    expect($handoff->owningRunId)->toBe($importResult->run->id);
    expect($handoff->canonicalScope)->toMatchArray([
        'source_locator' => $fixture['archive_path'],
        'accepted_root_paths' => [$fixture['archive_path']],
        'row_counts' => [
            'source_sets' => 1,
            'profile_snapshots' => 1,
            'positions' => 1,
            'education_records' => 1,
            'projects' => 1,
            'skills' => 2,
            'languages' => 1,
            'connections' => 1,
            'invitations' => 1,
            'recommendations' => 2,
            'endorsements' => 2,
            'shares' => 1,
            'comments' => 1,
            'reactions' => 1,
            'rich_media' => 1,
            'conversations' => 1,
            'messages' => 2,
            'attachments' => 1,
        ],
    ]);
});

it('rejects runs that are not successful linkedin imports', function (): void {
    $run = Run::query()->create([
        'subsystem' => 'muninn',
        'operation' => 'timeline-pass',
        'status' => Run::STATUS_SUCCEEDED,
        'input_scope' => ['person' => 'odinn'],
        'idempotency_key' => 'timeline-pass:odinn',
        'started_at' => now(),
        'finished_at' => now(),
    ]);

    expect(fn () => app(BuildLinkedInSourcePageHandoffAction::class)($run->id))
        ->toThrow(InvalidArgumentException::class, 'Run does not describe a successful LinkedIn import.');
});

it('builds the linkedin handoff from canonical rows without rescanning the raw source path', function (): void {
    $fixture = createLinkedInFixtureArchive('linkedin-handoff-no-raw');

    $intake = app(RecordIntakeAction::class)(new RecordIntakeData(
        sourceType: 'linkedin',
        accessMode: 'local-path',
        sourceLocator: $fixture['archive_path'],
        scopeSnapshot: [
            'accepted_root_paths' => [$fixture['archive_path']],
        ],
        importerOptions: [],
    ));

    $importResult = app(ImportLinkedInArchiveAction::class)($intake->dispatchPayload);

    File::deleteDirectory($fixture['root_path']);

    $handoff = app(BuildLinkedInSourcePageHandoffAction::class)($importResult->run->id);

    /** @var array{row_counts:array{source_sets:int, profile_snapshots:int, positions:int, endorsements:int, conversations:int, messages:int}} $scope */
    $scope = $handoff->canonicalScope;
    expect($scope['row_counts'])->toMatchArray([
        'source_sets' => 1,
        'profile_snapshots' => 1,
        'positions' => 1,
        'endorsements' => 2,
        'conversations' => 1,
        'messages' => 2,
        'attachments' => 1,
    ]);
});

it('bounds linkedin handoff counts and attachments to rows observed in the requested archive', function (): void {
    $fullArchive = createLinkedInFixtureArchive('linkedin-handoff-full', [
        'messages' => [[
            'CONVERSATION ID' => 'conv-1',
            'CONVERSATION TITLE' => 'Recruiter chat',
            'FROM' => 'Odinn Adalsteinsson',
            'SENDER PROFILE URL' => 'https://www.linkedin.com/in/odinnadalsteinsson',
            'TO' => 'Sylvester Damgaard',
            'RECIPIENT PROFILE URLS' => 'https://www.linkedin.com/in/sylvesterdamgaard',
            'DATE' => '2026-04-08 15:32:31 UTC',
            'SUBJECT' => 'Full Stack role',
            'CONTENT' => 'Older only',
            'FOLDER' => 'INBOX',
            'ATTACHMENTS' => 'https://www.linkedin.com/dms/prv/attachment/older-only',
        ], [
            'CONVERSATION ID' => 'conv-1',
            'CONVERSATION TITLE' => 'Recruiter chat',
            'FROM' => 'Sylvester Damgaard',
            'SENDER PROFILE URL' => 'https://www.linkedin.com/in/sylvesterdamgaard',
            'TO' => 'Odinn Adalsteinsson',
            'RECIPIENT PROFILE URLS' => 'https://www.linkedin.com/in/odinnadalsteinsson',
            'DATE' => '2026-04-09 07:57:01 UTC',
            'SUBJECT' => 'Full Stack role',
            'CONTENT' => 'Still present',
            'FOLDER' => 'INBOX',
            'ATTACHMENTS' => '',
        ]],
    ]);
    $thinArchive = createLinkedInFixtureArchive('linkedin-handoff-thin', [
        'positions' => [],
        'education' => [],
        'projects' => [],
        'skills' => [],
        'languages' => [],
        'connections' => [],
        'invitations' => [],
        'recommendations_received' => [],
        'recommendations_given' => [],
        'endorsements_received' => [],
        'endorsements_given' => [],
        'shares' => [],
        'comments' => [],
        'reactions' => [],
        'rich_media' => [],
        'messages' => [[
            'CONVERSATION ID' => 'conv-1',
            'CONVERSATION TITLE' => 'Recruiter chat',
            'FROM' => 'Sylvester Damgaard',
            'SENDER PROFILE URL' => 'https://www.linkedin.com/in/sylvesterdamgaard',
            'TO' => 'Odinn Adalsteinsson',
            'RECIPIENT PROFILE URLS' => 'https://www.linkedin.com/in/odinnadalsteinsson',
            'DATE' => '2026-04-09 07:57:01 UTC',
            'SUBJECT' => 'Full Stack role',
            'CONTENT' => 'Still present',
            'FOLDER' => 'INBOX',
            'ATTACHMENTS' => '',
        ]],
    ]);

    $recordIntake = app(RecordIntakeAction::class);
    $importer = app(ImportLinkedInArchiveAction::class);

    $importer($recordIntake(new RecordIntakeData(
        sourceType: 'linkedin',
        accessMode: 'local-path',
        sourceLocator: $fullArchive['archive_path'],
        scopeSnapshot: ['accepted_root_paths' => [$fullArchive['archive_path']]],
        importerOptions: [],
    ))->dispatchPayload);

    $thinResult = $importer($recordIntake(new RecordIntakeData(
        sourceType: 'linkedin',
        accessMode: 'local-path',
        sourceLocator: $thinArchive['archive_path'],
        scopeSnapshot: ['accepted_root_paths' => [$thinArchive['archive_path']]],
        importerOptions: [],
    ))->dispatchPayload);

    $handoff = app(BuildLinkedInSourcePageHandoffAction::class)($thinResult->run->id);
    /** @var array{row_counts:array{positions:int, endorsements:int, conversations:int, messages:int, attachments:int}} $scope */
    $scope = $handoff->canonicalScope;

    expect(LinkedinMessageAttachment::query()->count())->toBe(1);
    expect($scope['row_counts'])->toMatchArray([
        'positions' => 0,
        'endorsements' => 0,
        'conversations' => 1,
        'messages' => 1,
        'attachments' => 0,
    ]);
});
