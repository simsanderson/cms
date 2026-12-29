<?php

namespace App\Http\Controllers;

use App\Models\DiscountCode;
use App\Models\Product;
use App\Support\Audience;
use App\Support\Cart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class CartController extends Controller
{
    public function show(Request $request)
    {
        $lines = Cart::lines($request->user());

        return view('shop.cart', ['lines' => $lines, 'code' => Cart::code(), 'off' => array_sum(Cart::off($lines))]);
    }

    public function add(Request $request)
    {
        $data = $request->validate([
            'product' => ['required', 'integer'],
            'choice' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.Cart::MOST],
        ]);
        $product = Product::with('variants')->where('published', true)->findOrFail($data['product']);
        abort_unless((new Audience($request->user()))->allows($product->audience), 404);

        $choice = $product->variants->firstWhere('id', (int) ($data['choice'] ?? 0));

        if ($product->variants->isNotEmpty() && ! $choice) {
            return back()->withErrors(['cart' => __('Choose one first.')]);
        }

        $key = $product->id.':'.($choice?->id ?? 0);
        $digital = $product->kind === 'download' || (! empty($data['choice']) && $product->variants->firstWhere('id', (int) $data['choice'])?->digital);
        $quantity = $digital ? 1 : (Cart::raw()[$key] ?? 0) + ($data['quantity'] ?? 1);
        $stock = $choice ? $choice->stock : $product->stock;

        if ($stock !== null && $quantity > $stock) {
            return back()->withErrors(['cart' => $stock === 0 ? __('Sold out') : __('There are only :count of these.', ['count' => $stock])]);
        }

        Cart::put($key, $quantity);

        return redirect('/cart');
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'quantity' => ['array'],
            'quantity.*' => ['integer', 'min:0', 'max:'.Cart::MOST],
            'remove' => ['nullable', 'string'],
            'code' => ['nullable', 'string', 'max:40'],
        ]);

        foreach ($data['quantity'] ?? [] as $key => $quantity) {
            // Only what is already there can be changed.
            if (isset(Cart::raw()[$key])) {
                Cart::put($key, (int) $quantity);
            }
        }

        if (isset($data['remove'])) {
            Cart::put($data['remove'], 0);
        }

        if ($request->has('code')) {
            return $this->useCode($request, trim((string) ($data['code'] ?? '')));
        }

        return redirect('/cart');
    }

    private function useCode(Request $request, string $typed)
    {
        $page = redirect('/cart');

        if ($typed === '') {
            $request->session()->forget('code');

            return $page;
        }

        if (mb_strtoupper($typed) === $request->session()->get('code')) {
            return $page;
        }

        // Codes are short words, so guessing is slowed.
        if (! RateLimiter::attempt('code:'.$request->ip(), 10, fn () => true, 600)) {
            return $page->withErrors(['code' => __('Too many tries. Please wait a little.')]);
        }

        $code = DiscountCode::named($typed);
        $lines = Cart::lines($request->user());

        $given = $lines->map(fn ($line) => ['product' => $line->product->id, 'total' => $line->price * $line->quantity])->values()->all();

        if (! $code || (! array_sum($code->off($given)) && ! $code->sendsFree(array_sum(array_column($given, 'total'))))) {
            return $page->withErrors(['code' => __('That code cannot be used on what is in your cart.')])->withInput(['code' => $typed]);
        }

        $request->session()->put('code', $code->code);

        return $page;
    }
}
