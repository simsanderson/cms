<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use App\Support\Audience;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Something for sale: shipped, or a file to download. */
class Product extends Model
{
    use HasHistory;

    /** What history holds of it, and brings back. */
    public const KEEPS = ['title', 'excerpt', 'body', 'price', 'was_price', 'translations'];

    use HasMainImage, HasTranslations, Searchable;

    public const KINDS = ['physical', 'download', 'giftcard'];

    protected $fillable = ['library', 'library_months', 'audience', 'show_to_all', 'title', 'slug', 'category', 'also', 'excerpt', 'body', 'kind', 'price', 'was_price', 'sku', 'stock', 'image_id', 'pictures', 'file_id', 'published', 'taxable', 'weight', 'media_mail', 'ship_class'];

    protected $casts = ['library' => 'boolean', 'library_months' => 'integer', 'price' => 'integer', 'was_price' => 'integer', 'stock' => 'integer', 'pictures' => 'array', 'also' => 'array', 'show_to_all' => 'boolean', 'published' => 'boolean', 'taxable' => 'boolean', 'weight' => 'float', 'media_mail' => 'boolean', 'source_price' => 'integer', 'source_was_price' => 'integer'];

    public function source(): BelongsTo
    {
        return $this->belongsTo(ConnectedSite::class, 'source_site_id');
    }

    /** Those this visitor may see: their own, and those anyone may look at. */
    public function scopeSeenBy(Builder $query, ?User $user): void
    {
        // Staff see everything.
        if (! $user?->role->editsContent()) {
            $allowed = array_values(array_filter(array_keys(Audience::options()), (new Audience($user))->allows(...)));
            $query->where(fn (Builder $query) => $query->whereIn('audience', $allowed)->orWhere('show_to_all', true));
        }
    }

    /** Those listed under a category, as their main one or one of the others. */
    public function scopeIn(Builder $query, string $category): void
    {
        $query->where(fn (Builder $query) => $query->where('category', $category)->orWhereJsonContains('also', $category));
    }

    /** @return list<string> */
    public function categories(): array
    {
        return array_values(array_filter([$this->category, ...($this->also ?? [])]));
    }

    /** Products are written in the writing box, not built from blocks. */
    public ?array $blocks = null;

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'file_id');
    }

    /** @return Collection<int, Media> the further pictures, in the order chosen */
    public function gallery(): Collection
    {
        $ids = $this->pictures ?? [];
        $found = Media::whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $found->get($id))->filter()->values();
    }

    public function soldOut(): bool
    {
        if ($this->variants->isNotEmpty()) {
            return $this->variants->every(fn (ProductVariant $one) => $one->stock === 0);
        }

        return $this->stock === 0;
    }

    /** The price as shown in a list: the lowest of the choices, said to be where it starts. */
    public function priceLabel(): string
    {
        $prices = $this->variants->map(fn (ProductVariant $one) => $one->price ?? $this->price)->unique();

        if ($prices->count() > 1) {
            return __('From :price', ['price' => Money::show($prices->min())]);
        }

        return Money::show($prices->first() ?? $this->price);
    }
}
