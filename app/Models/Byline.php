<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Who a post is by. Not an account: a paper prints writers who never sign in. */
class Byline extends Model
{
    protected $fillable = ['name', 'slug', 'about', 'image_id'];

    public function image()
    {
        return $this->belongsTo(Media::class, 'image_id');
    }

    public function posts()
    {
        return $this->hasMany(Post::class);
    }
}
