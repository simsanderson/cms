<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a buyer says of something bought, shown once staff have let it through. */
class ProductReview extends Model
{
    protected $fillable = ['product_id', 'user_id', 'stars', 'body', 'approved'];

    protected $casts = ['stars' => 'integer', 'approved' => 'boolean'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function bought(User $user, Product $product): bool
    {
        return OrderItem::where('product_id', $product->id)
            ->whereHas('order', fn ($query) => $query->whereIn('status', ['paid', 'sent'])->where('user_id', $user->id))->exists();
    }
}
