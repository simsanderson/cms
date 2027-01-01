<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsContent;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\Gate;
use App\Models\Setting;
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

        // A shop can open on a picture for each category, leading to what is under it.
        $byCategory = (Setting::group('shop')['opens'] ?? 'products') === 'categories' && $categories !== [];
        $tiles = $byCategory && ! $request->hasAny(['category', 'q', 'sort', 'all', 'page']) ? $this->tiles($categories) : [];

        return view('shop.index', [
            'byCategory' => $byCategory,
            'tiles' => $tiles,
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

    /**
     * @param  array<string, int>  $categories
     * @return list<array{name: string, count: int, picture: ?string}>
     */
    private function tiles(array $categories): array
    {
        $products = $this->offered()->whereNotNull('image_id')->with('image')->orderByDesc('id')->get();
        $taken = [];

        return array_map(function (string $name, int $count) use ($products, &$taken) {
            // Each tile gets a picture of its own where there is one to spare.
            $under = $products->filter(fn (Product $one) => in_array($name, $one->categories(), true));
            $one = $under->first(fn (Product $one) => ! isset($taken[$one->image_id])) ?? $under->first();
            $taken[$one?->image_id] = true;

            return ['name' => $name, 'count' => $count, 'picture' => $one?->image ? $one->image->thumb_url ?? $one->image->url : null];
        }, array_map('strval', array_keys($categories)), array_values($categories));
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

    /** From someone who bought it; shown once staff have let it through. */
    public function review(Request $request, string $slug, Notifier $notifier)
    {
        $product = Product::where('slug', $slug)->where('published', true)->firstOrFail();
        $user = $request->user();
        abort_unless(ProductReview::bought($user, $product), 403);
        $data = $request->validate(['stars' => ['required', 'integer', 'min:1', 'max:5'], 'body' => ['nullable', 'string', 'max:2000']], [], ['stars' => __('Stars'), 'body' => __('Review')]);
        $new = ! ProductReview::where('product_id', $product->id)->where('user_id', $user->id)->exists();
        // Changed words are looked at again.
        ProductReview::updateOrCreate(['product_id' => $product->id, 'user_id' => $user->id], ['stars' => $data['stars'], 'body' => $data['body'] ?? null, 'approved' => false]);

        if ($new) {
            $notifier->send(User::all()->filter(fn (User $staff) => Gate::forUser($staff)->allows('store')), fn () => __('A review is waiting'),
                fn () => $product->title, url('/admin/reviews'), [], 'order');
        }

        return redirect('/shop/'.$product->slug)->with('reviewed', true)->withFragment('reviews');
    }

    /** What is for sale to whoever is looking. */
    private function offered()
    {
        return Product::where('published', true)->seenBy(auth()->user());
    }
}
