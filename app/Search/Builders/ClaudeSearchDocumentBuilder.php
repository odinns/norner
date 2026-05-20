<?php

declare(strict_types=1);

namespace App\Search\Builders;

use App\Data\Search\SearchDocumentData;
use App\Models\ClaudePromptHistoryEntry;
use App\Models\ClaudeSavedPlan;
use App\Models\ClaudeTranscript;
use App\Models\ClaudeTranscriptEvent;
use App\Search\Builders\Concerns\BuildsSearchDocuments;
use App\Search\SourceSearchDocumentBuilder;

final class ClaudeSearchDocumentBuilder implements SourceSearchDocumentBuilder
{
    use BuildsSearchDocuments;

    public function sourceType(): string
    {
        return 'claude';
    }

    public function build(): iterable
    {
        foreach (ClaudePromptHistoryEntry::query()->lazyById() as $entry) {
            yield new SearchDocumentData(
                sourceType: 'claude',
                sourceTable: 'claude_prompt_history_entries',
                sourceId: $entry->entry_key,
                title: $entry->cwd,
                body: $entry->prompt,
                occurredAt: $entry->prompted_at,
                metadata: [
                    'session_id' => $entry->session_id,
                    'cwd' => $entry->cwd,
                ],
            );
        }

        foreach (ClaudeSavedPlan::query()->lazyById() as $plan) {
            yield new SearchDocumentData(
                sourceType: 'claude',
                sourceTable: 'claude_saved_plans',
                sourceId: $plan->plan_key,
                title: $plan->title,
                body: $plan->body,
                occurredAt: $plan->file_modified_at,
                urlOrLocator: $plan->plan_path,
            );
        }

        foreach (ClaudeTranscript::query()->where('transcript_type', 'session')->lazyById() as $transcript) {
            yield new SearchDocumentData(
                sourceType: 'claude',
                sourceTable: 'claude_transcripts',
                sourceId: $transcript->transcript_key,
                title: $transcript->title,
                body: $this->joinText([
                    $transcript->project_path,
                    $transcript->cwd,
                    $transcript->first_user_text,
                    $transcript->agent_id,
                ]),
                occurredAt: $transcript->first_event_at,
                participants: $this->participants([$transcript->agent_id]),
                urlOrLocator: $transcript->transcript_path,
                metadata: [
                    'session_id' => $transcript->session_id,
                    'transcript_type' => $transcript->transcript_type,
                    'event_count' => $transcript->event_count,
                ],
            );
        }

        foreach (ClaudeTranscriptEvent::query()->whereNotNull('user_text')->lazyById() as $event) {
            yield new SearchDocumentData(
                sourceType: 'claude',
                sourceTable: 'claude_transcript_events',
                sourceId: $event->event_key,
                title: $event->cwd,
                body: $event->user_text,
                occurredAt: $event->occurred_at,
                participants: $this->participants([$event->agent_id]),
                metadata: [
                    'uuid' => $event->uuid,
                    'parent_uuid' => $event->parent_uuid,
                    'agent_id' => $event->agent_id,
                    'is_sidechain' => $event->is_sidechain,
                ],
            );
        }
    }
}
