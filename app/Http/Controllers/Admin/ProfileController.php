<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Languages;
use App\Support\Notice;
use App\Support\Notices;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** A person's own account. Name, email, password and two-step sign-in go through Fortify. */
class ProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();

        return Inertia::render('profile', [
            'languages' => Languages::all(),
            'language' => isset(Languages::all()[$user->locale ?? '']) ? $user->locale : '',
            'notices' => collect(Notices::for($user))->map(fn (string $label, string $kind) => [
                'kind' => $kind, 'label' => $label,
                'mail' => Notices::wants($user, $kind, 'mail'), 'push' => Notices::wants($user, $kind, 'push'),
            ])->values(),
        ]);
    }

    public function notices(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'language' => ['nullable', Rule::in(array_keys(Languages::all()))],
            'notices' => ['array'],
            'notices.*.kind' => ['required', Rule::in(array_keys(Notices::for($user)))],
            'notices.*.mail' => ['required', 'boolean'],
            'notices.*.push' => ['required', 'boolean'],
        ]);

        $choices = $user->notices ?? [];

        foreach ($data['notices'] ?? [] as $one) {
            $choices[$one['kind']] = ['mail' => (bool) $one['mail'], 'push' => (bool) $one['push']];
        }

        $language = $data['language'] ?? null;
        $user->forceFill(['notices' => $choices ?: null, 'locale' => $language])->save();
        app()->setLocale($user->preferredLocale());
        Notice::success(__('Saved'));

        // The screens on this device follow the choice.
        return back()->withCookie($language ? cookie()->forever('locale', $language) : cookie()->forget('locale'));
    }
}
