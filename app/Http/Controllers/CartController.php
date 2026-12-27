<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\Audience;
use App\Support\Cart;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function show(Request $request)
    {
        return view('shop.cart', ['lines' => Cart::lines($request->user())]);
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
        $quantity = $product->kind === 'download' ? 1 : (Cart::raw()[$key] ?? 0) + ($data['quantity'] ?? 1);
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

        return redirect('/cart');
    }
}
