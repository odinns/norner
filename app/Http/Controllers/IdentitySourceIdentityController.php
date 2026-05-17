<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Identity\ReviewIdentityAction;
use App\Models\IdentityPerson;
use App\Models\IdentitySourceIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IdentitySourceIdentityController extends Controller
{
    public function __construct(
        private readonly ReviewIdentityAction $reviewIdentity,
    ) {}

    public function show(IdentitySourceIdentity $sourceIdentity): View
    {
        return view('identity.source-identity', [
            'sourceIdentity' => $sourceIdentity->load(['person', 'aliases']),
            'people' => IdentityPerson::query()->orderBy('display_name')->get(),
        ]);
    }

    public function update(Request $request, IdentitySourceIdentity $sourceIdentity): RedirectResponse
    {
        $data = $request->validate([
            'identity_person_id' => ['required', 'integer', 'exists:identity_people,id'],
        ]);

        /** @var IdentityPerson $person */
        $person = IdentityPerson::query()->findOrFail((int) $data['identity_person_id']);
        $this->reviewIdentity->attachSourceIdentity($sourceIdentity, $person);

        return redirect('/identity/people/'.$person->id);
    }

    public function destroy(IdentitySourceIdentity $sourceIdentity): RedirectResponse
    {
        $personId = $this->reviewIdentity->detachSourceIdentity($sourceIdentity);

        return redirect($personId === null ? '/identity' : '/identity/people/'.$personId);
    }
}
