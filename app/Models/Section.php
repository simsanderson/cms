<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A part of a paper or magazine. Its name is translated on the Translations screen. */
class Section extends Model
{
    protected $fillable = ['name', 'slug', 'position'];

    protected $casts = ['position' => 'integer'];

    public function posts()
    {
        return $this->hasMany(Post::class);
    }
}
