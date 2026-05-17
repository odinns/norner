<?php

declare(strict_types=1);

namespace App\Actions\Huginn;

/**
 * @phpstan-type PersonalMemoryPackSearchDocument array{
 *     id: string,
 *     type: string,
 *     title: string,
 *     body: string,
 *     occurred_at: string|null,
 *     people: list<string>,
 *     topics: list<string>,
 *     confidence: 'high'|'medium'|'low',
 *     sensitive: bool,
 *     source_refs: list<string>,
 *     markdown_file: string
 * }
 */
final readonly class PersonalMemoryPackItem
{
    /**
     * @param  list<string>  $people
     * @param  list<string>  $topics
     * @param  'high'|'medium'|'low'  $confidence
     * @param  list<string>  $sourceRefs
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $title,
        public string $body,
        public ?string $occurredAt,
        public array $people,
        public array $topics,
        public string $confidence,
        public bool $sensitive,
        public array $sourceRefs,
        public string $markdownFile,
    ) {}

    /**
     * @return PersonalMemoryPackSearchDocument
     */
    public function toSearchDocument(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'occurred_at' => $this->occurredAt,
            'people' => $this->people,
            'topics' => $this->topics,
            'confidence' => $this->confidence,
            'sensitive' => $this->sensitive,
            'source_refs' => $this->sourceRefs,
            'markdown_file' => $this->markdownFile,
        ];
    }
}
