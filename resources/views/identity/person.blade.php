<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $person->display_name }}</title>
</head>
<body>
    <p><a href="/identity">Identity Review</a></p>
    <h1>{{ $person->display_name }}</h1>

    <form method="post" action="/identity/people/{{ $person->id }}">
        @csrf
        @method('patch')
        <p><input name="display_name" value="{{ $person->display_name }}" required></p>
        <p><input name="sort_name" value="{{ $person->sort_name }}" placeholder="Sort name"></p>
        <p><textarea name="notes" placeholder="Notes">{{ $person->notes }}</textarea></p>
        <button>Save</button>
    </form>

    <h2>Aliases</h2>
    <ul>
        @foreach ($person->aliases as $alias)
            <li>{{ $alias->alias_type }}: {{ $alias->value }} ({{ $alias->source_channel }})</li>
        @endforeach
    </ul>
    <form method="post" action="/identity/people/{{ $person->id }}/aliases">
        @csrf
        <input name="alias_type" value="name" required>
        <input name="value" placeholder="Alias" required>
        <input name="source_channel" value="operator">
        <button>Add Alias</button>
    </form>

    <h2>Source Identities</h2>
    <ul>
        @foreach ($person->sourceIdentities as $sourceIdentity)
            <li>
                <a href="/identity/source-identities/{{ $sourceIdentity->id }}">{{ $sourceIdentity->display_label }}</a>
                <form method="post" action="/identity/source-identities/{{ $sourceIdentity->id }}/detach" style="display:inline">
                    @csrf
                    @method('delete')
                    <button>Detach</button>
                </form>
            </li>
        @endforeach
    </ul>
</body>
</html>
