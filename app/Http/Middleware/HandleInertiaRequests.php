<?php

namespace App\Http\Middleware;

use App\Services\Languages;
use App\Services\Push;
use App\Support\Menu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Middleware;

/** What every admin screen is given. */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'admin';

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            // For the sign-in and password pages: see App\Services\Captcha.
            'captcha' => fn () => config('captcha.on') && ! $request->user() ? \App\Services\Captcha::challenge() : null,
            'memberNumbers' => fn () => \App\Support\MemberNumber::settings()['on'],
            'canRegister' => fn () => \App\Support\Registration::allowed(),
            'companion' => fn () => (bool) $user?->can('owner'),
            'appName' => config('app.name'),
            'copy' => fn () => $user?->role->isStaff() && \App\Services\CopyMode::on(),
            'owner' => fn () => (bool) $user?->can('owner'),
            'user' => fn () => $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'twoStep' => $user->hasTwoStepSignIn()] : null,
            'menu' => fn () => $user?->role->isStaff() ? Menu::for($user) : [],
            'sites' => fn () => $user?->can('sites') ? $user->reachableSites()->orderBy('name')->get(['id', 'name', 'url']) : [],
            'locale' => app()->getLocale(),
            'languages' => fn () => Languages::all(),
            'words' => fn () => $this->words(),
            'notice' => fn () => $request->session()->get('notice'),
            'status' => fn () => $request->session()->get('status'),
        ];
    }

    /**
     * The wording the screens use, in the reader's language: every __('...') written in resources/js.
     *
     * @return array<string, string>
     */
    private function words(): array
    {
        $words = [];

        foreach (File::allFiles(resource_path('js')) as $file) {
            preg_match_all('/(?<![\w>])__\(\s*(\'(?:\\\\.|[^\'\\\\])*\'|"(?:\\\\.|[^"\\\\$])*")/s', $file->getContents(), $found);

            foreach ($found[1] as $literal) {
                $english = stripcslashes(substr($literal, 1, -1));

                if (($shown = __($english)) !== $english && is_string($shown)) {
                    $words[$english] = $shown;
                }
            }
        }

        return $words;
    }
}
