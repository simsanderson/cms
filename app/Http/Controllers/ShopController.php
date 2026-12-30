<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsContent;
use App\Models\Product;
use App\Support\Audience;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    use ReadsContent;

    private const SORTS = ['new' => ['id', 'desc'], 'name' => ['title', 'asc'], 'low' => ['price', 'asc'], 'high' => ['price', 'desc']];

    public function index(Request $request)
    {
        $category = $request->query('category');
        $category = is_string($category) && $category !== '' ? $category : null;
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 80) : '';
        $sort = $request->query('sort');
        $sort = is_string($sort) && isset(self::SORTS[$sort]) ? $sort : 'new';
        $like = '%'.addcslashes($search, '%_\\').'%';

        // How many are under each name, counted from what this visitor may see.
        $all = $this->offered()->get(['category', 'also']);
        $categories = $all->flatMap(fn (Product $one) => array_unique($one->categories()))->countBy()->sortKeys()->all();

        return view('shop.index', [
            'products' => $this->offered()->when($category, fn ($query) => $query->in($category))
                ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->whereLike('title', $like)->orWhereLike('excerpt', $like)->orWhereLike('sku', $like)))
                ->with(['image', 'variants'])->orderBy(...self::SORTS[$sort])->orderBy('id')->simplePaginate(24)->withQueryString(),
            'categories' => $categories,
            'total' => $all->count(),
            'category' => $category,
            'search' => $search,
            'sort' => $sort,
        ]);
    }

    public function show(string $slug)
    {
        $product = Product::where('slug', $slug)->firstOrFail();

        // One not yet published is seen only by those who can change it, as a preview.
        if (auth()->user()?->role->managesUsers()) {
            return view('shop.show', ['product' => $product]);
        }

        return $product->published && ($product->show_to_all || (new Audience(auth()->user()))->allows($product->audience))
            ? view('shop.show', ['product' => $product])
            : $this->refuse($product);
    }

    /** What is for sale to whoever is looking. */
    private function offered()
    {
        return Product::where('published', true)->seenBy(auth()->user());
    }
}
