<?php

namespace App\Http\Controllers\Admin;

use App\Models\Media;
use App\Models\Product;
use App\Models\Setting;
use App\Services\FileAccess;
use App\Services\Languages;
use App\Services\MachineTranslator;
use App\Services\PayPal;
use App\Services\ProductSharing;
use App\Support\Act;
use App\Support\Audience;
use App\Support\Field;
use App\Support\Money;
use Illuminate\Validation\ValidationException;
use App\Services\Usps;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ProductsController extends ListController
{
    protected array $searchable = ['title', 'sku', 'category'];

    protected array $sortable = ['id', 'title', 'category', 'price'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('Products');
    }

    protected function query(Request $request): Builder
    {
        return Product::query()->with('variants');
    }

    protected function columns(): array
    {
        return ['title' => __('Title'), 'category' => __('Category'), 'price' => __('Price'), 'stock' => __('In stock'), 'published' => __('Published'), 'audience' => __('Who can buy it')];
    }

    protected function cells(Model $product): array
    {
        $stock = $product->variants->isEmpty() ? [$product->stock] : $product->variants->pluck('stock')->all();

        return [
            'title' => $product->title, 'category' => $product->category, 'price' => $product->priceLabel(),
            // One choice without a limit makes the whole without one.
            'stock' => in_array(null, $stock, true) ? __('No limit') : (string) array_sum($stock),
            'published' => $product->published,
            'audience' => Audience::options()[$product->audience ?? 'all'] ?? __('a level that was removed'),
        ];
    }

    protected function headerActions(): array
    {
        $sites = $this->sites();

        return [
            Act::form(__('Shop front'), '/admin/products/front', [
                Field::make('opens', __('The shop opens on'), 'select', ['products' => __('Every product'), 'categories' => __('Category pictures')]),
            ], ['opens' => Setting::group('shop')['opens'] ?? 'products'], submit: __('Save')),
            Act::go(__('New product'), '/admin/products/create'),
            $sites ? Act::form(__('Send all to sites'), '/admin/products/send-all', [
                Field::make('about', __('What happens'), 'note', help: __('Every published product is sent. New ones arrive unpublished; stock and any price changed there stay as they are.')),
                Field::make('sites', __('Sites'), 'multiselect', $sites),
            ], ['sites' => []], submit: __('Send')) : null,
        ];
    }

    public function front(Request $request)
    {
        Setting::saveGroup('shop', $request->validate(['opens' => ['required', Rule::in(['products', 'categories'])]]) + Setting::group('shop'));
        Notice::success(__('Saved'));

        return back();
    }

    /** @return array<int, string> */
    private function sites(): array
    {
        $user = auth()->user();

        return $user->can('sites') ? $user->reachableSites()->orderBy('name')->pluck('name', 'id')->all() : [];
    }

    public function send(Request $request, int $id, ProductSharing $sharing)
    {
        return $this->sendThese($request, collect([Product::with(['variants', 'image', 'file'])->findOrFail($id)]), $sharing);
    }

    public function sendAll(Request $request, ProductSharing $sharing)
    {
        return $this->sendThese($request, Product::with(['variants', 'image', 'file'])->where('published', true)->get(), $sharing);
    }

    private function sendThese(Request $request, Collection $products, ProductSharing $sharing)
    {
        $data = $request->validate(['sites' => ['required', 'array'], 'sites.*' => ['integer']]);
        $sent = $refused = [];
        set_time_limit(600);

        foreach ($request->user()->reachableSites()->whereKey($data['sites'])->get() as $site) {
            foreach ($products as $product) {
                $status = $sharing->send($site, $product);

                if ($status === ProductSharing::PARTLY) {
                    $refused[] = $site->name.': '.__('a picture or the file for “:name” did not arrive; send it again', ['name' => $product->title]);

                    continue;
                }

                if ($status >= 200 && $status < 300) {
                    $sent[$site->name] = true;

                    continue;
                }

                $refused[] = $site->name.': '.match ($status) {
                    403 => __('it has to allow this one to send pages and posts (Connected Sites, Edit there)'),
                    0 => __('it did not answer'),
                    default => __('it answered with error :code', ['code' => $status]),
                };

                break;
            }
        }

        if ($refused) {
            Notice::error(__('Not sent'), implode('; ', $refused));
        }

        if ($sent) {
            Notice::success(__('Sent to :names', ['names' => implode(', ', array_keys($sent))]));
        }

        return back();
    }

    protected function actions(Model $product): array
    {
        return [
            Act::go(__('Edit'), "/admin/products/{$product->id}/edit"),
            Act::go(__('View'), url("shop/{$product->slug}"), true),
            Act::send(__('Copy'), "/admin/products/{$product->id}/copy"),
            ($sites = $this->sites()) ? Act::form(__('Send to sites'), "/admin/products/{$product->id}/send", [
                Field::make('sites', __('Sites'), 'multiselect', $sites),
            ], ['sites' => []], submit: __('Send')) : null,
            Act::delete("/admin/products/{$product->id}", __('Delete :name?', ['name' => $product->title])),
        ];
    }

    public function copy(int $id)
    {
        $product = Product::findOrFail($id);
        // What ties it to another site or an old shop stays with the one it came from.
        $own = fn (array $columns) => array_values(array_filter($columns, fn (string $column) => str_starts_with($column, 'source')));
        $copy = $product->replicate($own(array_keys($product->getAttributes())));
        $copy->title = mb_substr(__(':name (copy)', ['name' => $product->title]), 0, 200);
        $copy->published = false;
        $copy->sku = null;
        $base = mb_substr($product->slug, 0, 180).'-copy';

        for ($copy->slug = $base, $n = 2; Product::where('slug', $copy->slug)->exists(); $n++) {
            $copy->slug = "$base-$n";
        }

        $copy->save();

        foreach ($product->variants as $variant) {
            $again = $variant->replicate([...$own(array_keys($variant->getAttributes())), 'product_id', 'sku']);
            $copy->variants()->save($again);
        }

        Notice::success(__('Copied. The copy is a draft.'));

        return redirect("/admin/products/{$copy->id}/edit");
    }

    public function create()
    {
        return $this->editor(new Product(['kind' => 'physical']));
    }

    public function edit(int $id)
    {
        return $this->editor(Product::findOrFail($id));
    }

    public function store(Request $request)
    {
        $product = $this->keep(new Product, $request);

        return redirect("/admin/products/{$product->id}/edit");
    }

    public function update(Request $request, int $id)
    {
        $product = Product::findOrFail($id);
        $was = (bool) $product->published;
        $this->keep($product, $request);

        if ($was && ! $product->published) {
            $this->withdraw($product);
        }

        return back();
    }

    public function destroy(int $id)
    {
        $product = Product::findOrFail($id);
        Notice::success(__('Deleted'));
        $this->withdraw($product);
        $product->delete();

        return back();
    }

    /** Sites holding a copy stop selling it too. */
    private function withdraw(Product $product): void
    {
        if ($failed = app(ProductSharing::class)->withdraw($product)) {
            Notice::error(__('Still on sale elsewhere'), __('These sites could not be told to stop selling “:name”. Take it off sale there: :sites', ['name' => $product->title, 'sites' => implode(', ', $failed)]));
        }
    }

    private function keep(Product $product, Request $request): Product
    {
        $amount = ['numeric', 'min:0', 'max:1000000000', 'decimal:0,'.PayPal::decimals(Money::currency())];
        $count = ['nullable', 'integer', 'min:0', 'max:1000000'];
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('products')->ignore($product->id)],
            'category' => ['nullable', 'string', 'max:100'],
            'also' => ['nullable', 'string', 'max:500'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:100000'],
            'kind' => ['required', Rule::in(Product::KINDS)],
            'price' => ['required', ...$amount],
            'was_price' => ['nullable', ...$amount],
            'sku' => ['nullable', 'string', 'max:100'],
            'stock' => $count,
            'image_id' => ['nullable', 'exists:media,id'],
            'pictures' => ['array', 'max:20'],
            'pictures.*' => ['integer', 'exists:media,id'],
            'file_id' => ['nullable', 'required_if:kind,download', 'exists:media,id'],
            'published' => ['boolean'],
            'taxable' => ['boolean'],
            'library' => ['boolean'],
            'library_months' => ['nullable', 'integer', 'min:1', 'max:600'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:1120'],
            'media_mail' => ['boolean'],
            'ship_class' => ['nullable', 'string', 'max:60'],
            'variants.*.weight' => ['nullable', 'numeric', 'min:0', 'max:1120'],
            'show_to_all' => ['boolean'],
            'audience' => ['sometimes', Rule::in([...array_keys(Audience::options()), $product->audience ?? 'all'])],
            'variants' => ['array', 'max:100'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:150', 'distinct'],
            'variants.*.price' => ['nullable', ...$amount],
            'variants.*.sku' => ['nullable', 'string', 'max:100'],
            'variants.*.stock' => $count,
            'variants.*.file_id' => ['nullable', 'integer', 'exists:media,id'],
            'variants.*.digital' => ['boolean'],
            'translations' => ['array'],
            'translations.*.title' => ['nullable', 'string', 'max:200'],
            'translations.*.excerpt' => ['nullable', 'string', 'max:500'],
            'translations.*.body' => ['nullable', 'string', 'max:100000'],
        ], ['file_id.required_if' => __('Choose the file people get.')]);

        // Where only USPS sends, something on sale with no weight could not be paid for.
        if ($data['kind'] === 'physical' && ! empty($data['published']) && Usps::needsWeight()) {
            $choices = array_values($data['variants'] ?? []);
            $choices = array_values(array_filter($choices, fn (array $one) => empty($one['digital'])));
            $weights = ($data['variants'] ?? []) ? array_map(fn (array $one) => $one['weight'] ?? $data['weight'] ?? null, $choices) : [$data['weight'] ?? null];

            if (array_filter($weights, fn ($weight) => ! (float) $weight) !== []) {
                throw ValidationException::withMessages(['weight' => __('USPS needs a weight to work out the cost of sending.')]);
            }
        }

        // A copy priced in another money arrives with no price, and must not be given away.
        if ($product->source_site_id && $product->source_price === null && ! empty($data['published']) && Money::keep($data['price']) === 0) {
            throw ValidationException::withMessages(['price' => __('Set a price in this site’s money before putting it on sale.')]);
        }

        // Only buyers may have a file that is for sale.
        $files = array_filter([
            'file_id' => $data['kind'] === 'download' ? $data['file_id'] : null,
            ...collect(array_values($data['variants'] ?? []))->mapWithKeys(fn (array $one, int $at) => ["variants.$at.file_id" => $one['file_id'] ?? null])->all(),
        ]);

        foreach ($files as $field => $id) {
            $file = Media::find($id);

            if ($file && ! Media::mayUse(request()->user(), $file->id, array_map(intval(...), array_filter([$product->file_id, ...$product->variants()->pluck('file_id')->all()])))) {
                throw ValidationException::withMessages([$field => __('Use a file you uploaded yourself.')]);
            }

            if ($file && $file->disk !== 'local') {
                if ($used = FileAccess::publicUse($file->id)) {
                    throw ValidationException::withMessages([$field => __('“:name” shows this file to everyone. Upload another copy to sell.', ['name' => $used])]);
                }

                app(FileAccess::class)->set($file, 'staff');
            }
        }

        DB::transaction(function () use ($product, $data) {
            $product->fill(array_diff_key($data, ['variants' => 1, 'translations' => 1, 'price' => 1, 'was_price' => 1, 'also' => 1]));

            if (array_key_exists('also', $data)) {
                $product->also = collect(explode(',', (string) $data['also']))->map(fn (string $one) => trim($one))->filter()->unique()->values()->all() ?: null;
            }
            $product->price = Money::keep($data['price']);
            $product->was_price = filled($data['was_price'] ?? null) ? Money::keep($data['was_price']) : null;
            $product->pictures = array_values($data['pictures'] ?? []) ?: null;
            $product->file_id = $data['kind'] === 'download' ? $data['file_id'] : null;

            $translations = [];

            foreach (array_keys(Languages::others()) as $code) {
                $words = array_filter(array_intersect_key($data['translations'][$code] ?? [], array_flip(Product::TRANSLATED)), 'filled');

                if ($words) {
                    $translations[$code] = $words;
                }
            }

            $product->translations = $translations ?: null;
            $product->save();

            // A choice keeps its number, which orders will point at.
            $kept = [];

            foreach (array_values($data['variants'] ?? []) as $position => $one) {
                $variant = $product->variants()->findOrNew($one['id'] ?? 0);
                $variant->fill([
                    'name' => $one['name'], 'weight' => $one['weight'] ?? null, 'sku' => $one['sku'] ?? null, 'stock' => $one['stock'] ?? null, 'position' => $position,
                    'price' => filled($one['price'] ?? null) ? Money::keep($one['price']) : null,
                ] + array_intersect_key($one, ['file_id' => 1, 'digital' => 1]));
                $variant->product_id = $product->id;
                $variant->save();
                $kept[] = $variant->id;
            }

            $product->variants()->whereNotIn('id', $kept)->delete();
        });

        Notice::success(__('Saved'));

        return $product;
    }

    private function editor(Product $product)
    {
        $media = fn (?Media $one) => $one?->only(['id', 'thumb_url', 'title']) + ['open' => $one?->audience === 'all'];

        return Inertia::render('product', [
            'title' => $product->exists ? $product->title : __('New product'),
            'id' => $product->id,
            'currency' => Money::currency(),
            'record' => [
                'title' => $product->title ?? '', 'slug' => $product->slug ?? '', 'category' => $product->category ?? '', 'also' => implode(', ', $product->also ?? []),
                'excerpt' => $product->excerpt ?? '', 'body' => $product->body ?? '', 'kind' => $product->kind ?? 'physical',
                'price' => $product->exists ? Money::typed($product->price) : '', 'was_price' => Money::typed($product->was_price),
                'sku' => $product->sku ?? '', 'stock' => $product->stock ?? '', 'image_id' => $product->image_id,
                'pictures' => $product->pictures ?? [], 'file_id' => $product->file_id, 'published' => (bool) $product->published, 'taxable' => $product->taxable ?? true, 'weight' => $product->weight ?? '', 'media_mail' => (bool) $product->media_mail, 'ship_class' => $product->ship_class ?? '', 'library' => (bool) $product->library, 'library_months' => $product->library_months ?? '', 'audience' => $product->audience ?? 'all', 'show_to_all' => (bool) $product->show_to_all,
                'variants' => $product->variants->map(fn ($one) => ['id' => $one->id, 'name' => $one->name, 'price' => Money::typed($one->price), 'sku' => $one->sku ?? '', 'stock' => $one->stock ?? '', 'weight' => $one->weight ?? '', 'file_id' => $one->file_id, 'digital' => (bool) $one->digital])->all(),
                'translations' => (object) collect(Languages::others())->map(fn ($name, $code) => [
                    'title' => $product->translations[$code]['title'] ?? '', 'excerpt' => $product->translations[$code]['excerpt'] ?? '',
                    'body' => $product->translations[$code]['body'] ?? '',
                ])->all(),
            ],
            'image' => $product->image ? $media($product->image) : null,
            'gallery' => $product->gallery()->map($media)->all(),
            'file' => $product->file ? $media($product->file) : null,
            'choiceFiles' => (object) Media::whereIn('id', $product->variants->pluck('file_id')->filter())->pluck('title', 'id')->all(),
            'audiences' => collect(Audience::options())->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'categories' => Product::get(['category', 'also'])->flatMap(fn (Product $one) => $one->categories())->unique()->sort()->values(),
            'languages' => (object) Languages::others(),
            'machine' => MachineTranslator::ready(),
            'view' => $product->exists ? url("shop/{$product->slug}") : null,
            'source' => $product->source ? ['name' => $product->source->name, 'price' => $product->source_price === null ? null : Money::show($product->source_price), 'typed' => Money::typed($product->source_price), 'was' => Money::typed($product->source_was_price),
                'variants' => (object) $product->variants->whereNotNull('source_id')->mapWithKeys(fn ($one) => [$one->id => $one->source_price === null ? '' : Money::typed($one->source_price)])->all()] : null,
        ]);
    }

    protected function filters(): array
    {
        $categories = Product::whereNotNull('category')->distinct()->orderBy('category')->pluck('category');

        return [
            'category' => ['label' => __('Category'), 'options' => $categories->mapWithKeys(fn (string $one) => [$one => $one])->all(),
                'apply' => fn ($query, string $value) => $query->where('category', $value)],
            'published' => $this->publishedFilter(),
        ];
    }

    protected function about(): ?string
    {
        return __('What your shop sells.');
    }
}
