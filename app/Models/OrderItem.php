<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'variant_id', 'title', 'choice', 'sku', 'kind', 'file_id', 'price', 'quantity', 'taxable'];

    protected $casts = ['price' => 'integer', 'quantity' => 'integer', 'variant_id' => 'integer', 'taxable' => 'boolean'];

    public function file(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'file_id');
    }

    public function label(): string
    {
        return $this->choice ? $this->title.' ('.$this->choice.')' : $this->title;
    }
}
