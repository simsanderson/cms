<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person down for one date of an event, perhaps bringing others. */
class EventSignup extends Model
{
    protected $fillable = ['event_id', 'user_id', 'name', 'email', 'people', 'note', 'starts_at', 'language', 'token', 'reminded_at', 'waiting', 'checked_in_at'];

    protected $casts = ['starts_at' => 'datetime', 'reminded_at' => 'datetime', 'checked_in_at' => 'datetime', 'people' => 'integer', 'waiting' => 'boolean'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
