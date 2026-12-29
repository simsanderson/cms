<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One choice of a product, such as a size. */
class ProductVariant extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'price', 'sku', 'stock', 'position', 'weight', 'file_id', 'digital'];

    public function file(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'file_id');
    }

    protected $casts = ['price' => 'integer', 'stock' => 'integer', 'position' => 'integer', 'weight' => 'float', 'source_price' => 'integer', 'file_id' => 'integer', 'digital' => 'boolean'];
}
