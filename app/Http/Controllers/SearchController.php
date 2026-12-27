<?php

namespace App\Http\Controllers;

use App\Services\SiteSearch;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;

class SearchController extends Controller
{
    private const PER_PAGE = 10;

    public function __invoke(Request $request, SiteSearch $search)
    {
        $words = $request->query('q');
        $words = is_string($words) ? mb_substr(trim($words), 0, 100) : '';
        $found = $search->find($words, $request->user());
        $page = Paginator::resolveCurrentPage();
        $results = (new Paginator($found->slice(($page - 1) * self::PER_PAGE), self::PER_PAGE, $page, ['path' => url('/search')]))->appends(['q' => $words]);

        return view('search', ['words' => $words, 'results' => $results, 'total' => $found->count()]);
    }
}
