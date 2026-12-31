<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing a class grades. */
class GradeItem extends Model
{
    protected $table = 'academy_items';

    public $timestamps = false;

    protected $fillable = ['class_id', 'work_id', 'name', 'weight'];

    protected $casts = ['class_id' => 'integer', 'work_id' => 'integer', 'weight' => 'float'];

    public function work(): BelongsTo
    {
        return $this->belongsTo(Work::class);
    }

    public function title(): string
    {
        return $this->work ? $this->work->shown('title') : (string) $this->name;
    }
}
