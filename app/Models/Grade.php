<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One released final grade, as it stands on a transcript. */
class Grade extends Model
{
    protected $table = 'academy_grades';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['term_starts_on' => 'date', 'released_at' => 'datetime', 'credits' => 'float', 'percent' => 'float', 'points' => 'float', 'earned' => 'boolean'];
}
