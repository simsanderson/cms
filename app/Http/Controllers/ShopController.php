<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsContent;
use App\Models\Product;
use App\Support\Audience;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    use ReadsContent;

    public function index(Request $request)
    {
        $category = $request->query('category');
        $category = is_string($category) && $category !== '' ? $category : null;

        return view('shop.index', [
            'products' => $this->offered()->when($category, fn ($query) => $query->in($category))
                ->with(['image', 'variants'])->latest('id')->simplePaginate(24)->withQueryString(),
            'categories' => $this->offered()->get(['category', 'also'])->flatMap(fn (Product $one) => $one->categories())->unique()->sort()->values()->all(),
            'category' => $category,
        ]);
    }

    public function show(string $slug)
    {
        $product = Product::where('slug', $slug)->firstOrFail();

        // One not yet published is seen only by those who can change it, as a preview.
        if (auth()->user()?->role->managesUsers()) {
            return view('shop.show', ['product' => $product]);
        }

        return $product->published && (new Audience(auth()->user()))->allows($product->audience)
            ? view('shop.show', ['product' => $product])
            : $this->refuse($product);
    }

    /** What is for sale to whoever is looking. */
    private function offered()
    {
        $user = auth()->user();
        $audience = new Audience($user);

        return Product::where('published', true)
            // Staff see everything; anyone else only what is for them.
            ->when(! $user?->role->editsContent(), fn ($query) => $query->whereIn('audience', array_values(array_filter(array_keys(Audience::options()), $audience->allows(...)))));
    }
}
