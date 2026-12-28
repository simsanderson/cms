<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** A signed-in person's own page: what they bought, the files they may have, and their details. */
class AccountController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        // Theirs by account, or by the address they proved is theirs: many buy before signing in.
        $theirs = fn (Builder $query) => $query->where('user_id', $user->id)->orWhereRaw('lower(email) = ?', [$user->email]);

        $downloads = OrderItem::whereHas('order', fn (Builder $query) => $query->whereIn('status', ['paid', 'sent'])->where($theirs))
            ->whereHas('file')->with('order')->latest('id')->get()->unique('file_id');

        // A cancelled order is only of interest if money had moved.
        $orders = Order::where($theirs)->where(fn (Builder $query) => $query->where('status', '!=', 'cancelled')->orWhereNotNull('paid_at'))
            ->latest('id')->simplePaginate(20);

        return response()->view('account', compact('user', 'downloads', 'orders'))->header('Cache-Control', 'private, no-store');
    }
}
