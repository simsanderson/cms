<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Newsletter\Services;
use App\Support\Notice;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/** The owner lets the site into their email service and says which list and sender to use. */
class NewsletterSetupController extends Controller
{
    public static function values(): array
    {
        $service = Services::current();
        $saved = Setting::group('newsletter');
        $values = [
            'name' => $service->name(), 'key' => Setting::group('constant_contact')['key'] ?? '', 'saved' => $service->hasKey(), 'connected' => $service->connected(),
            'returnTo' => url('admin/settings/newsletter/connected'), 'list' => $saved['list'] ?? '', 'from' => $saved['from'] ?? '', 'fromName' => $saved['from_name'] ?? config('app.name'),
            'lists' => [], 'senders' => [], 'problem' => null,
        ];

        // Asked of the service only when its tab is the one open.
        if ($values['connected'] && request()->query('tab') === 'newsletter') {
            try {
                $values['lists'] = collect($service->lists())->map(fn (string $name, string $id) => compact('id', 'name'))->values();
                $values['senders'] = $service->senders();
            } catch (RuntimeException $e) {
                $values['problem'] = $e->getMessage();
            }
        }

        return $values;
    }

    public function key(Request $request)
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:200'], 'secret' => ['nullable', 'string', 'max:500']]);
        $saved = Setting::group('constant_contact');
        $secret = $data['secret'] ?? null;

        if (($saved['key'] ?? null) !== $data['key']) {
            // Another application: the old sign-in belongs to the old one.
            $saved = ['secret' => $saved['secret'] ?? null];
        }

        Setting::saveGroup('constant_contact', ['key' => trim($data['key']), 'secret' => $secret ? trim($secret) : ($saved['secret'] ?? null)] + $saved);
        Notice::success(__('Saved'));

        return back();
    }

    public function connect(Request $request)
    {
        abort_unless(Services::current()->hasKey(), 404);
        $request->session()->put('newsletter.state', $state = Str::random(40));

        return redirect()->away(Services::current()->signInUrl(url('admin/settings/newsletter/connected'), $state));
    }

    public function connected(Request $request)
    {
        $state = (string) $request->session()->pull('newsletter.state');
        abort_unless($state !== '' && hash_equals($state, (string) $request->query('state')), 403);

        try {
            if (! $request->query('code')) {
                throw new RuntimeException(__('The service did not give permission.'));
            }

            Services::current()->connect((string) $request->query('code'), url('admin/settings/newsletter/connected'));
            Notice::success(__('Connected'));
        } catch (RuntimeException $e) {
            Notice::error($e->getMessage());
        }

        return redirect('/admin/settings?tab=newsletter');
    }

    public function choose(Request $request)
    {
        $data = $request->validate(['list' => ['required', 'string', 'max:100'], 'from' => ['required', 'email'], 'fromName' => ['required', 'string', 'max:80']]);
        Setting::saveGroup('newsletter', ['list' => $data['list'], 'from' => $data['from'], 'from_name' => $data['fromName']] + Setting::group('newsletter'));
        Notice::success(__('Saved'));

        return back();
    }

    public function disconnect()
    {
        Services::current()->disconnect();
        Notice::success(__('Disconnected'));

        return back();
    }
}
