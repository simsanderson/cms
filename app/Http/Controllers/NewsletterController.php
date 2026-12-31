<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\Newsletter\Services;
use App\Services\Notifier;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * Readers joining the list. The site writes to the address first, and it is added only when the
 * link in that email is followed, so nobody can sign another person up.
 */
class NewsletterController extends Controller
{
    public function show()
    {
        abort_unless(Services::ready(), 404);

        return view('newsletter.signup');
    }

    public function ask(Request $request, Notifier $notifier)
    {
        abort_unless(Services::ready(), 404);
        $data = $request->validate(['email' => ['required', 'email', 'max:50'], 'name' => ['nullable', 'string', 'max:50']]);

        // A field people do not see, which only a machine fills in.
        if (! $request->filled('website') && RateLimiter::attempt('newsletter-mail:'.sha1(mb_strtolower($data['email'])), 3, fn () => null, 3600)) {
            $token = Crypt::encryptString(json_encode([$data['email'], $data['name'] ?? '', time() + 172800]));

            $notifier->send([], __('Confirm your newsletter sign-up'), __('Follow the link to join the :name newsletter. If you did not ask for this, ignore this email.', ['name' => config('app.name')]),
                url('newsletter/confirm').'?'.http_build_query(['t' => $token]), [$data['email']]);
        }

        return back()->with('newsletter', __('Check your email and follow the link to finish.'));
    }

    public function confirm(Request $request)
    {
        abort_unless(Services::ready() && $this->read($request), 404);

        // Mail scanners follow links, so a button does the joining.
        return view('newsletter.confirm', ['token' => $request->query('t'), 'done' => false, 'problem' => null]);
    }

    public function join(Request $request)
    {
        abort_unless(Services::ready() && ($who = $this->read($request)), 404);
        $problem = null;

        try {
            Services::current()->subscribe($who[0], $who[1], Setting::group('newsletter')['list']);
        } catch (RuntimeException $e) {
            report($e);
            $problem = __('That did not work just now. Try the link again shortly.');
        }

        return view('newsletter.confirm', ['token' => $request->input('t'), 'done' => ! $problem, 'problem' => $problem]);
    }

    /** @return array{0: string, 1: string}|null the address and name in a link still good */
    private function read(Request $request): ?array
    {
        try {
            [$email, $name, $until] = json_decode(Crypt::decryptString((string) $request->input('t')), true);
        } catch (\Throwable) {
            return null;
        }

        return $until >= time() ? [$email, $name] : null;
    }
}
