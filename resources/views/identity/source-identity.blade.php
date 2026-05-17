<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $sourceIdentity->display_label }}</title>
</head>
<body>
    <p><a href="/identity">Identity Review</a></p>
    <h1>{{ $sourceIdentity->display_label }}</h1>
    <p>{{ $sourceIdentity->source_type }} / {{ $sourceIdentity->source_ref }}</p>

    @if ($sourceIdentity->person)
        <p>Attached to <a href="/identity/people/{{ $sourceIdentity->person->id }}">{{ $sourceIdentity->person->display_name }}</a></p>
    @else
        <form method="post" action="/identity/source-identities/{{ $sourceIdentity->id }}/attach">
            @csrf
            <select name="identity_person_id" required>
                @foreach ($people as $person)
                    <option value="{{ $person->id }}">{{ $person->display_name }}</option>
                @endforeach
            </select>
            <button>Attach</button>
        </form>
    @endif
</body>
</html>
