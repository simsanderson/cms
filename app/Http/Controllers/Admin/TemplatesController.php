<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\Blocks;
use App\Blocks\Templates;
use App\Http\Controllers\Controller;
use App\Models\Byline;
use App\Models\Event;
use App\Models\Section;
use App\Models\Form;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Services\Design;
use App\Support\Notice;
use App\Support\SermonSection;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The layouts for each kind of page, edited in the page builder. */
class TemplatesController extends Controller
{
    public function builder(string $type)
    {
        abort_unless(in_array($type, Templates::TYPES, true), 404);

        return Inertia::render('builder', [
            'title' => __('Template: :name', ['name' => Templates::labels()[$type]]),
            'path' => "/admin/templates/$type",
            'back' => '/admin/settings?tab=templates',
            'template' => $type,
            'view' => ($at = self::example($type)) !== null ? url($at) : null,
            // Always saved as a draft or published, as a public page is.
            'published' => true,
            'drafted' => Design::draft("template:$type") !== null,
            'blocks' => Blocks::clean(Design::draft("template:$type")['blocks'] ?? Templates::blocks($type)),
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

        // What else is waiting for this part, such as the sticky header, goes along.
        $data = ['blocks' => $clean] + (Design::draft("template:$type") ?? []);

        if ($request->boolean('publish', true)) {
            Design::publish("template:$type", $data);
            Design::discard("template:$type");
            Notice::success(__('Published'));
        } else {
            Design::saveDraft("template:$type", $data);
            Notice::success(__('Draft saved. The public site is unchanged.'));
        }

        return back();
    }

    public function publish(string $type)
    {
        abort_unless(in_array($type, Templates::TYPES, true) && ($draft = Design::draft("template:$type")) !== null, 404);
        Design::publish("template:$type", $draft);
        Design::discard("template:$type");
        Notice::success(__('Published'));

        return back();
    }

    public function discardDraft(string $type)
    {
        Design::discard("template:$type");
        Notice::success(__('Draft thrown away'));

        return back();
    }

    /** A page of this kind, with the drafts on. */
    public function preview(string $type)
    {
        abort_unless(in_array($type, Templates::TYPES, true), 404);

        return redirect('/admin/design/preview?to='.rawurlencode(self::example($type) ?? '/'));
    }

    /** Where on the site this kind of page can be seen, if there is one yet. */
    public static function example(string $type): ?string
    {
        $slug = fn (string $model) => $model::where('published', true)->where('audience', 'all')->latest('id')->value('slug');

        return match ($type) {
            'home', 'header', 'footer' => '/',
            'blog' => '/blog',
            'shop' => '/shop',
            'product' => ($product = $slug(Product::class)) ? "/shop/$product" : null,
            'search' => '/search',
            'cart' => '/cart',
            'checkout' => '/checkout',
            'account' => '/account',
            'course' => '/courses',
            'library' => '/library',
            'section' => ($section = Section::orderBy('position')->value('slug')) ? "/blog/section/$section" : null,
            'byline' => ($byline = Byline::latest('id')->value('slug')) ? "/blog/by/$byline" : null,
            'writer' => '/blogs',
            'event' => ($event = $slug(Event::class)) ? "/events/$event" : '/events',
            'sermon' => '/'.SermonSection::path(),
            // Only students may open one.
            'lesson' => null,
            // An order is the buyer's alone, and sign-up is closed to anyone signed in.
            'order', 'register' => null,
            'missing' => '/no-such-page',
            'page' => ($page = Page::where('published', true)->where('audience', 'all')->where('is_home', false)->value('slug')) ? "/$page" : null,
            'post' => ($post = $slug(Post::class)) ? "/blog/$post" : null,
            'form' => ($form = Form::where('open', true)->value('slug')) ? "/form/$form" : null,
        };
    }

    public function options(Request $request)
    {
        $sticky = (bool) $request->validate(['sticky' => ['required', 'boolean']])['sticky'];
        $draft = ['sticky' => $sticky] + (Design::draft('template:header') ?? []);

        // Switched back to how it is, with nothing else waiting, is no draft at all.
        if (array_keys($draft) === ['sticky'] && $sticky === Design::live('template:header')['sticky']) {
            Design::discard('template:header');
        } else {
            Design::saveDraft('template:header', $draft);
            Notice::success(__('Draft saved. The public site is unchanged.'));
        }

        return back();
    }

    public function reset(string $type)
    {
        abort_unless(in_array($type, Templates::TYPES, true), 404);
        Design::publish("template:$type", ['blocks' => null]);
        Design::discard("template:$type");
        Notice::success(__('Back to the built-in layout'));

        return back();
    }
}
