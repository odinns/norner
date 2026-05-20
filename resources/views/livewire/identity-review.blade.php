<main class="page">
        <header class="topbar">
            <div>
                <h1>Identity Review</h1>
                <div class="muted">Defaulting to Messenger-backed people. Strong matches and noisy piles have their own lanes.</div>
            </div>
            <div class="actions">
                @if ($latestAcceptedCandidate !== null)
                    <button
                        class="danger"
                        type="button"
                        wire:click="undoCandidate({{ $latestAcceptedCandidate->id }})"
                        wire:loading.attr="disabled"
                        wire:target="undoCandidate({{ $latestAcceptedCandidate->id }})"
                    >Undo last accept: {{ $latestAcceptedCandidate->proposed_person_label }}</button>
                @endif
                <button class="button" type="button" wire:click="resetQueue">Reset</button>
            </div>
        </header>

        <section>
            <div class="stats" aria-label="Identity review counts">
                <div class="stat"><strong>{{ $stats['messenger'] }}</strong><span>messenger</span></div>
                <div class="stat"><strong>{{ $stats['fast'] }}</strong><span>fast lane</span></div>
                <div class="stat"><strong>{{ $stats['low'] }}</strong><span>name-only</span></div>
                <div class="stat"><strong>{{ $stats['noise'] }}</strong><span>quarantine</span></div>
                <div class="stat"><strong>{{ $stats['pending'] }}</strong><span>pending</span></div>
                <div class="stat"><strong>{{ $stats['accepted'] }}</strong><span>accepted</span></div>
                <div class="stat"><strong>{{ $stats['rejected'] }}</strong><span>rejected</span></div>
                <div class="stat"><strong>{{ $stats['ignored'] }}</strong><span>ignored</span></div>
                <div class="stat"><strong>{{ $stats['people'] }}</strong><span>people</span></div>
                <div class="stat"><strong>{{ $stats['source_identities'] }}</strong><span>source identities</span></div>
                <div class="stat"><strong>{{ $stats['linked_source_identities'] }}</strong><span>linked sources</span></div>
                <div class="stat"><strong>{{ $stats['unresolved_source_identities'] }}</strong><span>unresolved sources</span></div>
            </div>

            <div class="toolbar">
                <nav class="tabs" aria-label="Review queues">
                    @foreach (['messenger' => 'Messenger', 'fast' => 'Fast', 'all' => 'All', 'low' => 'Name-only', 'noise' => 'Quarantine'] as $key => $label)
                        <button class="tab {{ $queue === $key ? 'active' : '' }}" type="button" wire:click="setQueue('{{ $key }}')">{{ $label }}</button>
                    @endforeach
                </nav>

                <form class="search" wire:submit="$refresh">
                    <input name="identity_search" wire:model="search" placeholder="Search label, source ref, reason">
                    <button>Search</button>
                </form>
            </div>

            <div class="candidate-list">
                @foreach ($bundles as $bundle)
                    @php($bundleKey = $this->bundleKey($bundle['candidate_ids']))
                    <article
                        class="candidate bundle"
                        wire:key="bundle-{{ implode('-', $bundle['candidate_ids']) }}"
                        wire:transition
                        x-data="{ exiting: false }"
                        x-bind:class="{ 'is-exiting': exiting }"
                    >
                        <div class="candidate-header">
                            <div>
                                <h3>Curate {{ $bundle['label'] }}</h3>
                                <div class="meta-row">
                                    <span class="pill high">{{ $bundle['candidate_count'] }} overlapping candidates</span>
                                    <span class="pill">{{ $bundle['source_count'] }} selectable sources</span>
                                    <span class="pill">{{ $bundle['total_evidence_count'] }} evidence items</span>
                                    @if ($bundle['last_interaction_at'] !== null)
                                        <span class="pill">last {{ $bundle['last_interaction_at'] }}</span>
                                    @endif
                                    @foreach ($bundle['reasons'] as $reason)
                                        <span class="pill">{{ $reason }}</span>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <form class="bundle-form" wire:submit="acceptBundle('{{ $bundleKey }}')" x-on:submit="exiting = true">
                            <div class="bundle-fields">
                                <input name="bundle_display_name_{{ $bundleKey }}" wire:model="bundleDisplayNames.{{ $bundleKey }}" placeholder="Person display name" required>
                                <input name="bundle_sort_name_{{ $bundleKey }}" wire:model="bundleSortNames.{{ $bundleKey }}" placeholder="Sort name">
                                <textarea name="bundle_notes_{{ $bundleKey }}" wire:model="bundleNotes.{{ $bundleKey }}" placeholder="Person notes"></textarea>
                            </div>

                            <div class="sources">
                                @foreach ($bundle['sources_by_type'] as $sourceType => $sources)
                                    <div class="source-group">
                                        <div class="source-type">{{ $sourceType }}</div>
                                        <div class="source-list">
                                            @foreach ($sources as $source)
                                                <label class="source-line source-check">
                                                    <input name="bundle_source_identities_{{ $bundleKey }}[]" type="checkbox" wire:model="bundleSelections.{{ $bundleKey }}" value="{{ $source['id'] }}">
                                                    <span>
                                                        <span class="source-label">{{ $source['label'] }}</span>
                                                        <span class="ref">{{ $source['ref'] }}</span>
                                                        @if ($source['person'] !== null)
                                                            <span class="pill high">linked to {{ $source['person'] }}</span>
                                                        @endif
                                                        @foreach ($source['metadata'] as $badge)
                                                            <span class="pill">{{ $badge }}</span>
                                                        @endforeach
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="actions">
                                <button
                                    class="primary"
                                    wire:loading.attr="disabled"
                                    wire:target="acceptBundle('{{ $bundleKey }}')"
                                >Accept selected sources</button>
                            </div>
                        </form>
                    </article>
                @endforeach

                @forelse ($candidates as $card)
                    @php($candidate = $card['candidate'])
                    <article
                        class="candidate"
                        wire:key="candidate-{{ $candidate->id }}"
                        wire:transition
                        x-data="{ exiting: false }"
                        x-bind:class="{ 'is-exiting': exiting }"
                    >
                        <div class="candidate-header">
                            <div>
                                <h3>{{ $candidate->proposed_person_label }}</h3>
                                <div class="meta-row">
                                    <span class="pill {{ $candidate->confidence }}">{{ $candidate->confidence }}</span>
                                    <span class="pill">{{ $candidate->reason }}</span>
                                    <span class="pill">{{ $card['source_count'] }} sources</span>
                                    <span class="pill">{{ $card['total_evidence_count'] }} evidence items</span>
                                    @if ($card['last_interaction_at'] !== null)
                                        <span class="pill">last {{ $card['last_interaction_at'] }}</span>
                                    @endif
                                    @foreach ($card['source_types'] as $sourceType)
                                        <span class="pill">{{ $sourceType }}</span>
                                    @endforeach
                                    @if ($card['is_noisy'])
                                        <span class="pill noise">needs cleanup</span>
                                    @endif
                                </div>
                                @if ($card['match_key'] !== null)
                                    <div class="ref">{{ $card['match_key'] }}</div>
                                @endif
                            </div>

                            <div class="actions">
                                <form class="accept-form" wire:submit="acceptCandidate({{ $candidate->id }})" x-on:submit="exiting = true">
                                    <textarea name="candidate_notes_{{ $candidate->id }}" wire:model="candidateNotes.{{ $candidate->id }}" placeholder="Person notes before accepting"></textarea>
                                    <button
                                        class="primary"
                                        wire:loading.attr="disabled"
                                        wire:target="acceptCandidate({{ $candidate->id }})"
                                    >Accept merge</button>
                                </form>
                                <button
                                    class="danger"
                                    type="button"
                                    wire:click="rejectCandidate({{ $candidate->id }})"
                                    x-on:click="exiting = true"
                                    wire:loading.attr="disabled"
                                    wire:target="rejectCandidate({{ $candidate->id }})"
                                >Reject</button>
                                <button
                                    type="button"
                                    wire:click="ignoreCandidate({{ $candidate->id }})"
                                    x-on:click="exiting = true"
                                    wire:loading.attr="disabled"
                                    wire:target="ignoreCandidate({{ $candidate->id }})"
                                >Ignore</button>
                            </div>
                        </div>

                        <div class="sources">
                            @foreach ($card['sources_by_type'] as $sourceType => $sources)
                                <div class="source-group">
                                    <div class="source-type">{{ $sourceType }}</div>
                                    <div class="source-list">
                                        @foreach ($sources as $source)
                                            <div class="source-line">
                                                <a class="source-label" href="/identity/source-identities/{{ $source['id'] }}">{{ $source['label'] }}</a>
                                                <span class="ref">{{ $source['ref'] }}</span>
                                                @if ($source['person'] !== null)
                                                    <span class="pill high">linked to {{ $source['person'] }}</span>
                                                @endif
                                                @foreach ($source['metadata'] as $badge)
                                                    <span class="pill">{{ $badge }}</span>
                                                @endforeach
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </article>
                @empty
                    @if ($bundles === [])
                        <div class="empty" wire:transition>No candidates in this queue.</div>
                    @endif
                @endforelse
            </div>
        </section>

        <aside class="side">
            <section class="panel">
                <h2>Create Person</h2>
                <form class="inline-create" wire:submit="createPerson">
                    <input name="new_person_display_name" wire:model="newPersonDisplayName" placeholder="Display name" required>
                    <input name="new_person_sort_name" wire:model="newPersonSortName" placeholder="Sort name">
                    <button>Create</button>
                </form>
            </section>

            <section class="panel">
                <h2>People</h2>
                <ul class="compact-list">
                    @foreach ($people as $person)
                        <li>
                            <a href="/identity/people/{{ $person->id }}">{{ $person->display_name }}</a>
                            <span class="muted">{{ $person->source_identities_count }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="panel">
                <h2>Unresolved Sources</h2>
                <ul class="compact-list">
                    @foreach ($unresolvedSourceIdentities as $sourceIdentity)
                        <li>
                            <a href="/identity/source-identities/{{ $sourceIdentity->id }}">{{ $sourceIdentity->display_label }}</a>
                            <span class="muted">{{ $sourceIdentity->source_type }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        </aside>
</main>
