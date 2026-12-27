<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    public function index(Request $request)
    {
        $category = $request->query('category');
        $category = is_string($category) && $category !== '' ? $category : null;

        return view('shop.index', [
            'products' => Product::where('published', true)->when($category, fn ($query) => $query->where('category', $category))
                ->with(['image', 'variants'])->latest('id')->simplePaginate(24)->withQueryString(),
            'categories' => Product::where('published', true)->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all(),
            'category' => $category,
        ]);
    }

    public function show(string $slug)
    {
        $product = Product::where('slug', $slug)->firstOrFail();
        // One not yet published is seen only by those who can change it, as a preview.
        abort_unless($product->published || auth()->user()?->role->managesUsers(), 404);

        return view('shop.show', ['product' => $product]);
    }
}
