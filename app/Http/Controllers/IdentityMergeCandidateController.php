<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Identity\ReviewIdentityAction;
use App\Models\IdentityMergeCandidate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class IdentityMergeCandidateController extends Controller
{
    public function __construct(
        private readonly ReviewIdentityAction $reviewIdentity,
    ) {}

    public function update(Request $request, IdentityMergeCandidate $candidate, string $decision): RedirectResponse
    {
        abort_unless(in_array($decision, ['accept', 'reject', 'ignore'], true), 404);

        $request->validate([
            'person_notes' => ['nullable', 'string'],
            'review_note' => ['nullable', 'string'],
        ]);

        $personNotes = $request->string('person_notes')->trim()->toString() ?: null;
        $reviewNote = $request->string('review_note')->trim()->toString() ?: null;

        if ($decision === 'accept') {
            $this->reviewIdentity->acceptCandidate($candidate, $reviewNote, $personNotes);

            return redirect('/identity');
        }

        $this->reviewIdentity->markCandidate(
            candidate: $candidate,
            status: $decision === 'reject' ? 'rejected' : 'ignored',
            reviewNote: $reviewNote,
        );

        return redirect('/identity');
    }

    public function destroy(IdentityMergeCandidate $candidate): RedirectResponse
    {
        $this->reviewIdentity->undoCandidateAcceptance($candidate);

        return redirect('/identity');
    }
}
