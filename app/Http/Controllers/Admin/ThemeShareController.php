<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Circle;
use App\Services\ThemePackage;
use App\Support\Notice;
use Illuminate\Http\Request;

/** Carrying the look to another site: as a file, or straight to connected sites. */
class ThemeShareController extends Controller
{
    public function export(ThemePackage $package)
    {
        return response()->download($package->export(), 'theme.zip')->deleteFileAfterSend();
    }

    public function import(Request $request, ThemePackage $package)
    {
        $request->validate(['file' => ['required', 'file', 'extensions:zip', 'max:51200']]);
        $package->import($request->file('file'));
        Notice::success(__('The theme is waiting as a draft. Preview it, then publish it.'));

        return back();
    }

    public function publish(Request $request, ThemePackage $package)
    {
        $package->publish();
        $request->session()->forget('design_preview');
        Notice::success(__('Published'));

        return back();
    }

    public function discard(Request $request, ThemePackage $package)
    {
        $package->discard();
        $request->session()->forget('design_preview');
        Notice::success(__('Draft thrown away'));

        return back();
    }

    public function send(Request $request, ThemePackage $package)
    {
        $data = $request->validate(['sites' => ['array'], 'sites.*' => ['integer'], 'circles' => ['array'], 'circles.*' => ['integer']]);
        $wanted = collect($data['sites'] ?? [])->merge(Circle::whereKey($data['circles'] ?? [])->with('sites')->get()->flatMap->sites->pluck('id'))->unique();
        $sent = $refused = [];
        set_time_limit(900);

        foreach ($request->user()->reachableSites()->whereKey($wanted->all())->get() as $site) {
            $status = $package->send($site);

            if ($status >= 200 && $status < 300) {
                $sent[] = $site->name;

                continue;
            }

            $refused[] = $site->name.': '.match ($status) {
                403 => __('it has to allow this one to send pages and posts (Connected Sites, Edit there)'),
                409 => __('it has design changes of its own waiting to be published'),
                0 => __('it did not answer'),
                default => __('it answered with error :code', ['code' => $status]),
            };
        }

        if ($refused) {
            Notice::error(__('Not sent'), implode('; ', $refused));
        }

        $sent ? Notice::success(__('Sent to :names', ['names' => implode(', ', $sent)])) : ($refused ?: Notice::error(__('Not sent'), __('Choose at least one site.')));

        return back();
    }
}
