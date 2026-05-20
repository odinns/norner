<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $person->display_name }}</title>
    @include('identity.partials.styles')
</head>
<body>
    <main class="page-narrow">
        <header class="topbar">
            <div>
                <a class="button" href="/identity">Identity Review</a>
                <h1>{{ $person->display_name }}</h1>
                <div class="meta-row">
                    <span class="pill high">{{ $person->sourceIdentities->count() }} source identities</span>
                    <span class="pill">{{ $person->aliases->count() }} aliases</span>
                    <span class="pill">{{ $person->review_state }}</span>
                </div>
            </div>
        </header>

        <section class="stack">
            <article class="panel">
                <h2>Person</h2>
                <form class="form-grid" method="post" action="/identity/people/{{ $person->id }}">
                    @csrf
                    @method('patch')
                    <input name="display_name" value="{{ $person->display_name }}" placeholder="Display name" required>
                    <input name="sort_name" value="{{ $person->sort_name }}" placeholder="Sort name">
                    <textarea class="full" name="notes" rows="4" placeholder="Notes">{{ $person->notes }}</textarea>
                    <div class="actions full">
                        <button class="primary">Save person</button>
                    </div>
                </form>
            </article>

            <article class="panel">
                <div class="candidate-header">
                    <div>
                        <h2>Source Identities</h2>
                        <div class="muted">Detach removes aliases derived from that source only.</div>
                    </div>
                </div>

                <div class="sources">
                    @foreach ($person->sourceIdentities->groupBy('source_type') as $sourceType => $sourceIdentities)
                        <div class="source-group">
                            <div class="source-type">{{ $sourceType }}</div>
                            <div class="source-list">
                                @foreach ($sourceIdentities as $sourceIdentity)
                                    <div class="source-line">
                                        <a class="source-label" href="/identity/source-identities/{{ $sourceIdentity->id }}">{{ $sourceIdentity->display_label }}</a>
                                        <span class="ref">{{ $sourceIdentity->source_ref }}</span>
                                        <form method="post" action="/identity/source-identities/{{ $sourceIdentity->id }}/detach">
                                            @csrf
                                            @method('delete')
                                            <button class="danger">Detach</button>
                                        </form>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </article>

            <article class="panel">
                <h2>Aliases</h2>
                <div class="sources">
                    @foreach ($person->aliases->groupBy('alias_type') as $aliasType => $aliases)
                        <div class="source-group">
                            <div class="source-type">{{ $aliasType }}</div>
                            <div class="source-list">
                                @foreach ($aliases as $alias)
                                    <div class="source-line">
                                        <span class="source-label">{{ $alias->value }}</span>
                                        <span class="pill">{{ $alias->source_channel }}</span>
                                        <span class="pill {{ $alias->confidence === 'high' ? 'high' : '' }}">{{ $alias->confidence }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                <form class="form-grid" method="post" action="/identity/people/{{ $person->id }}/aliases">
                    @csrf
                    <input name="alias_type" value="name" required>
                    <input name="value" placeholder="Alias" required>
                    <input name="source_channel" value="operator">
                    <select name="confidence">
                        <option value="high">high</option>
                        <option value="medium">medium</option>
                        <option value="low">low</option>
                    </select>
                    <div class="actions full">
                        <button>Add alias</button>
                    </div>
                </form>
            </article>

            <article class="panel">
                <h2>Attach Unresolved Source</h2>
                <form class="form-grid" method="post" action="{{ $unresolvedSourceIdentities->first() ? '/identity/source-identities/'.$unresolvedSourceIdentities->first()->id.'/attach' : '#' }}">
                    @csrf
                    <select name="source_identity_path" onchange="this.form.action = this.value">
                        @foreach ($unresolvedSourceIdentities as $sourceIdentity)
                            <option value="/identity/source-identities/{{ $sourceIdentity->id }}/attach">{{ $sourceIdentity->display_label }} · {{ $sourceIdentity->source_type }}</option>
                        @endforeach
                    </select>
                    <input type="hidden" name="identity_person_id" value="{{ $person->id }}">
                    <div class="actions">
                        <button @disabled($unresolvedSourceIdentities->isEmpty())>Attach</button>
                    </div>
                </form>
            </article>
        </section>
    </main>
</body>
</html>
