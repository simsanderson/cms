<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\Blocks;
use App\Blocks\Templates;
use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\Setting;
use App\Models\Template;
use App\Support\Notice;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The layouts for each kind of page, edited in the page builder. */
class TemplatesController extends Controller
{
    private const VIEW = ['home' => '/', 'blog' => '/blog', 'search' => '/search', 'missing' => '/no-such-page', 'header' => '/', 'footer' => '/'];

    public function builder(string $type)
    {
        abort_unless(in_array($type, Templates::TYPES, true), 404);

        return Inertia::render('builder', [
            'title' => __('Template: :name', ['name' => Templates::labels()[$type]]),
            'path' => "/admin/templates/$type",
            'back' => '/admin/settings?tab=templates',
            'template' => $type,
            'view' => isset(self::VIEW[$type]) ? url(self::VIEW[$type]) : null,
            'published' => false,
            'drafted' => false,
            'blocks' => Templates::blocks($type),
            'blockTypes' => Blocks::describe($type),
            // A header or footer is one whole thing: a ready-made one takes its place.
            'library' => ($layouts = Templates::layouts($type))
                ? ['saved' => ContentController::library()['saved'], 'layouts' => $layouts, 'replace' => true]
                : ContentController::library(),
            'forms' => Form::orderBy('name')->get(['name', 'slug']),
            'styles' => view('theme-tokens')->render().view('site-styles')->render().view('block-styles')->render(),
        ]);
    }

    public function save(Request $request, string $type)
    {
        abort_unless(in_array($type, Templates::TYPES, true), 404);
        $sent = $request->validate(['blocks' => ['present', 'array', 'max:'.Blocks::MAX]])['blocks'];
        $clean = Blocks::clean($sent);

        if (Blocks::count($clean) !== Blocks::count($sent)) {
            throw ValidationException::withMessages(['blocks' => __('Too many blocks, or blocks nested too deeply. Nothing was saved.')]);
        }

        $needs = Templates::needs($type);

        if ($needs && ! Blocks::has($clean, $needs)) {
            throw ValidationException::withMessages(['blocks' => __('This template needs the block “:name”. Nothing was saved.', ['name' => Blocks::all()[$needs]->label()])]);
        }

        Template::updateOrCreate(['type' => $type], ['blocks' => $clean]);
        Notice::success(__('Saved'));

        return back();
    }

    public function options(Request $request)
    {
        Setting::saveGroup('header', $request->validate(['sticky' => ['required', 'boolean']]));
        Notice::success(__('Saved'));

        return back();
    }

    public function reset(string $type)
    {
        Template::where('type', $type)->delete();
        Notice::success(__('Back to the built-in layout'));

        return back();
    }
}
