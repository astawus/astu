<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\School;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SchoolContextController extends Controller
{
    public function switch(Request $request, ?School $school = null): RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdmin(), 403);

        if ($school) {
            $request->session()->put('active_school_id', $school->id);

            return redirect()->route('school.dashboard')->with('success', "Now working inside {$school->name}.");
        }

        $request->session()->forget('active_school_id');

        return redirect()->route('platform.dashboard')->with('success', 'Returned to the all-schools platform view.');
    }
}
