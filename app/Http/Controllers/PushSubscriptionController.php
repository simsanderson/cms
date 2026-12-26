<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Services\Push;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function store(Request $request)
    {
        abort_unless(auth()->check(), 403);

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);

        abort_unless(Push::allowed($data['endpoint']), 422);

        $hash = hash('sha256', $data['endpoint']);

        // A device belongs to whoever signed in on it last.
        PushSubscription::updateOrCreate(['endpoint_hash' => $hash], [
            'user_id' => auth()->id(),
            'endpoint' => $data['endpoint'],
            'public_key' => $data['keys']['p256dh'],
            'auth_token' => $data['keys']['auth'],
        ]);

        // So signing out can stop notifications to this device.
        $request->session()->put('push_device', $hash);

        return response()->noContent();
    }

    public function destroy(Request $request)
    {
        abort_unless(auth()->check(), 403);

        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);

        PushSubscription::where('user_id', auth()->id())->where('endpoint_hash', hash('sha256', $data['endpoint']))->delete();

        return response()->noContent();
    }
}
