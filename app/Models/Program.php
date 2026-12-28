<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Courses taken together, such as a certificate. It may ask for another to be finished first. */
class Program extends Model
{
    use HasMainImage, HasTranslations, Searchable;

    protected $fillable = ['library', 'library_months', 'certificate', 'payments', 'payment_amount', 'approval', 'price', 'months', 'title', 'slug', 'excerpt', 'body', 'image_id', 'audience', 'published', 'requires_id'];

    protected $casts = ['library' => 'boolean', 'library_months' => 'integer', 'certificate' => 'boolean', 'approval' => 'boolean', 'price' => 'integer', 'months' => 'integer', 'payments' => 'integer', 'payment_amount' => 'integer', 'published' => 'boolean', 'requires_id' => 'integer'];

    public ?array $blocks = null;

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class)->withPivot('position')->orderByPivot('position');
    }

    public function requires(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'requires_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(ProgramStudent::class);
    }
}
