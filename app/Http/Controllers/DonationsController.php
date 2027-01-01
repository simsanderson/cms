<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Money\Report;
use Illuminate\Http\Request;

/** A year of someone's donations on one page, to print. */
class DonationsController extends Controller
{
    public function mine(Request $request)
    {
        return $this->page($request, $request->user());
    }

    public function theirs(Request $request, User $user)
    {
        return $this->page($request, $user);
    }

    private function page(Request $request, User $person)
    {
        $year = min((int) now()->year, max(2000, (int) $request->query('year', now()->year)));

        return response()->view('donations', ['person' => $person, 'year' => $year, 'lines' => Report::donations($person, $year)])
            ->header('Cache-Control', 'private, no-store');
    }
}
