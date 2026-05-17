<?php

declare(strict_types=1);

namespace App\Actions\Huginn;

use App\Models\AppleMessagesMessage;
use App\Models\ChatGptMessage;
use App\Models\FacebookMessage;
use App\Models\GmailMessage;
use App\Models\LinkedinPosition;
use App\Models\MediaFile;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class BuildPersonalMemoryPackAction
{
    private const string DEFAULT_PATH = 'data/reviews/personal-memory-pack';

    public function __invoke(?string $path = null, bool $writeJsonl = false): BuildPersonalMemoryPackResult
    {
        $outputPath = $this->resolveOutputPath($path);
        File::ensureDirectoryExists($outputPath);

        $items = $this->collectItems();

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
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function collectItems(): Collection
    {
        return collect()
            ->concat($this->gmailItems())
            ->concat($this->appleMessagesItems())
            ->concat($this->facebookMessageItems())
            ->concat($this->chatGptItems())
            ->concat($this->linkedinPositionItems())
            ->concat($this->mediaItems())
            ->sortBy([
                ['occurredAt', 'asc'],
                ['id', 'asc'],
            ])
            ->values();
    }

    /**
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function gmailItems(): Collection
    {
        return GmailMessage::query()
            ->where(function ($query): void {
                $query
                    ->whereNotNull('body_plain')
                    ->orWhereNotNull('snippet')
                    ->orWhereNotNull('subject');
            })
            ->orderBy('message_received_at')
            ->limit(250)
            ->get()
            ->map(fn (GmailMessage $message): PersonalMemoryPackItem => new PersonalMemoryPackItem(
                id: 'gmail-'.$this->slugId($message->message_id),
                type: 'communication',
                title: $this->compactTitle('Gmail', $message->subject),
                body: $this->compactBody($message->body_plain ?? $message->snippet ?? $message->subject ?? ''),
                occurredAt: $this->dateString($message->message_received_at),
                people: $this->people([$this->headerName($message->from_header), $this->headerName($message->to_header)]),
                topics: ['gmail', 'email'],
                confidence: 'high',
                sensitive: $this->looksSensitive($message->subject.' '.$message->body_plain.' '.$message->snippet),
                sourceRefs: ['gmail_messages:'.$message->message_id],
                markdownFile: 'timeline.md',
            ));
    }

    /**
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function appleMessagesItems(): Collection
    {
        return AppleMessagesMessage::query()
            ->with('sender')
            ->whereNotNull('text_body')
            ->orderBy('sent_at')
            ->limit(250)
            ->get()
            ->map(fn (AppleMessagesMessage $message): PersonalMemoryPackItem => new PersonalMemoryPackItem(
                id: 'apple-messages-'.$message->id,
                type: 'communication',
                title: 'Apple Messages exchange',
                body: $this->compactBody($message->text_body ?? ''),
                occurredAt: $this->dateString($message->sent_at),
                people: $this->people([$message->sender?->display_name, $message->sender?->identifier]),
                topics: ['apple-messages', 'messages'],
                confidence: 'high',
                sensitive: $this->looksSensitive($message->text_body),
                sourceRefs: ['apple_messages_messages:'.$message->id],
                markdownFile: 'timeline.md',
            ));
    }

    /**
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function facebookMessageItems(): Collection
    {
        return FacebookMessage::query()
            ->with('sender')
            ->whereNotNull('content')
            ->orderBy('sent_at')
            ->limit(250)
            ->get()
            ->map(fn (FacebookMessage $message): PersonalMemoryPackItem => new PersonalMemoryPackItem(
                id: 'facebook-message-'.$message->id,
                type: 'communication',
                title: 'Facebook message',
                body: $this->compactBody($message->content ?? ''),
                occurredAt: $this->dateString($message->sent_at),
                people: $this->people([$message->sender?->display_name]),
                topics: ['facebook', 'messages'],
                confidence: 'high',
                sensitive: $this->looksSensitive($message->content),
                sourceRefs: ['facebook_messages:'.$message->id],
                markdownFile: 'timeline.md',
            ));
    }

    /**
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function chatGptItems(): Collection
    {
        return ChatGptMessage::query()
            ->with(['conversation', 'parts'])
            ->where('author_role', 'user')
            ->orderBy('source_create_time')
            ->limit(250)
            ->get()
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
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function linkedinPositionItems(): Collection
    {
        return LinkedinPosition::query()
            ->orderBy('started_on')
            ->limit(250)
            ->get()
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
     * @return Collection<int, PersonalMemoryPackItem>
     */
    private function mediaItems(): Collection
    {
        return MediaFile::query()
            ->orderBy('event_date')
            ->orderBy('id')
            ->limit(250)
            ->get()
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
        $communicationItems = $items->where('type', 'communication');

        return $this->itemMarkdown('Relationship Arcs', $communicationItems);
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
}
