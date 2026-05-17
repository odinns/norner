<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Identity Review</title>
    <style>
        body { font-family: ui-sans-serif, system-ui, sans-serif; margin: 2rem; color: #18181b; background: #fafafa; }
        a { color: #2563eb; }
        input, textarea, select, button { font: inherit; }
        table { width: 100%; border-collapse: collapse; margin: 1rem 0 2rem; background: white; }
        th, td { border-bottom: 1px solid #e4e4e7; padding: .65rem; text-align: left; vertical-align: top; }
        th { font-size: .8rem; text-transform: uppercase; color: #52525b; }
        form { display: inline; }
        button { border: 1px solid #a1a1aa; background: white; padding: .35rem .6rem; border-radius: .25rem; cursor: pointer; }
        .danger { border-color: #dc2626; color: #991b1b; }
        .muted { color: #71717a; }
        .panel { margin-bottom: 2rem; }
    </style>
</head>
<body>
    <h1>Identity Review</h1>

    <section class="panel">
        <h2>Pending Merge Candidates</h2>
        <table>
            <thead><tr><th>Person</th><th>Reason</th><th>Confidence</th><th>Sources</th><th>Actions</th></tr></thead>
            <tbody>
            @forelse ($pendingCandidates as $candidate)
                <tr>
                    <td>{{ $candidate->proposed_person_label }}</td>
                    <td>{{ $candidate->reason }}</td>
                    <td>{{ $candidate->confidence }}</td>
                    <td>{{ implode(', ', $candidate->source_identity_refs) }}</td>
                    <td>
                        <form method="post" action="/identity/merge-candidates/{{ $candidate->id }}/accept">@csrf<button>Accept</button></form>
                        <form method="post" action="/identity/merge-candidates/{{ $candidate->id }}/reject">@csrf<button class="danger">Reject</button></form>
                        <form method="post" action="/identity/merge-candidates/{{ $candidate->id }}/ignore">@csrf<button>Ignore</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No pending candidates.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="panel">
        <h2>Create Person</h2>
        <form method="post" action="/identity/people">
            @csrf
            <input name="display_name" placeholder="Display name" required>
            <input name="sort_name" placeholder="Sort name">
            <button>Create</button>
        </form>
    </section>

    <section class="panel">
        <h2>People</h2>
        <ul>
            @foreach ($people as $person)
                <li><a href="/identity/people/{{ $person->id }}">{{ $person->display_name }}</a> <span class="muted">{{ $person->source_identities_count }} source(s)</span></li>
            @endforeach
        </ul>
    </section>

    <section class="panel">
        <h2>Unresolved Source Identities</h2>
        <ul>
            @foreach ($unresolvedSourceIdentities as $sourceIdentity)
                <li><a href="/identity/source-identities/{{ $sourceIdentity->id }}">{{ $sourceIdentity->display_label }}</a> <span class="muted">{{ $sourceIdentity->source_type }}</span></li>
            @endforeach
        </ul>
    </section>
</body>
</html>
