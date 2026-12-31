<?php

namespace App\Models;

use App\Services\Languages;
use Illuminate\Database\Eloquent\Model;

/** One email made from posts. The email service does the sending. */
class Newsletter extends Model
{
    protected $fillable = ['subject', 'intro', 'post_ids', 'ad_id', 'send_at'];

    protected $casts = ['post_ids' => 'array', 'send_at' => 'datetime', 'sent_at' => 'datetime'];

    public function ad()
    {
        return $this->belongsTo(Ad::class);
    }

    /** Its posts in the order picked, leaving out any that readers can no longer open. */
    public function posts()
    {
        $found = Post::out()->where('audience', 'all')->with(['image', 'byline'])->findMany($this->post_ids)->keyBy('id');

        return collect($this->post_ids)->map(fn ($id) => $found->get((int) $id))->filter()->values();
    }

    public function html(): string
    {
        return Languages::inSiteLanguage(fn () => view('newsletter.email', ['newsletter' => $this, 'posts' => $this->posts()])->render());
    }
}
