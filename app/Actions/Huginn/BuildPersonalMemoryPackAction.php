<?php

declare(strict_types=1);

namespace App\Actions\Huginn;

use App\Models\AppleMessagesMessage;
use App\Models\ChatGptMessage;
use App\Models\ContactAlias;
use App\Models\FacebookMessage;
use App\Models\GmailMessage;
use App\Models\IdentityPerson;
use App\Models\IdentitySourceIdentity;
use App\Models\LinkedinMessage;
use App\Models\LinkedinPosition;
use App\Models\MediaFile;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class BuildPersonalMemoryPackAction
{
    private const string DEFAULT_PATH = 'data/reviews/personal-memory-pack';

    private const int BASE_SOURCE_LIMIT = 250;

    private const int CURATED_SOURCE_LIMIT = 1000;

    /**
     * @var array<string, string|null>
     */
    private array $sourcePersonCache = [];

    public function __invoke(?string $path = null, bool $writeJsonl = false): BuildPersonalMemoryPackResult
    {
        $this->sourcePersonCache = [];

        $outputPath = $this->resolveOutputPath($path);
        File::ensureDirectoryExists($outputPath);

        $curation = $this->readCuration($outputPath);
        $items = $this->collectItems($curation);

        $this->writeMarkdown($outputPath, $items);

        if ($writeJsonl) {
            $this->writeSearchFiles($outputPath, $items);
        }

        return new BuildPersonalMemoryPackResult(
            path: $outputPath,
            documentCount: $items->count(),
            jsonlWritten: $writeJsonl,
        );
    }

    private function resolveOutputPath(?string $path): string
    {
        if ($path === null || trim($path) === '') {
            return base_path(self::DEFAULT_PATH);
        }

        $trimmed = trim($path);

        if (str_starts_with($trimmed, '~/')) {
            $home = $_SERVER['HOME'] ?? getenv('HOME') ?: null;

            if (is_string($home)) {
                return $home.substr($trimmed, 1);
            }
        }

        if (str_starts_with($trimmed, DIRECTORY_SEPARATOR)) {
            return $trimmed;
        }

        return base_path($trimmed);
    }

    /**
     * @param  array{curated:list<string>, ignored:list<string>, canonical_people:array<string, string>, contact_people:array<string, string>}  $curation
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function collectItems(array $curation): Collection
    {
        return collect()
            ->concat($this->gmailItems())
            ->concat($this->appleMessagesItems())
            ->concat($this->facebookMessageItems())
            ->concat($this->chatGptItems())
            ->concat($this->linkedinMessageItems())
            ->concat($this->linkedinPositionItems())
            ->concat($this->mediaItems())
            ->concat($this->curatedItems($curation['curated']))
            ->unique('id')
            ->map(fn (PersonalMemoryPackItem $item): PersonalMemoryPackItem => $this->canonicalizePeople($item, $curation['canonical_people'], $curation['contact_people']))
            ->filter(fn (PersonalMemoryPackItem $item): bool => $this->passesCuration($item, $curation))
            ->sortBy([
                ['occurredAt', 'asc'],
                ['id', 'asc'],
            ])
            ->values();
    }

    /**
     * @param  list<string>  $aliases
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function curatedItems(array $aliases): Collection
    {
        $databaseAliases = $this->databaseSearchAliases($aliases);

        if ($databaseAliases === []) {
            return collect();
        }

        return collect()
            ->concat($this->gmailItems($databaseAliases))
            ->concat($this->appleMessagesItems($databaseAliases))
            ->concat($this->facebookMessageItems($databaseAliases))
            ->concat($this->chatGptItems($databaseAliases))
            ->concat($this->linkedinMessageItems($databaseAliases))
            ->concat($this->linkedinPositionItems($databaseAliases))
            ->concat($this->mediaItems($databaseAliases));
    }

    /**
     * @param  list<string>  $aliases
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function gmailItems(array $aliases = []): Collection
    {
        $query = GmailMessage::query()
            ->where(function ($query): void {
                $query
                    ->whereNotNull('body_plain')
                    ->orWhereNotNull('snippet')
                    ->orWhereNotNull('subject');
            });

        $this->applyAliasSearch($query, ['from_header', 'to_header'], $aliases);
        $this->applyBaseLimit($query, 'message_received_at', $aliases);

        return $query->get()
            ->map(fn (GmailMessage $message): PersonalMemoryPackItem => new PersonalMemoryPackItem(
                id: 'gmail-'.$this->slugId($message->message_id),
                type: 'communication',
                title: $this->compactTitle('Gmail', $message->subject),
                body: $this->compactBody($message->body_plain ?? $message->snippet ?? $message->subject ?? ''),
                occurredAt: $this->dateString($message->message_received_at),
                people: $this->people([$this->gmailHeaderPerson($message->from_header), $this->gmailHeaderPerson($message->to_header)]),
                topics: ['gmail', 'email'],
                confidence: 'high',
                sensitive: $this->looksSensitive($message->subject.' '.$message->body_plain.' '.$message->snippet),
                sourceRefs: ['gmail_messages:'.$message->message_id],
                markdownFile: 'timeline.md',
            ));
    }

    /**
     * @param  list<string>  $aliases
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function appleMessagesItems(array $aliases = []): Collection
    {
        $query = AppleMessagesMessage::query()
            ->with('sender')
            ->whereNotNull('text_body');

        if ($aliases !== []) {
            $query->where(function (Builder $query) use ($aliases): void {
                $this->addAliasColumnClauses($query, ['group_title'], $aliases);
                $this->addAliasRelationClauses($query, 'sender', ['display_name', 'identifier'], $aliases);
                $this->addAliasRelationClauses($query, 'conversation', ['display_name', 'room_name', 'chat_identifier'], $aliases);
                $this->addAliasColumnClauses($query, ['text_body'], $this->bodySearchAliases($aliases));
            });
        }

        $this->applyBaseLimit($query, 'sent_at', $aliases);

        return $query->get()
            ->map(fn (AppleMessagesMessage $message): PersonalMemoryPackItem => new PersonalMemoryPackItem(
                id: 'apple-messages-'.$message->id,
                type: 'communication',
                title: 'Apple Messages exchange',
                body: $this->compactBody($message->text_body ?? ''),
                occurredAt: $this->dateString($message->sent_at),
                people: $this->people([
                    $message->sender === null
                        ? null
                        : $this->sourcePerson(
                            'apple_messages',
                            'apple_messages_participants',
                            (string) $message->sender->id,
                            $message->sender->display_name ?: $message->sender->identifier,
                        ),
                ]),
                topics: ['apple-messages', 'messages'],
                confidence: 'high',
                sensitive: $this->looksSensitive($message->text_body),
                sourceRefs: ['apple_messages_messages:'.$message->id],
                markdownFile: 'timeline.md',
            ));
    }

    /**
     * @param  list<string>  $aliases
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function facebookMessageItems(array $aliases = []): Collection
    {
        $query = FacebookMessage::query()
            ->with('sender')
            ->whereNotNull('content');

        if ($aliases !== []) {
            $query->where(function (Builder $query) use ($aliases): void {
                $this->addAliasRelationClauses($query, 'sender', ['display_name'], $aliases);
                $this->addAliasRelationClauses($query, 'thread', ['title'], $aliases);
                $this->addAliasColumnClauses($query, ['content'], $this->bodySearchAliases($aliases));
            });
        }

        $this->applyBaseLimit($query, 'sent_at', $aliases);

        return $query->get()
            ->map(fn (FacebookMessage $message): PersonalMemoryPackItem => new PersonalMemoryPackItem(
                id: 'facebook-message-'.$message->id,
                type: 'communication',
                title: 'Facebook message',
                body: $this->compactBody($message->content ?? ''),
                occurredAt: $this->dateString($message->sent_at),
                people: $this->people([
                    $message->sender === null
                        ? null
                        : $this->sourcePerson(
                            'facebook',
                            'facebook_people',
                            (string) $message->sender->id,
                            $message->sender->display_name,
                        ),
                ]),
                topics: ['facebook', 'messages'],
                confidence: 'high',
                sensitive: $this->looksSensitive($message->content),
                sourceRefs: ['facebook_messages:'.$message->id],
                markdownFile: 'timeline.md',
            ));
    }

    /**
     * @param  list<string>  $aliases
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function chatGptItems(array $aliases = []): Collection
    {
        $query = ChatGptMessage::query()
            ->with(['conversation', 'parts'])
            ->where('author_role', 'user');

        if ($aliases !== []) {
            $query->where(function (Builder $query) use ($aliases): void {
                $this->addAliasRelationClauses($query, 'parts', ['text_part'], $this->bodySearchAliases($aliases));
                $this->addAliasRelationClauses($query, 'conversation', ['title'], $aliases);
            });
        }

        $this->applyBaseLimit($query, 'source_create_time', $aliases);

        return $query->get()
            ->map(function (ChatGptMessage $message): PersonalMemoryPackItem {
                $body = $message->parts
                    ->pluck('text_part')
                    ->filter(fn (?string $part): bool => is_string($part) && trim($part) !== '')
                    ->implode("\n\n");

                return new PersonalMemoryPackItem(
                    id: 'chatgpt-'.$this->slugId($message->message_id),
                    type: 'working-note',
                    title: $this->compactTitle('ChatGPT', $message->conversation->title),
                    body: $this->compactBody($body),
                    occurredAt: $this->timestampString($message->source_create_time),
                    people: [],
                    topics: ['chatgpt', 'working-notes'],
                    confidence: 'medium',
                    sensitive: $this->looksSensitive($body),
                    sourceRefs: ['chatgpt_messages:'.$message->message_id],
                    markdownFile: 'timeline.md',
                );
            })
            ->filter(fn (PersonalMemoryPackItem $item): bool => $item->body !== '')
            ->values();
    }

    /**
     * @param  list<string>  $aliases
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function linkedinMessageItems(array $aliases = []): Collection
    {
        $query = LinkedinMessage::query()
            ->with('sender')
            ->whereNotNull('content');

        if ($aliases !== []) {
            $query->where(function (Builder $query) use ($aliases): void {
                $this->addAliasRelationClauses($query, 'sender', ['display_name'], $aliases);
                $this->addAliasColumnClauses($query, ['content', 'to_display'], $this->bodySearchAliases($aliases));
            });
        }

        $this->applyBaseLimit($query, 'sent_at', $aliases);

        return $query->get()
            ->map(fn (LinkedinMessage $message): PersonalMemoryPackItem => new PersonalMemoryPackItem(
                id: 'linkedin-message-'.$message->id,
                type: 'communication',
                title: 'LinkedIn message',
                body: $this->compactBody($message->content ?? ''),
                occurredAt: $this->dateString($message->sent_at),
                people: $this->people([
                    $message->sender === null
                        ? null
                        : $this->sourcePerson(
                            'linkedin',
                            'linkedin_people',
                            (string) $message->sender->id,
                            $message->sender->display_name,
                        ),
                ]),
                topics: ['linkedin', 'messages'],
                confidence: 'high',
                sensitive: $this->looksSensitive($message->content),
                sourceRefs: ['linkedin_messages:'.$message->id],
                markdownFile: 'timeline.md',
            ));
    }

    /**
     * @param  list<string>  $aliases
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function linkedinPositionItems(array $aliases = []): Collection
    {
        $query = LinkedinPosition::query();

        $this->applyAliasSearch($query, ['company_name', 'title', 'description', 'location'], $aliases);
        $this->applyBaseLimit($query, 'started_on', $aliases);

        return $query->get()
            ->map(fn (LinkedinPosition $position): PersonalMemoryPackItem => new PersonalMemoryPackItem(
                id: 'linkedin-position-'.$position->id,
                type: 'work',
                title: $this->compactTitle($position->company_name ?? 'LinkedIn position', $position->title),
                body: $this->compactBody($position->description ?? $position->title ?? $position->company_name ?? ''),
                occurredAt: $this->dateString($position->started_on),
                people: [],
                topics: ['linkedin', 'work'],
                confidence: 'medium',
                sensitive: false,
                sourceRefs: ['linkedin_positions:'.$position->id],
                markdownFile: 'projects-and-work.md',
            ));
    }

    /**
     * @param  list<string>  $aliases
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function mediaItems(array $aliases = []): Collection
    {
        $query = MediaFile::query();

        $this->applyAliasSearch($query, ['event_label', 'basename', 'directory_full_path'], $aliases);

        if ($aliases === []) {
            $query->orderByDesc('event_date')->orderByDesc('id')->limit(self::BASE_SOURCE_LIMIT);
        } else {
            $query->limit(self::CURATED_SOURCE_LIMIT);
        }

        return $query->get()
            ->map(fn (MediaFile $file): PersonalMemoryPackItem => new PersonalMemoryPackItem(
                id: 'media-file-'.$file->id,
                type: 'media',
                title: $this->compactTitle($file->event_label ?? 'Media file', $file->basename),
                body: $this->compactBody($file->directory_full_path.'/'.$file->basename),
                occurredAt: $file->event_date,
                people: [],
                topics: ['media', $file->normalized_file_type],
                confidence: 'low',
                sensitive: $this->looksSensitive($file->directory_full_path.' '.$file->event_label.' '.$file->basename),
                sourceRefs: ['media_files:'.$file->id],
                markdownFile: 'source-map.md',
            ));
    }

    /**
     * @param  Collection<int, PersonalMemoryPackItem>  $items
     */
    private function writeMarkdown(string $outputPath, Collection $items): void
    {
        File::put($outputPath.'/README.md', $this->readmeMarkdown($items));
        File::put($outputPath.'/timeline.md', $this->itemMarkdown('Timeline', $items->where('markdownFile', 'timeline.md')));
        File::put($outputPath.'/people.md', $this->peopleMarkdown($items));
        File::put($outputPath.'/relationship-arcs.md', $this->relationshipArcsMarkdown($items));
        File::put($outputPath.'/projects-and-work.md', $this->itemMarkdown('Projects and Work', $items->where('markdownFile', 'projects-and-work.md')));
        File::put($outputPath.'/open-questions.md', $this->openQuestionsMarkdown($items));
        File::put($outputPath.'/source-map.md', $this->sourceMapMarkdown($items));
    }

    /**
     * @param  Collection<int, PersonalMemoryPackItem>  $items
     */
    private function writeSearchFiles(string $outputPath, Collection $items): void
    {
        $searchPath = $outputPath.'/search';

        File::ensureDirectoryExists($searchPath);
        File::put($searchPath.'/documents.jsonl', $this->jsonl($items));
        File::put($searchPath.'/index-settings.json', json_encode([
            'filterableAttributes' => ['type', 'people', 'topics', 'confidence', 'sensitive', 'occurred_at', 'markdown_file'],
            'sortableAttributes' => ['occurred_at', 'confidence'],
            'searchableAttributes' => ['title', 'body', 'people', 'topics', 'source_refs'],
            'displayedAttributes' => ['*'],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        File::put($searchPath.'/README.md', "# Search Files\n\nImport `documents.jsonl` into a local Meilisearch index. These files are generated review artifacts, not Norner's canonical Scout projection.\n");
    }

    /**
     * @param  Collection<int, PersonalMemoryPackItem>  $items
     */
    private function readmeMarkdown(Collection $items): string
    {
        return "# Personal Memory Pack\n\n"
            ."Generated from imported Norner database evidence only. It is a review surface, not canonical memory.\n\n"
            ."- Documents: {$items->count()}\n"
            ."- Default path: `data/reviews/personal-memory-pack/`\n"
            ."- Source refs stay attached to claim-bearing rows.\n"
            ."- Edit the Markdown after review; regenerate when source evidence changes.\n";
    }

    /**
     * @param  iterable<PersonalMemoryPackItem>  $items
     */
    private function itemMarkdown(string $title, iterable $items): string
    {
        $lines = ["# {$title}", ''];
        $hasItems = false;

        foreach ($items as $item) {
            $hasItems = true;
            $lines[] = '## '.$item->title;
            $lines[] = '';
            $lines[] = '- Date: '.($item->occurredAt ?? 'unknown');
            $lines[] = '- Confidence: '.$item->confidence;
            $lines[] = '- Sensitive: '.($item->sensitive ? 'yes' : 'no');
            $lines[] = '- Source refs: '.implode(', ', $item->sourceRefs);
            $lines[] = '';
            $lines[] = $item->body;
            $lines[] = '';
        }

        if (! $hasItems) {
            $lines[] = 'No imported evidence rows were available for this file.';
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  Collection<int, PersonalMemoryPackItem>  $items
     */
    private function peopleMarkdown(Collection $items): string
    {
        $people = $items
            ->flatMap(fn (PersonalMemoryPackItem $item): array => $item->people)
            ->filter(fn (string $person): bool => $person !== '')
            ->countBy()
            ->sortDesc();

        $lines = ['# People', ''];

        if ($people->isEmpty()) {
            $lines[] = 'No people were detected from imported evidence rows.';
            $lines[] = '';

            return implode("\n", $lines);
        }

        foreach ($people as $person => $count) {
            $lines[] = '- '.$person.' - '.$count.' referenced item(s)';
        }

        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * @param  Collection<int, PersonalMemoryPackItem>  $items
     */
    private function relationshipArcsMarkdown(Collection $items): string
    {
        $arcs = $items
            ->where('type', 'communication')
            ->flatMap(function (PersonalMemoryPackItem $item): array {
                return collect($item->people)
                    ->map(fn (string $person): array => [
                        'person' => $person,
                        'occurredAt' => $item->occurredAt,
                        'sourceRefs' => $item->sourceRefs,
                    ])
                    ->all();
            })
            ->groupBy('person')
            ->sortKeys();

        $lines = ['# Relationship Arcs', ''];

        if ($arcs->isEmpty()) {
            $lines[] = 'No communication evidence with detected people was available.';
            $lines[] = '';

            return implode("\n", $lines);
        }

        foreach ($arcs as $person => $entries) {
            $dates = $entries
                ->pluck('occurredAt')
                ->filter(fn (?string $date): bool => is_string($date) && $date !== '')
                ->sort()
                ->values();
            $sourceRefs = $entries
                ->flatMap(fn (array $entry): array => $entry['sourceRefs'])
                ->unique()
                ->values();

            $lines[] = '## '.$person;
            $lines[] = '';
            $lines[] = '- Evidence items: '.$entries->count();
            $lines[] = '- Date range: '.($dates->first() ?? 'unknown').' to '.($dates->last() ?? 'unknown');
            $lines[] = '- Source refs: '.$sourceRefs->take(20)->implode(', ').($sourceRefs->count() > 20 ? ', ...' : '');
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  Collection<int, PersonalMemoryPackItem>  $items
     */
    private function openQuestionsMarkdown(Collection $items): string
    {
        if ($items->isEmpty()) {
            return "# Open Questions\n\n- No imported evidence rows were available. Import sources first, then regenerate the pack.\n";
        }

        return "# Open Questions\n\n"
            ."- Which timeline items deserve promotion into durable memory?\n"
            ."- Which sensitive items should be removed, softened, or kept private?\n"
            ."- Which source refs need manual inspection before any synthesis happens?\n";
    }

    /**
     * @param  Collection<int, PersonalMemoryPackItem>  $items
     */
    private function sourceMapMarkdown(Collection $items): string
    {
        $lines = ['# Source Map', ''];

        if ($items->isEmpty()) {
            $lines[] = 'No imported evidence rows were available.';
            $lines[] = '';

            return implode("\n", $lines);
        }

        foreach ($items->groupBy(fn (PersonalMemoryPackItem $item): string => $item->type) as $type => $typeItems) {
            $lines[] = '## '.$type;
            $lines[] = '';

            foreach ($typeItems as $item) {
                $lines[] = '- '.implode(', ', $item->sourceRefs).' -> `'.$item->markdownFile.'`';
            }

            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  Collection<int, PersonalMemoryPackItem>  $items
     */
    private function jsonl(Collection $items): string
    {
        return $items
            ->map(fn (PersonalMemoryPackItem $item): string => json_encode($item->toSearchDocument(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))
            ->implode("\n")
            .($items->isEmpty() ? '' : "\n");
    }

    private function compactTitle(string $prefix, ?string $title): string
    {
        $title = trim((string) $title);

        if ($title === '') {
            return $prefix;
        }

        return $prefix.': '.Str::limit($this->singleLine($title), 90);
    }

    private function compactBody(string $body): string
    {
        return Str::limit($this->singleLine($body), 500);
    }

    private function singleLine(string $value): string
    {
        return (string) Str::of($value)
            ->replace(["\r\n", "\r", "\n", "\t"], ' ')
            ->replaceMatches('/\s+/', ' ')
            ->trim();
    }

    /**
     * @param  list<string|null>  $people
     * @return list<string>
     */
    private function people(array $people): array
    {
        return array_values(collect($people)
            ->filter(fn (?string $person): bool => is_string($person) && trim($person) !== '')
            ->map(fn (string $person): string => $this->singleLine($person))
            ->unique()
            ->values()
            ->all());
    }

    private function headerName(?string $header): ?string
    {
        if ($header === null || trim($header) === '') {
            return null;
        }

        if (preg_match('/^([^<]+)</', $header, $matches) === 1) {
            return trim($matches[1], " \t\n\r\0\x0B\"'");
        }

        return trim($header);
    }

    private function gmailHeaderPerson(?string $header): ?string
    {
        $email = $this->headerEmail($header);
        $fallback = $this->headerName($header);

        if ($email === null) {
            return $fallback;
        }

        return $this->sourcePerson('gmail', 'gmail_messages', 'email:'.$email, $fallback ?? $email);
    }

    private function headerEmail(?string $header): ?string
    {
        if ($header === null || trim($header) === '') {
            return null;
        }

        if (preg_match('/<([^<>\s]+@[^<>\s]+)>/', $header, $matches) === 1) {
            return strtolower(trim($matches[1]));
        }

        if (preg_match('/([^<,\s]+@[^<,\s]+)/', $header, $matches) === 1) {
            return strtolower(trim($matches[1], " \t\n\r\0\x0B,;"));
        }

        return null;
    }

    private function sourcePerson(string $sourceType, string $sourceTable, string $sourceRecordId, ?string $fallback): ?string
    {
        $cacheKey = $sourceType.'|'.$sourceTable.'|'.$sourceRecordId;

        if (array_key_exists($cacheKey, $this->sourcePersonCache)) {
            return $this->sourcePersonCache[$cacheKey];
        }

        $sourceIdentity = IdentitySourceIdentity::query()
            ->with('person')
            ->where('source_type', $sourceType)
            ->where('source_table', $sourceTable)
            ->where('source_record_id', $sourceRecordId)
            ->first();

        if ($sourceIdentity?->person !== null) {
            return $this->sourcePersonCache[$cacheKey] = $sourceIdentity->person->display_name;
        }

        if ($sourceIdentity !== null) {
            return $this->sourcePersonCache[$cacheKey] = $sourceIdentity->display_label;
        }

        return $this->sourcePersonCache[$cacheKey] = $fallback;
    }

    private function looksSensitive(?string $value): bool
    {
        if ($value === null || trim($value) === '') {
            return false;
        }

        return Str::of($value)->lower()->contains([
            'birthday',
            'conflict',
            'medical',
            'health',
            'deadline',
            'password',
            'token',
            'secret',
        ]);
    }

    private function dateString(mixed $date): ?string
    {
        if ($date instanceof CarbonInterface) {
            return $date->toDateString();
        }

        if (is_string($date) && trim($date) !== '') {
            return substr($date, 0, 10);
        }

        return null;
    }

    private function timestampString(?float $timestamp): ?string
    {
        if ($timestamp === null) {
            return null;
        }

        return now()->setTimestamp((int) $timestamp)->toDateString();
    }

    private function slugId(string $value): string
    {
        $slug = Str::slug($value);

        if ($slug !== '') {
            return $slug;
        }

        return hash('xxh128', $value);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @param  list<string>  $aliases
     */
    private function applyAliasSearch(Builder $query, array $columns, array $aliases): void
    {
        if ($aliases === []) {
            return;
        }

        $query->where(function (Builder $query) use ($columns, $aliases): void {
            $this->addAliasColumnClauses($query, $columns, $aliases);
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @param  list<string>  $aliases
     */
    private function addAliasColumnClauses(Builder $query, array $columns, array $aliases): void
    {
        foreach ($aliases as $alias) {
            $pattern = $this->likePattern($alias);

            foreach ($columns as $column) {
                $query->orWhere($column, 'like', $pattern);
            }
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @param  list<string>  $aliases
     */
    private function addAliasRelationClauses(Builder $query, string $relation, array $columns, array $aliases): void
    {
        if ($aliases === []) {
            return;
        }

        $query->orWhereHas($relation, function (Builder $query) use ($columns, $aliases): void {
            $this->applyAliasSearch($query, $columns, $aliases);
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $aliases
     */
    private function applyBaseLimit(Builder $query, string $orderColumn, array $aliases): void
    {
        if ($aliases === []) {
            $query->orderByDesc($orderColumn)->limit(self::BASE_SOURCE_LIMIT);

            return;
        }

        $query->limit(self::CURATED_SOURCE_LIMIT);
    }

    /**
     * @param  list<string>  $aliases
     * @return list<string>
     */
    private function bodySearchAliases(array $aliases): array
    {
        return $this->databaseSearchAliases($aliases);
    }

    /**
     * @param  list<string>  $aliases
     * @return list<string>
     */
    private function databaseSearchAliases(array $aliases): array
    {
        return array_values(collect($aliases)
            ->filter(function (string $alias): bool {
                $normalized = $this->normalized($alias);

                return str_contains($normalized, '@') || str_contains($normalized, ' ');
            })
            ->values()
            ->all());
    }

    private function likePattern(string $alias): string
    {
        return '%'.addcslashes($alias, '\\%_').'%';
    }

    /**
     * @return array{curated:list<string>, ignored:list<string>, canonical_people:array<string, string>, contact_people:array<string, string>}
     */
    private function readCuration(string $outputPath): array
    {
        $curated = $this->readCuratedPeople($outputPath.'/curated-people.md');
        $identityCuration = $this->readIdentityCuration($curated['canonical_people']);

        return [
            'curated' => $this->cleanAliases([...$curated['aliases'], ...$identityCuration['aliases']]),
            'canonical_people' => [...$curated['canonical_people'], ...$identityCuration['canonical_people']],
            'contact_people' => $this->readContactPeople(),
            'ignored' => $this->readIgnoredPeople($outputPath.'/ignore-people.md'),
        ];
    }

    /**
     * @return array{aliases:list<string>, canonical_people:array<string, string>}
     */
    private function readCuratedPeople(string $path): array
    {
        if (! File::exists($path)) {
            return ['aliases' => [], 'canonical_people' => []];
        }

        $aliases = [];
        $canonicalPeople = [];
        $inAliases = false;
        $canonicalPerson = '';

        foreach (explode("\n", File::get($path)) as $line) {
            $trimmed = trim($line);

            if (str_starts_with($trimmed, '### ')) {
                $canonicalPerson = $this->canonicalPersonName(substr($trimmed, 4));
                $inAliases = false;

                if ($canonicalPerson !== '') {
                    $aliases[] = $canonicalPerson;
                    $canonicalPeople[$this->normalized($canonicalPerson)] = $canonicalPerson;
                }

                continue;
            }

            if ($trimmed === 'Aliases:') {
                $inAliases = true;

                continue;
            }

            if ($inAliases && $trimmed === '') {
                continue;
            }

            if ($inAliases && (str_ends_with($trimmed, ':') || str_starts_with($trimmed, '#'))) {
                $inAliases = false;
            }

            if ($inAliases && str_starts_with($trimmed, '- ')) {
                $alias = trim(substr($trimmed, 2));
                $aliases[] = $alias;

                if ($canonicalPerson !== '') {
                    $canonicalPeople[$this->normalized($alias)] = $canonicalPerson;
                }
            }
        }

        return [
            'aliases' => $this->cleanAliases($aliases),
            'canonical_people' => $canonicalPeople,
        ];
    }

    private function canonicalPersonName(string $heading): string
    {
        return trim(explode('/', $heading, 2)[0]);
    }

    /**
     * @param  array<string, string>  $canonicalPeople
     * @return array{aliases:list<string>, canonical_people:array<string, string>}
     */
    private function readIdentityCuration(array $canonicalPeople): array
    {
        if ($canonicalPeople === []) {
            return ['aliases' => [], 'canonical_people' => []];
        }

        $aliases = [];
        $identityCanonicalPeople = [];
        $canonicalNames = array_values(array_unique($canonicalPeople));

        IdentityPerson::query()
            ->with(['aliases', 'sourceIdentities'])
            ->whereIn('display_name', $canonicalNames)
            ->get()
            ->each(function (IdentityPerson $person) use (&$aliases, &$identityCanonicalPeople): void {
                $aliases[] = $person->display_name;
                $identityCanonicalPeople[$this->normalized($person->display_name)] = $person->display_name;

                foreach ($person->aliases as $alias) {
                    $aliases[] = $alias->value;
                    $identityCanonicalPeople[$alias->normalized_value] = $person->display_name;
                }

                foreach ($person->sourceIdentities as $sourceIdentity) {
                    $aliases[] = $sourceIdentity->display_label;
                    $identityCanonicalPeople[$sourceIdentity->normalized_label] = $person->display_name;
                }
            });

        return [
            'aliases' => $this->cleanAliases($aliases),
            'canonical_people' => $identityCanonicalPeople,
        ];
    }

    /**
     * @return list<string>
     */
    private function readIgnoredPeople(string $path): array
    {
        if (! File::exists($path)) {
            return [];
        }

        $aliases = [];

        foreach (explode("\n", File::get($path)) as $line) {
            $trimmed = trim($line);

            if (str_starts_with($trimmed, '- ')) {
                $aliases[] = trim(substr($trimmed, 2));
            }
        }

        return $this->cleanAliases($aliases);
    }

    /**
     * @param  list<string>  $aliases
     * @return list<string>
     */
    private function cleanAliases(array $aliases): array
    {
        return array_values(collect($aliases)
            ->map(fn (string $alias): string => trim($alias))
            ->filter(fn (string $alias): bool => $alias !== '')
            ->unique()
            ->values()
            ->all());
    }

    /**
     * @param  array{curated:list<string>, ignored:list<string>, canonical_people:array<string, string>, contact_people:array<string, string>}  $curation
     */
    private function passesCuration(PersonalMemoryPackItem $item, array $curation): bool
    {
        if ($this->matchesAny($item, $curation['curated'])) {
            return true;
        }

        return ! $this->matchesAny($item, $curation['ignored']);
    }

    /**
     * @param  list<string>  $aliases
     */
    private function matchesAny(PersonalMemoryPackItem $item, array $aliases): bool
    {
        foreach ($aliases as $alias) {
            if ($this->matchesAlias($item, $alias)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $canonicalPeople
     * @param  array<string, string>  $contactPeople
     */
    private function canonicalizePeople(PersonalMemoryPackItem $item, array $canonicalPeople, array $contactPeople): PersonalMemoryPackItem
    {
        if (($canonicalPeople === [] && $contactPeople === []) || $item->people === []) {
            return $item;
        }

        $people = array_values(collect($item->people)
            ->map(fn (string $person): string => $this->canonicalPerson($person, $canonicalPeople, $contactPeople))
            ->unique()
            ->values()
            ->all());

        return new PersonalMemoryPackItem(
            id: $item->id,
            type: $item->type,
            title: $item->title,
            body: $item->body,
            occurredAt: $item->occurredAt,
            people: $people,
            topics: $item->topics,
            confidence: $item->confidence,
            sensitive: $item->sensitive,
            sourceRefs: $item->sourceRefs,
            markdownFile: $item->markdownFile,
        );
    }

    /**
     * @param  array<string, string>  $canonicalPeople
     * @param  array<string, string>  $contactPeople
     */
    private function canonicalPerson(string $person, array $canonicalPeople, array $contactPeople): string
    {
        $normalized = $this->normalized($person);

        if (array_key_exists($normalized, $canonicalPeople)) {
            return $canonicalPeople[$normalized];
        }

        foreach ($this->contactLookupKeys($person) as $key) {
            if (array_key_exists($key, $contactPeople)) {
                $contactPerson = $contactPeople[$key];

                return $canonicalPeople[$this->normalized($contactPerson)] ?? $contactPerson;
            }
        }

        return $person;
    }

    /**
     * @return array<string, string>
     */
    private function readContactPeople(): array
    {
        $people = [];

        ContactAlias::query()
            ->with('person')
            ->whereIn('alias_type', ['email', 'phone', 'name'])
            ->get()
            ->each(function (ContactAlias $alias) use (&$people): void {
                $person = $alias->person->display_name;

                if ($alias->alias_type === 'phone') {
                    $people['phone:'.$alias->normalized_value] = $person;

                    return;
                }

                if ($alias->alias_type === 'email') {
                    $people['email:'.$alias->normalized_value] = $person;

                    return;
                }

                $people[$this->normalized($alias->value)] = $person;
            });

        return $people;
    }

    /**
     * @return list<string>
     */
    private function contactLookupKeys(string $person): array
    {
        $keys = [];
        $phone = $this->normalizePhoneIdentifier($person);

        if ($phone !== null) {
            $keys[] = 'phone:'.$phone;
        }

        $email = $this->normalizeEmailIdentifier($person);

        if ($email !== null) {
            $keys[] = 'email:'.$email;
        }

        return $keys;
    }

    private function normalizePhoneIdentifier(string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', $value);

        if (! is_string($digits) || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0045')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 8) {
            $digits = '45'.$digits;
        }

        return $digits;
    }

    private function normalizeEmailIdentifier(string $value): ?string
    {
        $trimmed = trim($value, " \t\n\r\0\x0B<>");

        if (! str_contains($trimmed, '@')) {
            return null;
        }

        return strtolower($trimmed);
    }

    private function matchesAlias(PersonalMemoryPackItem $item, string $alias): bool
    {
        $normalizedAlias = $this->normalized($alias);

        if ($normalizedAlias === '') {
            return false;
        }

        foreach ($item->people as $person) {
            if ($this->normalized($person) === $normalizedAlias) {
                return true;
            }
        }

        if (mb_strlen($normalizedAlias) < 3) {
            return false;
        }

        $haystack = $this->normalized($item->title.' '.$item->body);

        return str_contains($haystack, $normalizedAlias);
    }

    private function normalized(string $value): string
    {
        return (string) Str::of($value)
            ->lower()
            ->replaceMatches('/[<>"\']/', '')
            ->replaceMatches('/\s+/', ' ')
            ->trim();
    }
}
