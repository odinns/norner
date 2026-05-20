<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Identity\ReviewIdentityAction;
use App\Models\IdentityPerson;
use App\Models\IdentitySourceIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IdentityPersonController extends Controller
{
    public function __construct(
        private readonly ReviewIdentityAction $reviewIdentity,
    ) {}

    public function show(IdentityPerson $person): View
    {
        return view('identity.person', [
            'person' => $person->load([
                'sourceIdentities' => fn ($query) => $query
                    ->orderBy('source_type')
                    ->orderBy('display_label'),
                'aliases' => fn ($query) => $query
                    ->orderBy('alias_type')
                    ->orderBy('value'),
            ]),
            'unresolvedSourceIdentities' => IdentitySourceIdentity::query()
                ->whereNull('identity_person_id')
                ->orderBy('source_type')
                ->orderBy('display_label')
                ->limit(200)
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:255'],
            'sort_name' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ]);

        $person = $this->reviewIdentity->createPerson(
            displayName: $data['display_name'],
            sortName: $data['sort_name'] ?? null,
            notes: $data['notes'] ?? null,
        );

        return redirect('/identity/people/'.$person->id);
    }

    public function update(Request $request, IdentityPerson $person): RedirectResponse
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:255'],
            'sort_name' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ]);

        $person->update([
            'display_name' => $data['display_name'],
            'sort_name' => $data['sort_name'] ?? null,
            'notes' => $data['notes'] ?? null,
            'review_state' => 'reviewed',
        ]);

        return redirect('/identity/people/'.$person->id);
    }
}
