<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['member_level_id', 'product_id', 'variant_id', 'title', 'choice', 'sku', 'kind', 'file_id', 'price', 'quantity', 'taxable', 'weight', 'media_mail', 'discount', 'course_id', 'program_id', 'months'];

    protected $casts = ['member_level_id' => 'integer', 'price' => 'integer', 'quantity' => 'integer', 'variant_id' => 'integer', 'product_id' => 'integer', 'taxable' => 'boolean', 'weight' => 'float', 'media_mail' => 'boolean', 'discount' => 'integer', 'course_id' => 'integer', 'program_id' => 'integer', 'months' => 'integer'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'file_id');
    }

    /** As a discount code reads it. */
    public function line(): array
    {
        return ['product' => $this->product_id, 'course' => $this->course_id, 'program' => $this->program_id, 'total' => $this->price * $this->quantity];
    }

    public function label(): string
    {
        return $this->choice ? $this->title.' ('.$this->choice.')' : $this->title;
    }
}
