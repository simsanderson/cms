<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DesignVersion;
use App\Services\Design;
use App\Services\StarterSite;
use App\Services\Theme;
use App\Support\Notice;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The site's style and own changes, previewing the site, and bringing earlier designs back. */
class DesignController extends Controller
{
    public function save(Request $request)
    {
        $theme = $request->input('theme') ?? Design::draft('look')['theme'] ?? Design::live('look')['theme'];
        $request->merge(['theme' => $theme]);
        $data = $request->validate([
            'theme' => ['required', Rule::in(array_keys(Theme::themes()))],
            'style' => ['required', Rule::in(array_keys(Theme::styles(is_string($theme) && isset(Theme::themes()[$theme]) ? $theme : Theme::BASE)))],
            'design' => ['present', 'array'],
            'draft' => ['boolean'],
        ]);
        $bad = [];
        $clean = Theme::clean($data['design'], $bad);

        if ($bad !== []) {
            throw ValidationException::withMessages(collect($bad)->mapWithKeys(fn (string $name) => ["design.$name" => __('This value does not fit here. Nothing was saved.')])->all());
        }

        $look = ['theme' => $data['theme'], 'style' => $data['style'], 'design' => $clean];

        if ($request->boolean('draft')) {
            Design::saveDraft('look', $look);
            Notice::success(__('Draft saved. The public site is unchanged.'));
        } else {
            Design::publish('look', $look);
            Design::discard('look');
            Notice::success(__('Published'));
        }

        return back();
    }

    /** Adds a starter site: its theme, pages and, on an empty site, menus and sample content. */
    public function starter(Request $request)
    {
        $data = $request->validate(['starter' => ['required', Rule::in(array_keys(StarterSite::all()))]]);
        $fresh = StarterSite::fresh();
        StarterSite::apply($data['starter'], $request->user());
        Notice::success($fresh ? __('The starter site is in place.') : __('The theme is on, and its pages were added as drafts.'));

        return back();
    }

    public function discard()
    {
        Design::discard('look');
        Notice::success(__('Draft thrown away'));

        return back();
    }

    /** Turns the preview on and goes to a public page. */
    public function preview(Request $request)
    {
        $data = $request->validate(['to' => ['nullable', 'string', 'max:300'], 'version' => ['nullable', 'integer']]);
        $request->session()->put('design_preview', isset($data['version']) ? (int) $data['version'] : 'drafts');
        $to = $data['to'] ?? '/';

        // Only ever a page of this site.
        return redirect(preg_match('~^/(?![/\\\\])[^\\\\\s]*$~', $to) ? url($to) : url('/'));
    }

    public function stop(Request $request)
    {
        $request->session()->forget('design_preview');

        return redirect('/admin/settings?tab=appearance');
    }

    public function restore(Request $request, DesignVersion $version)
    {
        abort_if($version->draft, 404);
        abort_if($version->piece === 'look' && ! $request->user()->can('owner'), 403);

        Design::publish($version->piece, $version->data);
        Design::discard($version->piece);
        $request->session()->forget('design_preview');
        Notice::success(__('Brought back'));

        return back();
    }
}
