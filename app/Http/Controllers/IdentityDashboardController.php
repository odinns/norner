<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\IdentityMergeCandidate;
use App\Models\IdentityPerson;
use App\Models\IdentitySourceIdentity;
use Illuminate\View\View;

class IdentityDashboardController extends Controller
{
    public function index(): View
    {
        return view('identity.index', [
            'pendingCandidates' => IdentityMergeCandidate::query()
                ->where('status', 'pending')
                ->orderByDesc('confidence')
                ->orderBy('proposed_person_label')
                ->get(),
            'people' => IdentityPerson::query()
                ->withCount('sourceIdentities')
                ->orderBy('sort_name')
                ->orderBy('display_name')
                ->get(),
            'unresolvedSourceIdentities' => IdentitySourceIdentity::query()
                ->whereNull('identity_person_id')
                ->orderBy('source_type')
                ->orderBy('display_label')
                ->limit(100)
                ->get(),
        ]);
    }
}
