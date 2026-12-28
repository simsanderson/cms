<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Blocks\Context;
use App\Models\Product;
use App\Support\Audience;

/** A row of products: the newest, those on sale, one category, or those like the one being looked at. */
class Products extends Block
{
    public function key(): string
    {
        return 'products';
    }

    public function label(): string
    {
        return __('Product row');
    }

    public function group(): string
    {
        return __('From your site');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->choice('show', __('Which products'), ['newest' => __('Newest'), 'sale' => __('On sale'), 'category' => __('One category'), 'related' => __('Like the one being looked at')]),
            $this->field('category', 'text', __('Category')),
            $this->choice('count', __('How many'), ['4' => '4', '8' => '8', '12' => '12']),
        ];
    }

    public function isEmpty(array $props): bool
    {
        return false;
    }

    public function data(array $props): array
    {
        $user = auth()->user();
        $audience = new Audience($user);
        $show = $props['show'] ?? 'newest';
        $record = Context::get('record');
        $looking = $record instanceof Product ? $record : null;
        $category = $show === 'related' ? $looking?->category : ($props['category'] ?? null);

        // A row that goes by a category has nothing to show without one.
        if (in_array($show, ['category', 'related'], true) && blank($category)) {
            return ['products' => collect()];
        }

        return ['products' => Product::where('published', true)
            ->when(! $user?->role->editsContent(), fn ($query) => $query->whereIn('audience', array_values(array_filter(array_keys(Audience::options()), $audience->allows(...)))))
            ->when($show === 'sale', fn ($query) => $query->whereColumn('was_price', '>', 'price'))
            ->when(in_array($show, ['category', 'related'], true), fn ($query) => $query->where('category', $category))
            ->when($looking?->id, fn ($query, $id) => $query->whereKeyNot($id))
            ->with(['image', 'variants'])->latest('id')->limit(min(12, max(1, (int) ($props['count'] ?? 4))))->get()];
    }
}
