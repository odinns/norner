<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class IdentityDashboardController extends Controller
{
    public function index(Request $request): View
    {
        return view('identity.index', [
            'queue' => (string) $request->query('queue', 'messenger'),
            'search' => (string) $request->query('q', ''),
        ]);
    }
}
