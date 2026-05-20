<?php

declare(strict_types=1);

namespace App\Search\Builders;

use App\Data\Search\SearchDocumentData;
use App\Models\CodexPromptHistoryEntry;
use App\Models\CodexThread;
use App\Search\Builders\Concerns\BuildsSearchDocuments;
use App\Search\SourceSearchDocumentBuilder;

final class CodexSearchDocumentBuilder implements SourceSearchDocumentBuilder
{
    use BuildsSearchDocuments;

    public function sourceType(): string
    {
        return 'codex';
    }

    public function build(): iterable
    {
        foreach (CodexThread::query()->lazyById() as $thread) {
            yield new SearchDocumentData(
                sourceType: 'codex',
                sourceTable: 'codex_threads',
                sourceId: $thread->thread_id,
                title: $thread->title,
                body: $this->joinText([
                    $thread->cwd,
                    $thread->first_user_message,
                    $thread->preview,
                    $thread->model,
                    $thread->agent_role,
                ]),
                occurredAt: $thread->thread_created_at ?? $thread->thread_updated_at,
                participants: $this->participants([$thread->agent_nickname, $thread->agent_role]),
                urlOrLocator: $thread->session_path,
                metadata: [
                    'cwd' => $thread->cwd,
                    'model_provider' => $thread->model_provider,
                    'model' => $thread->model,
                    'tokens_used' => $thread->tokens_used,
                ],
            );
        }

        foreach (CodexPromptHistoryEntry::query()->lazyById() as $entry) {
            yield new SearchDocumentData(
                sourceType: 'codex',
                sourceTable: 'codex_prompt_history_entries',
                sourceId: $entry->entry_key,
                title: $entry->cwd,
                body: $entry->prompt,
                occurredAt: $entry->prompted_at,
                metadata: [
                    'thread_id' => $entry->thread_id,
                    'cwd' => $entry->cwd,
                ],
            );
        }
    }
}
