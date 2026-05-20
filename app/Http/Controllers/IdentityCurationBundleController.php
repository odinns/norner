<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Identity\ReviewIdentityAction;
use App\Models\IdentitySourceIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class IdentityCurationBundleController extends Controller
{
    public function __construct(
        private readonly ReviewIdentityAction $reviewIdentity,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:255'],
            'sort_name' => ['nullable', 'string', 'max:255'],
            'person_notes' => ['nullable', 'string'],
            'source_identity_ids' => ['required', 'array', 'min:1'],
            'source_identity_ids.*' => ['integer', 'exists:identity_source_identities,id'],
        ]);

        $sourceIdentityIds = array_map(
            fn (mixed $id): int => (int) $id,
            (array) $data['source_identity_ids'],
        );

        $sourceIdentities = IdentitySourceIdentity::query()
            ->whereIn('id', $sourceIdentityIds)
            ->get();

        $person = $this->reviewIdentity->acceptSourceIdentityBundle(
            sourceIdentities: $sourceIdentities,
            displayName: (string) $data['display_name'],
            sortName: $request->string('sort_name')->trim()->toString() ?: null,
            personNotes: $request->string('person_notes')->trim()->toString() ?: null,
        );

        return redirect('/identity/people/'.$person->id);
    }
}
