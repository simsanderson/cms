<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\LinkCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

/** Checked when asked, a few addresses at a time: shared hosting has no clock to do it at night. */
class BrokenLinksController extends Controller
{
    public function index()
    {
        return Inertia::render('broken-links');
    }

    /** This site's own addresses are answered at once; the others are listed to be asked about. */
    public function find(Request $request, LinkCheck $check)
    {
        $broken = $others = [];
        $links = $check->gather();

        foreach ($links as $address => $places) {
            $path = $check->own((string) $address);

            if ($path === null) {
                $others[] = ['address' => (string) $address, 'places' => $places];
            } elseif ($why = $check->here($path)) {
                $broken[] = ['address' => (string) $address, 'why' => $why, 'places' => $places];
            }
        }

        Cache::put($this->key($request), array_column($others, 'address'), 3600);

        return response()->json(['count' => count($links), 'broken' => $broken, 'others' => $others]);
    }

    public function ask(Request $request, LinkCheck $check)
    {
        $asked = $request->validate(['addresses' => ['required', 'array', 'max:4'], 'addresses.*' => ['string', 'max:2000']])['addresses'];
        set_time_limit(120);

        // Only addresses found on the site: this is not a way to have the server call anything.
        $answers = [];

        foreach (array_intersect($asked, Cache::get($this->key($request), [])) as $address) {
            $answers[$address] = $check->away($address);
        }

        return response()->json(['answers' => (object) $answers]);
    }

    private function key(Request $request): string
    {
        return 'links:'.$request->user()->id;
    }
}
