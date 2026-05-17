<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Identity\ReviewIdentityAction;
use App\Models\IdentityPerson;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class IdentityPersonAliasController extends Controller
{
    public function __construct(
        private readonly ReviewIdentityAction $reviewIdentity,
    ) {}

    public function store(Request $request, IdentityPerson $person): RedirectResponse
    {
        $data = $request->validate([
            'alias_type' => ['required', 'string', 'max:32'],
            'value' => ['required', 'string', 'max:255'],
            'source_channel' => ['nullable', 'string', 'max:64'],
            'confidence' => ['nullable', 'string', 'max:32'],
        ]);

        $this->reviewIdentity->addAlias(
            person: $person,
            aliasType: $data['alias_type'],
            value: $data['value'],
            sourceChannel: $data['source_channel'] ?? 'operator',
            confidence: $data['confidence'] ?? 'high',
        );

        return redirect('/identity/people/'.$person->id);
    }
}
