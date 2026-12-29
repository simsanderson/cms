<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Services\Mcp\Access;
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
            'apps' => (new Access($user))->tools() === [] ? null : [
                'address' => url('/api/mcp'),
                'keys' => ApiKey::where('user_id', $user->id)->latest('id')->get()->map(fn (ApiKey $key) => [
                    'id' => $key->id, 'name' => $key->name,
                    'used' => $key->last_used_at?->locale(app()->getLocale())->diffForHumans(),
                ]),
                'fresh' => session('new_key'),
                'all' => $user->role === Role::Owner && $user->hasTwoStepSignIn(),
                'twoStepWanted' => $user->role === Role::Owner && ! $user->hasTwoStepSignIn(),
            ],
            'languages' => Languages::all(),
            'language' => isset(Languages::all()[$user->locale ?? '']) ? $user->locale : '',
            'notices' => collect(Notices::for($user))->map(fn (string $label, string $kind) => [
                'kind' => $kind, 'label' => $label,
                'mail' => Notices::wants($user, $kind, 'mail'), 'push' => Notices::wants($user, $kind, 'push'),
            ])->values(),
        ]);
    }

    public function makeKey(Request $request)
    {
        $user = $request->user();
        abort_if((new Access($user))->tools() === [], 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'password' => ['required', 'string', 'current_password:web']]);
        abort_if(ApiKey::where('user_id', $user->id)->count() >= 20, 422);

        // Shown once, on the next screen only.
        return back()->with('new_key', ApiKey::issue($user, $data['name']));
    }

    public function revokeKey(Request $request, int $id)
    {
        ApiKey::where('user_id', $request->user()->id)->findOrFail($id)->delete();
        Notice::success(__('Deleted'));

        return back();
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
